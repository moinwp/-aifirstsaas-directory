<?php
/**
 * Main plugin orchestrator.
 *
 * @package AIFirst
 * @since   0.1.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Plugin.
 *
 * @since 0.1.0
 */
class AIFirst_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @since 0.1.0
	 * @var AIFirst_Plugin|null
	 */
	protected static $instance = null;

	/**
	 * Get or create the singleton instance.
	 *
	 * @since 0.1.0
	 * @return AIFirst_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor is private; use instance().
	 *
	 * @since 0.1.0
	 */
	protected function __construct() {}

	/**
	 * Wire up hooks.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function run() {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'init', array( $this, 'register_post_types' ) );
		add_action( 'init', array( $this, 'register_taxonomies' ) );
		add_action( 'admin_notices', array( $this, 'maybe_show_activation_notice' ) );

		// Session 2: REST + admin.
		( new AIFirst_REST() )->register();

		// @since 0.9.0 — dash-vs comparison URL routing + canonical.
		( new AIFirst_Compare_Router() )->register();
		// @since 0.9.0 — SEO glue: redirects, noindex, rel-next/prev.
		( new AIFirst_SEO() )->register();
		// @since 0.9.0 — custom sitemap provider for /compare/ pairs.
		( new AIFirst_Sitemap() )->register();
		// @since 0.9.0 — one-shot rewrite flush on upgrade.
		add_action( 'init', array( $this, 'maybe_flush_on_upgrade' ), 98 );

		if ( is_admin() ) {
			( new AIFirst_Admin() )->register();
			// @since 0.8.6 — tool-edit metabox (SEO link policy).
			( new AIFirst_Tool_Metabox() )->register();
			// @since 0.11.0 — bulk "Fetch OG Images" admin page.
			( new AIFirst_OG_Bulk() )->register();
			// @since 0.12.0 — term content bulk import (category + feature).
			( new AIFirst_Term_Content_Import() )->register();
			// @since 0.12.0 — simple textarea editor on term edit screens.
			( new AIFirst_Term_Content_Edit() )->register();
		}

		// Session 3: DB version upgrader.
		( new AIFirst_Upgrader() )->register();

		// Session 4: public frontend + public form handlers.
		( new AIFirst_Public() )->register();
		( new AIFirst_Submissions() )->register();
		( new AIFirst_Reports() )->register();

		// Session 7: cache coordinator + Schema.org emitter.
		( new AIFirst_Cache() )->register();
		( new AIFirst_Schema() )->register();
		// @since 0.8.7 — per-page SEO meta for custom query-var pages
		// that Rank Math (and other post/term-oriented SEO plugins)
		// cannot target.
		( new AIFirst_Page_SEO() )->register();

		// Session 5: comparison CPT, admin inboxes, subscribers, blog.
		( new AIFirst_Comparison() )->register();
		( new AIFirst_Subscribers() )->register();
		( new AIFirst_Blog() )->register();
		// @since 0.8.9 — editor blocks + shortcodes for inline
		// directory content in blog posts.
		( new AIFirst_Blocks() )->register();
		// @since 0.8.12 — radar-only, append-only CSV importer with
		// admin screen + POST /aifirst/v1/radar/import.
		( new AIFirst_Radar_Import() )->register();
		if ( is_admin() ) {
			( new AIFirst_Reports_Admin() )->register();
			( new AIFirst_Submissions_Admin() )->register();
		}
	}

	/**
	 * Load the plugin's translations.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'aifirstsaas',
			false,
			dirname( AIFIRST_PLUGIN_BASENAME ) . '/languages'
		);
	}

	/**
	 * Register the Tool CPT.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function register_post_types() {
		$post_type = new AIFirst_Post_Types();
		$post_type->register();
	}

	/**
	 * Register the Category and AI Feature taxonomies.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function register_taxonomies() {
		$taxonomies = new AIFirst_Taxonomies();
		$taxonomies->register();
	}

	/**
	 * Show a one-shot activation notice.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	/**
	 * One-shot rewrite flush when the plugin version advances past the
	 * last-flushed version. Idempotent across upgrades.
	 *
	 * Fires both the deferred flag (picked up by
	 * AIFirst_Public::maybe_flush_rewrites later this same request) AND
	 * calls flush_rewrite_rules directly here, because the "Replace
	 * current with uploaded" upgrade path does not run the activation
	 * hook — the old rewrite rules would otherwise linger until a
	 * manual Settings → Permalinks save.
	 *
	 * @since 0.9.0
	 * @return void
	 */
	public function maybe_flush_on_upgrade() {
		$last = get_option( 'aifirst_rewrite_flushed_at_version' );
		if ( $last === AIFIRST_VERSION ) {
			return;
		}
		update_option( 'aifirst_needs_rewrite_flush', 1 );
		update_option( 'aifirst_rewrite_flushed_at_version', AIFIRST_VERSION );
		// Direct flush — picks up the newly-registered rewrite rules
		// that were just added by init:20 and init:21 above this hook.
		// False = regenerate the rewrite_rules option without writing
		// to a possibly-unwritable .htaccess file.
		if ( function_exists( 'flush_rewrite_rules' ) ) {
			flush_rewrite_rules( false );
		}
	}

	public function maybe_show_activation_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		if ( ! get_option( 'aifirst_show_activation_notice' ) ) {
			return;
		}

		delete_option( 'aifirst_show_activation_notice' );

		$message = __(
			'AI First SaaS Directory activated. Run `wp db query "SHOW TABLES LIKE \'wp_aifirst_%\'"` to verify tables.',
			'aifirstsaas'
		);

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html( $message )
		);
	}
}
