/**
 * The Schedule panel, on a flight's edit screen: the search fields that
 * choose pages, and the Exclusive check.
 *
 * A pages field is a plain text field holding keys (`term:7,post:12`). The
 * search field drawn over it is WordPress's own FormTokenField: it finds
 * posts, pages, categories and tags through WordPress's search address and
 * writes their keys back into the plain field, which is what is saved.
 *
 * As the tier, zone, target and dates are picked, it warns when another
 * published Exclusive flight already has the same zone, target and pages on
 * some of the same days, hours and devices: the check Schedule\exclusive_conflicts() makes after a
 * save, made before it. It only warns; saving is never stopped. The flights
 * it checks against are printed into the panel (data-flight-exclusive).
 *
 * Plain JavaScript on WordPress's own packages: no build step.
 */
( function ( wp, pages ) {
	const { __, sprintf } = wp.i18n;
	const { createElement, createRoot, useRef, useState } = wp.element;

	// The names a pages field shows, and the key each stands for.
	const keyOf = {};
	const nameOf = {};
	const learn = ( key, name ) => {
		if ( ! nameOf[ key ] ) {
			nameOf[ key ] = name in keyOf ? `${ name } ${ key }` : name;
			keyOf[ nameOf[ key ] ] = key;
		}
		return nameOf[ key ];
	};
	const kinds = Object.entries( pages.kinds ).map( ( [ key, name ] ) => learn( key, name ) );

	const search = ( words ) =>
		Promise.all(
			[ 'term', 'post' ].map( ( type ) =>
				wp.apiFetch( { path: wp.url.addQueryArgs( '/wp/v2/search', { type, search: words, per_page: 10 } ) } )
					.then( ( found ) => found.map( ( one ) => learn( `${ type }:${ one.id }`, `${ wp.htmlEntities.decodeEntities( one.title ) || `#${ one.id }` } (${ pages.types[ 'term' === type ? one.type : one.subtype ] || one.subtype || one.type })` ) ) )
					.catch( () => [] )
			)
		).then( ( found ) => found.flat() );

	/**
	 * The search field over one plain pages field.
	 *
	 * @param {Object}           props       Its props.
	 * @param {HTMLInputElement} props.plain The plain field.
	 * @param {string}           props.label Its label.
	 * @return {Object} The element.
	 */
	function Pages( { plain, label } ) {
		const [ chosen, setChosen ] = useState( () => plain.value.split( ',' ).map( ( key ) => key.trim() ).filter( Boolean ).map( ( key ) => learn( key, key ) ) );
		const [ found, setFound ] = useState( [] );
		const typed = useRef( 0 );

		return createElement( wp.components.FormTokenField, {
			label,
			value: chosen,
			suggestions: [ ...kinds, ...found ],
			maxSuggestions: 20,
			placeholder: chosen.length ? '' : __( 'Search pages, categories, tags…', 'freewp-flight' ),
			// The first look offers the kinds of page; after that it opens on typing.
			__experimentalExpandOnFocus: 0 === chosen.length,
			__experimentalShowHowTo: false,
			__experimentalValidateInput: ( name ) => name in keyOf,
			__next40pxDefaultSize: true,
			__nextHasNoMarginBottom: true,
			onInputChange: ( words ) => {
				clearTimeout( typed.current );
				if ( words.trim().length > 1 ) {
					typed.current = setTimeout( () => search( words.trim() ).then( setFound ), 250 );
				}
			},
			onChange: ( names ) => {
				const kept = names.filter( ( name ) => name in keyOf );
				setChosen( kept );
				plain.value = kept.map( ( name ) => keyOf[ name ] ).join( ',' );
				plain.dispatchEvent( new Event( 'change' ) );
			},
		} );
	}

	for ( const plain of document.querySelectorAll( '[data-flight-pages]' ) ) {
		Object.entries( JSON.parse( plain.dataset.flightPages ) ).forEach( ( [ key, name ] ) => learn( key, name ) );
		const label = plain.closest( '.flight-form__field' ).querySelector( 'label' );
		const place = document.createElement( 'div' );
		place.dataset.flightPagesFor = plain.id;
		plain.before( place );
		plain.type = 'hidden';
		label.hidden = true;
		createRoot( place ).render( createElement( Pages, { plain, label: label.textContent } ) );
	}

	const box = document.getElementById( 'flight-booking-check' );
	if ( ! box ) {
		return;
	}

	let exclusive = [];
	try {
		exclusive = JSON.parse( box.dataset.flightExclusive || '[]' );
	} catch ( error ) {
		return;
	}

	const field = ( key ) => document.getElementById( key );
	const value = ( key ) => ( field( key ) ? String( field( key ).value ).trim() : '' );

	// Whether two flights' dates share a day; an empty end runs on. The same
	// rule as Schedule\overlap().
	const overlap = ( a, b ) => {
		if ( '' === a.starts || '' === b.starts ) {
			return false;
		}
		const aEnds = '' === a.ends ? '9999-12-31' : a.ends;
		const bEnds = '' === b.ends ? '9999-12-31' : b.ends;
		return a.starts <= bEnds && b.starts <= aEnds;
	};

	const parts = ( text ) => String( text || '' ).split( ',' ).map( ( part ) => part.trim() ).filter( Boolean );
	const minutes = ( time ) => {
		const found = /^([01]\d|2[0-3]):([0-5]\d)$/.exec( time || '' );
		return found ? Number( found[ 1 ] ) * 60 + Number( found[ 2 ] ) : null;
	};

	// The stretches of the week a flight's days and hours allow. The same as
	// Rules\spans().
	const spans = ( rules ) => {
		const opens = minutes( rules.opens ) ?? 0;
		let closes = minutes( rules.closes ) ?? 1440;
		closes = closes <= opens ? closes + 1440 : closes;
		const days = parts( rules.days ).map( Number );
		return ( days.length ? days : [ 1, 2, 3, 4, 5, 6, 7 ] ).flatMap( ( day ) => {
			const from = ( day - 1 ) * 1440 + opens;
			const to = ( day - 1 ) * 1440 + closes;
			return to > 10080 ? [ [ from, 10080 ], [ 0, to - 10080 ] ] : [ [ from, to ] ];
		} );
	};

	// Whether two flights compete for the same showing. The same as Rules\meet().
	const meet = ( a, b ) => {
		const share = ( one, other ) => one.some( ( part ) => other.includes( part ) );
		const [ aOn, bOn, aDevices, bDevices ] = [ parts( a.on ), parts( b.on ), parts( a.devices ), parts( b.devices ) ];
		return (
			( aOn.length && bOn.length ? share( aOn, bOn ) : aOn.length === bOn.length ) &&
			( ! aDevices.length || ! bDevices.length || share( aDevices, bDevices ) ) &&
			spans( a ).some( ( [ from, to ] ) => spans( b ).some( ( [ otherFrom, otherTo ] ) => from < otherTo && otherFrom < to ) )
		);
	};
	const ticked = ( key ) => Array.from( document.querySelectorAll( `[name="${ key }[]"]:checked` ), ( one ) => one.value ).join( ',' );

	// A zone that asks for nothing has no target to choose. One already saved stays in sight.
	const target = field( 'flight_target' );
	const offerTarget = () => {
		const zone = value( 'flight_zone' );
		target.closest( '.flight-form__field' ).hidden = pages.zones.includes( zone ) && ! pages.aims.includes( zone ) && [ '', 'any' ].includes( target.value );
	};

	const check = () => {
		offerTarget();
		const flight = {
			tier: value( 'flight_tier' ),
			zone: value( 'flight_zone' ),
			target: value( 'flight_target' ) || ( target.closest( '.flight-form__field' ).hidden ? 'any' : '' ),
			starts: value( 'flight_starts' ),
			ends: value( 'flight_ends' ),
			rules: {
				on: value( 'flight_on' ),
				devices: ticked( 'flight_devices' ),
				days: ticked( 'flight_days' ),
				opens: value( 'flight_opens' ),
				closes: value( 'flight_closes' ),
			},
		};
		const found = 'exclusive' !== flight.tier
			? []
			: exclusive.filter( ( other ) => other.zone === flight.zone && other.target === flight.target && overlap( flight, other ) && meet( flight.rules, other.rules ) );

		if ( 0 === found.length ) {
			box.hidden = true;
			return;
		}
		box.querySelector( 'p' ).textContent = sprintf(
			/* translators: %s: the other flights, each as "Title" (#ID). */
			__( 'Already booked: %s is Exclusive in this zone and target on some of these days. Only one can show at a time. You can still save; it will be listed as a problem.', 'freewp-flight' ),
			found.map( ( other ) => `"${ other.title }" (#${ other.id })` ).join( ', ' )
		);
		box.hidden = false;
	};

	for ( const key of [ 'flight_tier', 'flight_zone', 'flight_target', 'flight_starts', 'flight_ends', 'flight_on', 'flight_opens', 'flight_closes' ] ) {
		if ( field( key ) ) {
			field( key ).addEventListener( 'input', check );
			field( key ).addEventListener( 'change', check );
		}
	}
	for ( const one of document.querySelectorAll( '.flight-form__several input' ) ) {
		one.addEventListener( 'change', check );
	}
	check();
}( window.wp, window.flightPages ) );
