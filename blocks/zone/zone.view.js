/**
 * Flight's script: asks the server what each zone shows, and fills it.
 *
 * The page holds empty zones and is the same for every visitor. When a zone
 * is on the screen or within one screen of it, this asks the decision
 * address, which decides and answers with the one creative for each zone.
 * This writes it in as text. It decides nothing itself, and is never told
 * what else could have shown. Nothing is stored on the reader's device.
 *
 * Every creative comes with a token. While counting is on, the token goes
 * back with a short message when the creative is drawn (served), when at
 * least half of it has been in view in a visible tab for a second (seen),
 * and when its link is followed (click). A message holds the token and what
 * happened, and nothing about the reader.
 *
 * What is exported is pure, so it is tested without a browser (tests/js).
 * The rest runs only in one.
 */

/** The most zones one request asks about: Decisions\MOST_ZONES in PHP. */
export const MOST_ZONES = 20;

/** The most tokens of what the page shows one request carries: Decisions\MOST_SHOWN. */
export const MOST_SHOWN = 60;

/** How long a decision may take before the zones close, in milliseconds. */
export const TIME_LIMIT = 3000;

/** How far beyond the screen a zone is decided: one screen, above and below. */
const NEAR = '100% 0px';

/**
 * The kind of device a window's width stands for: the only thing Flight is
 * told about a reader's screen. Rules\DEVICES names them.
 *
 * @param {number} width The window's width in pixels.
 * @return {string} phone, tablet or desktop.
 */
export function deviceFor( width ) {
	if ( width < 768 ) {
		return 'phone';
	}
	return width <= 1024 ? 'tablet' : 'desktop';
}

/**
 * How long until what is shown is asked about again. The server says; an
 * answer it wouldn't give is five minutes. Pure.
 *
 * @param {*} again Seconds, from the decision.
 * @return {number} Milliseconds.
 */
export function askAgainAfter( again ) {
	return ( Number.isFinite( again ) && again >= 1 && again <= 300 ? again : 300 ) * 1000;
}

/**
 * Whether a decision holds something to draw. Pure.
 *
 * @param {*} one One zone's answer.
 * @return {boolean} Whether it does.
 */
