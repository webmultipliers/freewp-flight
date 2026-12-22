/**
 * The booking forms: the last day a package's term gives, how many of its
 * places are taken on those days, its price, and the chosen sponsor's own
 * messages. It only shows; what is saved is what the fields hold, and the
 * server works out the same last day (Packages\last_day()) and the same
 * places (Bookings\taken()): change both.
 *
 * Plain JavaScript: no build step.
 */
( function ( { __, sprintf } ) {
	const field = ( id ) => document.getElementById( id );
	const day = ( date ) => date.toISOString().slice( 0, 10 );
	const after = ( from, days ) => {
		const date = new Date( `${ from }T00:00:00Z` );
		date.setUTCDate( date.getUTCDate() + days );
		return day( date );
	};

	const lastDay = ( starts, length, unit ) => {
		if ( ! starts || length < 1 || ! [ 'day', 'week', 'month' ].includes( unit ) ) {
			return '';
		}
		if ( 'month' !== unit ) {
			return after( starts, length * ( 'week' === unit ? 7 : 1 ) - 1 );
		}
		const [ year, month, date ] = starts.split( '-' ).map( Number );
		const has = new Date( Date.UTC( year, month - 1 + length + 1, 0 ) ).getUTCDate();
		return day( new Date( Date.UTC( year, month - 1 + length, date > has ? has : date - 1 ) ) );
	};

	// The most places taken on any one day.
	const most = ( taken, starts, ends ) =>
		Math.max(
			0,
			...[ starts, ...taken.map( ( one ) => one.starts ) ]
				.filter( ( on ) => on >= starts && on <= ends )
				.map( ( on ) => taken.reduce( ( sum, one ) => sum + ( one.starts <= on && one.ends >= on ? one.places : 0 ), 0 ) )
		);

	const starts = field( 'flight-starts' );
	const ends = field( 'flight-ends' );
	const choice = field( 'flight-package' );
	const packages = choice ? JSON.parse( choice.dataset.flightPackages ) : {};
	const help = ends && ends.nextElementSibling;

	function dates() {
		const chosen = choice ? packages[ choice.value ] : null;
		const [ length, unit ] = chosen ? [ chosen.length, chosen.unit ] : JSON.parse( ends.dataset.flightTerm || '[0,""]' );
		const last = ends.value || lastDay( starts.value, length, unit );
		if ( help && ! ends.value && last ) {
			/* translators: %s: a day. */
			help.textContent = sprintf( __( 'Runs through %s.', 'freewp-flight' ), new Date( `${ last }T00:00:00Z` ).toLocaleDateString( document.documentElement.lang || undefined, { timeZone: 'UTC', dateStyle: 'long' } ) );
		} else if ( help ) {
			help.textContent = ends.value ? '' : __( 'Empty is the package\'s term.', 'freewp-flight' );
		}
		if ( ! choice ) {
			return;
		}

		const says = field( 'flight-taken' );
		says.hidden = ! chosen || ! starts.value || ! last || ! chosen.places;
		field( 'flight-price' ).placeholder = chosen ? chosen.price : '';
		field( 'flight-currency' ).placeholder = chosen ? chosen.currency : '';
		if ( says.hidden ) {
			return;
		}
		const taken = most( chosen.taken, starts.value, last );
		const over = taken + Math.max( 1, Number( field( 'flight-places' ).value ) ) > chosen.places;
		says.dataset.over = over ? 'yes' : 'no';
		says.textContent = over
			/* translators: 1: places taken, 2: places there are. */
			? sprintf( __( '%1$d of %2$d places are taken on some of these days. Booking it overbooks the package.', 'freewp-flight' ), taken, chosen.places )
			/* translators: 1: places taken, 2: places there are. */
			: sprintf( __( '%1$d of %2$d places are taken on these days.', 'freewp-flight' ), taken, chosen.places );
		if ( chosen.first && ! starts.value.endsWith( '-01' ) ) {
			says.textContent += ' ' + __( 'This package starts on the 1st.', 'freewp-flight' );
		}
	}

	if ( starts && ends && ( choice || ends.dataset.flightTerm ) ) {
		[ starts, ends, choice, field( 'flight-places' ) ].filter( Boolean ).forEach( ( one ) => one.addEventListener( 'input', dates ) );
		dates();
	}

	const ways = document.querySelectorAll( '[name="way"]' );
	const sponsor = field( 'flight-sponsor' );
	const added = field( 'flight-new-sponsor' );
	const message = field( 'flight-message' );

	function show() {
		const way = document.querySelector( '[name="way"]:checked' ).value;
		document.querySelectorAll( '[data-flight-way]' ).forEach( ( part ) => {
			part.hidden = part.dataset.flightWay !== way;
		} );
		if ( ! sponsor ) {
			return;
		}
		for ( const option of message.options ) {
			option.hidden = option.disabled = '0' !== option.value && ( '' !== added.value.trim() || option.dataset.sponsor !== sponsor.value );
		}
		if ( message.selectedOptions[ 0 ]?.disabled ) {
			message.value = '0';
		}
	}

	if ( ways.length ) {
		[ ...ways, sponsor, added ].filter( Boolean ).forEach( ( one ) => one.addEventListener( 'input', show ) );
		show();
	}
} )( window.wp.i18n );
