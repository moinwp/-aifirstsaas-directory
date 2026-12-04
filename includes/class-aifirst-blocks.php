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

		// Compare URL: /compare/a/b/c/ — first N slugs we actually resolved.
		$resolved_slugs = array();
		foreach ( $cols as $c ) {
			$resolved_slugs[] = (string) $c['meta']->tool_id;
		}
		$compare_url = home_url( '/compare/' . implode( '/', array_map( 'rawurlencode', $resolved_slugs ) ) . '/' );

		$col_grid = 'grid-template-columns: 160px ' . str_repeat( '1fr ', $count ) . ';';

		ob_start();
		?>
		<div class="aifirst-shell aifirst-block aifirst-block--comparison">
			<div class="aifirst-cmp" style="display:grid; <?php echo esc_attr( $col_grid ); ?> gap:0; border:1px solid var(--aif-border); border-radius:10px; overflow:hidden;">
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
		if ( 'inline' === $style ) {
			return sprintf(
				'<span class="aifirst-block aifirst-block--placeholder" style="display:inline-block; padding:2px 8px; border:1px dashed #c3c4c7; border-radius:4px; color:#787c82; font-size:12px;">%s</span>',
				esc_html( $message )
			);
		}
		return sprintf(
			'<div class="aifirst-block aifirst-block--placeholder" style="padding:14px; border:1px dashed #c3c4c7; border-radius:8px; color:#787c82; font-size:13px; text-align:center;">%s</div>',
			esc_html( $message )
		);
	}
}
