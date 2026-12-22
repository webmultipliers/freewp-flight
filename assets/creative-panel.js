/**
 * The Format panel on a creative's edit screen.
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

	const labels = settings.labels;

	/**
	 * An attachment ID from a files field's value, as Creative\image_id()
	 * reads it.
	 *
	 * @param {*} value The field's value.
	 * @return {number} The ID, or 0.
	 */
	const imageId = ( value ) => {
		if ( Array.isArray( value ) ) {
			value = value[ 0 ];
		}
		if ( value && 'object' === typeof value ) {
			value = value.ID ?? value.id ?? 0;
		}
		const id = Number( value );
		return Number.isInteger( id ) && id > 0 ? id : 0;
	};

	// The same text as Creative\WEB_ADDRESS and the zone script's: change all three.
	const WEB_ADDRESS = String.raw`^https?://(?:(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{1,59})|(?:\d{1,3}\.){3}\d{1,3})(?::\d{1,5})?(?:[/?#][^\s\x22\x27\x3c\x3e\x5c\x60]*)?$`;
	const isWebAddress = ( url ) => new RegExp( WEB_ADDRESS, 'i' ).test( url );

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
				if ( settings.images[ name ] ) {
					const id = imageId( value );
					fields[ name ] = id ? String( id ) : '';
					return;
				}
				fields[ name ] = 'string' === typeof value || 'number' === typeof value ? String( value ).trim() : '';
			} );
			return { kind: 'standard', format, fields };
		}
		return { kind: 'custom', format: 'custom', fields: {} };
	}

	/**
	 * What is wrong, as Creative\problems() decides it.
	 *
	 * @param {Object} creative From read(), with images: each image field's
	 *                          media library item, null while it loads, or
	 *                          false when there is none.
	 * @return {string[]} One sentence per problem.
	 */
	function problems( creative ) {
		if ( 'empty' === creative.kind ) {
			return [ __( 'The creative is empty: add a text ad or an image ad.', 'freewp-flight' ) ];
		}
		if ( 'custom' === creative.kind ) {
			// What a custom creative serves is decided when it is saved; the list says what is wrong then.
			return [];
		}
		const found = [];
		const optional = settings.optional[ creative.format ] || [];
		Object.entries( settings.formats[ creative.format ] ).forEach( ( [ name, limit ] ) => {
			const value = creative.fields[ name ] || '';
			const label = labels[ name ] || name;
			if ( '' === value && optional.includes( name ) ) {
				return;
			}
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
		return found.concat( imageProblems( creative ) );
	}

	/**
	 * What is wrong with the images, as Creative\image_problems() decides it.
	 *
	 * @param {Object} creative From read(), with images.
	 * @return {string[]} One sentence per problem.
	 */
	function imageProblems( creative ) {
		const found = [];
		Object.entries( settings.images ).forEach( ( [ name, ratio ] ) => {
			const image = ( creative.images || {} )[ name ];
			if ( '' === ( creative.fields[ name ] || '' ) || null === image || undefined === image ) {
				return;
			}
			if ( false === image ) {
				/* translators: %s: field name. */
				found.push( sprintf( __( "%s isn't an image in the media library, so it is left out of what is served.", 'freewp-flight' ), labels[ name ] ) );
				return;
			}
			const size = image.media_details || {};
			const width = Number( size.width ) || 0;
			const height = Number( size.height ) || 0;
			if ( width > 0 && height > 0 && Math.abs( width / height - ratio ) / ratio > settings.slack ) {
				const shape = String( Number( ( width / height ).toFixed( 2 ) ) );
				found.push(
					'icon' === name
						/* translators: %s: width over height, such as 1.5. */
						? sprintf( __( 'The icon is %s to 1 (width to height); an icon is square, so a zone may crop it.', 'freewp-flight' ), shape )
						/* translators: %s: width over height, such as 1.5. */
						: sprintf( __( "The main image is %s to 1 (width to height); an image ad's main image is 1.91 to 1, such as 1200 by 628 pixels, so a zone may crop it.", 'freewp-flight' ), shape )
				);
			}
			if ( 'img' === name && '' === String( image.alt_text || '' ).trim() ) {
				found.push( __( "The main image has no alternative text in the media library, so screen readers skip it. Add it there if the image says something the words don't.", 'freewp-flight' ) );
			}
		} );
		return found;
	}

	/**
	 * Each image field's media library item: the item, null while it loads,
	 * or false when there is no such image.
	 *
	 * @param {Function} select  The data store's select.
	 * @param {Object}   fields  The creative's fields.
	 * @return {Object} Items by field.
	 */
	function mediaOf( select, fields ) {
		const images = {};
		Object.keys( settings.images ).forEach( ( name ) => {
			const id = Number( fields[ name ] || 0 );
			if ( ! id ) {
				return;
			}
			const done = select( 'core' ).hasFinishedResolution( 'getMedia', [ id ] );
			const item = select( 'core' ).getMedia( id );
			images[ name ] = item && 'image' === item.media_type ? item : done ? false : null;
		} );
		return images;
	}

	function CreativePanel() {
		const blocks = useSelect( ( select ) => select( 'core/block-editor' ).getBlocks(), [] );
		const creative = read( blocks );
		creative.images = useSelect( ( select ) => mediaOf( select, creative.fields ), [ creative.fields.img, creative.fields.icon ] );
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
			{ name: 'flight-creative', title: __( 'Format', 'freewp-flight' ), className: 'flight-creative-panel' },
			el( 'p', { 'data-flight-kind': creative.kind }, kind ),
			settings.inUse ? el( 'p', { 'data-flight-in-use': '' }, settings.inUse ) : null,
			found.length
				? el( 'ul', { 'data-flight-panel-problems': '' }, found.map( ( problem ) => el( 'li', { key: problem }, problem ) ) )
				: el( 'p', { 'data-flight-panel-problems': '' }, __( 'No problems.', 'freewp-flight' ) )
		);
	}

	registerPlugin( 'flight-creative', { render: CreativePanel } );
}( window.wp, window.flightCreative ) );
