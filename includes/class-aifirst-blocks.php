<?php
/**
 * Gutenberg blocks + shortcode equivalents for inline directory
 * content in blog posts.
 *
 * Registers four dynamic (server-rendered) blocks plus matching
 * shortcodes:
 *   - aifirst/tool-card        / [aifirst_tool tool="slug"]
 *   - aifirst/tool-comparison  / [aifirst_compare tools="a,b,c"]
 *   - aifirst/category-highlight / [aifirst_category category="slug"]
 *   - aifirst/maturity-badge   / [aifirst_maturity tool="slug"]
 *
 * Every block is rendered server-side on each request so an author's
 * post always reflects current directory data — the block attribute
 * only carries slugs; nothing is duplicated into post_content.
 *
 * @package AIFirst
 * @since   0.8.9
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Blocks.
 *
 * @since 0.8.9
 */
class AIFirst_Blocks {

	const BLOCK_NAMES = array(
		'aifirst/tool-card',
		'aifirst/tool-comparison',
		'aifirst/category-highlight',
		'aifirst/maturity-badge',
		// @since 0.8.11 — Session 7.11 inline comparison blocks.
		'aifirst/feature-comparison',
		'aifirst/price-comparison',
		'aifirst/feature-group',
		'aifirst/sentiment',
		'aifirst/use-case-comparison',
		'aifirst/industries',
	);

	/**
	 * Flag: public CSS already enqueued this request?
	 *
	 * @since 0.8.9
	 * @var bool
	 */
	protected static $css_enqueued = false;

	/**
	 * Register hooks.
	 *
	 * @since 0.8.9
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_action( 'init', array( $this, 'register_shortcodes' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_front_assets' ) );
		// @since 0.8.11 — custom inserter category so all plugin
		// blocks group together instead of scattering into "Widgets".
		add_filter( 'block_categories_all', array( $this, 'register_block_category' ), 10, 1 );
		// @since 0.8.11.1 — inject the public stylesheet INTO the
		// iframe canvas Gutenberg renders blocks inside, not just the
		// surrounding admin page. enqueue_block_editor_assets alone
		// doesn't reach the iframe in modern WP (>= 5.9); this filter
		// does.
		add_filter( 'block_editor_settings_all', array( $this, 'inject_editor_iframe_styles' ), 10, 1 );
		// @since 0.8.11.2 — fix persistent vertical gaps between
		// adjacent plugin blocks. Fires BEFORE wpautop (priority 10),
		// detects posts that carry any aifirst block, and removes
		// wpautop from the_content for THIS invocation. compact_html
		// already scrubs whitespace inside each render output; this
		// stops wpautop from wrapping the \n\n that lives between
		// consecutive block delimiters in post_content and
		// materialising as <p></p> gaps on the front end.
		add_filter( 'the_content', array( $this, 'maybe_disable_wpautop' ), 5 );
	}

	/**
	 * Strip empty <p></p> fillers that wpautop leaves between adjacent
	 * plugin blocks in post_content.
	 *
	 * Used as a `the_content` priority-5 shim: if the post has any
	 * plugin block, we remove wpautop from the filter chain for this
	 * call so the \n\n that lives between block delimiters doesn't get
	 * converted into empty paragraphs.
	 *
	 * @since 0.8.11.2
	 * @param string $content Post content.
	 * @return string
	 */
	public function maybe_disable_wpautop( $content ) {
		if ( is_admin() ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post ) {
			return $content;
		}
		if ( ! self::content_has_plugin_block( $post ) ) {
			return $content;
		}
		// Neutralise wpautop for this content pass. The remove is
		// scoped to this run: we re-add wpautop at priority 99 so the
		// filter chain returns to normal for later post renders in
		// the same request. If something has already removed wpautop
		// (compat plugin, theme), we respect that.
		if ( false !== has_filter( 'the_content', 'wpautop' ) ) {
			remove_filter( 'the_content', 'wpautop' );
			add_filter( 'the_content', array( __CLASS__, 'restore_wpautop' ), 99 );
		}
		return $content;
	}

	/**
	 * Re-add wpautop to the filter chain after our content run, so a
	 * subsequent post render in the same request behaves normally.
	 *
	 * @since 0.8.11.2
	 * @param string $content Post content.
	 * @return string
	 */
	public static function restore_wpautop( $content ) {
		if ( false === has_filter( 'the_content', 'wpautop' ) ) {
			add_filter( 'the_content', 'wpautop' );
		}
		remove_filter( 'the_content', array( __CLASS__, 'restore_wpautop' ), 99 );
		return $content;
	}

	/**
	 * True when the post contains any of our dynamic blocks.
	 *
	 * @since 0.8.11.2
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	protected static function content_has_plugin_block( $post ) {
		foreach ( self::BLOCK_NAMES as $name ) {
			if ( has_block( $name, $post ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Inject the plugin's public CSS into the Gutenberg iframe canvas
	 * so server-side block previews render with the same styling as
	 * the front end.
	 *
	 * @since 0.8.11.1
	 * @param array $settings Editor settings.
	 * @return array
	 */
	public function inject_editor_iframe_styles( $settings ) {
		static $css = null;
		if ( null === $css ) {
			$path = AIFIRST_PLUGIN_DIR . 'assets/css/public.css';
			// @phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$css = is_readable( $path ) ? (string) file_get_contents( $path ) : '';
		}
		if ( '' === $css ) {
			return $settings;
		}
		if ( ! isset( $settings['styles'] ) || ! is_array( $settings['styles'] ) ) {
			$settings['styles'] = array();
		}
		$settings['styles'][] = array(
			'css'            => $css,
			'__unstableType' => 'plugin',
		);
		return $settings;
	}

	/**
	 * Add an "AI First" category to the block inserter.
	 *
	 * @since 0.8.11
	 * @param array $categories Existing categories.
	 * @return array
	 */
	public function register_block_category( $categories ) {
		if ( ! is_array( $categories ) ) {
			return $categories;
		}
		foreach ( $categories as $cat ) {
			if ( isset( $cat['slug'] ) && 'aifirst' === $cat['slug'] ) {
				return $categories;
			}
		}
		array_unshift(
			$categories,
			array(
				'slug'  => 'aifirst',
				'title' => __( 'AI First', 'aifirstsaas' ),
				'icon'  => 'screenoptions',
			)
		);
		return $categories;
	}

