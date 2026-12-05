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

	var ICON     = 'screenoptions';
	var CATEGORY = 'aifirst';
	var ToggleControl = wp.components && wp.components.ToggleControl;
	var SelectControl = wp.components && wp.components.SelectControl;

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

	/**
	 * Editor factory that accepts multiple sidebar controls.
	 * `controls` is an array of descriptors:
	 *   { type: 'text', key, label, help, placeholder }
	 *   { type: 'toggle', key, label, help }
	 *   { type: 'select', key, label, help, options:[{label,value}] }
	 *   { type: 'number', key, label, help, min }
	 * `primaryKey` is the attribute whose emptiness suppresses the
	 * ServerSideRender preview (so the author sees a hint, not a spin).
	 *
	 * @since 0.8.11
	 */
	function makeEditorMulti( blockName, controls, primaryKey, emptyHint ) {
		return function ( props ) {
			var primaryVal = ( props.attributes && props.attributes[ primaryKey ] );
			var attrs      = props.attributes || {};
			var fields     = controls.map( function ( c ) {
				var val = attrs[ c.key ];
				if ( 'toggle' === c.type && ToggleControl ) {
					return el( ToggleControl, {
						key:      c.key,
						label:    c.label,
						help:     c.help,
						checked:  !! val,
						onChange: function ( next ) {
							var patch = {}; patch[ c.key ] = !! next; props.setAttributes( patch );
						}
					} );
				}
				if ( 'select' === c.type && SelectControl ) {
					return el( SelectControl, {
						key:      c.key,
						label:    c.label,
						help:     c.help,
						value:    ( val || '' ),
						options:  c.options,
						onChange: function ( next ) {
							var patch = {}; patch[ c.key ] = next; props.setAttributes( patch );
						}
					} );
				}
				if ( 'number' === c.type ) {
					return el( TextControl, {
						key:      c.key,
						label:    c.label,
						help:     c.help,
						type:     'number',
						value:    ( val === undefined || val === null ) ? '' : String( val ),
						onChange: function ( next ) {
							var n = parseInt( next, 10 );
							var patch = {}; patch[ c.key ] = isNaN( n ) ? 0 : n; props.setAttributes( patch );
						}
					} );
				}
				return el( TextControl, {
					key:         c.key,
					label:       c.label,
					help:        c.help,
					placeholder: c.placeholder,
					value:       ( val || '' ),
					onChange:    function ( next ) {
						var patch = {}; patch[ c.key ] = next; props.setAttributes( patch );
					}
				} );
			} );

			var inspector = el(
				InspectorControls,
				{ key: 'inspector' },
				el( PanelBody, { title: __( 'Settings', 'aifirstsaas' ), initialOpen: true }, fields )
			);

			var preview;
			if ( ! primaryVal ) {
				preview = el(
					'div',
					{ style: { padding: '14px', border: '1px dashed #c3c4c7', borderRadius: '8px', color: '#787c82', fontSize: '13px', textAlign: 'center' } },
					emptyHint || __( 'Enter a slug in the sidebar to preview.', 'aifirstsaas' )
				);
			} else {
				preview = el( ServerSideRender, { block: blockName, attributes: props.attributes } );
			}
			return [ inspector, el( 'div', { key: 'preview' }, preview ) ];
		};
	}

	registerBlockType( 'aifirst/tool-card', {
		title:       __( 'AI First — Tool Card', 'aifirstsaas' ),
		description: __( 'Inline tool card: logo, name, category, score, free-AI, view link.', 'aifirstsaas' ),
		icon:        ICON,
		category:    CATEGORY,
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
		category:    CATEGORY,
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
		category:    CATEGORY,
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
		category:    CATEGORY,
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

	// ---------------------------------------------------------------
	// Session 7.11 — six inline comparison blocks (0.8.11)
	// ---------------------------------------------------------------

	registerBlockType( 'aifirst/feature-comparison', {
		title:       __( 'AI First — Feature Comparison', 'aifirstsaas' ),
		description: __( 'Side-by-side feature matrix for 2–4 tools, with status pills.', 'aifirstsaas' ),
		icon:        'editor-table',
		category:    CATEGORY,
		keywords:    [ 'aifirst', 'features', 'compare' ],
		supports:    { html: false, align: false, customClassName: false },
		attributes:  {
			tools:        { type: 'string',  default: '' },
			show_plans:   { type: 'boolean', default: true },
			max_features: { type: 'number',  default: 0 }
		},
		edit: makeEditorMulti(
			'aifirst/feature-comparison',
			[
				{ type: 'text',   key: 'tools',        label: __( 'Tool slugs (2–4, comma separated)', 'aifirstsaas' ), placeholder: 'brevo, drip' },
				{ type: 'toggle', key: 'show_plans',   label: __( 'Show plan tier alongside status', 'aifirstsaas' ) },
				{ type: 'number', key: 'max_features', label: __( 'Max features (0 = no cap)', 'aifirstsaas' ) }
			],
			'tools',
			__( 'Enter 2–4 tool slugs in the sidebar.', 'aifirstsaas' )
		),
		save: function () { return null; }
	} );

	registerBlockType( 'aifirst/price-comparison', {
		title:       __( 'AI First — Price Comparison', 'aifirstsaas' ),
		description: __( 'Stacked pricing cards for 2–4 tools with each plan\'s price and AI flag.', 'aifirstsaas' ),
		icon:        'money-alt',
		category:    CATEGORY,
		keywords:    [ 'aifirst', 'pricing', 'compare' ],
		supports:    { html: false, align: false, customClassName: false },
		attributes:  {
			tools:              { type: 'string',  default: '' },
			highlight_cheapest: { type: 'boolean', default: true },
			include_free:       { type: 'boolean', default: true }
		},
		edit: makeEditorMulti(
			'aifirst/price-comparison',
			[
				{ type: 'text',   key: 'tools',              label: __( 'Tool slugs (2–4, comma separated)', 'aifirstsaas' ), placeholder: 'brevo, drip' },
				{ type: 'toggle', key: 'highlight_cheapest', label: __( 'Highlight cheapest AI-enabled plan', 'aifirstsaas' ) },
				{ type: 'toggle', key: 'include_free',       label: __( 'Include free plans', 'aifirstsaas' ) }
			],
			'tools',
			__( 'Enter 2–4 tool slugs in the sidebar.', 'aifirstsaas' )
		),
		save: function () { return null; }
	} );

	registerBlockType( 'aifirst/feature-group', {
		title:       __( 'AI First — Features Group', 'aifirstsaas' ),
		description: __( 'Tools that have a given AI feature, or a custom set of tools.', 'aifirstsaas' ),
		icon:        'tag',
		category:    CATEGORY,
		keywords:    [ 'aifirst', 'feature', 'group' ],
		supports:    { html: false, align: false, customClassName: false },
		attributes:  {
			feature: { type: 'string', default: '' },
			tools:   { type: 'string', default: '' },
			limit:   { type: 'number', default: 10 },
			sort_by: { type: 'string', default: 'maturity' }
		},
		edit: function ( props ) {
			var attrs = props.attributes || {};
			var inspector = el(
				InspectorControls,
				{ key: 'inspector' },
				el( PanelBody, { title: __( 'Settings', 'aifirstsaas' ), initialOpen: true },
					el( TextControl, {
						label:       __( 'Feature slug (aifirst_feature term)', 'aifirstsaas' ),
						help:        __( 'Set this OR the tools list below.', 'aifirstsaas' ),
						value:       attrs.feature || '',
						placeholder: 'content-generation',
						onChange:    function ( v ) { props.setAttributes( { feature: v } ); }
					} ),
					el( TextControl, {
						label:       __( 'Tools (comma separated, instead of feature)', 'aifirstsaas' ),
						value:       attrs.tools || '',
						placeholder: 'brevo, drip, mailchimp',
						onChange:    function ( v ) { props.setAttributes( { tools: v } ); }
					} ),
					el( TextControl, {
						label:       __( 'Limit', 'aifirstsaas' ),
						type:        'number',
						value:       ( attrs.limit === undefined ) ? '10' : String( attrs.limit ),
						onChange:    function ( v ) { var n = parseInt( v, 10 ); props.setAttributes( { limit: isNaN( n ) ? 10 : n } ); }
					} ),
					SelectControl ? el( SelectControl, {
						label:    __( 'Sort by', 'aifirstsaas' ),
						value:    attrs.sort_by || 'maturity',
						options:  [
							{ label: __( 'AI maturity (default)', 'aifirstsaas' ), value: 'maturity' },
							{ label: __( 'Alphabetical', 'aifirstsaas' ),           value: 'alphabetical' }
						],
						onChange: function ( v ) { props.setAttributes( { sort_by: v } ); }
					} ) : null
				)
			);
			var preview;
			if ( ! attrs.feature && ! attrs.tools ) {
				preview = el( 'div', { style: { padding: '14px', border: '1px dashed #c3c4c7', borderRadius: '8px', color: '#787c82', fontSize: '13px', textAlign: 'center' } },
					__( 'Set either a feature slug or a tools list.', 'aifirstsaas' ) );
			} else {
				preview = el( ServerSideRender, { block: 'aifirst/feature-group', attributes: props.attributes } );
			}
			return [ inspector, el( 'div', { key: 'preview' }, preview ) ];
		},
		save: function () { return null; }
	} );

	registerBlockType( 'aifirst/sentiment', {
		title:       __( 'AI First — User Sentiment', 'aifirstsaas' ),
		description: __( 'Overall sentiment, source + review count, and 2–3 real reviewer quotes.', 'aifirstsaas' ),
		icon:        'format-quote',
		category:    CATEGORY,
		keywords:    [ 'aifirst', 'sentiment', 'reviews' ],
		supports:    { html: false, align: false, customClassName: false },
		attributes:  {
			tool:          { type: 'string', default: '' },
			quote_count:   { type: 'number', default: 3 },
			source_filter: { type: 'string', default: 'all' }
		},
		edit: makeEditorMulti(
			'aifirst/sentiment',
			[
				{ type: 'text',   key: 'tool',          label: __( 'Tool slug', 'aifirstsaas' ), placeholder: 'brevo' },
				{ type: 'number', key: 'quote_count',   label: __( 'Quote count (0 = none)', 'aifirstsaas' ) },
				{ type: 'select', key: 'source_filter', label: __( 'Source filter', 'aifirstsaas' ), options: [
					{ label: __( 'All sources', 'aifirstsaas' ), value: 'all' },
					{ label: 'Capterra', value: 'capterra' },
					{ label: 'G2',       value: 'g2' }
				] }
			],
			'tool',
			__( 'Enter a tool slug in the sidebar.', 'aifirstsaas' )
		),
		save: function () { return null; }
	} );

	registerBlockType( 'aifirst/use-case-comparison', {
		title:       __( 'AI First — Use Case Comparison', 'aifirstsaas' ),
		description: __( 'Side-by-side "best for" vs "can\'t do" for 2–4 tools.', 'aifirstsaas' ),
		icon:        'clipboard',
		category:    CATEGORY,
		keywords:    [ 'aifirst', 'use case', 'strengths' ],
		supports:    { html: false, align: false, customClassName: false },
		attributes:  { tools: { type: 'string', default: '' } },
		edit: makeEditor(
			'aifirst/use-case-comparison',
			'tools',
			__( 'Tool slugs (2–4, comma separated)', 'aifirstsaas' ),
			__( 'What each tool is best for, and what it can\'t do.', 'aifirstsaas' ),
			'brevo, drip'
		),
		save: function () { return null; }
	} );

	registerBlockType( 'aifirst/industries', {
		title:       __( 'AI First — Industries Comparison', 'aifirstsaas' ),
		description: __( 'Industries each tool supports, side by side.', 'aifirstsaas' ),
		icon:        'groups',
		category:    CATEGORY,
		keywords:    [ 'aifirst', 'industries' ],
		supports:    { html: false, align: false, customClassName: false },
		attributes:  {
			tools:             { type: 'string', default: '' },
			industries_filter: { type: 'string', default: '' }
		},
		edit: makeEditorMulti(
			'aifirst/industries',
			[
				{ type: 'text', key: 'tools',             label: __( 'Tool slugs (2–4, comma separated)', 'aifirstsaas' ), placeholder: 'brevo, drip, mailchimp' },
				{ type: 'text', key: 'industries_filter', label: __( 'Industry filter (optional, comma separated)', 'aifirstsaas' ), placeholder: 'SaaS, E-commerce' }
			],
			'tools',
			__( 'Enter 2–4 tool slugs in the sidebar.', 'aifirstsaas' )
		),
		save: function () { return null; }
	} );
} )( window.wp );
