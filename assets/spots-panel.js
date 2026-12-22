/**
 * The Sponsored zones panel in a post's sidebar: one switch that keeps the
 * zones Flight puts in by itself off this page. Saved with the post.
 *
 * Plain JavaScript on WordPress's own packages: no build step.
 */
( function ( wp ) {
	const { __ } = wp.i18n;
	const { createElement: el } = wp.element;
	const { useSelect, useDispatch } = wp.data;
	const { registerPlugin } = wp.plugins;
	const { PluginDocumentSettingPanel } = wp.editor;
	const { ToggleControl } = wp.components;
	const FIELD = 'flight_spots_off';

	function SpotsPanel() {
		const off = useSelect( ( select ) => select( 'core/editor' ).getEditedPostAttribute( FIELD ), [] );
		const { editPost } = useDispatch( 'core/editor' );
		if ( undefined === off ) {
			return null;
		}

		return el(
			PluginDocumentSettingPanel,
			{ name: 'flight-spots', title: __( 'Sponsored zones', 'freewp-flight' ), className: 'flight-spots-panel' },
			el( ToggleControl, {
				label: __( 'Keep them off this page', 'freewp-flight' ),
				help: __( 'Zones you place yourself with a block or shortcode still show.', 'freewp-flight' ),
				checked: true === off,
				onChange: ( value ) => editPost( { [ FIELD ]: value } ),
				__nextHasNoMarginBottom: true,
			} )
		);
	}

	registerPlugin( 'flight-spots', { render: SpotsPanel } );
} )( window.wp );
