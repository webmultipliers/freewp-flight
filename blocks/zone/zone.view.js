/**
 * Flight's script: fills every zone on the page, in the browser.
 *
 * The page holds empty zones and is the same for every visitor. This reads
 * the manifest once, decides what each zone shows, and writes it in as
 * text. Nothing is stored on the reader's device and nothing is sent
 * anywhere: counting arrives in a later version.
 *
 * decide() and its helpers are exported and pure, so they are tested with
 * the time and the random draw fixed (tests/js). The rest runs only in a
 * browser.
 */

/** The manifest version this script reads. Any other closes the zones. */
export const VERSION = 1;

/** Tiers, from the one that wins first. */
export const TIERS = [ 'exclusive', 'paid', 'house' ];

/** A manifest older than this is fetched again before a zone is filled. */
export const FRESH_FOR = 5 * 60 * 1000;

/** How long a manifest request may take before the zone closes. */
export const TIME_LIMIT = 4000;

/** A copy older than this, in seconds, means the CDN keeps the address too long. */
export const KEPT_TOO_LONG = 120;

/**
 * The flights that can show in a zone right now.
 *
 * A flight aimed at Any shows wherever its zone is; a flight that names a
 * target shows only where the zone asks for that target.
 *
 * @param {Array}         flights The manifest's flights.
 * @param {string}        zone    The zone's slug.
 * @param {string|number} target  What the zone asks for: a term's number, or "any".
 * @param {number}        now     Unix time, in seconds.
 * @return {Array} The flights that match.
 */
export function eligible( flights, zone, target, now ) {
	return flights.filter(
		( flight ) =>
			flight.zone === zone &&
			( flight.target === 'any' || String( flight.target ) === String( target ) ) &&
			flight.from <= now &&
			( flight.to === 0 || now <= flight.to ) &&
			TIERS.includes( flight.tier ) &&
			Number.isInteger( flight.weight ) &&
			flight.weight > 0
	);
}

/**
 * The flights the draw is made from: the highest tier that has any; within
 * it, those naming the exact target when there are any, otherwise the Any
 * ones; and sponsorships not yet shown on this page while any remain.
 *
 * @param {Array}         flights The manifest's flights.
 * @param {string}        zone    The zone's slug.
 * @param {string|number} target  What the zone asks for.
 * @param {number}        now     Unix time, in seconds.
 * @param {Set}           shown   Sponsorships already shown on this page.
 * @return {Array} The pool, empty when nothing can show.
 */
export function pool( flights, zone, target, now, shown ) {
	const live = eligible( flights, zone, target, now );
	let picked = [];
	for ( const tier of TIERS ) {
		picked = live.filter( ( flight ) => flight.tier === tier );
		if ( picked.length ) {
			break;
		}
	}

	const exact = picked.filter( ( flight ) => flight.target !== 'any' );
	if ( exact.length ) {
		picked = exact;
	}

	const unseen = picked.filter( ( flight ) => ! shown.has( flight.sponsorship ) );
	return unseen.length ? unseen : picked;
}

/**
 * Decide what a zone shows: one weighted random draw from the pool.
 *
 * @param {Array}         flights The manifest's flights.
 * @param {string}        zone    The zone's slug.
 * @param {string|number} target  What the zone asks for.
 * @param {number}        now     Unix time, in seconds.
 * @param {Set}           shown   Sponsorships already shown on this page.
 * @param {Function}      random  Returns a number from 0 up to, not including, 1.
 * @return {Object|null} The flight, or null when nothing can show.
 */
export function decide( flights, zone, target, now, shown, random ) {
	const from = pool( flights, zone, target, now, shown );
	if ( ! from.length ) {
		return null;
	}

	const total = from.reduce( ( sum, flight ) => sum + flight.weight, 0 );
	let mark = random() * total;
	for ( const flight of from ) {
		mark -= flight.weight;
		if ( mark < 0 ) {
			return flight;
		}
	}

	return from[ from.length - 1 ];
}

/**
 * The manifest's address with the current minute in its path, for a CDN
 * that keeps the plain address too long. Never a query: CDNs ignore those.
 *
 * @param {string} source The manifest's address.
 * @param {number} now    The time, in milliseconds.
 * @return {string} The address for this minute.
 */
export function minuteAddress( source, now ) {
	const minute = Math.floor( now / 60000 );
	const url = new URL( source );
	const route = url.searchParams.get( 'rest_route' );
	if ( route ) {
		url.searchParams.set( 'rest_route', `${ route.replace( /\/$/, '' ) }/${ minute }` );
	} else {
		url.pathname = `${ url.pathname.replace( /\/$/, '' ) }/${ minute }`;
	}
	return url.toString();
}

/**
 * How far the reader's clock is from the server's, from a manifest
 * response: its Date, plus how long a cache has held it.
 *
 * @param {string|null} date The response's Date header.
 * @param {string|null} age  Its Age header.
 * @param {number}      now  The reader's clock, in milliseconds.
 * @return {number} Milliseconds to add to the reader's clock; 0 without a usable Date.
 */
export function clockOffset( date, age, now ) {
	const sent = date ? Date.parse( date ) : NaN;
	if ( Number.isNaN( sent ) ) {
		return 0;
	}
	const held = Number.parseInt( age || '0', 10 );
	return sent + ( Number.isNaN( held ) ? 0 : held * 1000 ) - now;
}

/** Whether an address is a web address: the only kind a link may carry. */
export function isWebAddress( address ) {
	return typeof address === 'string' && /^https?:\/\/[^\s]+$/i.test( address );
}

