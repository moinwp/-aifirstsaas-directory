<?php
/**
 * Per-tool metabox on the aifirst_tool edit screen.
 *
 * Currently exposes one toggle — the SEO link policy — but is the
 * natural home for future single-field admin controls that don't
 * belong in the Quick Add intake surface.
 *
 * @package AIFirst
 * @since   0.8.6
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Tool_Metabox.
 *
 * @since 0.8.6
 */
class AIFirst_Tool_Metabox {

	const META_LINK_FOLLOW = '_aifirst_link_follow';
	const NONCE            = 'aifirst_tool_metabox';

	/**
	 * Hook registrations.
	 *
	 * @since 0.8.6
	 * @return void
	 */
	public function register() {
		add_action( 'add_meta_boxes_aifirst_tool', array( $this, 'add_metabox' ) );
		add_action( 'add_meta_boxes_aifirst_tool', array( $this, 'add_logo_metabox' ) );
		add_action( 'save_post_aifirst_tool', array( $this, 'save_meta' ), 10, 2 );
		add_action( 'save_post_aifirst_tool', array( $this, 'save_logo_meta' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_logo_assets' ) );
	}

	/**
	 * Register the Logo metabox.
	 *
	 * @since 0.8.8
	 * @return void
	 */
	public function add_logo_metabox() {
		add_meta_box(
			'aifirst-tool-logo',
			__( 'Logo', 'aifirstsaas' ),
			array( $this, 'render_logo' ),
			'aifirst_tool',
			'side',
			'default'
		);
	}

	/**
	 * Enqueue the media library picker on the aifirst_tool edit screen.
	 *
	 * @since 0.8.8
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_logo_assets( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'aifirst_tool' !== $screen->post_type ) {
			return;
		}
		wp_enqueue_media();
	}

	/**
	 * Render the Logo metabox UI.
	 *
	 * @since 0.8.8
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public function render_logo( $post ) {
		wp_nonce_field( self::NONCE . '_logo', 'aifirst_tool_logo_nonce' );
		$aid      = (int) get_post_meta( $post->ID, AIFirst_Logo::META_MANUAL_ID, true );
		$aurl     = (string) get_post_meta( $post->ID, AIFirst_Logo::META_MANUAL_URL, true );
		$preview  = '';
		if ( $aid > 0 ) {
			$preview = (string) wp_get_attachment_image_url( $aid, 'thumbnail' );
		}
		if ( '' === $preview && '' !== $aurl ) {
			$preview = $aurl;
		}
		$resolved = AIFirst_Logo::resolve( $post->ID );
		?>
		<div class="aifirst-logo-field">
			<div class="aifirst-logo-field__preview"
				style="width:72px; height:72px; border:1px solid #c3c4c7; border-radius:8px; background:#fff; display:flex; align-items:center; justify-content:center; overflow:hidden; margin-bottom:10px;">
				<?php if ( '' !== $preview ) : ?>
					<img id="aifirst-logo-preview" src="<?php echo esc_url( $preview ); ?>" alt="" style="max-width:100%; max-height:100%; object-fit:contain;" />
				<?php else : ?>
					<img id="aifirst-logo-preview" src="" alt="" style="display:none; max-width:100%; max-height:100%; object-fit:contain;" />
					<span id="aifirst-logo-empty" style="color:#787c82; font-size:11px; text-align:center; padding:4px;">
						<?php esc_html_e( 'No manual logo', 'aifirstsaas' ); ?>
					</span>
				<?php endif; ?>
			</div>

			<input type="hidden" id="aifirst-logo-id" name="aifirst_manual_logo_id" value="<?php echo esc_attr( (string) $aid ); ?>" />
			<input type="hidden" id="aifirst-logo-url" name="aifirst_manual_logo_url" value="<?php echo esc_attr( $aurl ); ?>" />

			<p style="margin:0 0 8px;">
				<button type="button" class="button button-secondary" id="aifirst-logo-choose">
					<?php echo ( $aid > 0 || '' !== $aurl ) ? esc_html__( 'Change logo', 'aifirstsaas' ) : esc_html__( 'Upload / choose logo', 'aifirstsaas' ); ?>
				</button>
				<button type="button" class="button-link" id="aifirst-logo-clear" style="margin-left:6px; color:#b32d2e; <?php echo ( $aid > 0 || '' !== $aurl ) ? '' : 'display:none;'; ?>">
					<?php esc_html_e( 'Clear manual logo', 'aifirstsaas' ); ?>
				</button>
			</p>

			<p class="description" style="margin:0;">
				<?php esc_html_e( 'Overrides automatic resolution. When cleared, the logo falls back to: WordPress.org icon (if slug set) → Google favicon → initials circle.', 'aifirstsaas' ); ?>
			</p>

			<?php if ( null !== $resolved && 0 === $aid && '' === $aurl ) : ?>
				<p class="description" style="margin-top:8px;">
					<?php esc_html_e( 'Currently resolving to:', 'aifirstsaas' ); ?>
					<br><code style="font-size:10px; word-break:break-all;"><?php echo esc_html( $resolved ); ?></code>
				</p>
			<?php endif; ?>
		</div>
		<script>
		( function () {
			var chooseBtn  = document.getElementById( 'aifirst-logo-choose' );
			var clearBtn   = document.getElementById( 'aifirst-logo-clear' );
			var preview    = document.getElementById( 'aifirst-logo-preview' );
			var emptyMsg   = document.getElementById( 'aifirst-logo-empty' );
			var idInput    = document.getElementById( 'aifirst-logo-id' );
			var urlInput   = document.getElementById( 'aifirst-logo-url' );
			if ( ! chooseBtn || ! window.wp || ! window.wp.media ) { return; }

			var frame;
			chooseBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				if ( frame ) { frame.open(); return; }
				frame = wp.media( {
					title:    <?php echo wp_json_encode( __( 'Select logo', 'aifirstsaas' ) ); ?>,
					button:   { text: <?php echo wp_json_encode( __( 'Use this logo', 'aifirstsaas' ) ); ?> },
					library:  { type: 'image' },
					multiple: false
				} );
				frame.on( 'select', function () {
					var att = frame.state().get( 'selection' ).first().toJSON();
					idInput.value  = att.id;
					urlInput.value = '';
					if ( preview ) {
						preview.src = ( att.sizes && att.sizes.thumbnail ) ? att.sizes.thumbnail.url : att.url;
						preview.style.display = '';
					}
					if ( emptyMsg ) { emptyMsg.style.display = 'none'; }
					clearBtn.style.display = '';
					chooseBtn.textContent = <?php echo wp_json_encode( __( 'Change logo', 'aifirstsaas' ) ); ?>;
				} );
				frame.open();
			} );

			clearBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				idInput.value  = '';
				urlInput.value = '';
				if ( preview ) { preview.src = ''; preview.style.display = 'none'; }
				if ( emptyMsg ) { emptyMsg.style.display = ''; }
				clearBtn.style.display = 'none';
				chooseBtn.textContent = <?php echo wp_json_encode( __( 'Upload / choose logo', 'aifirstsaas' ) ); ?>;
			} );
		} )();
		</script>
		<?php
	}

	/**
	 * Save handler for the Logo metabox.
	 *
	 * @since 0.8.8
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public function save_logo_meta( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['aifirst_tool_logo_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['aifirst_tool_logo_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE . '_logo' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$aid = isset( $_POST['aifirst_manual_logo_id'] ) ? absint( wp_unslash( $_POST['aifirst_manual_logo_id'] ) ) : 0;
		$url = isset( $_POST['aifirst_manual_logo_url'] ) ? esc_url_raw( wp_unslash( $_POST['aifirst_manual_logo_url'] ) ) : '';

		if ( $aid > 0 ) {
			update_post_meta( $post_id, AIFirst_Logo::META_MANUAL_ID, $aid );
			// Clear any legacy URL — the attachment wins and keeping
			// both would make the resolution chain ambiguous.
			delete_post_meta( $post_id, AIFirst_Logo::META_MANUAL_URL );
		} elseif ( '' !== $url ) {
			delete_post_meta( $post_id, AIFirst_Logo::META_MANUAL_ID );
			update_post_meta( $post_id, AIFirst_Logo::META_MANUAL_URL, $url );
		} else {
			delete_post_meta( $post_id, AIFirst_Logo::META_MANUAL_ID );
			delete_post_meta( $post_id, AIFirst_Logo::META_MANUAL_URL );
		}
	}

	/**
	 * Register the metabox.
	 *
	 * @since 0.8.6
	 * @return void
	 */
	public function add_metabox() {
		add_meta_box(
			'aifirst-tool-seo',
			__( 'Link attribute', 'aifirstsaas' ),
			array( $this, 'render' ),
			'aifirst_tool',
			'side',
			'default'
		);
	}

	/**
	 * Render the metabox UI.
	 *
	 * @since 0.8.6
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public function render( $post ) {
		wp_nonce_field( self::NONCE, 'aifirst_tool_metabox_nonce' );
		$current = self::get_choice( $post->ID );
		$default = (string) get_option( 'aifirst_link_follow', 'nofollow' );
		?>
		<p style="margin:0 0 6px;"><strong><?php esc_html_e( 'Website link rel', 'aifirstsaas' ); ?></strong></p>
		<select name="aifirst_link_follow" style="width:100%;">
			<option value="default" <?php selected( $current, 'default' ); ?>>
				<?php echo esc_html( sprintf( /* translators: %s: current site-wide default */ __( 'Use site default (%s)', 'aifirstsaas' ), $default ) ); ?>
			</option>
			<option value="dofollow" <?php selected( $current, 'dofollow' ); ?>><?php esc_html_e( 'dofollow', 'aifirstsaas' ); ?></option>
			<option value="nofollow" <?php selected( $current, 'nofollow' ); ?>><?php esc_html_e( 'nofollow', 'aifirstsaas' ); ?></option>
		</select>
		<p class="description" style="margin-top:6px;">
			<?php esc_html_e( 'Controls the rel attribute on this tool\'s Visit Website link. Overrides the site-wide default. Always includes rel="noopener noreferrer".', 'aifirstsaas' ); ?>
		</p>
		<?php
	}

	/**
	 * Save handler.
	 *
	 * @since 0.8.6
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public function save_meta( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['aifirst_tool_metabox_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['aifirst_tool_metabox_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$raw   = isset( $_POST['aifirst_link_follow'] ) ? sanitize_key( wp_unslash( $_POST['aifirst_link_follow'] ) ) : 'default';
		$clean = self::sanitize_choice( $raw );
		if ( 'default' === $clean ) {
			delete_post_meta( $post_id, self::META_LINK_FOLLOW );
		} else {
			update_post_meta( $post_id, self::META_LINK_FOLLOW, $clean );
		}
	}

	/**
	 * Normalise a stored / submitted choice.
	 *
	 * @since 0.8.6
	 * @param string $value Raw.
	 * @return string One of 'default' | 'dofollow' | 'nofollow'.
	 */
	public static function sanitize_choice( $value ) {
		$value = sanitize_key( (string) $value );
		if ( 'dofollow' === $value || 'nofollow' === $value ) {
			return $value;
		}
		return 'default';
	}

	/**
	 * Read the current per-tool choice. 'default' means "fall back to
	 * the site-wide option".
	 *
	 * @since 0.8.6
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_choice( $post_id ) {
		$v = get_post_meta( (int) $post_id, self::META_LINK_FOLLOW, true );
		return self::sanitize_choice( '' === $v ? 'default' : (string) $v );
	}
}
