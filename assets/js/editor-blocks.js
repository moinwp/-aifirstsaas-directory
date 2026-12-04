/**
 * Gutenberg editor registration for AIFirst directory blocks.
 *
 * All blocks are dynamic — the server renders the real HTML. In the
 * editor we show a <ServerSideRender> preview so the author sees the
 * real card, and a <TextControl> in the sidebar for the slug input.
 *
 * No JSX, no build step — createElement keeps this runnable as a
 * plain script enqueued through register_block_type.
 *
 * @since 0.8.9
 */
( function ( wp ) {
	if ( ! wp || ! wp.blocks || ! wp.element ) {
		return;
	}

	var el                   = wp.element.createElement;
	var registerBlockType    = wp.blocks.registerBlockType;
	var ServerSideRender     = ( wp.serverSideRender && wp.serverSideRender.default ) || wp.serverSideRender;
	var InspectorControls    = wp.blockEditor && wp.blockEditor.InspectorControls;
	var PanelBody            = wp.components && wp.components.PanelBody;
	var TextControl          = wp.components && wp.components.TextControl;
	var __                   = ( wp.i18n && wp.i18n.__ ) || function ( s ) { return s; };

	if ( ! ServerSideRender || ! InspectorControls || ! PanelBody || ! TextControl ) {
		return;
	}

	var ICON = 'screenoptions';

	function makeEditor( blockName, attrKey, controlLabel, controlHelp, placeholder ) {
		return function ( props ) {
			var value = ( props.attributes && props.attributes[ attrKey ] ) || '';
			var inspector = el(
				InspectorControls,
				{ key: 'inspector' },
				el(
					PanelBody,
					{ title: __( 'Settings', 'aifirstsaas' ), initialOpen: true },
					el( TextControl, {
						label: controlLabel,
						help: controlHelp,
						value: value,
						placeholder: placeholder,
						onChange: function ( next ) {
							var patch = {};
							patch[ attrKey ] = next;
							props.setAttributes( patch );
						}
					} )
				)
			);

			var preview;
			if ( ! value ) {
				preview = el(
					'div',
					{ style: { padding: '14px', border: '1px dashed #c3c4c7', borderRadius: '8px', color: '#787c82', fontSize: '13px', textAlign: 'center' } },
					controlHelp || __( 'Enter a slug in the sidebar to preview.', 'aifirstsaas' )
				);
			} else {
				preview = el( ServerSideRender, {
					block: blockName,
					attributes: props.attributes
				} );
			}

			return [ inspector, el( 'div', { key: 'preview' }, preview ) ];
		};
	}

	registerBlockType( 'aifirst/tool-card', {
		title:       __( 'AI First — Tool Card', 'aifirstsaas' ),
		description: __( 'Inline tool card: logo, name, category, score, free-AI, view link.', 'aifirstsaas' ),
		icon:        ICON,
		category:    'widgets',
		keywords:    [ 'aifirst', 'tool', 'directory' ],
		supports:    { html: false, align: false, customClassName: false },
		attributes:  { tool: { type: 'string', default: '' } },
		edit:        makeEditor(
			'aifirst/tool-card',
			'tool',
			__( 'Tool slug', 'aifirstsaas' ),
			__( 'The tool_id slug — same as the one in the tool\'s URL.', 'aifirstsaas' ),
			'jasper'
		),
		save: function () { return null; }
	} );

	registerBlockType( 'aifirst/tool-comparison', {
		title:       __( 'AI First — Tool Comparison', 'aifirstsaas' ),
		description: __( 'Inline side-by-side comparison of 2–4 tools.', 'aifirstsaas' ),
		icon:        'editor-table',
		category:    'widgets',
		keywords:    [ 'aifirst', 'compare', 'versus' ],
		supports:    { html: false, align: false, customClassName: false },
		attributes:  { tools: { type: 'string', default: '' } },
		edit:        makeEditor(
			'aifirst/tool-comparison',
			'tools',
			__( 'Tool slugs', 'aifirstsaas' ),
			__( 'Comma-separated tool_id slugs (2–4).', 'aifirstsaas' ),
			'jasper, grammarly, writer'
		),
		save: function () { return null; }
	} );

	registerBlockType( 'aifirst/category-highlight', {
		title:       __( 'AI First — Category Highlight', 'aifirstsaas' ),
		description: __( 'Category name, counts, average maturity, and top 3 tools.', 'aifirstsaas' ),
		icon:        'category',
		category:    'widgets',
		keywords:    [ 'aifirst', 'category', 'directory' ],
		supports:    { html: false, align: false, customClassName: false },
		attributes:  { category: { type: 'string', default: '' } },
		edit:        makeEditor(
			'aifirst/category-highlight',
			'category',
			__( 'Category slug', 'aifirstsaas' ),
			__( 'The aifirst_category term slug.', 'aifirstsaas' ),
			'writing'
		),
		save: function () { return null; }
	} );

	registerBlockType( 'aifirst/maturity-badge', {
		title:       __( 'AI First — Maturity Badge', 'aifirstsaas' ),
		description: __( 'Compact inline badge with a tool\'s maturity score.', 'aifirstsaas' ),
		icon:        'awards',
		category:    'widgets',
		keywords:    [ 'aifirst', 'maturity', 'badge' ],
		supports:    { html: false, align: false, customClassName: false },
		attributes:  { tool: { type: 'string', default: '' } },
		edit:        makeEditor(
			'aifirst/maturity-badge',
			'tool',
			__( 'Tool slug', 'aifirstsaas' ),
			__( 'The tool_id slug — same as the one in the tool\'s URL.', 'aifirstsaas' ),
			'jasper'
		),
		save: function () { return null; }
	} );
} )( window.wp );
