<?php
/**
 * Admin coordinator — adds submenu pages and enqueues screen-scoped assets.
 *
 * @package AIFirst
 * @since   0.2.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Admin.
 *
 * @since 0.2.0
 */
class AIFirst_Admin {

	const QUICK_ADD_SLUG     = 'aifirst-quick-add';
	const SETTINGS_SLUG      = 'aifirst-settings';
	const EXPORT_SLUG        = 'aifirst-export';
	const ACTIVITY_LOG_SLUG  = 'aifirst-activity-log';
	const NOTICE_SEEN_META   = 'aifirst_uninstall_notice_dismissed';

	const NONCE_AJAX     = 'aifirst_ajax';
	const CAP            = 'manage_options';

	/**
	 * Quick Add screen hook suffix (set after add_submenu_page returns).
	 *
	 * @since 0.2.0
	 * @var string
	 */
	protected $quick_add_hook = '';

	/**
	 * Settings screen hook suffix.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	protected $settings_hook = '';

	/**
	 * Wire up hooks.
	 *
	 * @since 0.2.0
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menus' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );

		// @since 0.10.0 — safety wiring around deactivate / delete.
		add_filter( 'plugin_action_links_' . AIFIRST_PLUGIN_BASENAME, array( $this, 'plugin_action_links' ) );
		add_action( 'admin_notices', array( $this, 'uninstall_safety_notice' ) );
		add_action( 'admin_post_aifirst_dismiss_uninstall_notice', array( $this, 'dismiss_uninstall_notice' ) );

		// @since 0.10.0 — export page download handlers.
		$export = new AIFirst_Export();
		$export->register();

		$ajax = new AIFirst_Ajax();
		$ajax->register();
	}

	/**
	 * Add Quick Add and Settings submenu pages under the Tools CPT.
	 *
	 * @since 0.2.0
	 * @return void
	 */
	public function add_menus() {
		$parent = 'edit.php?post_type=aifirst_tool';

		$quick = new AIFirst_Quick_Add();

		$this->quick_add_hook = (string) add_submenu_page(
			$parent,
			__( 'Quick Add — AI First', 'aifirstsaas' ),
			__( 'Quick Add', 'aifirstsaas' ),
			self::CAP,
			self::QUICK_ADD_SLUG,
			array( $quick, 'render' )
		);

		$settings = new AIFirst_Settings();

		$this->settings_hook = (string) add_submenu_page(
			$parent,
			__( 'AI First Settings', 'aifirstsaas' ),
			__( 'Settings', 'aifirstsaas' ),
			self::CAP,
			self::SETTINGS_SLUG,
			array( $settings, 'render' )
		);

		// @since 0.10.0 — Export / Backup page.
		$export = new AIFirst_Export();
		add_submenu_page(
			$parent,
			__( 'AI First — Export / Backup', 'aifirstsaas' ),
			__( 'Export / Backup', 'aifirstsaas' ),
			self::CAP,
			self::EXPORT_SLUG,
			array( $export, 'render' )
		);

		// @since 0.10.0 — Activity Log page.
		$activity = new AIFirst_Activity_Log();
		add_submenu_page(
			$parent,
			__( 'AI First — Activity Log', 'aifirstsaas' ),
			__( 'Activity Log', 'aifirstsaas' ),
			self::CAP,
			self::ACTIVITY_LOG_SLUG,
			array( $activity, 'render' )
		);
	}

	/**
	 * Plugin row action links on Plugins page.
	 *
	 * Adds a prominent "Backup" link so admins have a one-click path to
	 * the export page right next to Deactivate.
	 *
	 * @since 0.10.0
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function plugin_action_links( $links ) {
		$backup_url = admin_url( 'edit.php?post_type=aifirst_tool&page=' . self::EXPORT_SLUG );
		$backup     = '<a href="' . esc_url( $backup_url ) . '" style="color:#2271b1; font-weight:600;">' . esc_html__( 'Backup', 'aifirstsaas' ) . '</a>';
		array_unshift( $links, $backup );
		return $links;
	}

	/**
	 * Admin notice shown on the Plugins page the first time (per user)
	 * explaining what deactivate and delete do.
	 *
	 * @since 0.10.0
	 * @return void
	 */
	public function uninstall_safety_notice() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		$uid = get_current_user_id();
		if ( $uid && get_user_meta( $uid, self::NOTICE_SEEN_META, true ) ) {
			return;
		}

