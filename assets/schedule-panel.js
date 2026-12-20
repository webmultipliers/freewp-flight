/**
 * The Schedule panel's Exclusive check, on a flight's edit screen.
 *
 * As the tier, zone, target and dates are picked, it warns when another
 * published Exclusive flight already has the same zone and target on some
 * of the same days: the check Schedule\exclusive_conflicts() makes after a
 * save, made before it. It only warns; saving is never stopped. The flights
 * it checks against are printed into the panel (data-flight-exclusive).
 *
 * Plain JavaScript on WordPress's own packages: no build step.
 */
( function ( wp ) {
	const { __, sprintf } = wp.i18n;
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

	const check = () => {
		const flight = {
			tier: value( 'flight_tier' ),
			zone: value( 'flight_zone' ),
			target: value( 'flight_target' ),
			starts: value( 'flight_starts' ),
			ends: value( 'flight_ends' ),
		};
		const found = 'exclusive' !== flight.tier
			? []
			: exclusive.filter( ( other ) => other.zone === flight.zone && other.target === flight.target && overlap( flight, other ) );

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

	for ( const key of [ 'flight_tier', 'flight_zone', 'flight_target', 'flight_starts', 'flight_ends' ] ) {
		if ( field( key ) ) {
			field( key ).addEventListener( 'input', check );
			field( key ).addEventListener( 'change', check );
		}
	}
	check();
}( window.wp ) );
