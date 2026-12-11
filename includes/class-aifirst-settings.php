<?php
/**
 * Settings page — AI provider + API key.
 *
 * @package AIFirst
 * @since   0.2.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Settings.
 *
 * @since 0.2.0
 */
class AIFirst_Settings {

	const OPTION_NAME  = 'aifirst_settings';
	const OPTION_GROUP = 'aifirst_settings_group';
	const KEY_PRESERVE = '__AIFIRST_KEEP__';

	/**
	 * Register the setting + fields.
	 *
	 * @since 0.2.0
	 * @return void
	 */
	public function register() {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => array(
					'provider' => 'anthropic',
					'model'    => '',
					'api_key'  => '',
				),
			)
		);

		// @since 0.8.4 — standalone option; kept outside aifirst_settings
		// because AIFirst_Public::resolve_template() reads it as a
		// top-level option.
		register_setting(
			self::OPTION_GROUP,
			'aifirst_own_home',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_own_home' ),
				'default'           => 1,
			)
		);

		// @since 0.8.6 — default rel attribute policy for outbound tool
		// website links. Values: 'nofollow' (default) or 'dofollow'. A
		// per-tool override (post meta _aifirst_link_follow) wins when
		// set to anything other than 'default'.
		register_setting(
			self::OPTION_GROUP,
			'aifirst_link_follow',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_link_follow' ),
				'default'           => 'nofollow',
			)
		);

		// @since 0.8.7 — per-page SEO meta (title + description) for
		// the plugin's custom query-var pages. Stored as an
		// associative array keyed by page slug; see AIFirst_Page_SEO.
		register_setting(
			self::OPTION_GROUP,
			AIFirst_Page_SEO::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'AIFirst_Page_SEO', 'sanitize' ),
				'default'           => array(),
			)
		);

		// @since 0.8.8 — tool logo resolver toggles.
		register_setting(
			self::OPTION_GROUP,
			AIFirst_Logo::OPT_USE_WPORG,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_bool_option' ),
				'default'           => 1,
			)
		);
		register_setting(
			self::OPTION_GROUP,
			AIFirst_Logo::OPT_USE_FAVICON,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_bool_option' ),
				'default'           => 1,
			)
		);

		// @since 0.10.0 — explicit opt-in gate for uninstall.php. Default
		// false (data preserved). When true, deleting the plugin from
		// wp-admin drops all 16 custom tables and removes plugin options.
		register_setting(
			self::OPTION_GROUP,
			'aifirst_delete_data_on_uninstall',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_bool_option' ),
				'default'           => 0,
			)
		);
	}

	/**
	 * Generic 0/1 sanitizer for checkbox options.
	 *
	 * @since 0.8.8
	 * @param mixed $value Raw.
	 * @return int
	 */
	public function sanitize_bool_option( $value ) {
		return ! empty( $value ) ? 1 : 0;
	}

	/**
	 * Sanitize the aifirst_own_home checkbox.
	 *
	 * @since 0.8.4
	 * @param mixed $value Raw.
	 * @return int
	 */
	public function sanitize_own_home( $value ) {
		return ! empty( $value ) ? 1 : 0;
	}

	/**
	 * Sanitize the aifirst_link_follow radio.
	 *
	 * @since 0.8.6
	 * @param mixed $value Raw.
	 * @return string 'nofollow' | 'dofollow'
	 */
	public function sanitize_link_follow( $value ) {
		$value = sanitize_key( (string) $value );
		return 'dofollow' === $value ? 'dofollow' : 'nofollow';
	}

	/**
	 * Sanitize the aifirst_settings option.
	 *
	 * @since 0.2.0
	 * @param array $input Raw.
	 * @return array
	 */
	public function sanitize( $input ) {
		$existing = get_option( self::OPTION_NAME, array() );
		$out      = array(
			'provider' => 'anthropic',
			'model'    => '',
			'api_key'  => isset( $existing['api_key'] ) ? (string) $existing['api_key'] : '',
		);

		if ( ! is_array( $input ) ) {
			return $out;
		}

		$provider = isset( $input['provider'] ) ? sanitize_key( (string) $input['provider'] ) : 'anthropic';
		if ( ! in_array( $provider, array( 'anthropic', 'openai' ), true ) ) {
			$provider = 'anthropic';
		}
		$out['provider'] = $provider;

		$out['model'] = isset( $input['model'] ) ? sanitize_text_field( (string) $input['model'] ) : '';

		$key_in = isset( $input['api_key'] ) ? (string) $input['api_key'] : '';
		$key_in = trim( $key_in );
		if ( self::KEY_PRESERVE === $key_in ) {
			// Unchanged submission marker — keep what's already stored.
			$out['api_key'] = isset( $existing['api_key'] ) ? (string) $existing['api_key'] : '';
		} else {
			$out['api_key'] = sanitize_text_field( $key_in );
		}

		return $out;
	}

	/**
	 * Return the effective key source: 'constant', 'option', or 'none'.
	 *
	 * @since 0.2.0
	 * @return array{source:string, last4:string}
	 */
	public static function key_status() {
		if ( defined( 'AIFIRST_AI_API_KEY' ) && '' !== (string) AIFIRST_AI_API_KEY ) {
			$k = (string) AIFIRST_AI_API_KEY;
			return array(
				'source' => 'constant',
				'last4'  => substr( $k, -4 ),
			);
		}
		$opt = get_option( self::OPTION_NAME, array() );
		$k   = isset( $opt['api_key'] ) ? (string) $opt['api_key'] : '';
		if ( '' === $k ) {
			return array(
				'source' => 'none',
				'last4'  => '',
			);
		}
		return array(
			'source' => 'option',
			'last4'  => substr( $k, -4 ),
		);
	}

	/**
	 * Render the settings page.
	 *
	 * @since 0.2.0
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( AIFirst_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'aifirstsaas' ) );
		}

		$opt      = get_option( self::OPTION_NAME, array() );
		$provider = isset( $opt['provider'] ) ? (string) $opt['provider'] : 'anthropic';
		$model    = isset( $opt['model'] ) ? (string) $opt['model'] : '';
		$status   = self::key_status();
		?>
		<div class="wrap aifirst-wrap">
			<h1><?php esc_html_e( 'AI First Settings', 'aifirstsaas' ); ?></h1>

			<form method="post" action="options.php">
				<?php settings_fields( self::OPTION_GROUP ); ?>

				<table class="form-table" role="presentation">
					<tbody>
					<tr>
						<th scope="row">
							<label for="aifirst-provider"><?php esc_html_e( 'Provider', 'aifirstsaas' ); ?></label>
						</th>
						<td>
							<select id="aifirst-provider" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[provider]">
								<option value="anthropic" <?php selected( $provider, 'anthropic' ); ?>>Anthropic</option>
								<option value="openai" <?php selected( $provider, 'openai' ); ?>>OpenAI</option>
							</select>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="aifirst-model"><?php esc_html_e( 'Model', 'aifirstsaas' ); ?></label>
						</th>
						<td>
							<input id="aifirst-model" type="text" class="regular-text"
								name="<?php echo esc_attr( self::OPTION_NAME ); ?>[model]"
								value="<?php echo esc_attr( $model ); ?>"
								placeholder="e.g. claude-sonnet-5-5 or gpt-4o-mini" />
							<p class="description">
								<?php esc_html_e( 'Leave blank to use a reasonable default per provider.', 'aifirstsaas' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="aifirst-api-key"><?php esc_html_e( 'API key', 'aifirstsaas' ); ?></label>
						</th>
						<td>
							<?php if ( 'constant' === $status['source'] ) : ?>
								<p>
									<strong><?php esc_html_e( 'Set via wp-config.', 'aifirstsaas' ); ?></strong>
									<?php
									printf(
										/* translators: %s: masked key */
										esc_html__( 'Using %s', 'aifirstsaas' ),
										'<code>••••' . esc_html( $status['last4'] ) . '</code>'
									);
									?>
								</p>
								<p class="description">
									<?php esc_html_e( 'The AIFIRST_AI_API_KEY constant overrides this field.', 'aifirstsaas' ); ?>
								</p>
							<?php else : ?>
								<input id="aifirst-api-key" type="password" class="regular-text"
									name="<?php echo esc_attr( self::OPTION_NAME ); ?>[api_key]"
									value="<?php echo 'option' === $status['source'] ? esc_attr( self::KEY_PRESERVE ) : ''; ?>"
									autocomplete="new-password" />
								<?php if ( 'option' === $status['source'] ) : ?>
									<p class="description">
										<?php
										printf(
											/* translators: %s: masked key */
											esc_html__( 'Current key ends in %s. Leave this field unchanged to keep it, or paste a new key to replace it.', 'aifirstsaas' ),
											'<code>••••' . esc_html( $status['last4'] ) . '</code>'
										);
										?>
									</p>
								<?php endif; ?>
							<?php endif; ?>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Test connection', 'aifirstsaas' ); ?></th>
						<td>
							<button type="button" id="aifirst-test-connection" class="button">
								<?php esc_html_e( 'Run test', 'aifirstsaas' ); ?>
							</button>
							<span id="aifirst-test-result" class="aifirst-test-result"></span>
							<p class="description">
								<?php esc_html_e( 'Saves nothing. Sends one minimal call to verify the key works.', 'aifirstsaas' ); ?>
							</p>
						</td>
					</tr>
					</tbody>
				</table>

				<h2 style="margin-top:28px;"><?php esc_html_e( 'Tool logos', 'aifirstsaas' ); ?></h2>
				<p class="description" style="max-width:720px;">
					<?php esc_html_e( "Each tool resolves to a logo in this order: a manual logo uploaded on its edit screen → WordPress.org icon (if its wp_org_slug is set) → Google favicon → initials circle. Toggling off both fallbacks leaves every tool without a manual logo showing the initials circle.", 'aifirstsaas' ); ?>
				</p>
				<table class="form-table" role="presentation">
					<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'WordPress.org icons', 'aifirstsaas' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( AIFirst_Logo::OPT_USE_WPORG ); ?>" value="1" <?php checked( 1, (int) get_option( AIFirst_Logo::OPT_USE_WPORG, 1 ) ); ?> />
								<?php esc_html_e( 'Use WordPress.org plugin icons when wp_org_slug is set.', 'aifirstsaas' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Served from ps.w.org (no server-side fetch; the browser loads it). Tries icon-256x256.png, then icon.svg, icon-128x128.png, .jpg, .gif in order.', 'aifirstsaas' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Google favicons', 'aifirstsaas' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( AIFirst_Logo::OPT_USE_FAVICON ); ?>" value="1" <?php checked( 1, (int) get_option( AIFirst_Logo::OPT_USE_FAVICON, 1 ) ); ?> />
								<?php esc_html_e( 'Use Google favicon as a fallback for tools without a wp_org_slug.', 'aifirstsaas' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Served from www.google.com/s2/favicons at 128px. Loaded by the visitor\'s browser, not the server.', 'aifirstsaas' ); ?>
							</p>
						</td>
					</tr>
					</tbody>
				</table>

				<h2 style="margin-top:28px;"><?php esc_html_e( 'Outbound links', 'aifirstsaas' ); ?></h2>
				<table class="form-table" role="presentation">
					<tbody>
					<?php $link_follow_default = get_option( 'aifirst_link_follow', 'nofollow' ); ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Default link attribute for tool website links', 'aifirstsaas' ); ?></th>
						<td>
							<label style="display:block; margin-bottom:6px;">
								<input type="radio" name="aifirst_link_follow" value="nofollow" <?php checked( 'nofollow', $link_follow_default ); ?> />
								<strong><?php esc_html_e( 'nofollow', 'aifirstsaas' ); ?></strong>
								<span class="description"><?php esc_html_e( '(recommended for directories — doesn\'t pass SEO authority to third-party sites)', 'aifirstsaas' ); ?></span>
							</label>
							<label style="display:block;">
								<input type="radio" name="aifirst_link_follow" value="dofollow" <?php checked( 'dofollow', $link_follow_default ); ?> />
								<strong><?php esc_html_e( 'dofollow', 'aifirstsaas' ); ?></strong>
								<span class="description"><?php esc_html_e( '(passes authority through — only use if you editorially vouch for every listed tool)', 'aifirstsaas' ); ?></span>
							</label>
							<p class="description" style="margin-top:8px;">
								<?php esc_html_e( 'A per-tool override is available on each tool\'s edit screen.', 'aifirstsaas' ); ?>
							</p>
						</td>
					</tr>
					</tbody>
				</table>

				<h2 style="margin-top:28px;"><?php esc_html_e( 'Page SEO', 'aifirstsaas' ); ?></h2>
				<p class="description" style="max-width:720px;">
					<?php esc_html_e( "Rank Math and other SEO plugins can set meta on posts and taxonomy archives, but the plugin's virtual pages (/ai-radar/, /compare/, /ai-features/, /submit/, /categories/) aren't posts — they have no edit screen for RM to hang a title on. Set per-page title and meta description here. Leave a field blank to use the default. On post or taxonomy pages this block is ignored and your SEO plugin keeps control.", 'aifirstsaas' ); ?>
				</p>
				<table class="form-table" role="presentation">
					<tbody>
					<?php
					$aifirst_page_seo_data  = AIFirst_Page_SEO::get_all();
					$aifirst_page_seo_pages = AIFirst_Page_SEO::pages();
					$aifirst_page_seo_opt   = AIFirst_Page_SEO::OPTION_NAME;
					foreach ( $aifirst_page_seo_pages as $aifirst_page_seo_slug => $aifirst_page_seo_meta ) :
						$aifirst_page_seo_title = isset( $aifirst_page_seo_data[ $aifirst_page_seo_slug ]['title'] ) ? $aifirst_page_seo_data[ $aifirst_page_seo_slug ]['title'] : '';
						$aifirst_page_seo_desc  = isset( $aifirst_page_seo_data[ $aifirst_page_seo_slug ]['description'] ) ? $aifirst_page_seo_data[ $aifirst_page_seo_slug ]['description'] : '';
						$aifirst_page_seo_id    = 'aifirst-page-seo-' . sanitize_html_class( $aifirst_page_seo_slug );
						?>
						<tr>
							<th scope="row">
								<strong><?php echo esc_html( $aifirst_page_seo_meta['label'] ); ?></strong>
							</th>
							<td>
								<p style="margin:0 0 4px;">
									<label for="<?php echo esc_attr( $aifirst_page_seo_id . '-title' ); ?>" style="display:block; font-weight:600;"><?php esc_html_e( 'Meta title', 'aifirstsaas' ); ?></label>
									<input id="<?php echo esc_attr( $aifirst_page_seo_id . '-title' ); ?>" type="text" class="regular-text" style="width:100%; max-width:560px;"
										name="<?php echo esc_attr( $aifirst_page_seo_opt ); ?>[<?php echo esc_attr( $aifirst_page_seo_slug ); ?>][title]"
										value="<?php echo esc_attr( $aifirst_page_seo_title ); ?>"
										maxlength="180"
										placeholder="<?php echo esc_attr( $aifirst_page_seo_meta['default_title'] ); ?>" />
								</p>
								<p style="margin:10px 0 4px;">
									<label for="<?php echo esc_attr( $aifirst_page_seo_id . '-desc' ); ?>" style="display:block; font-weight:600;"><?php esc_html_e( 'Meta description', 'aifirstsaas' ); ?></label>
									<textarea id="<?php echo esc_attr( $aifirst_page_seo_id . '-desc' ); ?>" rows="2" class="large-text" style="width:100%; max-width:560px;"
										name="<?php echo esc_attr( $aifirst_page_seo_opt ); ?>[<?php echo esc_attr( $aifirst_page_seo_slug ); ?>][description]"
										maxlength="320"
										placeholder="<?php echo esc_attr( $aifirst_page_seo_meta['default_description'] ); ?>"><?php echo esc_textarea( $aifirst_page_seo_desc ); ?></textarea>
								</p>
								<p class="description" style="margin-top:6px;">
									<?php
									printf(
										/* translators: %s: default page title */
										esc_html__( 'Default title: %s', 'aifirstsaas' ),
										'<code>' . esc_html( $aifirst_page_seo_meta['default_title'] ) . '</code>'
									);
									?>
								</p>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>

				<h2 style="margin-top:28px;"><?php esc_html_e( 'Homepage', 'aifirstsaas' ); ?></h2>
				<table class="form-table" role="presentation">
					<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Use plugin homepage', 'aifirstsaas' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="aifirst_own_home" value="1" <?php checked( 1, (int) get_option( 'aifirst_own_home', 1 ) ); ?> />
								<?php esc_html_e( "Let the directory plugin control the site's homepage layout.", 'aifirstsaas' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'When on, the home URL ( / ) renders the plugin\'s front-page.php template (hero, "This week in AI features", leaderboard, trending comparisons, About panel). Turn off to let your theme own the homepage.', 'aifirstsaas' ); ?>
							</p>
						</td>
					</tr>
					</tbody>
				</table>

				<?php
				// @since 0.10.0 — Danger zone. Explicit opt-in before
				// deletion of the plugin from wp-admin drops any data.
				// Default stays OFF so accidental "Delete" clicks don't
				// wipe content, matching the behavior of WooCommerce and
				// other data-heavy plugins.
				$aifirst_delete_on_uninstall = (int) get_option( 'aifirst_delete_data_on_uninstall', 0 );
				?>
				<h2 id="aifirst-danger-zone" style="margin-top:40px; padding:10px 14px; border-left:4px solid #b32d2e; background:#fff5f5; color:#8a1f1f;">
					<?php esc_html_e( '⚠ Danger zone', 'aifirstsaas' ); ?>
				</h2>
				<div style="border:1px solid #f0c0c0; background:#fff9f9; padding:14px 18px; max-width:760px;">
					<table class="form-table" role="presentation" style="margin-top:0;">
						<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Delete all data on uninstall', 'aifirstsaas' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="aifirst_delete_data_on_uninstall" value="1" <?php checked( 1, $aifirst_delete_on_uninstall ); ?> />
									<strong style="color:#b32d2e;"><?php esc_html_e( 'When this plugin is deleted, permanently remove all plugin data', 'aifirstsaas' ); ?></strong>
								</label>
								<p class="description" style="margin-top:8px;">
									<?php esc_html_e( "Danger zone. When enabled, deleting this plugin from the Plugins page will permanently remove all tool data, FAQs, plans, AI Radar entries, and all other plugin content. Leave this OFF unless you intend to fully remove the plugin and its data. Deactivating the plugin is always safe; this only affects deletion.", 'aifirstsaas' ); ?>
								</p>
								<p class="description" style="margin-top:6px;">
									<?php
									printf(
										/* translators: %s: link to Export page */
										wp_kses(
											__( 'Before turning this on, download a snapshot from <a href="%s">Export / Backup</a>.', 'aifirstsaas' ),
											array( 'a' => array( 'href' => array() ) )
										),
										esc_url( admin_url( 'edit.php?post_type=aifirst_tool&page=' . AIFirst_Export::PAGE_SLUG ) )
									);
									?>
								</p>
							</td>
						</tr>
						</tbody>
					</table>
				</div>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