export function shows( one ) {
	return !! one && typeof one === 'object' && Number.isInteger( one.flight ) && one.flight > 0 && typeof one.format === 'string';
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

/**
 * Another of the zone block's open functions' addresses. They differ from the
 * decision address, which a zone carries, only in their last part, whichever
 * form the site's addresses take. Pure.
 *
 * @param {string} source The decision address.
 * @param {string} name   The function: count or read.
 * @return {string} Its address, or '' when the source isn't the decision address.
 */
export function fnAddress( source, name ) {
	const ending = /(\/blockstudio\/v1\/fn\/freewp-flight\/zone\/)decide\/?$/;
	const url = new URL( source );
	const query = url.searchParams.get( 'rest_route' );
	if ( query && ending.test( query ) ) {
		url.searchParams.set( 'rest_route', query.replace( ending, `$1${ name }` ) );
		return url.toString();
	}
	if ( ! ending.test( url.pathname ) ) {
		return '';
	}
	url.pathname = url.pathname.replace( ending, `$1${ name }` );
	return url.toString();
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
 * What to send for something that happened to one showing: each kind goes
 * once, and a click before the one-second rule still counts its view. Pure
 * but for the state it keeps.
 *
 * @param {{served: boolean, seen: boolean, click: boolean}} sent  What has been sent for this showing; changed in place.
 * @param {string}                                           event served, seen or click.
 * @return {Array<string>} The kinds to send in one message; empty for nothing.
 */
export function kindsFor( sent, event ) {
	const wanted = { served: [ 'served' ], seen: [ 'seen' ], click: [ 'seen', 'click' ] }[ event ] || [];
	if ( event !== 'served' && ! sent.served ) {
		return [];
	}
	const kinds = wanted.filter( ( kind ) => ! sent[ kind ] );
	kinds.forEach( ( kind ) => ( sent[ kind ] = true ) );
	return kinds;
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
 * The inspector's address and nonce, when the Flight inspector is on: set by
 * an inline line Flight prints only for a signed-in administrator who
 * switched it on. Zones are then decided there, by the same rules, and
 * nothing is counted or announced.
 */
const inspecting = () => ( typeof window !== 'undefined' && window.freewpFlightInspect ) || null;

/**
 * What the page is doing. A showing is one creative drawn in one zone:
 * {flight, zone, target, sponsor, creative, token, count, sent, queue, due}.
 */
const page = {
	// Zones waiting to be decided.
	asking: new Set(),
	busy: false,
	// What each zone shows, by zone.
	showings: new Map(),
	timer: 0,
	// Messages waiting for the one before them, sent at once if the page goes.
	waiting: new Set(),
	preview: null,
	// How to stop watching a zone's showing for seen, by zone.
	watching: new WeakMap(),
	near: null,
};

/**
 * Post to one of Flight's addresses and read the answer, within the time
 * limit. A late answer is no answer.
 *
 * @param {string} address The address.
 * @param {Object} body    What to send.
 * @param {Object} more    More of fetch()'s options.
 * @return {Promise<Object|null>} The answer, or null.
 */
async function ask( address, body, more = {} ) {
	const stop = new AbortController();
	const timer = setTimeout( () => stop.abort(), TIME_LIMIT );
	try {
		const response = await fetch( address, {
			method: 'POST',
			credentials: 'omit',
			cache: 'no-store',
			body: JSON.stringify( body ),
			signal: stop.signal,
			...more,
			headers: { 'Content-Type': 'application/json', ...more.headers },
		} );
		const answer = response.ok ? await response.json() : null;
		return answer && typeof answer === 'object' ? answer : null;
	} catch {
		return null;
	} finally {
		clearTimeout( timer );
	}
}

/**
 * Ask what some zones show.
 *
 * @param {Element[]} zones   The zones, in the page's order.
 * @param {Object}    options For the inspector: {at, target, device, force}.
 * @return {Promise<Object|null>} The answer, its `zones` in the same order; null when there is none.
 */
async function decide( zones, options = {} ) {
	const inspect = inspecting();
	const others = Array.from( page.showings ).filter( ( [ zone ] ) => zone.isConnected && ! zones.includes( zone ) );
	const asked = zones.map( ( zone ) => {
		const showing = page.showings.get( zone );
		return {
			zone: zone.dataset.flightZone,
			target: options.target || zone.dataset.flightTarget,
			...( showing && ! inspect ? { token: showing.token } : {} ),
		};
	} );

	const name = document.querySelector( 'meta[name="flight-page"]' );
	const visit = { page: name ? name.content : '', device: options.device || deviceFor( window.innerWidth ) };

	const answer = inspect
		? await ask(
				inspect.address,
				{ zones: asked, shown: others.map( ( [ , showing ] ) => showing.creative ), at: options.at || '', force: options.force || 0, ...visit },
				{ credentials: 'same-origin', headers: { 'X-WP-Nonce': inspect.nonce } }
		  )
		: await ask( zones[ 0 ].dataset.flightSource, { params: { zones: asked, shown: others.map( ( [ , showing ] ) => showing.token ).slice( -MOST_SHOWN ), ...visit } } );

	return answer && answer.ok === true && Array.isArray( answer.zones ) && answer.zones.length === zones.length ? answer : null;
}

/**
 * Tell the page what happened, as an event the theme can listen to.
 *
 * @param {Element} zone    The zone.
 * @param {string}  name    filled, seen or click.
 * @param {Object}  showing What it shows.
 */
function announce( zone, name, showing ) {
	if ( inspecting() ) {
		return;
	}
	zone.dispatchEvent(
		new CustomEvent( `flight:${ name }`, {
			bubbles: true,
			detail: { flight: showing.flight, zone: showing.zone, target: showing.target, sponsor: showing.sponsor },
		} )
	);
}

/**
 * Count something that happened to a showing: one short message to the
 * counting address, sent so it survives the page being left. Nothing is sent
 * when the decision said counting is off.
 *
 * @param {Element} zone    The zone.
 * @param {Object}  showing What it shows.
 * @param {string}  event   served, seen or click.
 */
function count( zone, showing, event ) {
	if ( inspecting() || ! showing.count || ! showing.token ) {
		return;
	}
	const kinds = kindsFor( showing.sent, event );
	if ( ! kinds.length ) {
		return;
	}

	let address = '';
	try {
		address = fnAddress( zone.dataset.flightSource, 'count' );
	} catch {
		return;
	}
	if ( ! address ) {
		return;
	}

	// A showing's messages leave in order: each waits for the one before it,
	// so a quick click never reaches the server ahead of its served message.
	const message = { address, body: JSON.stringify( { params: { token: showing.token, k: kinds } } ) };
	page.waiting.add( message );
	const go = () => ( page.waiting.delete( message ) ? send( message.address, message.body ) : Promise.resolve() );
	showing.queue = showing.queue ? showing.queue.then( go, go ) : go();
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
 * @param {Element} zone    The zone.
 * @param {Object}  showing What it shows.
 */
function watch( zone, showing ) {
	if ( typeof IntersectionObserver === 'undefined' ) {
		return;
	}

	let visible = false;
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
		announce( zone, 'seen', showing );
		count( zone, showing, 'seen' );
	};
	function check() {
		if ( visible && document.visibilityState === 'visible' ) {
			timer = timer || setTimeout( done, SEEN_AFTER );
		} else {
			stop();
		}
	}
	const observer = new IntersectionObserver(
		( entries ) => {
			const last = entries[ entries.length - 1 ];
			visible = inView( last.intersectionRect.height, last.boundingClientRect.height, last.rootBounds ? last.rootBounds.height : window.innerHeight );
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

/** How close to its time a showing is asked about along with one that is due. */
const TOGETHER = 30 * 1000;

/**
 * Ask again when the first of what the page shows is due: the server keeps
 * each for as long as its flight may still show, and otherwise says what
 * takes its place.
 */
function schedule() {
	clearTimeout( page.timer );
	const due = Math.min( ...Array.from( page.showings.values(), ( showing ) => showing.due ) );
	if ( Number.isFinite( due ) ) {
		page.timer = setTimeout( again, Math.max( 1000, due - Date.now() ) );
	}
}

/** Ask again about what is due, now or as soon as the tab is in view. */
function again() {
	if ( document.visibilityState !== 'visible' ) {
		document.addEventListener( 'visibilitychange', again, { once: true } );
		return;
	}
	for ( const [ zone, showing ] of page.showings ) {
		if ( ! zone.isConnected ) {
			page.showings.delete( zone );
		} else if ( showing.due <= Date.now() + TOGETHER ) {
			page.asking.add( zone );
		}
	}
	work();
}

/**
 * Take what a zone shows out of it, so the zone can be filled again.
 *
 * @param {Element} zone The zone.
 */
function takeDown( zone ) {
	( page.watching.get( zone ) || ( () => {} ) )();
	page.watching.delete( zone );
	page.showings.delete( zone );
	zone.querySelectorAll( ':scope > [data-flight-drawn]' ).forEach( ( child ) => child.remove() );
	zone.hidden = false;
	delete zone.dataset.flightId;
	delete zone.dataset.flightSeen;
	delete zone.dataset.flightState;
}

/**
 * Whether an image is one the script will place: a web address and
 * a size in whole pixels. Pure.
 *
 * @param {*} image The image, as the decision carries it.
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
 * Put a creative's image into a style's image slot, with its size
 * so nothing shifts when it loads, or take the slot out when there is none.
 * Each value is set as a property, never written as HTML.
 *
 * @param {HTMLImageElement} slot  The slot.
 * @param {*}                image The image, as the decision carries it.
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
 * @param {Object}            showing What the zone shows.
 * @param {boolean}           preview Whether this is a preview.
 */
function wire( link, url, zone, showing, preview ) {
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
		announce( zone, 'click', showing );
		count( zone, showing, 'click' );
	};
	link.addEventListener( 'click', followed );
	link.addEventListener( 'auxclick', followed );
}

/**
 * Put a custom creative into its zone's frame: its HTML parsed inertly,
 * copied through cleanCopy(), and every link wired as a click.
 *
 * @param {DocumentFragment} content  The zone's custom style, cloned.
 * @param {Element}          zone     The zone.
 * @param {Object}           creative What the server answered.
 * @param {Object}           showing  The showing it is counted under.
 * @param {boolean}          preview  Whether this is a preview.
 * @return {boolean} Whether the style has a slot for it.
 */
function placeCustom( content, zone, creative, showing, preview ) {
	const slot = content.querySelector( '[data-flight-slot]' );
	if ( ! slot || typeof creative.html !== 'string' || creative.html === '' ) {
		return false;
	}
	const parsed = new DOMParser().parseFromString( creative.html, 'text/html' );
	slot.append( cleanCopy( parsed.body, document ) );
	for ( const link of slot.querySelectorAll( 'a' ) ) {
		wire( link, link.getAttribute( 'href' ), zone, showing, preview );
	}
	return true;
}

/**
 * Write a creative into a zone's style for its format, as text.
 *
 * In a preview nothing is counted or announced, and following the link
 * sends no referrer.
 *
 * @param {Element} zone     The zone.
 * @param {Object}  creative What the server answered: format, fields, images or html.
 * @param {Object}  showing  The showing it is counted under; empty in a preview.
 * @param {boolean} preview  Whether this is a preview.
 * @return {boolean} Whether the zone has a style for the creative's format.
 */
function draw( zone, creative, showing, preview = false ) {
	const style = zone.querySelector( `template[data-flight-format="${ CSS.escape( creative.format ) }"]` );
	if ( ! style ) {
		return false;
	}

	const fields = creative.fields || {};
	const content = style.content.cloneNode( true );
	if ( creative.format === 'custom' && ! placeCustom( content, zone, creative, showing, preview ) ) {
		return false;
	}
	for ( const slot of content.querySelectorAll( 'img[data-flight]' ) ) {
		placeImage( slot, ( creative.images || {} )[ slot.dataset.flight ] );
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
		wire( link, fields.url, zone, showing, preview );
	}

	// Marked, so the inspector can take out what was drawn and nothing else.
	Array.from( content.children ).forEach( ( child ) => ( child.dataset.flightDrawn = '' ) );
	zone.append( content );
	zone.dataset.flightState = 'filled';
	if ( ! preview ) {
		zone.dataset.flightId = String( showing.flight );
	}
	return true;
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
	if ( ! which || ! draw( zone, creative, {}, true ) ) {
		close( zone );
		return;
	}
	zone.dataset.flightState = 'preview';
	banner( zone, ( answer.notes && answer.notes[ which ] ) || '' );
}

/**
 * Fill a zone once it is on the screen or close to it, once. A zone the page
 * hides (one meant for another screen size, say) waits until it can be seen.
 *
 * @param {Element} zone The zone.
 */
function fill( zone ) {
	// One still waiting is waited for again: the page may have moved it.
	if ( zone.dataset.flightState && zone.dataset.flightState !== 'pending' ) {
		return;
	}
	// A zone the page took out and put back empty starts over.
	takeDown( zone );
	zone.dataset.flightState = 'pending';
	if ( ! zone.dataset.flightSource ) {
		close( zone );
		return;
	}
	if ( page.preview || typeof IntersectionObserver === 'undefined' ) {
		reached( zone );
		return;
	}
	page.near =
		page.near ||
		new IntersectionObserver(
			( entries ) => {
				entries
					.filter( ( entry ) => entry.isIntersecting )
					.forEach( ( entry ) => {
						page.near.unobserve( entry.target );
						page.asking.add( entry.target );
					} );
				work();
			},
			{ rootMargin: NEAR }
		);
	page.near.observe( zone );
}

/**
 * A zone's turn has come.
 *
 * @param {Element} zone The zone.
 */
async function reached( zone ) {
	if ( ! page.preview ) {
		page.asking.add( zone );
		work();
		return;
	}
	page.preview.answer =
		page.preview.answer ||
		ask( fnAddress( zone.dataset.flightSource, 'read' ), { params: { token: page.preview.token } }, { referrerPolicy: 'no-referrer' } );
	fillPreview( zone, ( await page.preview.answer ) || { ok: false, note: '' } );
}

/**
 * Decide the zones that are waiting, a batch at a time in the page's order.
 * One request runs at a time, so each knows what the ones before it put up
 * and the same creative isn't shown twice while another can.
 */
async function work() {
	if ( page.busy ) {
		return;
	}
	page.busy = true;
	try {
		while ( page.asking.size ) {
			const zones = Array.from( page.asking )
				.filter( ( zone ) => zone.isConnected )
				.sort( ( a, b ) => ( a.compareDocumentPosition( b ) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1 ) )
				.slice( 0, MOST_ZONES );
			page.asking.forEach( ( zone ) => ( zones.includes( zone ) || ! zone.isConnected ) && page.asking.delete( zone ) );
			if ( zones.length ) {
				put( zones, await decide( zones ) );
			}
		}
	} finally {
		page.busy = false;
	}
}

/**
 * Put a decision on the page.
 *
 * @param {Element[]}   zones  The zones asked about.
 * @param {Object|null} answer From decide().
 */
function put( zones, answer ) {
	zones.forEach( ( zone, index ) => {
		const one = answer ? answer.zones[ index ] : null;
		const had = page.showings.has( zone );
		const due = Date.now() + askAgainAfter( answer ? answer.again : 0 );
		// No answer about something already shown says nothing new: it stays.
		if ( had && ( ! one || one.keep === true ) ) {
			page.showings.get( zone ).due = due;
			return;
		}
		if ( ! zone.isConnected || ( ! had && zone.dataset.flightState !== 'pending' ) ) {
			return;
		}
		if ( had ) {
			takeDown( zone );
		}
		show( zone, one, answer, due );
	} );
	if ( ! inspecting() ) {
		schedule();
	}
}

/**
 * Show what was decided for one zone, or close it.
 *
 * @param {Element}     zone   The zone.
 * @param {Object|null} one    Its part of the answer, or null.
 * @param {Object|null} answer The whole answer.
 * @param {number}      due    When to ask about it again, in milliseconds.
 */
function show( zone, one, answer, due = Infinity ) {
	const showing = shows( one )
		? {
				flight: one.flight,
				zone: zone.dataset.flightZone,
				target: zone.dataset.flightTarget,
				sponsor: one.sponsor,
				creative: one.creative,
				token: typeof one.token === 'string' ? one.token : '',
				count: answer.count === true,
				sent: { served: false, seen: false, click: false },
				queue: null,
				due,
		  }
		: null;
	if ( ! showing || ! draw( zone, one, showing ) ) {
		close( zone );
		explained( zone, null, answer, one );
		return;
	}
	page.showings.set( zone, showing );
	explained( zone, showing, answer, one );
	announce( zone, 'filled', showing );
	count( zone, showing, 'served' );
	if ( ! inspecting() ) {
		watch( zone, showing );
	}
}

/**
 * Hand a zone's decision to the inspector, when it is on.
 *
 * @param {Element}     zone    The zone.
 * @param {Object|null} showing What it shows, or null.
 * @param {Object|null} answer  The whole answer, or null when there was none.
 * @param {Object|null} one     The zone's part of it.
 */
function explained( zone, showing, answer, one ) {
	if ( ! inspecting() ) {
		return;
	}
	zone.dispatchEvent(
		new CustomEvent( 'flight:explained', {
			bubbles: true,
			detail: {
				flight: showing ? showing.flight : 0,
				explanation: ( one && one.explanation ) || null,
				health: answer ? { built: answer.built, now: answer.now, counting: answer.on } : null,
			},
		} )
	);
}

/**
 * Decide a zone again for the inspector: another draw, one chosen flight, or
 * another time, target and device. Nothing is counted.
 *
 * @param {Element} zone    The zone.
 * @param {Object}  options {at, target, device, force}: all optional; force is a flight's ID.
 * @return {Promise<boolean>} Whether there was an answer. Without one the zone stays as it was.
 */
async function refill( zone, options = {} ) {
	const answer = await decide( [ zone ], options );
	if ( ! answer ) {
		return false;
	}
	takeDown( zone );
	show( zone, answer.zones[ 0 ], answer );
	return true;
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

/**
 * Start once the page is ready, and not while the browser only prepares a
 * page the reader hasn't opened: what is decided then may never be seen.
 */
function ready() {
	if ( document.prerendering ) {
		document.addEventListener( 'prerenderingchange', start, { once: true } );
		return;
	}
	start();
}

if ( typeof document !== 'undefined' && ! window.freewpFlightStarted ) {
	window.freewpFlightStarted = true;
	if ( inspecting() ) {
		window.freewpFlight = { refill };
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', ready );
	} else {
		ready();
	}
}