	/**
	 * Register the four dynamic blocks with their render callbacks.
	 *
	 * @since 0.8.9
	 * @return void
	 */
	public function register_blocks() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		register_block_type(
			'aifirst/tool-card',
			array(
				'api_version'     => 2,
				'attributes'      => array(
					'tool' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'render_callback' => array( __CLASS__, 'render_tool_card_block' ),
			)
		);

		register_block_type(
			'aifirst/tool-comparison',
			array(
				'api_version'     => 2,
				'attributes'      => array(
					'tools' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'render_callback' => array( __CLASS__, 'render_tool_comparison_block' ),
			)
		);

		register_block_type(
			'aifirst/category-highlight',
			array(
				'api_version'     => 2,
				'attributes'      => array(
					'category' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'render_callback' => array( __CLASS__, 'render_category_highlight_block' ),
			)
		);

		register_block_type(
			'aifirst/maturity-badge',
			array(
				'api_version'     => 2,
				'attributes'      => array(
					'tool' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'render_callback' => array( __CLASS__, 'render_maturity_badge_block' ),
			)
		);

		// @since 0.8.11 — Session 7.11 inline comparison blocks.
		register_block_type(
			'aifirst/feature-comparison',
			array(
				'api_version'     => 2,
				'attributes'      => array(
					'tools'        => array( 'type' => 'string',  'default' => '' ),
					'show_plans'   => array( 'type' => 'boolean', 'default' => true ),
					'max_features' => array( 'type' => 'number',  'default' => 0 ),
				),
				'render_callback' => array( __CLASS__, 'render_feature_comparison_block' ),
			)
		);

		register_block_type(
			'aifirst/price-comparison',
			array(
				'api_version'     => 2,
				'attributes'      => array(
					'tools'              => array( 'type' => 'string',  'default' => '' ),
					'highlight_cheapest' => array( 'type' => 'boolean', 'default' => true ),
					'include_free'       => array( 'type' => 'boolean', 'default' => true ),
				),
				'render_callback' => array( __CLASS__, 'render_price_comparison_block' ),
			)
		);

		register_block_type(
			'aifirst/feature-group',
			array(
				'api_version'     => 2,
				'attributes'      => array(
					'feature' => array( 'type' => 'string', 'default' => '' ),
					'tools'   => array( 'type' => 'string', 'default' => '' ),
					'limit'   => array( 'type' => 'number', 'default' => 10 ),
					'sort_by' => array( 'type' => 'string', 'default' => 'maturity' ),
				),
				'render_callback' => array( __CLASS__, 'render_feature_group_block' ),
			)
		);

		register_block_type(
			'aifirst/sentiment',
			array(
				'api_version'     => 2,
				'attributes'      => array(
					'tool'          => array( 'type' => 'string', 'default' => '' ),
					'quote_count'   => array( 'type' => 'number', 'default' => 3 ),
					'source_filter' => array( 'type' => 'string', 'default' => 'all' ),
				),
				'render_callback' => array( __CLASS__, 'render_sentiment_block' ),
			)
		);

		register_block_type(
			'aifirst/use-case-comparison',
			array(
				'api_version'     => 2,
				'attributes'      => array(
					'tools' => array( 'type' => 'string', 'default' => '' ),
				),
				'render_callback' => array( __CLASS__, 'render_use_case_comparison_block' ),
			)
		);

		register_block_type(
			'aifirst/industries',
			array(
				'api_version'     => 2,
				'attributes'      => array(
					'tools'             => array( 'type' => 'string', 'default' => '' ),
					'industries_filter' => array( 'type' => 'string', 'default' => '' ),
				),
				'render_callback' => array( __CLASS__, 'render_industries_block' ),
			)
		);
	}

	/**
	 * Register the shortcode equivalents.
	 *
	 * @since 0.8.9
	 * @return void
	 */
	public function register_shortcodes() {
		add_shortcode( 'aifirst_tool',     array( __CLASS__, 'shortcode_tool_card' ) );
		add_shortcode( 'aifirst_compare',  array( __CLASS__, 'shortcode_tool_comparison' ) );
		add_shortcode( 'aifirst_category', array( __CLASS__, 'shortcode_category_highlight' ) );
		add_shortcode( 'aifirst_maturity', array( __CLASS__, 'shortcode_maturity_badge' ) );
		// @since 0.8.11 — Session 7.11 shortcodes.
		add_shortcode( 'aifirst_feature_comparison',  array( __CLASS__, 'shortcode_feature_comparison' ) );
		add_shortcode( 'aifirst_price_comparison',    array( __CLASS__, 'shortcode_price_comparison' ) );
		add_shortcode( 'aifirst_feature_group',       array( __CLASS__, 'shortcode_feature_group' ) );
		add_shortcode( 'aifirst_sentiment',           array( __CLASS__, 'shortcode_sentiment' ) );
		add_shortcode( 'aifirst_use_case_comparison', array( __CLASS__, 'shortcode_use_case_comparison' ) );
		add_shortcode( 'aifirst_industries',          array( __CLASS__, 'shortcode_industries' ) );
	}

	/**
	 * Enqueue the editor-side registration script.
	 *
	 * @since 0.8.9
	 * @return void
	 */
	public function enqueue_editor_assets() {
		wp_enqueue_script(
			'aifirst-blocks-editor',
			AIFIRST_PLUGIN_URL . 'assets/js/editor-blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			AIFIRST_VERSION,
			true
		);
		wp_enqueue_style(
			'aifirst-public',
			AIFIRST_PLUGIN_URL . 'assets/css/public.css',
			array(),
			AIFIRST_VERSION
		);
	}

	/**
	 * Enqueue public CSS on the front end when any of the plugin's
	 * blocks is present in the current content. Shortcode callers call
	 * ensure_front_assets() directly at render time to cover the
	 * shortcode path.
	 *
	 * @since 0.8.9
	 * @return void
	 */
	public function maybe_enqueue_front_assets() {
		if ( is_admin() ) {
			return;
		}
		$post = get_post();
		if ( ! $post ) {
			return;
		}
		foreach ( self::BLOCK_NAMES as $name ) {
			if ( has_block( $name, $post ) ) {
				self::ensure_front_assets();
				return;
			}
		}
	}

	/**
	 * Idempotent enqueue of the public CSS for shortcode render paths.
	 *
	 * @since 0.8.9
	 * @return void
	 */
	public static function ensure_front_assets() {
		if ( self::$css_enqueued ) {
			return;
		}
		wp_enqueue_style(
			'aifirst-public',
			AIFIRST_PLUGIN_URL . 'assets/css/public.css',
			array(),
			AIFIRST_VERSION
		);
		self::$css_enqueued = true;
	}

	// ---------------------------------------------------------------
	// Render callbacks (blocks)
	// ---------------------------------------------------------------

	/**
	 * Tool Card block.
	 *
	 * @since 0.8.9
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_tool_card_block( $attributes ) {
		$slug = isset( $attributes['tool'] ) ? sanitize_title( (string) $attributes['tool'] ) : '';
		return self::render_tool_card( $slug );
	}

	/**
	 * Tool Comparison block.
	 *
	 * @since 0.8.9
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_tool_comparison_block( $attributes ) {
		$raw = isset( $attributes['tools'] ) ? (string) $attributes['tools'] : '';
		return self::render_tool_comparison( self::parse_slug_list( $raw ) );
	}

	/**
	 * Category Highlight block.
	 *
	 * @since 0.8.9
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_category_highlight_block( $attributes ) {
		$slug = isset( $attributes['category'] ) ? sanitize_title( (string) $attributes['category'] ) : '';
		return self::render_category_highlight( $slug );
	}

	/**
	 * Maturity Badge block.
	 *
	 * @since 0.8.9
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_maturity_badge_block( $attributes ) {
		$slug = isset( $attributes['tool'] ) ? sanitize_title( (string) $attributes['tool'] ) : '';
		return self::render_maturity_badge( $slug );
	}

	// ---------------------------------------------------------------
	// Shortcode callbacks
	// ---------------------------------------------------------------

	/**
	 * [aifirst_tool tool="slug"]
	 *
	 * @since 0.8.9
	 * @param array $atts Shortcode atts.
	 * @return string
	 */
	public static function shortcode_tool_card( $atts ) {
		$atts = shortcode_atts( array( 'tool' => '' ), $atts, 'aifirst_tool' );
		return self::render_tool_card( sanitize_title( (string) $atts['tool'] ) );
	}

	/**
	 * [aifirst_compare tools="a,b,c"]
	 *
	 * @since 0.8.9
	 * @param array $atts Shortcode atts.
	 * @return string
	 */
	public static function shortcode_tool_comparison( $atts ) {
		$atts = shortcode_atts( array( 'tools' => '' ), $atts, 'aifirst_compare' );
		return self::render_tool_comparison( self::parse_slug_list( (string) $atts['tools'] ) );
	}

	/**
	 * [aifirst_category category="slug"]
	 *
	 * @since 0.8.9
	 * @param array $atts Shortcode atts.
	 * @return string
	 */
	public static function shortcode_category_highlight( $atts ) {
		$atts = shortcode_atts( array( 'category' => '' ), $atts, 'aifirst_category' );
		return self::render_category_highlight( sanitize_title( (string) $atts['category'] ) );
	}

	/**
	 * [aifirst_maturity tool="slug"]
	 *
	 * @since 0.8.9
	 * @param array $atts Shortcode atts.
	 * @return string
	 */
	public static function shortcode_maturity_badge( $atts ) {
		$atts = shortcode_atts( array( 'tool' => '' ), $atts, 'aifirst_maturity' );
		return self::render_maturity_badge( sanitize_title( (string) $atts['tool'] ) );
	}

	// ---------------------------------------------------------------
	// HTML renderers
	// ---------------------------------------------------------------

	/**
	 * Render a single tool card.
	 *
	 * @since 0.8.9
	 * @param string $slug tool_id slug.
	 * @return string
	 */
	public static function render_tool_card( $slug ) {
		if ( '' === $slug ) {
			return self::render_placeholder( __( 'Pick a tool slug to display a card.', 'aifirstsaas' ) );
		}

		$resolved = AIFirst_Query::stack_resolve_tool_ids( array( $slug ) );
		if ( empty( $resolved ) ) {
			return self::render_placeholder(
				sprintf( /* translators: %s: slug */ __( 'No published tool with slug "%s".', 'aifirstsaas' ), $slug )
			);
		}
		self::ensure_front_assets();

		$row       = reset( $resolved );
		$post_id   = (int) $row->post_id;
		$post      = get_post( $post_id );
		if ( ! $post ) {
			return self::render_placeholder(
				sprintf( /* translators: %s: slug */ __( 'No published tool with slug "%s".', 'aifirstsaas' ), $slug )
			);
		}

		$cats       = get_the_terms( $post_id, 'aifirst_category' );
		$cat        = ( $cats && ! is_wp_error( $cats ) && ! empty( $cats ) ) ? $cats[0] : null;
		$permalink  = get_permalink( $post );
		$title      = get_the_title( $post );

		ob_start();
		?>
		<div class="aifirst-shell aifirst-block aifirst-block--tool-card">
			<div class="aifirst-tool-card">
				<a class="aifirst-tool-card__link" href="<?php echo esc_url( $permalink ); ?>">
					<?php AIFirst_Components::avatar( $post_id, $row->initials, $row->avatar_color, 44 ); ?>
					<span class="aifirst-tool-card__body">
						<span class="aifirst-tool-card__title"><?php echo esc_html( $title ); ?></span>
						<span class="aifirst-tool-card__cat"><?php echo esc_html( $cat ? $cat->name : '' ); ?></span>
					</span>
					<span class="aifirst-tool-card__meta">
						<span class="aifirst-tool-card__score"><?php echo esc_html( (int) $row->ai_maturity_score ); ?>/10</span>
						<?php AIFirst_Components::maturity_bars( (int) $row->ai_maturity_score ); ?>
						<span class="aifirst-tool-card__freeai"><?php AIFirst_Components::free_ai_badge( (int) $row->ai_on_free_plan ); ?></span>
						<span class="aifirst-tool-card__view"><?php esc_html_e( 'View tool →', 'aifirstsaas' ); ?></span>
					</span>
				</a>
			</div>
		</div>
		<?php
		return self::compact_html( (string) ob_get_clean() );
	}

	/**
	 * Render the inline mini-comparison grid.
	 *
	 * @since 0.8.9
	 * @param string[] $slugs Resolved slug list (will be trimmed to 2–4).
	 * @return string
	 */
	public static function render_tool_comparison( array $slugs ) {
		$slugs = array_values( array_unique( array_filter( $slugs ) ) );
		if ( count( $slugs ) < 2 ) {
			return self::render_placeholder( __( 'Pick 2 to 4 tool slugs to compare.', 'aifirstsaas' ) );
		}
		if ( count( $slugs ) > 4 ) {
			$slugs = array_slice( $slugs, 0, 4 );
		}

		$resolved = AIFirst_Query::stack_resolve_tool_ids( $slugs );
		if ( count( $resolved ) < 2 ) {
			return self::render_placeholder( __( 'Not enough valid tool slugs — need at least 2 published tools.', 'aifirstsaas' ) );
		}
		self::ensure_front_assets();

		$cols = array();
		foreach ( $resolved as $post_id => $row ) {
			$post = get_post( (int) $post_id );
			if ( ! $post ) {
				continue;
			}
			$cols[] = array(
				'post' => $post,
				'meta' => $row,
			);
		}
		$count = count( $cols );
		if ( $count < 2 ) {
			return self::render_placeholder( __( 'Not enough valid tool slugs — need at least 2 published tools.', 'aifirstsaas' ) );
		}

		// Compare URL — canonical dash-vs via the router, so the block's
		// "View full comparison" link lands on the renderer directly
		// instead of the legacy slot URL that 301s.
		// @since 0.9.2
		$resolved_slugs = array();
		foreach ( $cols as $c ) {
			$resolved_slugs[] = (string) $c['meta']->tool_id;
		}
		$compare_url = class_exists( 'AIFirst_Compare_Router' )
			? AIFirst_Compare_Router::canonical_url( $resolved_slugs )
			: home_url( '/compare/' . implode( '/', array_map( 'rawurlencode', $resolved_slugs ) ) . '/' );
		if ( '' === $compare_url ) {
			$compare_url = home_url( '/compare/' );
		}

		$col_grid = 'grid-template-columns: 160px ' . str_repeat( '1fr ', $count ) . ';';

		ob_start();
		?>
		<div class="aifirst-shell aifirst-block aifirst-block--comparison">
			<div class="aifirst-cmp-scroll">
			<div class="aifirst-cmp aifirst-cmp--n<?php echo (int) $count; ?>" style="display:grid; <?php echo esc_attr( $col_grid ); ?> gap:0; overflow:hidden;">
				<div style="background:var(--aif-bg2); padding:10px; font-size:12px; color:var(--aif-sub); font-weight:600;"><?php esc_html_e( 'Metric', 'aifirstsaas' ); ?></div>
				<?php foreach ( $cols as $t ) : ?>
					<div style="background:var(--aif-bg2); padding:10px; font-weight:700; text-align:center;">
						<div style="display:flex; flex-direction:column; align-items:center; gap:6px;">
							<?php AIFirst_Components::avatar( (int) $t['post']->ID, $t['meta']->initials, $t['meta']->avatar_color, 36 ); ?>
							<a href="<?php echo esc_url( get_permalink( $t['post'] ) ); ?>" style="color:inherit; text-decoration:none;"><?php echo esc_html( $t['post']->post_title ); ?></a>
						</div>
					</div>
				<?php endforeach; ?>

				<?php
				$rows = array(
					array(
						'label' => __( 'AI Maturity', 'aifirstsaas' ),
						'cb'    => static function ( $t ) {
							return (int) $t['meta']->ai_maturity_score . '/10';
						},
					),
					array(
						'label' => __( 'Pricing model', 'aifirstsaas' ),
						'cb'    => static function ( $t ) {
							$v = isset( $t['meta']->pricing_model ) ? (string) $t['meta']->pricing_model : '';
							return '' === $v ? '—' : $v;
						},
					),
					array(
						'label' => __( 'AI type', 'aifirstsaas' ),
						'cb'    => static function ( $t ) {
							$v = isset( $t['meta']->ai_type ) ? (string) $t['meta']->ai_type : '';
							return '' === $v ? '—' : $v;
						},
					),
					array(
						'label' => __( 'Free AI', 'aifirstsaas' ),
						'cb'    => static function ( $t ) {
							$m = isset( $t['meta']->ai_on_free_plan ) ? (int) $t['meta']->ai_on_free_plan : 0;
							return 1 === $m ? __( 'Yes', 'aifirstsaas' ) : ( 2 === $m ? __( 'Add-on', 'aifirstsaas' ) : __( 'No', 'aifirstsaas' ) );
						},
					),
					array(
						'label' => __( 'Native / 3rd-party', 'aifirstsaas' ),
						'cb'    => static function ( $t ) {
							return (int) ( $t['meta']->native_ai_count ?? 0 ) . ' / ' . (int) ( $t['meta']->thirdparty_ai_count ?? 0 );
						},
					),
				);
				foreach ( $rows as $row ) : ?>
					<div style="padding:10px; border-top:1px solid var(--aif-border); font-size:12.5px; color:var(--aif-sub);"><?php echo esc_html( $row['label'] ); ?></div>
					<?php foreach ( $cols as $t ) : ?>
						<div style="padding:10px; border-top:1px solid var(--aif-border); text-align:center; font-size:13px;"><?php echo esc_html( (string) call_user_func( $row['cb'], $t ) ); ?></div>
					<?php endforeach; ?>
				<?php endforeach; ?>
			</div>
			</div>
			<p style="margin:10px 0 0; text-align:right;">
				<a class="aifirst-btn aifirst-btn--ghost" href="<?php echo esc_url( $compare_url ); ?>">
					<?php esc_html_e( 'Compare in full →', 'aifirstsaas' ); ?>
				</a>
			</p>
		</div>
		<?php
		return self::compact_html( (string) ob_get_clean() );
	}

	/**
	 * Category Highlight block.
	 *
	 * @since 0.8.9
	 * @param string $slug Category slug.
	 * @return string
	 */
	public static function render_category_highlight( $slug ) {
		if ( '' === $slug ) {
			return self::render_placeholder( __( 'Pick a category slug.', 'aifirstsaas' ) );
		}
		$term = get_term_by( 'slug', $slug, 'aifirst_category' );
		if ( ! $term || is_wp_error( $term ) ) {
			return self::render_placeholder(
				sprintf( /* translators: %s: slug */ __( 'No category with slug "%s".', 'aifirstsaas' ), $slug )
			);
		}
		self::ensure_front_assets();

		$stats = AIFirst_Query::category_stats( (int) $term->term_id );
		$top   = AIFirst_Query::leaderboard( array( 'category_id' => (int) $term->term_id, 'limit' => 3 ) );

		ob_start();
		?>
		<div class="aifirst-shell aifirst-block aifirst-block--category">
			<div style="border:1px solid var(--aif-border); border-radius:12px; padding:16px; background:var(--aif-bg);">
				<div style="display:flex; justify-content:space-between; align-items:baseline; gap:12px; flex-wrap:wrap;">
					<div>
						<p style="margin:0 0 4px; font-size:11px; letter-spacing:0.08em; text-transform:uppercase; color:var(--aif-sub);"><?php esc_html_e( 'Category highlight', 'aifirstsaas' ); ?></p>
						<a href="<?php echo esc_url( get_term_link( $term ) ); ?>" style="font-size:18px; font-weight:700; color:inherit; text-decoration:none;">
							<?php echo esc_html( $term->name ); ?>
						</a>
					</div>
					<div style="display:flex; gap:18px; font-size:12px;">
						<div><strong style="font-size:16px; color:var(--aif-fg);"><?php echo esc_html( (int) $stats['tool_count'] ); ?></strong><br /><span style="color:var(--aif-sub);"><?php esc_html_e( 'tools', 'aifirstsaas' ); ?></span></div>
						<div><strong style="font-size:16px; color:var(--aif-fg);"><?php echo esc_html( number_format_i18n( (float) $stats['avg_maturity'], 1 ) ); ?>/10</strong><br /><span style="color:var(--aif-sub);"><?php esc_html_e( 'avg maturity', 'aifirstsaas' ); ?></span></div>
					</div>
				</div>

				<?php if ( ! empty( $top ) ) : ?>
					<ol style="list-style:none; padding:0; margin:14px 0 0;">
						<?php foreach ( $top as $i => $t ) :
							$pid = (int) $t->post_id;
							$p   = get_post( $pid );
							if ( ! $p ) continue; ?>
							<li style="display:flex; align-items:center; gap:10px; padding:8px 0; border-top:1px solid var(--aif-border);">
								<span style="width:20px; text-align:right; font-size:12px; color:var(--aif-sub);"><?php echo esc_html( (string) ( $i + 1 ) ); ?>.</span>
								<?php AIFirst_Components::avatar( $pid, $t->initials, $t->avatar_color, 28 ); ?>
								<a href="<?php echo esc_url( get_permalink( $p ) ); ?>" style="flex:1 1 auto; color:inherit; text-decoration:none; font-weight:600;"><?php echo esc_html( $p->post_title ); ?></a>
								<span style="font-size:12.5px; color:var(--aif-sub);"><?php echo esc_html( (int) $t->ai_maturity_score ); ?>/10</span>
							</li>
						<?php endforeach; ?>
					</ol>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return self::compact_html( (string) ob_get_clean() );
	}

	/**
	 * Inline AI Maturity badge.
	 *
	 * @since 0.8.9
	 * @param string $slug tool_id slug.
	 * @return string
	 */
	public static function render_maturity_badge( $slug ) {
		if ( '' === $slug ) {
			return self::render_placeholder( __( 'Pick a tool slug.', 'aifirstsaas' ), 'inline' );
		}
		$resolved = AIFirst_Query::stack_resolve_tool_ids( array( $slug ) );
		if ( empty( $resolved ) ) {
			return self::render_placeholder(
				sprintf( /* translators: %s: slug */ __( 'No tool "%s".', 'aifirstsaas' ), $slug ),
				'inline'
			);
		}
		self::ensure_front_assets();

		$row       = reset( $resolved );
		$post_id   = (int) $row->post_id;
		$post      = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}

		ob_start();
		?>
		<span class="aifirst-shell aifirst-block aifirst-block--badge" style="display:inline-flex; align-items:center; gap:6px; padding:2px 10px; border:1px solid var(--aif-border); border-radius:999px; font-size:12.5px; line-height:1.6; vertical-align:middle;">
			<a href="<?php echo esc_url( get_permalink( $post ) ); ?>" style="color:inherit; text-decoration:none; font-weight:700;"><?php echo esc_html( $post->post_title ); ?></a>
			<span style="color:var(--aif-sub);"><?php echo esc_html( (int) $row->ai_maturity_score ); ?>/10</span>
			<?php AIFirst_Components::maturity_bars( (int) $row->ai_maturity_score ); ?>
		</span>
		<?php
		return self::compact_html( (string) ob_get_clean() );
	}

	// ---------------------------------------------------------------
	// Helpers
	// ---------------------------------------------------------------

	/**
	 * Collapse whitespace between tags in a rendered block fragment so
	 * `wpautop` (which runs after block rendering inside `the_content`)
	 * doesn't see blank lines and wrap them in empty `<p>` tags — the
	 * cause of the huge vertical gap under each block before 0.8.10.
	 *
	 * Safe for our output because none of the four blocks carry inline
	 * text whose layout depends on inter-tag whitespace; the only
	 * literal text sits inside leaf elements and is untouched.
	 *
	 * @since 0.8.10
	 * @param string $html Raw render-callback output.
	 * @return string
	 */
	protected static function compact_html( $html ) {
		$html = (string) $html;
		$html = preg_replace( '/>\s+</', '><', $html );
		return trim( (string) $html );
	}

	/**
	 * Parse a comma / whitespace list of slugs.
	 *
	 * @since 0.8.9
	 * @param string $raw Raw input.
	 * @return string[]
	 */
	protected static function parse_slug_list( $raw ) {
		$parts = preg_split( '/[,\s]+/', (string) $raw );
		$out   = array();
		foreach ( (array) $parts as $p ) {
			$s = sanitize_title( trim( (string) $p ) );
			if ( '' !== $s && ! in_array( $s, $out, true ) ) {
				$out[] = $s;
			}
		}
		return $out;
	}

	/**
	 * Render a muted placeholder (editor preview + front-end fall-back
	 * for missing / invalid slugs).
	 *
	 * @since 0.8.9
	 * @param string $message Message.
	 * @param string $style   'block' (default) or 'inline'.
	 * @return string
	 */
	protected static function render_placeholder( $message, $style = 'block' ) {
		// @since 0.8.11.1 — dropped the dashed-border pill in favour
		// of plain muted centered text. A bordered empty-state felt
		// heavier than a legitimate zero and visually competed with
		// the real blocks around it.
		if ( 'inline' === $style ) {
			return sprintf(
				'<span class="aifirst-block aifirst-block--placeholder" style="color:#9ca3af; font-size:12px;">%s</span>',
				esc_html( $message )
			);
		}
		return sprintf(
			'<p class="aifirst-block aifirst-block--placeholder" style="color:#9ca3af; font-size:13px; text-align:center; margin:12px 0;">%s</p>',
			esc_html( $message )
		);
	}

	// ===============================================================
	// Session 7.11 — six inline comparison blocks (0.8.11)
	// ===============================================================

	// --- Block render callbacks ---

	public static function render_feature_comparison_block( $attributes ) {
		return self::render_feature_comparison(
			self::parse_slug_list( (string) ( $attributes['tools'] ?? '' ) ),
			! empty( $attributes['show_plans'] ),
			(int) ( $attributes['max_features'] ?? 0 )
		);
	}

	public static function render_price_comparison_block( $attributes ) {
		return self::render_price_comparison(
			self::parse_slug_list( (string) ( $attributes['tools'] ?? '' ) ),
			! empty( $attributes['highlight_cheapest'] ),
			! isset( $attributes['include_free'] ) || ! empty( $attributes['include_free'] )
		);
	}

	public static function render_feature_group_block( $attributes ) {
		return self::render_feature_group(
			isset( $attributes['feature'] ) ? sanitize_title( (string) $attributes['feature'] ) : '',
			self::parse_slug_list( (string) ( $attributes['tools'] ?? '' ) ),
			max( 1, (int) ( $attributes['limit'] ?? 10 ) ),
			( ( $attributes['sort_by'] ?? '' ) === 'alphabetical' ) ? 'alphabetical' : 'maturity'
		);
	}

	public static function render_sentiment_block( $attributes ) {
		return self::render_sentiment(
			isset( $attributes['tool'] ) ? sanitize_title( (string) $attributes['tool'] ) : '',
			max( 0, (int) ( $attributes['quote_count'] ?? 3 ) ),
			sanitize_key( (string) ( $attributes['source_filter'] ?? 'all' ) )
		);
	}

	public static function render_use_case_comparison_block( $attributes ) {
		return self::render_use_case_comparison(
			self::parse_slug_list( (string) ( $attributes['tools'] ?? '' ) )
		);
	}

	public static function render_industries_block( $attributes ) {
		return self::render_industries(
			self::parse_slug_list( (string) ( $attributes['tools'] ?? '' ) ),
			self::parse_name_list( (string) ( $attributes['industries_filter'] ?? '' ) )
		);
	}

	// --- Shortcodes ---

	public static function shortcode_feature_comparison( $atts ) {
		$atts = shortcode_atts( array( 'tools' => '', 'show_plans' => 'true', 'max_features' => '0' ), $atts, 'aifirst_feature_comparison' );
		return self::render_feature_comparison(
			self::parse_slug_list( (string) $atts['tools'] ),
			self::truthy( $atts['show_plans'] ),
			(int) $atts['max_features']
		);
	}

	public static function shortcode_price_comparison( $atts ) {
		$atts = shortcode_atts( array( 'tools' => '', 'highlight_cheapest' => 'true', 'include_free' => 'true' ), $atts, 'aifirst_price_comparison' );
		return self::render_price_comparison(
			self::parse_slug_list( (string) $atts['tools'] ),
			self::truthy( $atts['highlight_cheapest'] ),
			self::truthy( $atts['include_free'] )
		);
	}

	public static function shortcode_feature_group( $atts ) {
		$atts = shortcode_atts( array( 'feature' => '', 'tools' => '', 'limit' => '10', 'sort_by' => 'maturity' ), $atts, 'aifirst_feature_group' );
		return self::render_feature_group(
			sanitize_title( (string) $atts['feature'] ),
			self::parse_slug_list( (string) $atts['tools'] ),
			max( 1, (int) $atts['limit'] ),
			( 'alphabetical' === $atts['sort_by'] ) ? 'alphabetical' : 'maturity'
		);
	}

	public static function shortcode_sentiment( $atts ) {
		$atts = shortcode_atts( array( 'tool' => '', 'quote_count' => '3', 'source_filter' => 'all' ), $atts, 'aifirst_sentiment' );
		return self::render_sentiment(
			sanitize_title( (string) $atts['tool'] ),
			max( 0, (int) $atts['quote_count'] ),
			sanitize_key( (string) $atts['source_filter'] )
		);
	}

	public static function shortcode_use_case_comparison( $atts ) {
		$atts = shortcode_atts( array( 'tools' => '' ), $atts, 'aifirst_use_case_comparison' );
		return self::render_use_case_comparison( self::parse_slug_list( (string) $atts['tools'] ) );
	}

	public static function shortcode_industries( $atts ) {
		$atts = shortcode_atts( array( 'tools' => '', 'industries_filter' => '' ), $atts, 'aifirst_industries' );
		return self::render_industries(
			self::parse_slug_list( (string) $atts['tools'] ),
			self::parse_name_list( (string) $atts['industries_filter'] )
		);
	}

	// --- Helpers ---

	/**
	 * Parse a comma-separated list of free-text names (not slugified).
	 *
	 * @since 0.8.11
	 * @param string $raw Raw input.
	 * @return string[]
	 */
	protected static function parse_name_list( $raw ) {
		$parts = preg_split( '/,/', (string) $raw );
		$out   = array();
		foreach ( (array) $parts as $p ) {
			$t = trim( (string) $p );
			if ( '' !== $t && ! in_array( $t, $out, true ) ) {
				$out[] = $t;
			}
		}
		return $out;
	}

	/**
	 * Shortcode-friendly boolean parser.
	 *
	 * @since 0.8.11
	 * @param string|bool|int $v Raw.
	 * @return bool
	 */
	protected static function truthy( $v ) {
		if ( is_bool( $v ) ) {
			return $v;
		}
		$s = strtolower( trim( (string) $v ) );
		return in_array( $s, array( '1', 'true', 'yes', 'on' ), true );
	}

	/**
	 * Resolve 2–4 slugs to meta rows + post objects. Silently drops
	 * unknown slugs. Returns an empty array when fewer than 2 remain.
	 *
	 * @since 0.8.11
	 * @param string[] $slugs Raw slugs.
	 * @param int      $min   Minimum survivors.
	 * @return array<int, array{post:WP_Post, meta:object}>
	 */
	protected static function resolve_tools( array $slugs, $min = 2 ) {
		$slugs = array_slice( array_values( array_unique( array_filter( $slugs ) ) ), 0, 4 );
		if ( count( $slugs ) < $min ) {
			return array();
		}
		$rows = self::cached_resolve( $slugs );
		$out  = array();
		foreach ( $rows as $post_id => $meta ) {
			$post = get_post( (int) $post_id );
			if ( $post ) {
				$out[] = array( 'post' => $post, 'meta' => $meta );
			}
		}
		return count( $out ) >= $min ? $out : array();
	}

	/**
	 * Request-scope cache around AIFirst_Query::stack_resolve_tool_ids.
	 *
	 * When several blocks on the same post reference overlapping sets
	 * of tools (editor preview + REST, or two blocks with shared
	 * slugs), each slug lookup previously hit the DB afresh. Now the
	 * per-slug row is cached for the request and re-combined for each
	 * call. Cache is invalidated only by request boundary; no
	 * transient, no option.
	 *
	 * @since 0.8.11.1
	 * @param string[] $slugs Lower-case slugs.
	 * @return array<int, object>
	 */
	protected static function cached_resolve( array $slugs ) {
		static $cache = array();
		$missing = array();
		foreach ( $slugs as $s ) {
			if ( ! array_key_exists( $s, $cache ) ) {
				$missing[] = $s;
			}
		}
		if ( ! empty( $missing ) ) {
			$fetched = AIFirst_Query::stack_resolve_tool_ids( $missing );
			$by_slug = array();
			foreach ( $fetched as $row ) {
				$by_slug[ (string) $row->tool_id ] = $row;
			}
			foreach ( $missing as $s ) {
				$cache[ $s ] = $by_slug[ $s ] ?? null;
			}
		}
		$out = array();
		foreach ( $slugs as $s ) {
			if ( ! empty( $cache[ $s ] ) ) {
				$out[ (int) $cache[ $s ]->post_id ] = $cache[ $s ];
			}
		}
		return $out;
	}

	/**
	 * Request-scope cache wrappers for the per-tool auxiliary queries
	 * each dynamic block issues. All the underlying tables are keyed
	 * by `tool_id`, so one call per tool per request is enough even
	 * when multiple blocks read the same data.
	 *
	 * @since 0.8.11.1
	 * @param string $kind 'features' | 'plans' | 'cannot_do' | 'industries' | 'sentiment' | 'quotes'
	 * @param string $slug tool_id slug.
	 * @return array
	 */
	protected static function cached_aux( $kind, $slug ) {
		static $cache = array();
		$key = $kind . ':' . $slug;
		if ( array_key_exists( $key, $cache ) ) {
			return $cache[ $key ];
		}
		switch ( $kind ) {
			case 'features':   $v = (array) AIFirst_Query::tool_features( $slug ); break;
			case 'plans':      $v = (array) AIFirst_Query::plans( $slug );         break;
			case 'cannot_do':  $v = (array) AIFirst_Query::cannot_do( $slug );     break;
			case 'industries': $v = (array) AIFirst_Query::industries( $slug );    break;
			case 'sentiment':  $v = (array) AIFirst_Query::sentiment( $slug );     break;
			case 'quotes':     $v = (array) AIFirst_Query::quotes( $slug );        break;
			default:           $v = array();
		}
		$cache[ $key ] = $v;
		return $v;
	}

	/**
	 * CSS color + label for a feature status pill.
	 *
	 * @since 0.8.11
	 * @param string $status Raw status.
	 * @return array{bg:string, fg:string, label:string}
	 */
	protected static function status_pill( $status ) {
		$s = strtolower( trim( (string) $status ) );
		switch ( $s ) {
			case 'stable':      return array( 'bg' => '#dcfce7', 'fg' => '#166534', 'label' => __( 'Stable', 'aifirstsaas' ) );
			case 'beta':        return array( 'bg' => '#dbeafe', 'fg' => '#1d4ed8', 'label' => __( 'Beta', 'aifirstsaas' ) );
			case 'alpha':       return array( 'bg' => '#fef3c7', 'fg' => '#92400e', 'label' => __( 'Alpha', 'aifirstsaas' ) );
			case 'deprecated':  return array( 'bg' => '#fee2e2', 'fg' => '#991b1b', 'label' => __( 'Deprecated', 'aifirstsaas' ) );
			case 'coming-soon':
			case 'coming_soon':
			case 'coming soon': return array( 'bg' => '#f3e8ff', 'fg' => '#6b21a8', 'label' => __( 'Coming soon', 'aifirstsaas' ) );
			default:            return array( 'bg' => '#f3f4f6', 'fg' => '#374151', 'label' => '' === $s ? '—' : (string) $status );
		}
	}

	// --- HTML renderers ---

	/**
	 * Feature Comparison Table.
	 *
	 * @since 0.8.11
	 */
	public static function render_feature_comparison( array $slugs, $show_plans, $max_features ) {
		$cols = self::resolve_tools( $slugs );
		if ( empty( $cols ) ) {
			return self::render_placeholder( __( 'Pick 2 to 4 tool slugs for a feature comparison.', 'aifirstsaas' ) );
		}
		self::ensure_front_assets();

		// Collect union of features keyed by slug → display name.
		$union        = array();
		$by_tool_feat = array(); // [tool_id][feature_slug] => row
		foreach ( $cols as $c ) {
			$tid  = (string) $c['meta']->tool_id;
			$feats = self::cached_aux( 'features', $tid );
			$by_tool_feat[ $tid ] = array();
			foreach ( (array) $feats as $f ) {
				$slug = (string) $f->feature_slug;
				if ( '' === $slug ) {
					continue;
				}
				if ( ! isset( $union[ $slug ] ) || '' === $union[ $slug ] ) {
					$union[ $slug ] = (string) $f->feature_name;
				}
				$by_tool_feat[ $tid ][ $slug ] = $f;
			}
		}
		if ( empty( $union ) ) {
			return self::render_placeholder( __( 'No features catalogued on these tools yet.', 'aifirstsaas' ) );
		}
		asort( $union, SORT_FLAG_CASE | SORT_STRING );
		if ( $max_features > 0 && count( $union ) > $max_features ) {
			$union = array_slice( $union, 0, $max_features, true );
		}

		$col_count = count( $cols );
		$col_grid  = 'grid-template-columns: minmax(180px,1.4fr) ' . str_repeat( '1fr ', $col_count ) . ';';

		ob_start();
		?>
		<div class="aifirst-shell aifirst-block aifirst-block--feature-cmp">
			<div class="aifirst-cmp-scroll">
			<div class="aifirst-cmp aifirst-cmp--n<?php echo (int) $col_count; ?>" style="display:grid; <?php echo esc_attr( $col_grid ); ?> overflow:hidden;">
				<div class="aifirst-cmp__hd"><?php esc_html_e( 'Feature', 'aifirstsaas' ); ?></div>
				<?php foreach ( $cols as $c ) : ?>
					<div class="aifirst-cmp__hd aifirst-cmp__hd--tool">
						<?php AIFirst_Components::avatar( (int) $c['post']->ID, $c['meta']->initials, $c['meta']->avatar_color, 32 ); ?>
						<a href="<?php echo esc_url( get_permalink( $c['post'] ) ); ?>"><?php echo esc_html( $c['post']->post_title ); ?></a>
					</div>
				<?php endforeach; ?>
				<?php foreach ( $union as $fslug => $fname ) : ?>
					<div class="aifirst-cmp__rowlabel"><?php echo esc_html( $fname ); ?></div>
					<?php foreach ( $cols as $c ) :
						$tid = (string) $c['meta']->tool_id;
						$hit = $by_tool_feat[ $tid ][ $fslug ] ?? null; ?>
						<div class="aifirst-cmp__cell">
							<?php if ( $hit ) :
								$pill = self::status_pill( (string) $hit->status ); ?>
								<span class="aifirst-pill-status" style="background:<?php echo esc_attr( $pill['bg'] ); ?>; color:<?php echo esc_attr( $pill['fg'] ); ?>;"><?php echo esc_html( $pill['label'] ); ?></span>
								<?php if ( $show_plans && '' !== (string) $hit->plan ) : ?>
									<span class="aifirst-cmp__plan"><?php echo esc_html( (string) $hit->plan ); ?></span>
								<?php endif; ?>
							<?php else : ?>
								<span class="aifirst-cmp__miss">—</span>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				<?php endforeach; ?>
			</div>
			</div>
		</div>
		<?php
		return self::compact_html( (string) ob_get_clean() );
	}

	/**
	 * Price Comparison Table — stacked card per tool (readable on mobile).
	 *
	 * @since 0.8.11
	 */
	public static function render_price_comparison( array $slugs, $highlight_cheapest, $include_free ) {
		$cols = self::resolve_tools( $slugs );
		if ( empty( $cols ) ) {
			return self::render_placeholder( __( 'Pick 2 to 4 tool slugs for a price comparison.', 'aifirstsaas' ) );
		}
		self::ensure_front_assets();

		$rendered_any = false;
		ob_start();
		?>
		<div class="aifirst-shell aifirst-block aifirst-block--price-cmp">
			<div class="aifirst-price-grid">
				<?php foreach ( $cols as $c ) :
					$tid   = (string) $c['meta']->tool_id;
					$plans = self::cached_aux( 'plans', $tid );
					if ( ! $include_free ) {
						$plans = array_values( array_filter( $plans, static function ( $p ) { return empty( $p->is_free ); } ) );
					}
					if ( empty( $plans ) ) {
						continue;
					}
					$rendered_any = true;
					$cheapest_id  = 0;
					if ( $highlight_cheapest ) {
						$min = null;
						foreach ( $plans as $p ) {
							// Cheapest AI-enabled plan = lowest monthly price among non-null prices.
							// Treat null/empty price as "not a candidate" (enterprise / custom).
							if ( null === $p->price_usd_monthly ) continue;
							$price = (float) $p->price_usd_monthly;
							if ( null === $min || $price < $min ) {
								$min         = $price;
								$cheapest_id = (int) $p->plan_id;
							}
						}
					}
					?>
					<div class="aifirst-price-card">
						<div class="aifirst-price-card__hd">
							<?php AIFirst_Components::avatar( (int) $c['post']->ID, $c['meta']->initials, $c['meta']->avatar_color, 36 ); ?>
							<a href="<?php echo esc_url( get_permalink( $c['post'] ) ); ?>"><?php echo esc_html( $c['post']->post_title ); ?></a>
						</div>
						<ul class="aifirst-price-card__plans">
							<?php foreach ( $plans as $p ) :
								$is_cheap = ( (int) $p->plan_id === $cheapest_id );
								$price    = ( null !== $p->price_usd_monthly ) ? '$' . number_format_i18n( (float) $p->price_usd_monthly, 2 ) : __( 'Custom', 'aifirstsaas' );
								$cycle    = (string) $p->billing_cycle;
								// We don't store a per-plan AI flag directly; the signal
								// is `ai_on_free_plan` on tool_meta (for the free tier)
								// and ai_type for everything else. Free plan rows show
								// the explicit flag; paid rows default to Yes when the
								// tool's ai_type is non-empty, letting authors set the
								// right value by maintaining ai_on_free_plan accurately.
								$ai_yes = empty( $p->is_free )
									? ( '' !== (string) $c['meta']->ai_type )
									: 1 === (int) $c['meta']->ai_on_free_plan;
								?>
								<li class="aifirst-price-card__plan<?php echo $is_cheap ? ' is-cheapest' : ''; ?>">
									<span class="aifirst-price-card__name"><?php echo esc_html( (string) $p->plan_name ); ?></span>
									<span class="aifirst-price-card__price"><?php echo esc_html( $price ); ?><?php if ( '' !== $cycle && null !== $p->price_usd_monthly ) : ?><span class="aifirst-price-card__cycle">/<?php echo esc_html( $cycle ); ?></span><?php endif; ?></span>
									<span class="aifirst-price-card__ai<?php echo $ai_yes ? ' is-yes' : ' is-no'; ?>" title="<?php echo esc_attr( $ai_yes ? __( 'AI included', 'aifirstsaas' ) : __( 'No AI', 'aifirstsaas' ) ); ?>"><?php echo $ai_yes ? '✓' : '—'; ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
		if ( ! $rendered_any ) {
			return self::render_placeholder( __( 'No pricing plans catalogued on these tools yet.', 'aifirstsaas' ) );
		}
		return self::compact_html( (string) ob_get_clean() );
	}

	/**
	 * AI Features Group — either by feature slug or by explicit tool set.
	 *
	 * @since 0.8.11
	 */
	public static function render_feature_group( $feature_slug, array $tool_slugs, $limit, $sort_by ) {
		$feature_term = null;
		$items        = array(); // list of row objects, carrying tool meta + feat-plan/feat-status when known.

		if ( '' !== $feature_slug ) {
			$feature_term = get_term_by( 'slug', $feature_slug, 'aifirst_feature' );
			$rows         = (array) AIFirst_Query::tools_with_feature( $feature_slug );
			$items        = $rows;
		} elseif ( ! empty( $tool_slugs ) ) {
			$resolved = AIFirst_Query::stack_resolve_tool_ids( $tool_slugs );
			foreach ( $resolved as $r ) {
				$items[] = $r;
			}
		} else {
			return self::render_placeholder( __( 'Set either a feature slug or a tools list.', 'aifirstsaas' ) );
		}

		if ( empty( $items ) ) {
			return self::render_placeholder( __( 'No tools to display.', 'aifirstsaas' ) );
		}

		if ( 'alphabetical' === $sort_by ) {
			usort( $items, static function ( $a, $b ) {
				return strcasecmp( (string) ( $a->post_title ?? '' ), (string) ( $b->post_title ?? '' ) );
			} );
		}
		if ( $limit > 0 && count( $items ) > $limit ) {
			$items = array_slice( $items, 0, $limit );
		}
		self::ensure_front_assets();

		ob_start();
		?>
		<div class="aifirst-shell aifirst-block aifirst-block--feature-group">
			<?php if ( $feature_term && ! is_wp_error( $feature_term ) ) : ?>
				<div class="aifirst-feature-group__hd">
					<p class="aifirst-feature-group__eyebrow"><?php esc_html_e( 'Tools with this feature', 'aifirstsaas' ); ?></p>
					<a class="aifirst-feature-group__title" href="<?php echo esc_url( get_term_link( $feature_term ) ); ?>">
						<?php echo esc_html( $feature_term->name ); ?>
					</a>
				</div>
			<?php endif; ?>
			<ul class="aifirst-feature-group__list">
				<?php foreach ( $items as $row ) :
					$pid = (int) ( $row->post_id ?? 0 );
					if ( $pid <= 0 ) { continue; }
					$post = get_post( $pid );
					if ( ! $post ) { continue; }
					$cats   = get_the_terms( $pid, 'aifirst_category' );
					$cat    = ( $cats && ! is_wp_error( $cats ) && ! empty( $cats ) ) ? $cats[0] : null;
					$plan   = isset( $row->feat_plan )   ? (string) $row->feat_plan   : '';
					$status = isset( $row->feat_status ) ? (string) $row->feat_status : '';
					?>
					<li class="aifirst-feature-group__row">
						<?php AIFirst_Components::avatar( $pid, $row->initials ?? '', $row->avatar_color ?? '', 36 ); ?>
						<div class="aifirst-feature-group__body">
							<a class="aifirst-feature-group__name" href="<?php echo esc_url( get_permalink( $post ) ); ?>"><?php echo esc_html( $post->post_title ); ?></a>
							<?php if ( $cat ) : ?>
								<span class="aifirst-feature-group__cat"><?php echo esc_html( $cat->name ); ?></span>
							<?php endif; ?>
						</div>
						<div class="aifirst-feature-group__score"><?php echo esc_html( (int) ( $row->ai_maturity_score ?? 0 ) ); ?>/10</div>
						<?php if ( '' !== $status ) :
							$pill = self::status_pill( $status ); ?>
							<span class="aifirst-pill-status" style="background:<?php echo esc_attr( $pill['bg'] ); ?>; color:<?php echo esc_attr( $pill['fg'] ); ?>;"><?php echo esc_html( $pill['label'] ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $plan ) : ?>
							<span class="aifirst-feature-group__plan"><?php echo esc_html( $plan ); ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
		return self::compact_html( (string) ob_get_clean() );
	}

	/**
	 * User Sentiment Block.
	 *
	 * @since 0.8.11
	 */
	public static function render_sentiment( $slug, $quote_count, $source_filter ) {
		if ( '' === $slug ) {
			return self::render_placeholder( __( 'Pick a tool slug for sentiment.', 'aifirstsaas' ) );
		}
		$resolved = AIFirst_Query::stack_resolve_tool_ids( array( $slug ) );
		if ( empty( $resolved ) ) {
			return self::render_placeholder( __( 'No tools to display.', 'aifirstsaas' ) );
		}
		$meta_row = reset( $resolved );
		$post     = get_post( (int) $meta_row->post_id );
		if ( ! $post ) {
			return self::render_placeholder( __( 'No tools to display.', 'aifirstsaas' ) );
		}

		$sent = self::cached_aux( 'sentiment', $slug );
		if ( 'all' !== $source_filter && '' !== $source_filter ) {
			$sent = array_values( array_filter( $sent, static function ( $r ) use ( $source_filter ) {
				return strtolower( (string) $r->source ) === $source_filter;
			} ) );
		}

		$quotes = self::cached_aux( 'quotes', $slug );
		if ( $quote_count > 0 && count( $quotes ) > $quote_count ) {
			$quotes = array_slice( $quotes, 0, $quote_count );
		}

		if ( empty( $sent ) && empty( $quotes ) ) {
			return self::render_placeholder( __( 'No sentiment data catalogued for this tool yet.', 'aifirstsaas' ) );
		}
		self::ensure_front_assets();

		// Build an aggregate pos/neu/neg from the first sentiment row's
		// score (0.00–5.00). We don't store a three-way split in the
		// table, so map the score to a visual bar with a muted palette:
		// pos = (score/5)*100, neg = ((5-score)/5)*100, neutral = 0.
		$agg_pct = 0.0;
		$agg_src = '';
		$agg_cnt = 0;
		if ( ! empty( $sent ) ) {
			$first   = $sent[0];
			$agg_pct = ( null !== $first->score ) ? min( 100.0, max( 0.0, ( (float) $first->score / 5.0 ) * 100.0 ) ) : 0.0;
			$agg_src = (string) $first->source;
			$agg_cnt = (int) $first->review_count;
		}

		ob_start();
		?>
		<div class="aifirst-shell aifirst-block aifirst-block--sentiment">
			<div class="aifirst-sent">
				<div class="aifirst-sent__hd">
					<?php AIFirst_Components::avatar( (int) $meta_row->post_id, $meta_row->initials, $meta_row->avatar_color, 36 ); ?>
					<div>
						<a class="aifirst-sent__name" href="<?php echo esc_url( get_permalink( $post ) ); ?>"><?php echo esc_html( $post->post_title ); ?></a>
						<p class="aifirst-sent__eyebrow"><?php esc_html_e( 'What users say', 'aifirstsaas' ); ?></p>
					</div>
				</div>
				<?php if ( ! empty( $sent ) ) : ?>
					<div class="aifirst-sent__meter" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: percentage */ __( 'Positive sentiment %s', 'aifirstsaas' ), number_format_i18n( $agg_pct, 0 ) . '%' ) ); ?>">
						<div class="aifirst-sent__meter-bar" style="width:<?php echo esc_attr( number_format( $agg_pct, 0, '.', '' ) ); ?>%;"></div>
					</div>
					<p class="aifirst-sent__legend">
						<strong><?php echo esc_html( number_format_i18n( $agg_pct, 0 ) ); ?>%</strong>
						<?php esc_html_e( 'positive', 'aifirstsaas' ); ?>
						<?php if ( '' !== $agg_src || $agg_cnt > 0 ) : ?>
							<span class="aifirst-sent__src">
								<?php if ( '' !== $agg_src ) : ?>· <?php echo esc_html( $agg_src ); ?><?php endif; ?>
								<?php if ( $agg_cnt > 0 ) : ?>(<?php echo esc_html( number_format_i18n( $agg_cnt ) ); ?> <?php esc_html_e( 'reviews', 'aifirstsaas' ); ?>)<?php endif; ?>
							</span>
						<?php endif; ?>
					</p>
				<?php endif; ?>

				<?php if ( ! empty( $quotes ) ) : ?>
					<ul class="aifirst-sent__quotes">
						<?php foreach ( $quotes as $q ) : ?>
							<li class="aifirst-sent__quote">
								<blockquote><?php echo esc_html( (string) $q->quote_text ); ?></blockquote>
								<?php if ( '' !== (string) $q->role ) : ?>
									<cite><?php echo esc_html( (string) $q->role ); ?></cite>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return self::compact_html( (string) ob_get_clean() );
	}