		$delete_on = (int) get_option( 'aifirst_delete_data_on_uninstall', 0 );
		$dismiss   = wp_nonce_url(
			admin_url( 'admin-post.php?action=aifirst_dismiss_uninstall_notice' ),
			'aifirst_dismiss_uninstall_notice'
		);
		?>
		<div class="notice notice-info is-dismissible" style="border-left-color:#2271b1;">
			<p>
				<strong><?php esc_html_e( 'AI First SaaS Directory — safe deletion:', 'aifirstsaas' ); ?></strong>
				<?php esc_html_e( 'Deactivating this plugin preserves all your data. Deleting the plugin, by default, also preserves all data. Only if you have explicitly enabled "Delete all data on uninstall" in Settings → Danger zone will deletion remove your tools, plans, FAQs, and Radar entries.', 'aifirstsaas' ); ?>
			</p>
			<p>
				<?php if ( $delete_on ) : ?>
					<strong style="color:#b32d2e;">
						<?php esc_html_e( '⚠ Destructive uninstall is currently ENABLED.', 'aifirstsaas' ); ?>
					</strong>
				<?php else : ?>
					<strong style="color:#2a7a2a;">
						<?php esc_html_e( '✓ Destructive uninstall is currently OFF (data will be preserved on delete).', 'aifirstsaas' ); ?>
					</strong>
				<?php endif; ?>
				&nbsp;
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=aifirst_tool&page=' . self::EXPORT_SLUG ) ); ?>" class="button button-small"><?php esc_html_e( 'Download backup', 'aifirstsaas' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=aifirst_tool&page=' . self::SETTINGS_SLUG ) . '#aifirst-danger-zone' ); ?>" class="button button-small"><?php esc_html_e( 'Open Danger zone settings', 'aifirstsaas' ); ?></a>
				<a href="<?php echo esc_url( $dismiss ); ?>" class="button button-small"><?php esc_html_e( "Don't show again", 'aifirstsaas' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Persist the notice-dismissed flag per user.
	 *
	 * @since 0.10.0
	 * @return void
	 */
	public function dismiss_uninstall_notice() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Forbidden.', 'aifirstsaas' ), 403 );
		}
		check_admin_referer( 'aifirst_dismiss_uninstall_notice' );
		$uid = get_current_user_id();
		if ( $uid ) {
			update_user_meta( $uid, self::NOTICE_SEEN_META, 1 );
		}
		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}

	/**
	 * Register the aifirst_settings option group.
	 *
	 * @since 0.2.0
	 * @return void
	 */
	public function register_settings() {
		$settings = new AIFirst_Settings();
		$settings->register();
	}

	/**
	 * Enqueue admin assets only on our screens.
	 *
	 * @since 0.2.0
	 * @param string $hook_suffix Current screen hook.
	 * @return void
	 */
	public function maybe_enqueue_assets( $hook_suffix ) {
		if ( $hook_suffix !== $this->quick_add_hook && $hook_suffix !== $this->settings_hook ) {
			return;
		}

		wp_enqueue_style(
			'aifirst-admin',
			AIFIRST_PLUGIN_URL . 'assets/css/admin-quick-add.css',
			array(),
			AIFIRST_VERSION
		);

		wp_enqueue_script(
			'aifirst-admin',
			AIFIRST_PLUGIN_URL . 'assets/js/admin-quick-add.js',
			array( 'jquery' ),
			AIFIRST_VERSION,
			true
		);

		wp_localize_script(
			'aifirst-admin',
			'AIFirstAdmin',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( self::NONCE_AJAX ),
				'restUrl'      => esc_url_raw( rest_url( AIFirst_REST::NAMESPACE_V1 . '/tool' ) ),
				'restNonce'    => wp_create_nonce( 'wp_rest' ),
				'skeleton'     => AIFirst_Record::skeleton(),
				'editBaseUrl'  => esc_url_raw( admin_url( 'post.php' ) ),
				'listUrl'      => esc_url_raw( admin_url( 'edit.php?post_type=aifirst_tool' ) ),
				'i18n'         => array(
					'parsing'    => __( 'Parsing…', 'aifirstsaas' ),
					'parseFail'  => __( 'Parse failed:', 'aifirstsaas' ),
					'saving'     => __( 'Saving…', 'aifirstsaas' ),
					'saveFail'   => __( 'Save failed:', 'aifirstsaas' ),
					'noKey'      => __( 'No AI key configured. You can still fill the form by hand.', 'aifirstsaas' ),
					'addRow'     => __( 'Add row', 'aifirstsaas' ),
					'removeRow'  => __( 'Remove', 'aifirstsaas' ),
					'importing'  => __( 'Importing…', 'aifirstsaas' ),
				),
			)
		);
	}
}
