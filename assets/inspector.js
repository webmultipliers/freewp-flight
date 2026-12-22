/**
 * The Flight inspector, on the site. Loaded only for a signed-in
 * administrator who switched it on from the admin bar.
 *
 * While it is on, the zone script asks Flight's administrators-only address
 * instead of the one visitors use. The same code decides there, counts
 * nothing, and answers with its reasons too. The zone script hands them over
 * as a `flight:explained` event, and this script prints them. Trying another
 * draw, flight, date, target or device asks the server again.
 *
 * Plain JavaScript on WordPress's own packages: no build step.
 */
( function ( wp, settings ) {
	const { __, _n, sprintf } = wp.i18n;

	const reasons = {
		in: __( 'In the draw', 'freewp-flight' ),
		zone: __( 'Another zone', 'freewp-flight' ),
		target: __( 'Aims at another page', 'freewp-flight' ),
		invalid: __( 'No valid tier or weight', 'freewp-flight' ),
		'not-started': __( 'Not started', 'freewp-flight' ),
		ended: __( 'Ended', 'freewp-flight' ),
		page: __( 'Not aimed at this page', 'freewp-flight' ),
		except: __( 'Left out on this page', 'freewp-flight' ),
		device: __( 'Not on this device', 'freewp-flight' ),
		hours: __( 'Outside its days and hours', 'freewp-flight' ),
		goal: __( 'Reached its goal', 'freewp-flight' ),
		changed: __( 'Just changed, and can’t show now', 'freewp-flight' ),
		'lower-tier': __( 'A higher tier wins', 'freewp-flight' ),
		'any-target': __( 'A flight aimed at this page wins', 'freewp-flight' ),
		shown: __( 'Already shown on this page', 'freewp-flight' ),
	};
	const leftOut = {
		draft: __( 'Not published', 'freewp-flight' ),
		creative: __( 'Its creative isn’t published', 'freewp-flight' ),
		order: __( 'Its order doesn’t let it run', 'freewp-flight' ),
		zone: __( 'Its zone isn’t registered', 'freewp-flight' ),
		off: __( 'Its zone is switched off', 'freewp-flight' ),
		target: __( 'Its target isn’t a page this zone has', 'freewp-flight' ),
		tier: __( 'No valid tier', 'freewp-flight' ),
		weight: __( 'No valid weight', 'freewp-flight' ),
		rules: __( 'One of its rules can’t be read', 'freewp-flight' ),
		dates: __( 'Its dates aren’t valid', 'freewp-flight' ),
		ended: __( 'Ended', 'freewp-flight' ),
		later: __( 'Starts more than three hours later', 'freewp-flight' ),
		kind: __( 'Its creative isn’t a standard creative', 'freewp-flight' ),
		format: __( 'This zone has no style for its format', 'freewp-flight' ),
		sponsor: __( 'Its creative needs exactly one sponsor', 'freewp-flight' ),
	};
	const tiers = {
		exclusive: __( 'Exclusive', 'freewp-flight' ),
		paid: __( 'Paid', 'freewp-flight' ),
		house: __( 'House', 'freewp-flight' ),
	};

	const devices = {
		phone: __( 'Phone', 'freewp-flight' ),
		tablet: __( 'Tablet', 'freewp-flight' ),
		desktop: __( 'Desktop', 'freewp-flight' ),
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
	 */
	function render( zone, detail ) {
		const panel = panelFor( zone );
		panel.replaceChildren();

		const slug = zone.dataset.flightZone;
		const name = settings.zones[ slug ] || slug;
		const why = detail.explanation;
		const asked = String( why ? why.target : zone.dataset.flightTarget );
		const target = 'any' === asked ? __( 'Any page', 'freewp-flight' ) : sprintf( __( 'term %s', 'freewp-flight' ), asked );
		const shows = detail.flight
			? sprintf( __( 'shows flight %1$d (%2$s)', 'freewp-flight' ), detail.flight, why ? why.name : '' )
			: __( 'shows nothing', 'freewp-flight' );
		panel.append( el( 'summary', { text: sprintf( __( 'Flight: %1$s (%2$s), %3$s, %4$s', 'freewp-flight' ), name, slug, target, shows ) } ) );

		if ( ! why ) {
			panel.append( el( 'p', { text: __( 'The server didn’t answer in time, so the zone closed. Reload the page to try again.', 'freewp-flight' ) } ) );
			return;
		}

		const rows = why.considered.map( ( one ) =>
			el( 'tr', { 'data-flight-reason': one.reason, 'data-flight-row': String( one.id ) }, [
				el( 'td', { text: String( one.id ) } ),
				el( 'td', { text: one.name } ),
				el( 'td', { text: tiers[ one.tier ] || one.tier } ),
				el( 'td', { text: 'any' === one.target ? __( 'Any page', 'freewp-flight' ) : one.target } ),
				el( 'td', { text: String( one.weight ) } ),
				el( 'td', { text: 'in' === one.reason ? `${ one.share }%` : '' } ),
				el( 'td', { text: reasons[ one.reason ] || one.reason } ),
			] )
		);

		panel.append(
			el( 'p', {
				text: why.tier
					? sprintf( __( 'Winning tier: %1$s. Decided at %2$s.', 'freewp-flight' ), tiers[ why.tier ], when( why.at ) )
					: sprintf( __( 'No flight can show here at %s.', 'freewp-flight' ), when( why.at ) ),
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
			panel.append( el( 'p', { text: __( 'No flight for this zone is live or about to start.', 'freewp-flight' ) } ) );
		}

		if ( why.left_out.length ) {
			panel.append( el( 'p', { text: __( 'Left out of the schedule at that time:', 'freewp-flight' ) } ) );
			panel.append(
				el(
					'ul',
					{ 'data-flight-left-out': '' },
					why.left_out.map( ( one ) => el( 'li', { text: sprintf( '%1$d %2$s: %3$s', one.id, one.title, leftOut[ one.reason ] || one.reason ) } ) )
				)
			);
		}

		panel.append( controls( zone, why ) );
	}

	/**
	 * The buttons and fields to try things in one zone.
	 *
	 * @param {Element} zone The zone.
	 * @param {Object}  why  The explanation shown.
	 * @return {Element} The controls.
	 */
	function controls( zone, why ) {
		const problem = el( 'span', { role: 'status' } );
		// What was asked last stays asked: another draw or flight is tried at the same time and target.
		const then = zone.dataset.flightTried ? JSON.parse( zone.dataset.flightTried ) : {};
		const again = ( options ) => {
			problem.textContent = '';
			window.freewpFlight.refill( zone, options ).then( ( answered ) => {
				if ( ! answered ) {
					problem.textContent = __( 'That didn’t work.', 'freewp-flight' );
				}
			} );
		};

		const choose = el( 'select', { 'aria-label': __( 'Show one flight', 'freewp-flight' ) }, [
			el( 'option', { value: '', text: __( 'Show one flight…', 'freewp-flight' ) } ),
			...why.considered.map( ( one ) => el( 'option', { value: String( one.id ), text: sprintf( '%1$d %2$s (%3$s)', one.id, one.name, tiers[ one.tier ] || one.tier ) } ) ),
		] );
		choose.addEventListener( 'change', () => choose.value && again( { ...then, force: Number( choose.value ) } ) );

		const at = el( 'input', { type: 'datetime-local', value: then.at || '', 'aria-label': __( 'Date and time', 'freewp-flight' ) } );
		const target = el( 'input', { type: 'text', size: '6', value: why.target, 'aria-label': __( 'Target: a term ID or any', 'freewp-flight' ) } );

		const device = el(
			'select',
			{ 'aria-label': __( 'Device', 'freewp-flight' ), 'data-flight-device': '' },
			Object.entries( devices ).map( ( [ value, text ] ) => el( 'option', { value, text, ...( value === why.device ? { selected: '' } : {} ) } ) )
		);

		const tryIt = () => {
			const options = { at: at.value, device: device.value, target: target.value.trim() || why.target };
			zone.dataset.flightTried = JSON.stringify( options );
			again( options );
		};

		return el( 'p', { class: 'flight-inspector__try' }, [
			el( 'button', { type: 'button', class: 'button', text: __( 'Draw again', 'freewp-flight' ), onclick: () => again( then ) } ),
			choose,
			at,
			target,
			device,
			el( 'button', { type: 'button', class: 'button', 'data-flight-try': '', text: __( 'See it then', 'freewp-flight' ), onclick: tryIt } ),
			problem,
		] );
	}

	/**
	 * How fresh the list decisions are drawn from is, once, in the corner.
	 *
	 * @param {Object|null} state {built, now, counting}, or null when the server didn't answer.
	 */
	function health( state ) {
		if ( document.querySelector( '[data-flight-health]' ) ) {
			return;
		}
		const age = state ? Math.max( 0, Math.round( ( state.now - state.built ) / 60 ) ) : 0;
		const lines = state
			? [
					__( 'Decided on the server just now, by the code that decides for visitors.', 'freewp-flight' ),
					sprintf( _n( 'The list of flights it chose from is %d minute old.', 'The list of flights it chose from is %d minutes old.', age, 'freewp-flight' ), age ),
					state.counting ? __( 'Counting is on for visitors.', 'freewp-flight' ) : __( 'Counting is off for visitors.', 'freewp-flight' ),
					__( 'Nothing is counted while the inspector is on.', 'freewp-flight' ),
			  ]
			: [ __( 'The server didn’t answer.', 'freewp-flight' ) ];
		// "Show me where" names a zone this page doesn't have.
		if ( window.location.hash.startsWith( '#flight-spot-' ) && ! document.getElementById( window.location.hash.slice( 1 ) ) ) {
			lines.unshift( __( 'The zone you asked for isn’t on this page. If the site keeps cached pages, clear them.', 'freewp-flight' ) );
		}
		document.body.append(
			el( 'aside', { class: 'flight-inspector-health', 'data-flight-health': '', 'aria-label': __( 'Flight inspector', 'freewp-flight' ) }, lines.map( ( text ) => el( 'p', { text } ) ) )
		);
	}

	document.documentElement.classList.add( 'flight-inspecting' );
	document.addEventListener( 'flight:explained', ( event ) => {
		render( event.target, event.detail );
		health( event.detail.health );
	} );
} )( window.wp, window.flightInspector );