	/**
	 * Use Case Comparison.
	 *
	 * @since 0.8.11
	 */
	public static function render_use_case_comparison( array $slugs ) {
		$cols = self::resolve_tools( $slugs );
		if ( empty( $cols ) ) {
			return self::render_placeholder( __( 'Pick 2 to 4 tool slugs for a use-case comparison.', 'aifirstsaas' ) );
		}
		self::ensure_front_assets();

		ob_start();
		?>
		<div class="aifirst-shell aifirst-block aifirst-block--usecase">
			<div class="aifirst-usecase-grid">
				<?php foreach ( $cols as $c ) :
					$tid     = (string) $c['meta']->tool_id;
					$best    = AIFirst_Query::json_list( (string) ( $c['meta']->best_for ?? '' ) );
					if ( empty( $best ) ) {
						$best = self::parse_name_list( (string) ( $c['meta']->best_for ?? '' ) );
					}
					$cannot  = self::cached_aux( 'cannot_do', $tid );
					?>
					<div class="aifirst-usecase-card">
						<div class="aifirst-usecase-card__hd">
							<?php AIFirst_Components::avatar( (int) $c['post']->ID, $c['meta']->initials, $c['meta']->avatar_color, 36 ); ?>
							<a href="<?php echo esc_url( get_permalink( $c['post'] ) ); ?>"><?php echo esc_html( $c['post']->post_title ); ?></a>
						</div>
						<div class="aifirst-usecase-card__cols">
							<div>
								<h4><?php esc_html_e( 'Best for', 'aifirstsaas' ); ?></h4>
								<?php if ( empty( $best ) ) : ?>
									<p class="aifirst-usecase-card__empty">—</p>
								<?php else : ?>
									<ul>
										<?php foreach ( $best as $b ) : ?>
											<li><?php echo esc_html( (string) $b ); ?></li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>
							</div>
							<div>
								<h4><?php esc_html_e( "Can't do", 'aifirstsaas' ); ?></h4>
								<?php if ( empty( $cannot ) ) : ?>
									<p class="aifirst-usecase-card__empty">—</p>
								<?php else : ?>
									<ul>
										<?php foreach ( $cannot as $x ) : ?>
											<li><?php echo esc_html( (string) $x->limitation_text ); ?></li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
		return self::compact_html( (string) ob_get_clean() );
	}

