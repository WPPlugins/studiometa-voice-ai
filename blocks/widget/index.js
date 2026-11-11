( function ( blocks, element, blockEditor, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;
	var useBlockProps = blockEditor.useBlockProps;

	blocks.registerBlockType( 'studiometa-voice-ai/widget', {
		edit: function () {
			var blockProps = useBlockProps( {
				style: {
					display: 'flex',
					alignItems: 'center',
					gap: '10px',
					padding: '16px',
					border: '1px dashed #8c8f94',
					borderRadius: '6px',
					background: '#f6f7f7',
				},
			} );

			return el(
				'div',
				blockProps,
				el( 'span', { style: { fontSize: '20px' } }, '🎙️' ),
				el(
					'span',
					null,
					__( 'StudioMeta Voice AI widget will appear here on the live page.', 'studiometa-voice-ai' )
				)
			);
		},
		save: function () {
			// Server-side render via render.php.
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n );
