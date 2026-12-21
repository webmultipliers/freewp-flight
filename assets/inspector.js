/**
 * The Flight inspector, on the site. Loaded only for a signed-in
 * administrator who switched it on from the admin bar.
 *
 * The zone script decides every zone as it does for visitors, counts and
 * announces nothing while the inspector is on, and hands each decision to
 * this script as a `flight:explained` event: the flights it was decided
 * from, the time, the target, explain()'s reasons and what was drawn. This
 * script only prints those reasons, so it can't show another answer than
 * the one visitors get. Trying another date reads the full schedule from
 * Flight's administrators-only address (POST, no-store) and asks the zone
 * script to decide again.
 *
 * Plain JavaScript on WordPress's own packages: no build step.
 */
( function ( wp, settings ) {
	const { __, _n, sprintf } = wp.i18n;
	const apiFetch = wp.apiFetch;

	const reasons = {
		in: __( 'In the draw', 'freewp-flight' ),
		zone: __( 'Another zone', 'freewp-flight' ),
		target: __( 'Aims at another page', 'freewp-flight' ),
		invalid: __( 'No valid tier or weight', 'freewp-flight' ),
		'not-started': __( 'Not started', 'freewp-flight' ),
		ended: __( 'Ended', 'freewp-flight' ),
		'lower-tier': __( 'A higher tier wins', 'freewp-flight' ),
		'any-target': __( 'A flight aimed at this page wins', 'freewp-flight' ),
		shown: __( 'Already shown on this page', 'freewp-flight' ),
	};
	const leftOut = {
		draft: __( 'Not published', 'freewp-flight' ),
		creative: __( 'Its creative isn’t published', 'freewp-flight' ),
		order: __( 'Its order doesn’t let it run', 'freewp-flight' ),
		zone: __( 'Its zone isn’t registered', 'freewp-flight' ),
		target: __( 'Its target isn’t a page this zone has', 'freewp-flight' ),
		tier: __( 'No valid tier', 'freewp-flight' ),
		weight: __( 'No valid weight', 'freewp-flight' ),
		dates: __( 'Its dates aren’t valid', 'freewp-flight' ),
		ended: __( 'Ended', 'freewp-flight' ),
		later: __( 'Starts more than three hours later', 'freewp-flight' ),
		goal: __( 'Reached its goal', 'freewp-flight' ),
		kind: __( 'Its creative isn’t a standard creative', 'freewp-flight' ),
		format: __( 'This zone has no style for its format', 'freewp-flight' ),
		sponsor: __( 'Its creative needs exactly one sponsor', 'freewp-flight' ),
	};
	const tiers = {
		exclusive: __( 'Exclusive', 'freewp-flight' ),
		paid: __( 'Paid', 'freewp-flight' ),
		house: __( 'House', 'freewp-flight' ),
	};

	const panels = new Map();

	/**
	 * An element with text and attributes.
	 *
	 * @param {string} tag        The tag.
	 * @param {Object} attributes Attributes, and `text` for its text.
	 * @param {Array}  children   Children.
	 * @return {Element} The element.
	 */
	function el( tag, attributes = {}, children = [] ) {
		const node = document.createElement( tag );
		for ( const [ name, value ] of Object.entries( attributes ) ) {
			if ( 'text' === name ) {
				node.textContent = value;
			} else if ( name.startsWith( 'on' ) ) {
				node.addEventListener( name.slice( 2 ), value );
			} else {
				node.setAttribute( name, value );
			}
		}
		children.filter( Boolean ).forEach( ( child ) => node.append( child ) );
		return node;
	}

	const when = ( seconds ) => new Date( seconds * 1000 ).toLocaleString();

	/**
	 * The panel under a zone, made once.
	 *
	 * @param {Element} zone The zone.
	 * @return {Element} Its panel.
	 */
	function panelFor( zone ) {
		if ( ! panels.has( zone ) ) {
			const panel = el( 'details', { class: 'flight-inspector', open: '', 'data-flight-inspector': zone.dataset.flightZone } );
			zone.after( panel );
			panels.set( zone, panel );
		}
		return panels.get( zone );
	}

	/**
	 * Print a zone's decision.
	 *
	 * @param {Element} zone   The zone.
	 * @param {Object}  detail The `flight:explained` event's detail.
	 * @param {Array}   left   Flights the schedule leaves out for this zone, when read.
	 */
	function render( zone, detail, left = null ) {
		const panel = panelFor( zone );
		panel.replaceChildren();

		const slug = zone.dataset.flightZone;
		const name = settings.zones[ slug ] || slug;
		const target = 'any' === String( detail.target ) ? __( 'Any page', 'freewp-flight' ) : sprintf( __( 'term %s', 'freewp-flight' ), detail.target );
		const shows = detail.flight
			? sprintf( __( 'shows flight %1$d (%2$s)', 'freewp-flight' ), detail.flight.id, detail.flight.name )
			: __( 'shows nothing', 'freewp-flight' );
		panel.append( el( 'summary', { text: sprintf( __( 'Flight: %1$s (%2$s), %3$s, %4$s', 'freewp-flight' ), name, slug, target, shows ) } ) );

		if ( ! detail.explanation ) {
			panel.append( el( 'p', { text: __( 'The manifest couldn’t be read, so the zone closed.', 'freewp-flight' ) } ) );
			return;
		}

		const byId = new Map( detail.flights.map( ( flight ) => [ flight.id, flight ] ) );
		const rows = detail.explanation.considered
			.filter( ( one ) => 'zone' !== one.reason )
			.map( ( one ) => {
				const flight = byId.get( one.id ) || {};
				const share = detail.explanation.shares[ one.id ];
				return el( 'tr', { 'data-flight-reason': one.reason, 'data-flight-row': String( one.id ) }, [
					el( 'td', { text: String( one.id ) } ),
					el( 'td', { text: flight.name || '' } ),
					el( 'td', { text: tiers[ flight.tier ] || flight.tier || '' } ),
					el( 'td', { text: 'any' === flight.target ? __( 'Any page', 'freewp-flight' ) : String( flight.target ) } ),
					el( 'td', { text: String( flight.weight ?? '' ) } ),
					el( 'td', { text: undefined === share ? '' : `${ share }%` } ),
					el( 'td', { text: reasons[ one.reason ] || one.reason } ),
				] );
			} );

		panel.append(
			el( 'p', {
				text: detail.explanation.tier
					? sprintf( __( 'Winning tier: %1$s. Decided at %2$s.', 'freewp-flight' ), tiers[ detail.explanation.tier ], when( detail.now ) )
					: sprintf( __( 'No flight can show here at %s.', 'freewp-flight' ), when( detail.now ) ),
			} )
		);
		if ( rows.length ) {
			panel.append(
				el( 'table', {}, [
					el( 'thead', {}, [
						el(
							'tr',
							{},
							[ __( 'Flight', 'freewp-flight' ), __( 'Sponsor', 'freewp-flight' ), __( 'Tier', 'freewp-flight' ), __( 'Target', 'freewp-flight' ), __( 'Weight', 'freewp-flight' ), __( 'Share', 'freewp-flight' ), __( 'Why', 'freewp-flight' ) ].map( ( text ) =>
								el( 'th', { scope: 'col', text } )
							)
						),
					] ),
					el( 'tbody', {}, rows ),
				] )
			);
		} else {
			panel.append( el( 'p', { text: __( 'The manifest lists no flight for this zone.', 'freewp-flight' ) } ) );
		}

		if ( left && left.length ) {
			panel.append( el( 'p', { text: __( 'Left out of the schedule at that time:', 'freewp-flight' ) } ) );
			panel.append(
				el(
					'ul',
					{ 'data-flight-left-out': '' },
					left.map( ( one ) => el( 'li', { text: sprintf( '%1$d %2$s: %3$s', one.id, one.title, leftOut[ one.reason ] || one.reason ) } ) )
				)
			);
		}

		panel.append( controls( zone, detail ) );
	}

	/**
	 * The buttons and fields to try things in one zone.
	 *
	 * @param {Element} zone   The zone.
	 * @param {Object}  detail The decision shown.
	 * @return {Element} The controls.
	 */
	function controls( zone, detail ) {
		const choose = el( 'select', { 'aria-label': __( 'Show one flight', 'freewp-flight' ) }, [
			el( 'option', { value: '', text: __( 'Show one flight…', 'freewp-flight' ) } ),
			...detail.flights
				.filter( ( flight ) => flight.zone === zone.dataset.flightZone )
				.map( ( flight ) => el( 'option', { value: String( flight.id ), text: sprintf( '%1$d %2$s (%3$s)', flight.id, flight.name, tiers[ flight.tier ] || flight.tier ) } ) ),
		] );
		choose.addEventListener( 'change', () => {
			if ( choose.value ) {
				window.freewpFlight.refill( zone, { flights: detail.flights, now: detail.now, target: detail.target, force: Number( choose.value ) } );
			}
		} );

		const at = el( 'input', { type: 'datetime-local', 'aria-label': __( 'Date and time', 'freewp-flight' ) } );
		const target = el( 'input', { type: 'text', size: '6', value: String( detail.target ), 'aria-label': __( 'Target: a term ID or any', 'freewp-flight' ) } );
		const problem = el( 'span', { role: 'status' } );

		const tryIt = () => {
			problem.textContent = '';
			apiFetch( { path: '/freewp-flight/v1/inspect', method: 'POST', data: { at: at.value } } )
				.then( ( schedule ) => {
					zone.dataset.flightLeftOut = JSON.stringify( schedule.left_out.filter( ( one ) => one.zone === zone.dataset.flightZone ) );
					window.freewpFlight.refill( zone, { flights: schedule.flights, now: schedule.at, target: target.value.trim() || detail.target } );
				} )
				.catch( ( error ) => ( problem.textContent = error.message || __( 'That didn’t work.', 'freewp-flight' ) ) );
		};

		return el( 'p', { class: 'flight-inspector__try' }, [
			el( 'button', { type: 'button', class: 'button', text: __( 'Draw again', 'freewp-flight' ), onclick: () => window.freewpFlight.refill( zone, { flights: detail.flights, now: detail.now, target: detail.target } ) } ),
			choose,
			at,
			target,
			el( 'button', { type: 'button', class: 'button', 'data-flight-try': '', text: __( 'See it then', 'freewp-flight' ), onclick: tryIt } ),
			problem,
		] );
	}

	/** The manifest's health, once, in the corner. */
	function health() {
		if ( document.querySelector( '[data-flight-health]' ) || ! window.freewpFlight ) {
			return;
		}
		const state = window.freewpFlight.health();
		const manifest = state.manifest;
		const age = manifest ? Math.max( 0, Math.round( ( Date.now() + state.offset ) / 60000 - manifest.built / 60 ) ) : 0;
		const skew = Math.round( -state.offset / 1000 );
		const lines = manifest
			? [
					sprintf( _n( 'Manifest built %1$s, %2$d minute old.', 'Manifest built %1$s, %2$d minutes old.', age, 'freewp-flight' ), when( manifest.built ), age ),
					sprintf( _n( 'This browser’s clock is %d second off the server’s.', 'This browser’s clock is %d seconds off the server’s.', Math.abs( skew ), 'freewp-flight' ), skew ),
					state.byMinute ? __( 'The CDN kept the manifest too long, so it was fetched by the minute.', 'freewp-flight' ) : '',
					__( 'Nothing is counted while the inspector is on.', 'freewp-flight' ),
			  ]
			: [ __( 'The manifest couldn’t be read.', 'freewp-flight' ) ];
		document.body.append(
			el( 'aside', { class: 'flight-inspector-health', 'data-flight-health': '', 'aria-label': __( 'Flight inspector', 'freewp-flight' ) }, lines.filter( Boolean ).map( ( text ) => el( 'p', { text } ) ) )
		);
	}

	document.documentElement.classList.add( 'flight-inspecting' );
	document.addEventListener( 'flight:explained', ( event ) => {
		const zone = event.target;
		const left = zone.dataset.flightLeftOut ? JSON.parse( zone.dataset.flightLeftOut ) : null;
		render( zone, event.detail, left );
		health();
	} );
} )( window.wp, window.flightInspector );