const page = {
	manifest: null,
	fetched: 0,
	offset: 0,
	byMinute: false,
	loading: null,
	shown: new Set(),
};

/**
 * Fetch the manifest, within the time limit.
 *
 * @param {string} address Where to fetch it.
 * @return {Promise<{manifest: Object, age: number}|null>} Null when it can't be read.
 */
async function request( address ) {
	const stop = new AbortController();
	const timer = setTimeout( () => stop.abort(), TIME_LIMIT );
	try {
		const response = await fetch( address, { credentials: 'omit', signal: stop.signal } );
		if ( ! response.ok ) {
			return null;
		}
		const manifest = await response.json();
		const age = Number.parseInt( response.headers.get( 'age' ) || '0', 10 ) || 0;
		page.offset = clockOffset( response.headers.get( 'date' ), response.headers.get( 'age' ), Date.now() );
		return { manifest, age };
	} catch {
		return null;
	} finally {
		clearTimeout( timer );
	}
}

/**
 * The manifest, fetched once and again when the page's copy is old.
 *
 * @param {string} source The manifest's address, from the zone.
 * @return {Promise<Object|null>} Null when it can't be read or its version is unknown.
 */
function manifest( source ) {
	if ( page.manifest && Date.now() - page.fetched < FRESH_FOR ) {
		return Promise.resolve( page.manifest );
	}
	if ( ! page.loading ) {
		page.loading = ( async () => {
			let got = await request( page.byMinute ? minuteAddress( source, Date.now() ) : source );
			if ( got && ! page.byMinute && got.age > KEPT_TOO_LONG ) {
				page.byMinute = true;
				got = ( await request( minuteAddress( source, Date.now() ) ) ) || got;
			}
			page.manifest = got && got.manifest && got.manifest.v === VERSION && Array.isArray( got.manifest.flights ) ? got.manifest : null;
			page.fetched = Date.now();
			page.loading = null;
			return page.manifest;
		} )();
	}
	return page.loading;
}

/**
 * Tell the page what happened, as an event the theme can listen to.
 *
 * @param {Element} zone   The zone.
 * @param {string}  name   filled or click.
 * @param {Object}  flight The flight.
 */
function announce( zone, name, flight ) {
	zone.dispatchEvent(
		new CustomEvent( `flight:${ name }`, {
			bubbles: true,
			detail: { flight: flight.id, zone: flight.zone, target: zone.dataset.flightTarget, sponsor: flight.sponsor },
		} )
	);
}

/** Close a zone: nothing can be shown in it. */
function close( zone ) {
	zone.hidden = true;
	zone.dataset.flightState = 'closed';
}

/**
 * Write a flight into a zone's style for its format, as text.
 *
 * @param {Element} zone   The zone.
 * @param {Object}  flight The flight.
 * @return {boolean} Whether the zone has a style for the flight's format.
 */
function draw( zone, flight ) {
	const style = zone.querySelector( `template[data-flight-format="${ CSS.escape( flight.format ) }"]` );
	if ( ! style ) {
		return false;
	}

	const fields = flight.fields || {};
	const content = style.content.cloneNode( true );
	for ( const slot of content.querySelectorAll( '[data-flight]' ) ) {
		const value = fields[ slot.dataset.flight ];
		if ( typeof value !== 'string' || value === '' ) {
			slot.remove();
			continue;
		}
		slot.textContent = value;
	}
	for ( const link of content.querySelectorAll( 'a[data-flight], a[data-flight-link]' ) ) {
		if ( isWebAddress( fields.url ) ) {
			link.href = fields.url;
			link.rel = 'sponsored nofollow noopener';
			link.addEventListener( 'click', () => announce( zone, 'click', flight ) );
		} else {
			link.removeAttribute( 'href' );
		}
	}

	zone.append( content );
	zone.dataset.flightState = 'filled';
	zone.dataset.flightId = String( flight.id );
	return true;
}

/**
 * Fill one zone, once.
 *
 * @param {Element} zone The zone.
 */
async function fill( zone ) {
	if ( zone.dataset.flightState ) {
		return;
	}
	zone.dataset.flightState = 'pending';

	const source = zone.dataset.flightSource;
	const list = source ? await manifest( source ) : null;
	if ( ! list ) {
		close( zone );
		return;
	}

	const now = Math.floor( ( Date.now() + page.offset ) / 1000 );
	const flight = decide( list.flights, zone.dataset.flightZone, zone.dataset.flightTarget, now, page.shown, Math.random );
	if ( ! flight || ! draw( zone, flight ) ) {
		close( zone );
		return;
	}

	page.shown.add( flight.sponsorship );
	announce( zone, 'filled', flight );
}

/** Fill the zones under a node, and the node itself when it is one. */
function fillWithin( node ) {
	if ( ! ( node instanceof Element ) ) {
		return;
	}
	if ( node.matches( '[data-flight-zone]' ) ) {
		fill( node );
	}
	node.querySelectorAll( '[data-flight-zone]' ).forEach( fill );
}

/** Fill what is on the page, and whatever arrives later. */
function start() {
	fillWithin( document.documentElement );
	new MutationObserver( ( changes ) => {
		for ( const change of changes ) {
			change.addedNodes.forEach( fillWithin );
		}
	} ).observe( document.documentElement, { childList: true, subtree: true } );
}

if ( typeof document !== 'undefined' && ! window.freewpFlightStarted ) {
	window.freewpFlightStarted = true;
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}
