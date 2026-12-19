/**
 * Flight's script: fills every zone on the page, in the browser.
 *
 * The page holds empty zones and is the same for every visitor. This reads
 * the manifest once, decides what each zone shows, and writes it in as
 * text. Nothing is stored on the reader's device.
 *
 * While the manifest's counting switch is on it also counts: one short
 * message to Flight's counting address when a creative is drawn (served),
 * when at least half of it has been in view in a visible tab for a second
 * (seen), and when its link is followed (click). A message names the
 * flight, the zone, the target, its kind, the manifest key and a random
 * number made for this page view, and nothing about the reader.
 *
 * decide(), kindsFor() and their helpers are exported and pure, so they
 * are tested with the time and the random draw fixed (tests/js). The rest
 * runs only in a browser.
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
	return flights.filter( ( flight ) => outBy( flight, zone, target, now ) === '' );
}

/**
 * Why one flight is out before tiers are weighed, or '' when it can show
 * in this zone right now. In the order the checks run.
 *
 * @param {Object}        flight A manifest flight.
 * @param {string}        zone   The zone's slug.
 * @param {string|number} target What the zone asks for.
 * @param {number}        now    Unix time, in seconds.
 * @return {string} zone, target, invalid, not-started, ended, or ''.
 */
export function outBy( flight, zone, target, now ) {
	if ( flight.zone !== zone ) {
		return 'zone';
	}
	if ( ! ( flight.target === 'any' || String( flight.target ) === String( target ) ) ) {
		return 'target';
	}
	if ( ! TIERS.includes( flight.tier ) || ! Number.isInteger( flight.weight ) || flight.weight <= 0 ) {
		return 'invalid';
	}
	if ( flight.from > now ) {
		return 'not-started';
	}
	if ( flight.to !== 0 && now > flight.to ) {
		return 'ended';
	}
	return '';
}

/**
 * Explain a zone's decision: every flight considered and why it is in or
 * out, the winning tier, and the pool the draw is made from with each
 * one's share. decide() draws from this pool, so the inspector and the
 * explain-decision ability show the answer visitors get. Inc\Inspector\explain()
 * in PHP is the same rules, checked against the same cases
 * (tests/fixtures/explain.json).
 *
 * The pool: the highest tier that has any; within it, those naming the
 * exact target when there are any, otherwise the Any ones; and creatives
 * not yet shown on this page while any remain.
 *
 * @param {Array}         flights The manifest's flights.
 * @param {string}        zone    The zone's slug.
 * @param {string|number} target  What the zone asks for.
 * @param {number}        now     Unix time, in seconds.
 * @param {Set}           shown   Creatives already shown on this page.
 * @return {{considered: Array<{id: number, reason: string}>, tier: string, pool: Array, shares: Object<number, number>}}
 *         reason: in, zone, target, invalid, not-started, ended, lower-tier, any-target or shown.
 */
export function explain( flights, zone, target, now, shown ) {
	const reasons = new Map( flights.map( ( flight ) => [ flight, outBy( flight, zone, target, now ) ] ) );
	const live = flights.filter( ( flight ) => reasons.get( flight ) === '' );

	const tier = TIERS.find( ( one ) => live.some( ( flight ) => flight.tier === one ) ) || '';
	let picked = live.filter( ( flight ) => flight.tier === tier );
	live.filter( ( flight ) => flight.tier !== tier ).forEach( ( flight ) => reasons.set( flight, 'lower-tier' ) );

	const exact = picked.filter( ( flight ) => flight.target !== 'any' );
	if ( exact.length ) {
		picked.filter( ( flight ) => flight.target === 'any' ).forEach( ( flight ) => reasons.set( flight, 'any-target' ) );
		picked = exact;
	}

	const unseen = picked.filter( ( flight ) => ! shown.has( flight.creative ) );
	if ( unseen.length ) {
		picked.filter( ( flight ) => shown.has( flight.creative ) ).forEach( ( flight ) => reasons.set( flight, 'shown' ) );
		picked = unseen;
	}
	picked.forEach( ( flight ) => reasons.set( flight, 'in' ) );

	const total = picked.reduce( ( sum, flight ) => sum + flight.weight, 0 );
	const shares = {};
	picked.forEach( ( flight ) => {
		shares[ flight.id ] = Math.round( ( flight.weight / total ) * 1000 ) / 10;
	} );

	return {
		considered: flights.map( ( flight ) => ( { id: flight.id, reason: reasons.get( flight ) } ) ),
		tier: picked.length ? tier : '',
		pool: picked,
		shares,
	};
}

