/**
 * The Creative panel on a sponsorship's edit screen.
 *
 * It says, as you edit and before you save, whether the canvas is a
 * standard creative (exactly one format block) or a custom one, and what
 * is wrong with it. The rules mirror Freewp\Flight\Creative\problems() in
 * PHP, which decides what the lists and the status line show; the browser
 * checks compare the two.
 *
 * Plain JavaScript on WordPress's own packages: no build step.
 */
( function ( wp, settings ) {
	const { __, sprintf } = wp.i18n;
	const { createElement: el } = wp.element;
	const { useSelect } = wp.data;
	const { registerPlugin } = wp.plugins;
	const { PluginDocumentSettingPanel } = wp.editor;

	const labels = {
		sponsored: __( 'Sponsored by', 'freewp-flight' ),
		desc: __( 'Description', 'freewp-flight' ),
		ctatext: __( 'Call to action', 'freewp-flight' ),
		url: __( 'Link', 'freewp-flight' ),
	};

	const isWebAddress = ( url ) => /^https?:\/\/[^\s/?#]+\.[^\s]*$/i.test( url );

	const isVague = ( words ) => {
		const plain = words
			.toLowerCase()
			.replace( /[^\p{L}\p{N} ]+/gu, '' )
			.trim()
			.replace( /\s+/g, ' ' );
		return settings.vague.includes( plain );
	};

	/**
	 * What the canvas makes, as Creative\read() decides it.
	 *
	 * @param {Array} blocks The editor's top-level blocks.
	 * @return {{kind: string, format: string, fields: Object}} The creative.
	 */
	function read( blocks ) {
		if ( ! blocks.length ) {
			return { kind: 'empty', format: '', fields: {} };
		}
		const prefix = 'freewp-flight/';
		const format = blocks[ 0 ].name.startsWith( prefix ) ? blocks[ 0 ].name.slice( prefix.length ) : '';
		if ( 1 === blocks.length && settings.formats[ format ] ) {
			const fields = {};
			const attributes = blocks[ 0 ].attributes.blockstudio?.attributes || blocks[ 0 ].attributes;
			Object.keys( settings.formats[ format ] ).forEach( ( name ) => {
				const value = attributes[ name ];
				fields[ name ] = 'string' === typeof value || 'number' === typeof value ? String( value ).trim() : '';
			} );
			return { kind: 'standard', format, fields };
		}
		return { kind: 'custom', format: '', fields: {} };
	}

	/**
	 * What is wrong, as Creative\problems() decides it.
	 *
	 * @param {Object} creative From read().
	 * @return {string[]} One sentence per problem.
	 */
	function problems( creative ) {
		if ( 'empty' === creative.kind ) {
			return [ __( 'The creative is empty: add a text ad.', 'freewp-flight' ) ];
		}
		if ( 'custom' === creative.kind ) {
			return [ __( "This is a custom creative: the canvas holds something other than exactly one format block. Custom creatives are served from a later version of Flight, so for now it can't fly.", 'freewp-flight' ) ];
		}
		const found = [];
		Object.entries( settings.formats[ creative.format ] ).forEach( ( [ name, limit ] ) => {
			const value = creative.fields[ name ] || '';
			const label = labels[ name ] || name;
			if ( '' === value ) {
				/* translators: %s: field name. */
				found.push( sprintf( __( '%s is empty.', 'freewp-flight' ), label ) );
			} else if ( limit > 0 && [ ...value ].length > limit ) {
				/* translators: 1: field name, 2: limit. */
				found.push( sprintf( __( '%1$s is longer than its %2$d characters.', 'freewp-flight' ), label, limit ) );
			}
		} );
		const url = creative.fields.url || '';
		if ( '' !== url && ! isWebAddress( url ) ) {
			/* translators: %s: the address. */
			found.push( sprintf( __( 'The link "%s" isn\'t a web address, so it is left out of what is served. Your saved content is unchanged.', 'freewp-flight' ), url ) );
		}
		const cta = creative.fields.ctatext || '';
		if ( '' !== cta && isVague( cta ) ) {
			/* translators: %s: the call to action. */
			found.push( sprintf( __( 'The call to action "%s" doesn\'t say where the link goes.', 'freewp-flight' ), cta ) );
		}
		return found;
	}

	function CreativePanel() {
		const blocks = useSelect( ( select ) => select( 'core/block-editor' ).getBlocks(), [] );
		const creative = read( blocks );
		const found = problems( creative );
		let kind = __( 'Empty', 'freewp-flight' );
		if ( 'standard' === creative.kind ) {
			/* translators: %s: format name, such as Text ad. */
			kind = sprintf( __( 'Standard creative: %s', 'freewp-flight' ), settings.titles[ creative.format ] || creative.format );
		} else if ( 'custom' === creative.kind ) {
			kind = __( 'Custom creative', 'freewp-flight' );
		}

		return el(
			PluginDocumentSettingPanel,
			{ name: 'flight-creative', title: __( 'Creative', 'freewp-flight' ), className: 'flight-creative-panel' },
			el( 'p', { 'data-flight-kind': creative.kind }, kind ),
			found.length
				? el( 'ul', { 'data-flight-panel-problems': '' }, found.map( ( problem ) => el( 'li', { key: problem }, problem ) ) )
				: el( 'p', { 'data-flight-panel-problems': '' }, __( 'No problems.', 'freewp-flight' ) )
		);
	}

	registerPlugin( 'flight-creative', { render: CreativePanel } );
}( window.wp, window.flightCreative ) );
