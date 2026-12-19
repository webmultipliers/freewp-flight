/**
 * The Preview link panel on a creative's edit screen.
 *
 * Makes a link a sponsor can open to see the creative in place before it
 * goes live, shows it once to copy, and turns it off. It runs Flight's own
 * abilities (freewp-flight/create-preview-link and revoke-preview-link)
 * through the REST API, so the editor, programs and the MCP connector all
 * do it the same way. The link itself is never stored: making a new one
 * turns the old one off.
 *
 * Plain JavaScript on WordPress's own packages: no build step.
 */
( function ( wp, settings ) {
	const { __, _n, sprintf } = wp.i18n;
	const { createElement: el, useState } = wp.element;
	const { useSelect } = wp.data;
	const { registerPlugin } = wp.plugins;
	const { PluginDocumentSettingPanel } = wp.editor;
	const { Button, TextControl, Notice } = wp.components;
	const apiFetch = wp.apiFetch;
	const { dateI18n, getSettings } = wp.date;

	const run = ( name, id ) =>
		apiFetch( {
			path: `/wp-abilities/v1/abilities/freewp-flight/${ name }/run`,
			method: 'POST',
			data: { input: { id } },
		} );

	const when = ( expires ) => dateI18n( getSettings().formats.date, expires * 1000 );

	function PreviewPanel() {
		const id = useSelect( ( select ) => select( 'core/editor' ).getCurrentPostId(), [] );
		const saved = useSelect( ( select ) => ! select( 'core/editor' ).isEditedPostNew(), [] );
		const [ link, setLink ] = useState( { state: settings.state, expires: settings.expires, url: '' } );
		const [ busy, setBusy ] = useState( false );
		const [ problem, setProblem ] = useState( '' );
		const [ copied, setCopied ] = useState( false );

		const act = ( name ) => {
			setBusy( true );
			setProblem( '' );
			setCopied( false );
			run( name, id )
				.then( ( result ) =>
					setLink(
						'create-preview-link' === name
							? { state: 'active', expires: result.expires, url: result.url }
							: { state: 'none', expires: 0, url: '' }
					)
				)
				.catch( ( error ) => setProblem( error.message || __( 'That didn’t work. Try again.', 'freewp-flight' ) ) )
				.finally( () => setBusy( false ) );
		};

		const copy = () => {
			navigator.clipboard?.writeText( link.url ).then( () => setCopied( true ) );
		};

		let status;
		if ( 'active' === link.state ) {
			/* translators: %s: the date the link stops working. */
			status = sprintf( __( 'A preview link works until %s.', 'freewp-flight' ), when( link.expires ) );
		} else if ( 'expired' === link.state ) {
			/* translators: %s: the date the link stopped working. */
			status = sprintf( __( 'The preview link expired on %s.', 'freewp-flight' ), when( link.expires ) );
		} else {
			status = __( 'No preview link.', 'freewp-flight' );
		}

		return el(
			PluginDocumentSettingPanel,
			{ name: 'flight-preview', title: __( 'Preview link', 'freewp-flight' ), className: 'flight-preview-panel' },
			el( 'p', { 'data-flight-preview-state': link.state }, status ),
			link.url &&
				el(
					'div',
					null,
					el( TextControl, {
						label: __( 'Send this to the sponsor', 'freewp-flight' ),
						help: __( 'Shown only now. Making a new link turns this one off.', 'freewp-flight' ),
						value: link.url,
						readOnly: true,
						onChange: () => {},
						onFocus: ( event ) => event.target.select(),
						__nextHasNoMarginBottom: true,
					} ),
					el(
						Button,
						{ variant: 'secondary', onClick: copy, style: { marginTop: '8px' } },
						copied ? __( 'Copied', 'freewp-flight' ) : __( 'Copy link', 'freewp-flight' )
					)
				),
			problem && el( Notice, { status: 'error', isDismissible: false }, problem ),
			el(
				'p',
				null,
				el(
					Button,
					{ variant: 'primary', isBusy: busy, disabled: busy || ! saved, onClick: () => act( 'create-preview-link' ) },
					'none' === link.state ? __( 'Make a preview link', 'freewp-flight' ) : __( 'Make a new link', 'freewp-flight' )
				),
				'active' === link.state &&
					el(
						Button,
						{ variant: 'tertiary', isDestructive: true, isBusy: busy, disabled: busy, onClick: () => act( 'revoke-preview-link' ), style: { marginLeft: '8px' } },
						__( 'Turn off', 'freewp-flight' )
					)
			),
			el(
				'p',
				{ className: 'description' },
				/* translators: %d: number of days. */
				sprintf(
					_n(
						'A link works for %d day, for drafts and future dates too. Nothing is counted when it is opened.',
						'A link works for %d days, for drafts and future dates too. Nothing is counted when it is opened.',
						settings.days,
						'freewp-flight'
					),
					settings.days
				)
			)
		);
	}

	registerPlugin( 'flight-preview', { render: PreviewPanel } );
} )( window.wp, window.flightPreview );