/**
 * The flights the draw is made from (see explain()).
 *
 * @param {Array}         flights The manifest's flights.
 * @param {string}        zone    The zone's slug.
 * @param {string|number} target  What the zone asks for.
 * @param {number}        now     Unix time, in seconds.
 * @param {Set}           shown   Creatives already shown on this page.
 * @return {Array} The pool, empty when nothing can show.
 */
export function pool( flights, zone, target, now, shown ) {
	return explain( flights, zone, target, now, shown ).pool;
}

/**
 * One weighted random draw from a pool.
 *
 * @param {Array}    from   The pool.
 * @param {Function} random Returns a number from 0 up to, not including, 1.
 * @return {Object|null} The flight, or null for an empty pool.
 */
export function pick( from, random ) {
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
 * Decide what a zone shows, with the reasons: the explanation and one
 * weighted random draw from its pool.
 *
 * @param {Array}         flights The manifest's flights.
 * @param {string}        zone    The zone's slug.
 * @param {string|number} target  What the zone asks for.
 * @param {number}        now     Unix time, in seconds.
 * @param {Set}           shown   Creatives already shown on this page.
 * @param {Function}      random  Returns a number from 0 up to, not including, 1.
 * @return {{flight: Object|null, explanation: Object}} The pick, null when nothing can show.
 */
export function choose( flights, zone, target, now, shown, random ) {
	const explanation = explain( flights, zone, target, now, shown );
	return { flight: pick( explanation.pool, random ), explanation };
}

/**
 * Decide what a zone shows: one weighted random draw from the pool.
 *
 * @param {Array}         flights The manifest's flights.
 * @param {string}        zone    The zone's slug.
 * @param {string|number} target  What the zone asks for.
 * @param {number}        now     Unix time, in seconds.
 * @param {Set}           shown   Creatives already shown on this page.
 * @param {Function}      random  Returns a number from 0 up to, not including, 1.
 * @return {Object|null} The flight, or null when nothing can show.
 */
export function decide( flights, zone, target, now, shown, random ) {
	return choose( flights, zone, target, now, shown, random ).flight;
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

/** How long at least half a creative must stay in view to count as seen. */
export const SEEN_AFTER = 1000;

/** How much of a creative must be in view. */
export const SEEN_SHARE = 0.5;

/**
 * Whether enough of a zone is on screen to start the second: half of it, or
 * for a zone taller than the screen, half of the screen. A zone more than
 * twice the screen's height could never show half of itself. Pure.
 *
 * @param {number} showing  Its height on screen, in pixels.
 * @param {number} height   Its whole height.
 * @param {number} viewport The screen's height.
 * @return {boolean} Whether it counts as in view.
 */
export function inView( showing, height, viewport ) {
	const whole = Math.min( height, viewport > 0 ? viewport : height );
	return whole > 0 && showing >= SEEN_SHARE * whole;
}

/** A second click on one flight inside this long is ignored. */
export const CLICK_GAP = 10000;

/**
 * One of the zone block's open functions' addresses, worked out from the
 * manifest's: both sit under the site's REST root, whichever form its
 * addresses take.
 *
 * @param {string} source The manifest's address.
 * @param {string} name   The function: count or read.
 * @return {string} Its address, or '' when the source isn't the manifest's.
 */
export function fnAddress( source, name ) {
	const route = 'freewp-flight/v1/manifest';
	const fn = `blockstudio/v1/fn/freewp-flight/zone/${ name }`;
	const url = new URL( source );
	const query = url.searchParams.get( 'rest_route' );
	if ( query && query.replace( /^\/|\/$/g, '' ) === route ) {
		url.searchParams.set( 'rest_route', `/${ fn }` );
		return url.toString();
	}
	const path = url.pathname.replace( /\/$/, '' );
	if ( ! path.endsWith( `/${ route }` ) ) {
		return '';
	}
	url.pathname = `${ path.slice( 0, -route.length ) }${ fn }`;
	return url.toString();
}

/**
 * The counting address.
 *
 * @param {string} source The manifest's address.
 * @return {string} The counting address, or '' when the source isn't the manifest's.
 */
export function countAddress( source ) {
	return fnAddress( source, 'count' );
}

/** What a preview link's token sits under in the address's fragment. */
export const PREVIEW = 'flight-preview';

/**
 * A preview link's token, from the address's fragment.
 *
 * @param {string} hash The fragment, with its `#`.
 * @return {string} The token, or '' when there is none.
 */
export function previewToken( hash ) {
	const found = new RegExp( `(?:^#|&)${ PREVIEW }=([1-9][0-9]{0,19}-[A-Za-z0-9_-]{43})(?:&|$)` ).exec( hash || '' );
	return found ? found[ 1 ] : '';
}

/**
 * What a zone shows in a preview: the creative with a banner, or nothing.
 * The creative shows in every zone on the page where it has a flight,
 * whatever the dates; with no flight yet, or none on this page, it shows
 * in every zone and the banner says so.
 *
 * @param {Array}         flights Where the creative's flights are aimed: {zone, target}.
 * @param {string}        zone    The zone's slug.
 * @param {string|number} target  What the zone asks for.
 * @param {Array}         here    Every zone on the page: [slug, target].
 * @return {string} The banner's case: scheduled, unscheduled or elsewhere; '' to close the zone.
 */
export function previewCase( flights, zone, target, here ) {
	const aimed = ( slug, asks ) =>
		flights.some( ( one ) => one.zone === slug && ( one.target === 'any' || String( one.target ) === String( asks ) ) );
	if ( ! flights.length ) {
		return 'unscheduled';
	}
	if ( aimed( zone, target ) ) {
		return 'scheduled';
	}
	return here.some( ( [ slug, asks ] ) => aimed( slug, asks ) ) ? '' : 'elsewhere';
}

/**
 * What to send for something that happened to a flight on this page view,
 * so a flight is served and seen once, a click before the one-second rule
 * still counts its view, and a second click inside ten seconds is ignored.
 *
 * @param {{served: boolean, seen: boolean, clicked: number}} state What this page view has sent for the flight; changed in place.
 * @param {string}                                            event served, seen or click.
 * @param {number}                                            now   The time, in milliseconds.
 * @return {Array<string>} The kinds to send in one message; empty for nothing.
 */
export function kindsFor( state, event, now ) {
	if ( event === 'served' ) {
		if ( state.served ) {
			return [];
		}
		state.served = true;
		return [ 'served' ];
	}
	if ( ! state.served ) {
		return [];
	}
	if ( event === 'seen' ) {
		if ( state.seen ) {
			return [];
		}
		state.seen = true;
		return [ 'seen' ];
	}
	if ( event === 'click' ) {
		if ( state.clicked && now - state.clicked < CLICK_GAP ) {
			return [];
		}
		state.clicked = now;
		if ( state.seen ) {
			return [ 'click' ];
		}
		state.seen = true;
		return [ 'seen', 'click' ];
	}
	return [];
}

/**
 * A page view's one-time number: random, made in the page, tied to nothing.
 *
 * @param {Function} fill Fills a byte array with random values.
 * @return {string} 32 hex characters.
 */
export function viewNumber( fill ) {
	const bytes = fill( new Uint8Array( 16 ) );
	return Array.from( bytes, ( byte ) => byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
}

/**
 * What a web address looks like: the same text as the server's
 * Creative\WEB_ADDRESS and the editor panel's, checked against
 * tests/fixtures/web-addresses.json. Change all three.
 */
export const WEB_ADDRESS = String.raw`^https?://(?:(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{1,59})|(?:\d{1,3}\.){3}\d{1,3})(?::\d{1,5})?(?:[/?#][^\s\x22\x27\x3c\x3e\x5c\x60]*)?$`;

const webAddress = new RegExp( WEB_ADDRESS, 'i' );

/** Whether an address is a web address: the only kind a link or image may carry. */
export function isWebAddress( address ) {
	return typeof address === 'string' && webAddress.test( address );
}

/**
 * Whether a drawn flight may stay: the manifest still lists it and its time
 * has not run out. A flight paused, ended or taken off since the page was
 * filled has to go. Pure.
 *
 * @param {Object[]} flights The manifest's flights.
 * @param {Object}   flight  The flight drawn.
 * @param {number}   now     The time, in seconds.
 * @return {boolean} Whether it stays.
 */
export function stillShows( flights, flight, now ) {
	return flights.some( ( one ) => one.id === flight.id && one.from <= now && ( one.to === 0 || one.to >= now ) );
}

/**
 * How long until a drawn flight is checked again: when its time runs out,
 * or when the manifest is next due to be read, whichever comes first. Pure.
 *
 * @param {Object} flight The flight drawn.
 * @param {number} now    The time, in seconds.
 * @return {number} Milliseconds.
 */
export function checkAfter( flight, now ) {
	const until = flight.to > 0 ? ( flight.to - now + 1 ) * 1000 : FRESH_FOR;
	return Math.max( 1000, Math.min( until, FRESH_FOR ) );
}

/**
 * Whether the Flight inspector is on: set by an inline line Flight prints
 * only for a signed-in administrator who switched it on. Nothing is counted
 * or announced while it is.
 */
const inspecting = () => typeof window !== 'undefined' && window.freewpFlightInspect === true;

const page = {
	manifest: null,
	fetched: 0,
	offset: 0,
	byMinute: false,
	loading: null,
	shown: new Set(),
	view: '',
	sent: new Map(),
	// The last message sent for each flight, so the next waits for it.
	queue: new Map(),
	// Messages waiting for the one before them, sent at once if the page goes.
	waiting: new Set(),
	preview: null,
	// How to stop watching a zone's drawn flight for seen, by zone.
	watching: new WeakMap(),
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
			let got = await request( page.byMinute ? minuteAddress( source, Date.now() + page.offset ) : source );
			if ( got && ! page.byMinute && got.age > KEPT_TOO_LONG ) {
				page.byMinute = true;
				got = ( await request( minuteAddress( source, Date.now() + page.offset ) ) ) || got;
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
 * @param {string}  name   filled, seen or click.
 * @param {Object}  flight The flight.
 */
function announce( zone, name, flight ) {
	if ( inspecting() ) {
		return;
	}
	zone.dispatchEvent(
		new CustomEvent( `flight:${ name }`, {
			bubbles: true,
			detail: { flight: flight.id, zone: flight.zone, target: zone.dataset.flightTarget, sponsor: flight.sponsor },
		} )
	);
}

/**
 * Count something that happened to a flight: one short message to the
 * counting address, sent so it survives the page being left. Nothing is
 * sent while the manifest's counting switch is off.
 *
 * @param {Element} zone   The zone.
 * @param {Object}  flight The flight.
 * @param {string}  event  served, seen or click.
 */
function count( zone, flight, event ) {
	if ( inspecting() ) {
		return;
	}
	if ( ! page.sent.has( flight.id ) ) {
		page.sent.set( flight.id, { served: false, seen: false, clicked: 0 } );
	}
	const kinds = kindsFor( page.sent.get( flight.id ), event, Date.now() );
	const list = page.manifest;
	if ( ! kinds.length || ! list || list.count !== true || typeof list.key !== 'string' ) {
		return;
	}

	let address = '';
	try {
		address = countAddress( zone.dataset.flightSource );
	} catch {
		return;
	}
	if ( ! address ) {
		return;
	}

	page.view = page.view || viewNumber( ( bytes ) => crypto.getRandomValues( bytes ) );
	const body = JSON.stringify( {
		params: { f: flight.id, z: flight.zone, t: zone.dataset.flightTarget, k: kinds, key: list.key, n: page.view },
	} );

	// A flight's messages leave in order: each waits for the one before it,
	// so a quick click never reaches the server ahead of its served message.
	const message = { address, body };
	page.waiting.add( message );
	const go = () => {
		if ( ! page.waiting.delete( message ) ) {
			return Promise.resolve();
		}
		return send( address, body );
	};
	const before = page.queue.get( flight.id );
	page.queue.set( flight.id, before ? before.then( go, go ) : go() );
}

/**
 * Send one counting message, so it survives the page being left; the
 * beacon carries it when fetch can't.
 *
 * @param {string} address The counting address.
 * @param {string} body    The message.
 * @return {Promise<void>} Settles once it has gone.
 */
function send( address, body ) {
	const beacon = () => {
		navigator.sendBeacon?.( address, new Blob( [ body ], { type: 'application/json' } ) );
	};
	try {
		return fetch( address, {
			method: 'POST',
			keepalive: true,
			credentials: 'omit',
			headers: { 'Content-Type': 'application/json' },
			body,
		} ).then( () => {}, beacon );
	} catch {
		beacon();
		return Promise.resolve();
	}
}

/**
 * The page is going: send what is still waiting at once, by beacon.
 */
function flushWaiting() {
	for ( const message of page.waiting ) {
		page.waiting.delete( message );
		navigator.sendBeacon?.( message.address, new Blob( [ message.body ], { type: 'application/json' } ) );
	}
}

/**
 * Watch a filled zone until its creative has been seen: at least half of
 * it in view (half the screen, for one taller than the screen), in a
 * visible tab, for one continuous second. Then stop.
 *
 * @param {Element} zone   The zone.
 * @param {Object}  flight The flight.
 */
function watch( zone, flight ) {
	if ( typeof IntersectionObserver === 'undefined' ) {
		return;
	}

	let showing = false;
	let timer = 0;
	const stop = () => {
		clearTimeout( timer );
		timer = 0;
	};
	const done = () => {
		stop();
		observer.disconnect();
		document.removeEventListener( 'visibilitychange', check );
		zone.dataset.flightSeen = '';
		announce( zone, 'seen', flight );
		count( zone, flight, 'seen' );
	};
	function check() {
		if ( showing && document.visibilityState === 'visible' ) {
			timer = timer || setTimeout( done, SEEN_AFTER );
		} else {
			stop();
		}
	}
	const observer = new IntersectionObserver(
		( entries ) => {
			const last = entries[ entries.length - 1 ];
			showing = inView( last.intersectionRect.height, last.boundingClientRect.height, last.rootBounds ? last.rootBounds.height : window.innerHeight );
			check();
		},
		// Steps of a twentieth, so a zone taller than the screen is seen too.
		{ threshold: Array.from( { length: 21 }, ( unused, step ) => step / 20 ) }
	);

	// A click before the second is up settles it: count() sends seen with the click.
	const listening = new AbortController();
	zone.addEventListener( 'flight:click', () => {
		if ( ! ( 'flightSeen' in zone.dataset ) ) {
			stop();
			observer.disconnect();
			document.removeEventListener( 'visibilitychange', check );
			zone.dataset.flightSeen = '';
		}
	}, { signal: listening.signal } );
	document.addEventListener( 'visibilitychange', check );
	observer.observe( zone );
	page.watching.set( zone, () => {
		listening.abort();
		stop();
		observer.disconnect();
		document.removeEventListener( 'visibilitychange', check );
	} );
}

/**
 * Keep a drawn flight only while it may show: checked when its time runs out
 * and whenever the manifest is due to be read again, and only while the page
 * is in view. When it has to go, the zone is decided again, as for a new
 * page: another flight, or closed.
 *
 * @param {Element} zone   The zone.
 * @param {Object}  flight The flight drawn.
 * @param {string}  source The manifest's address.
 */
function expire( zone, flight, source ) {
	const later = () => {
		const now = Math.floor( ( Date.now() + page.offset ) / 1000 );
		setTimeout( check, checkAfter( flight, now ) );
	};
	async function check() {
		if ( ! zone.isConnected || zone.dataset.flightId !== String( flight.id ) ) {
			return;
		}
		if ( document.visibilityState !== 'visible' ) {
			document.addEventListener( 'visibilitychange', check, { once: true } );
			return;
		}
		const list = await manifest( source );
		const now = Math.floor( ( Date.now() + page.offset ) / 1000 );
		// A manifest that can't be read now says nothing new: keep what is there.
		if ( ! list || stillShows( list.flights, flight, now ) ) {
			later();
			return;
		}
		takeDown( zone, flight );
		fill( zone );
	}
	later();
}

/**
 * Take a drawn flight out of its zone, so the zone can be filled again.
 *
 * @param {Element} zone   The zone.
 * @param {Object}  flight The flight drawn.
 */
function takeDown( zone, flight ) {
	( page.watching.get( zone ) || ( () => {} ) )();
	page.watching.delete( zone );
	zone.querySelectorAll( ':scope > [data-flight-drawn]' ).forEach( ( child ) => child.remove() );
	page.shown.delete( flight.creative );
	zone.hidden = false;
	delete zone.dataset.flightId;
	delete zone.dataset.flightSeen;
	delete zone.dataset.flightState;
}

/**
 * Whether a manifest image is one the script will place: a web address and
 * a size in whole pixels. Pure.
 *
 * @param {*} image The image, as the manifest carries it.
 * @return {boolean} Whether it can be placed.
 */
export function isImage( image ) {
	return (
		!! image &&
		typeof image === 'object' &&
		typeof image.src === 'string' &&
		isWebAddress( image.src ) &&
		Number.isInteger( image.width ) &&
		Number.isInteger( image.height ) &&
		image.width > 0 &&
		image.height > 0
	);
}

/**
 * Put an image from the manifest into a style's image slot, with its size
 * so nothing shifts when it loads, or take the slot out when there is none.
 * Each value is set as a property, never written as HTML.
 *
 * @param {HTMLImageElement} slot  The slot.
 * @param {*}                image The image, as the manifest carries it.
 */
function placeImage( slot, image ) {
	if ( ! isImage( image ) ) {
		slot.remove();
		return;
	}
	slot.width = image.width;
	slot.height = image.height;
	slot.alt = typeof image.alt === 'string' ? image.alt : '';
	slot.decoding = 'async';
	slot.src = image.src;
}

/** Close a zone: nothing can be shown in it. */
function close( zone ) {
	zone.hidden = true;
	zone.dataset.flightState = 'closed';
}

/**
 * The tags and attributes a custom creative may hold. The server keeps
 * only these when it prepares one (Creative\Custom\ALLOWED); the script
 * checks again before anything reaches the page. Change both.
 */
export const CUSTOM_TAGS = {
	P: [ 'class' ],
	H2: [ 'class' ],
	H3: [ 'class' ],
	H4: [ 'class' ],
	STRONG: [],
	EM: [],
	BR: [],
	SPAN: [ 'class' ],
	DIV: [ 'class' ],
	FIGURE: [ 'class' ],
	FIGCAPTION: [ 'class' ],
	IMG: [ 'src', 'alt', 'width', 'height', 'class' ],
	A: [ 'href', 'class' ],
};

/**
 * The classes a custom creative keeps: WordPress's own. The same text as the
 * server's Creative\Custom\CLASSES: change both.
 */
export const CUSTOM_CLASSES = String.raw`^(?:wp-block-[a-z0-9_-]+|wp-element-button|wp-image-[0-9]+|has-[a-z0-9-]+|is-[a-z0-9-]+|align(?:left|right|center|wide|full)|size-[a-z0-9-]+)$`;

const customClass = new RegExp( CUSTOM_CLASSES );

/**
 * The classes of an element that are kept, in their order. Pure.
 *
 * @param {string} classes The class attribute.
 * @return {string} What is kept.
 */
export function keptClasses( classes ) {
	return classes
		.trim()
		.split( /\s+/ )
		.filter( ( word ) => customClass.test( word ) )
		.join( ' ' );
}

/**
 * A clean copy of a parsed custom creative: allowed elements rebuilt one by
 * one with only their allowed attributes and WordPress's own classes, text
 * as text. Anything else is left out with what it holds; an image without a
 * web address is left out, and a link without one loses its address.
 *
 * @param {Node}     source The parsed creative (inert: from DOMParser).
 * @param {Document} doc    The document to build in.
 * @return {DocumentFragment} The copy.
 */
export function cleanCopy( source, doc ) {
	const out = doc.createDocumentFragment();
	for ( const child of source.childNodes ) {
		if ( child.nodeType === 3 ) {
			out.append( doc.createTextNode( child.textContent ) );
			continue;
		}
		const allowed = child.nodeType === 1 ? CUSTOM_TAGS[ child.tagName ] : undefined;
		if ( ! allowed ) {
			continue;
		}
		if ( child.tagName === 'IMG' && ! isWebAddress( child.getAttribute( 'src' ) ) ) {
			continue;
		}
		const copy = doc.createElement( child.tagName.toLowerCase() );
		for ( const name of allowed ) {
			let value = child.getAttribute( name );
			if ( name === 'class' && value !== null ) {
				value = keptClasses( value ) || null;
			}
			if ( value !== null && ! ( name === 'href' && ! isWebAddress( value ) ) ) {
				copy.setAttribute( name, value );
			}
		}
		copy.append( cleanCopy( child, doc ) );
		out.append( copy );
	}
	return out;
}

/**
 * Point a link at the sponsor, marked sponsored, and count it when it is
 * followed; or take its address away when there is no web address.
 *
 * @param {HTMLAnchorElement} link    The link.
 * @param {*}                 url     Where it goes.
 * @param {Element}           zone    The zone.
 * @param {Object}            flight  The flight.
 * @param {boolean}           preview Whether this is a preview.
 */
function wire( link, url, zone, flight, preview ) {
	if ( ! isWebAddress( url ) ) {
		link.removeAttribute( 'href' );
		return;
	}
	link.href = url;
	link.rel = 'sponsored nofollow noopener';
	if ( preview ) {
		link.rel += ' noreferrer';
		link.referrerPolicy = 'no-referrer';
		return;
	}
	const followed = ( event ) => {
		// A click, the keyboard, or the middle button: the ways a link is followed.
		if ( event.type === 'auxclick' && event.button !== 1 ) {
			return;
		}
		announce( zone, 'click', flight );
		count( zone, flight, 'click' );
	};
	link.addEventListener( 'click', followed );
	link.addEventListener( 'auxclick', followed );
}

/**
 * Put a custom creative into its zone's frame: its HTML parsed inertly,
 * copied through cleanCopy(), and every link wired as a click for its
 * flight.
 *
 * @param {DocumentFragment} content The zone's custom style, cloned.
 * @param {Element}          zone    The zone.
 * @param {Object}           flight  The flight, or in a preview the creative.
 * @param {boolean}          preview Whether this is a preview.
 * @return {boolean} Whether the style has a slot for it.
 */
function placeCustom( content, zone, flight, preview ) {
	const slot = content.querySelector( '[data-flight-slot]' );
	if ( ! slot || typeof flight.html !== 'string' || flight.html === '' ) {
		return false;
	}
	const parsed = new DOMParser().parseFromString( flight.html, 'text/html' );
	slot.append( cleanCopy( parsed.body, document ) );
	for ( const link of slot.querySelectorAll( 'a' ) ) {
		wire( link, link.getAttribute( 'href' ), zone, flight, preview );
	}
	return true;
}

/**
 * Write a flight into a zone's style for its format, as text.
 *
 * In a preview nothing is counted or announced, and following the link
 * sends no referrer.
 *
 * @param {Element} zone    The zone.
 * @param {Object}  flight  The flight, or in a preview the creative.
 * @param {boolean} preview Whether this is a preview.
 * @return {boolean} Whether the zone has a style for the flight's format.
 */
function draw( zone, flight, preview = false ) {
	const style = zone.querySelector( `template[data-flight-format="${ CSS.escape( flight.format ) }"]` );
	if ( ! style ) {
		return false;
	}

	const fields = flight.fields || {};
	const content = style.content.cloneNode( true );
	if ( flight.format === 'custom' && ! placeCustom( content, zone, flight, preview ) ) {
		return false;
	}
	for ( const slot of content.querySelectorAll( 'img[data-flight]' ) ) {
		placeImage( slot, ( flight.images || {} )[ slot.dataset.flight ] );
	}
	for ( const slot of content.querySelectorAll( '[data-flight]:not(img)' ) ) {
		const value = fields[ slot.dataset.flight ];
		if ( typeof value !== 'string' || value === '' ) {
			slot.remove();
			continue;
		}
		slot.textContent = value;
	}
	for ( const link of content.querySelectorAll( 'a[data-flight], a[data-flight-link]' ) ) {
		wire( link, fields.url, zone, flight, preview );
	}

	// Marked, so the inspector can take out what was drawn and nothing else.
	Array.from( content.children ).forEach( ( child ) => ( child.dataset.flightDrawn = '' ) );
	zone.append( content );
	zone.dataset.flightState = 'filled';
	if ( ! preview ) {
		zone.dataset.flightId = String( flight.id );
	}
	return true;
}

/**
 * Ask for a preview: post the token to the preview address, which answers
 * with the one creative it opens, or a note saying why not.
 *
 * @param {string} source The manifest's address, from a zone.
 * @param {string} token  The preview link's token.
 * @return {Promise<Object>} The answer: {ok, ...} or {ok: false, note}.
 */
async function askPreview( source, token ) {
	const stop = new AbortController();
	const timer = setTimeout( () => stop.abort(), TIME_LIMIT );
	try {
		const response = await fetch( fnAddress( source, 'read' ), {
			method: 'POST',
			credentials: 'omit',
			cache: 'no-store',
			referrerPolicy: 'no-referrer',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( { params: { token } } ),
			signal: stop.signal,
		} );
		const answer = response.ok ? await response.json() : null;
		return answer && typeof answer === 'object' ? answer : { ok: false, note: '' };
	} catch {
		return { ok: false, note: '' };
	} finally {
		clearTimeout( timer );
	}
}

/**
 * Put the Preview banner at the top of a zone. Styled here, so it reads as
 * a preview whatever the theme's zone style.
 *
 * @param {Element} zone The zone.
 * @param {string}  note The banner's words.
 */
function banner( zone, note ) {
	const line = document.createElement( 'p' );
	line.dataset.flightPreview = '';
	line.setAttribute( 'role', 'note' );
	line.textContent = note;
	Object.assign( line.style, {
		margin: '0 0 0.5em',
		padding: '0.25em 0.5em',
		border: '2px dashed currentColor',
		fontSize: '0.875em',
		fontWeight: '600',
		// A line of its own, whether the zone's style lays out in a row or a grid.
		flexBasis: '100%',
		gridColumn: '1 / -1',
		width: '100%',
		boxSizing: 'border-box',
	} );
	zone.prepend( line );
}

/**
 * Fill a zone in a preview: the creative under a banner, or nothing. The
 * first zone on the page carries the note when the link doesn't open.
 *
 * @param {Element} zone   The zone.
 * @param {Object}  answer The preview address's answer.
 */
function fillPreview( zone, answer ) {
	const zones = Array.from( document.querySelectorAll( '[data-flight-zone]' ) );
	if ( answer.ok !== true ) {
		if ( zones[ 0 ] === zone && answer.note ) {
			zone.dataset.flightState = 'preview';
			banner( zone, answer.note );
			return;
		}
		close( zone );
		return;
	}

	const here = zones.map( ( one ) => [ one.dataset.flightZone, one.dataset.flightTarget ] );
	const flights = Array.isArray( answer.flights ) ? answer.flights : [];
	const which = previewCase( flights, zone.dataset.flightZone, zone.dataset.flightTarget, here );
	const creative = { format: answer.format, fields: answer.fields, images: answer.images, html: answer.html, sponsor: answer.sponsor };
	if ( ! which || ! draw( zone, creative, true ) ) {
		close( zone );
		return;
	}
	zone.dataset.flightState = 'preview';
	banner( zone, ( answer.notes && answer.notes[ which ] ) || '' );
}

/**
 * Wait until a zone is laid out on the page: not inside anything the page
 * hides. Right away where the browser can't tell.
 *
 * @param {Element} zone The zone.
 * @return {Promise<void>} Settled once it is.
 */
function laidOut( zone ) {
	const shows = () => typeof zone.checkVisibility !== 'function' || zone.checkVisibility();
	if ( shows() || typeof ResizeObserver === 'undefined' ) {
		return Promise.resolve();
	}
	return new Promise( ( resolve ) => {
		const observer = new ResizeObserver( () => {
			if ( shows() ) {
				observer.disconnect();
				resolve();
			}
		} );
		observer.observe( zone );
	} );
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

	// A zone the page hides (one meant for another screen size, say) is
	// filled, and counted, only once it can be seen.
	await laidOut( zone );

	const source = zone.dataset.flightSource;
	if ( page.preview ) {
		if ( ! source ) {
			close( zone );
			return;
		}
		page.preview.answer = page.preview.answer || askPreview( source, page.preview.token );
		fillPreview( zone, await page.preview.answer );
		return;
	}

	const list = source ? await manifest( source ) : null;
	if ( ! list ) {
		close( zone );
		explained( zone, null, null, { flights: [], now: 0, target: zone.dataset.flightTarget } );
		return;
	}

	const now = Math.floor( ( Date.now() + page.offset ) / 1000 );
	const target = zone.dataset.flightTarget;
	const { flight, explanation } = choose( list.flights, zone.dataset.flightZone, target, now, page.shown, Math.random );
	const drawn = !! flight && draw( zone, flight );
	if ( ! drawn ) {
		close( zone );
	}
	explained( zone, drawn ? flight : null, explanation, { flights: list.flights, now, target } );
	if ( ! drawn ) {
		return;
	}

	page.shown.add( flight.creative );
	announce( zone, 'filled', flight );
	count( zone, flight, 'served' );
	watch( zone, flight );
	expire( zone, flight, source );
}

/**
 * Hand a zone's decision to the inspector, when it is on.
 *
 * @param {Element}     zone        The zone.
 * @param {Object|null} flight      What it shows, or null.
 * @param {Object|null} explanation explain()'s answer, or null when there was no manifest.
 * @param {Object}      asked       The flights, the time and the target it was decided with.
 */
function explained( zone, flight, explanation, asked ) {
	if ( ! inspecting() ) {
		return;
	}
	zone.dispatchEvent(
		new CustomEvent( 'flight:explained', {
			bubbles: true,
			detail: { flight, explanation, ...asked },
		} )
	);
}

/**
 * Decide a zone again for the inspector: another draw, one chosen flight,
 * or another time and target with the flights the inspector read. Nothing
 * is counted.
 *
 * @param {Element} zone    The zone.
 * @param {Object}  options {flights, now, target, force}: all optional; force is a flight's ID.
 */
function refill( zone, options = {} ) {
	zone.querySelectorAll( ':scope > [data-flight-drawn]' ).forEach( ( child ) => child.remove() );
	zone.hidden = false;
	delete zone.dataset.flightId;

	const flights = options.flights || page.manifest?.flights || [];
	const now = options.now || Math.floor( ( Date.now() + page.offset ) / 1000 );
	const target = options.target || zone.dataset.flightTarget;
	const shown = new Set();
	let { flight, explanation } = choose( flights, zone.dataset.flightZone, target, now, shown, Math.random );
	if ( options.force ) {
		flight = flights.find( ( one ) => one.id === options.force ) || null;
	}
	const drawn = !! flight && draw( zone, flight );
	if ( ! drawn ) {
		close( zone );
	}
	explained( zone, drawn ? flight : null, explanation, { flights, now, target } );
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

/**
 * Fill what is on the page, and whatever arrives later. A preview link's
 * token is read from the address and removed from it first, so it is never
 * kept in the history, a bookmark or a shared address.
 */
function start() {
	const token = previewToken( window.location.hash );
	if ( token ) {
		page.preview = { token, answer: null };
		history.replaceState( history.state, '', window.location.pathname + window.location.search );
	}
	fillWithin( document.documentElement );
	window.addEventListener( 'pagehide', flushWaiting );
	new MutationObserver( ( changes ) => {
		for ( const change of changes ) {
			change.addedNodes.forEach( fillWithin );
		}
	} ).observe( document.documentElement, { childList: true, subtree: true } );
}

if ( typeof document !== 'undefined' && ! window.freewpFlightStarted ) {
	window.freewpFlightStarted = true;
	if ( inspecting() ) {
		window.freewpFlight = {
			refill,
			health: () => ( { manifest: page.manifest, fetched: page.fetched, offset: page.offset, byMinute: page.byMinute } ),
		};
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}