	/**
	 * Industries Comparison.
	 *
	 * @since 0.8.11
	 */
	public static function render_industries( array $slugs, array $filter ) {
		$cols = self::resolve_tools( $slugs );
		if ( empty( $cols ) ) {
			return self::render_placeholder( __( 'Pick 2 to 4 tool slugs for an industries comparison.', 'aifirstsaas' ) );
		}
		self::ensure_front_assets();

		// Build union of industry names across tools, lowercase-keyed.
		$union        = array(); // lower => display name
		$by_tool_ind  = array(); // tool_id => [ lower_name => pct ]
		foreach ( $cols as $c ) {
			$tid                = (string) $c['meta']->tool_id;
			$rows               = self::cached_aux( 'industries', $tid );
			$by_tool_ind[ $tid ] = array();
			foreach ( $rows as $r ) {
				$name = trim( (string) $r->name );
				if ( '' === $name ) { continue; }
				$key = strtolower( $name );
				if ( ! isset( $union[ $key ] ) ) {
					$union[ $key ] = $name;
				}
				$by_tool_ind[ $tid ][ $key ] = (int) $r->pct;
			}
		}

		if ( ! empty( $filter ) ) {
			$keep = array();
			foreach ( $filter as $want ) {
				$keep[ strtolower( trim( (string) $want ) ) ] = true;
			}
			$union = array_intersect_key( $union, $keep );
		}

		if ( empty( $union ) ) {
			return self::render_placeholder( __( 'No industry data catalogued on these tools yet.', 'aifirstsaas' ) );
		}
		ksort( $union );

		$col_count = count( $cols );
		$col_grid  = 'grid-template-columns: minmax(180px,1.4fr) ' . str_repeat( '1fr ', $col_count ) . ';';

		ob_start();
		?>
		<div class="aifirst-shell aifirst-block aifirst-block--industries">
			<div class="aifirst-cmp-scroll">
			<div class="aifirst-cmp aifirst-cmp--n<?php echo (int) $col_count; ?>" style="display:grid; <?php echo esc_attr( $col_grid ); ?> overflow:hidden;">
				<div class="aifirst-cmp__hd"><?php esc_html_e( 'Industry', 'aifirstsaas' ); ?></div>
				<?php foreach ( $cols as $c ) : ?>
					<div class="aifirst-cmp__hd aifirst-cmp__hd--tool">
						<?php AIFirst_Components::avatar( (int) $c['post']->ID, $c['meta']->initials, $c['meta']->avatar_color, 32 ); ?>
						<a href="<?php echo esc_url( get_permalink( $c['post'] ) ); ?>"><?php echo esc_html( $c['post']->post_title ); ?></a>
					</div>
				<?php endforeach; ?>
				<?php foreach ( $union as $key => $display ) : ?>
					<div class="aifirst-cmp__rowlabel"><?php echo esc_html( $display ); ?></div>
					<?php foreach ( $cols as $c ) :
						$tid = (string) $c['meta']->tool_id;
						$has = isset( $by_tool_ind[ $tid ][ $key ] );
						$pct = $has ? (int) $by_tool_ind[ $tid ][ $key ] : 0; ?>
						<div class="aifirst-cmp__cell aifirst-cmp__cell--check">
							<?php if ( $has ) : ?>
								<span class="aifirst-check" title="<?php echo esc_attr( $pct > 0 ? $pct . '%' : '' ); ?>">✓<?php if ( $pct > 0 ) : ?> <small><?php echo esc_html( $pct . '%' ); ?></small><?php endif; ?></span>
							<?php else : ?>
								<span class="aifirst-cmp__miss">—</span>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				<?php endforeach; ?>
			</div>
			</div>
		</div>
		<?php
		return self::compact_html( (string) ob_get_clean() );
	}
}
