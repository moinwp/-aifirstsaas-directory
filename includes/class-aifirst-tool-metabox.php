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
		add_action( 'add_meta_boxes_aifirst_tool', array( $this, 'add_screenshot_metabox' ) );
		add_action( 'save_post_aifirst_tool', array( $this, 'save_meta' ), 10, 2 );
		add_action( 'save_post_aifirst_tool', array( $this, 'save_logo_meta' ), 10, 2 );
		add_action( 'save_post_aifirst_tool', array( $this, 'save_screenshot_meta' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_logo_assets' ) );
		add_action( 'wp_ajax_aifirst_fetch_tool_og', array( $this, 'ajax_fetch_tool_og' ) );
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

	// =====================================================================
	// Screenshot metabox (@since 0.11.0)
	// =====================================================================

	const NONCE_SCREENSHOT     = 'aifirst_tool_screenshot';
	const NONCE_FETCH_OG       = 'aifirst_tool_fetch_og';

	/**
	 * Register the Screenshot metabox.
	 *
	 * @since 0.11.0
	 * @return void
	 */
	public function add_screenshot_metabox() {
		add_meta_box(
			'aifirst-tool-screenshot',
			__( 'Tool Screenshot', 'aifirstsaas' ),
			array( $this, 'render_screenshot' ),
			'aifirst_tool',
			'side',
			'default'
		);
	}

	/**
	 * Render the Screenshot metabox UI: media picker + alt text + per-tool
	 * "Fetch OG image" button.
	 *
	 * @since 0.11.0
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public function render_screenshot( $post ) {
		wp_nonce_field( self::NONCE_SCREENSHOT, 'aifirst_tool_screenshot_nonce' );
		$meta = AIFirst_Query::tool_meta( $post->ID );
		$url  = $meta && isset( $meta->screenshot_url ) ? (string) $meta->screenshot_url : '';
		$alt  = $meta && isset( $meta->screenshot_alt ) ? (string) $meta->screenshot_alt : '';
		$ajax = admin_url( 'admin-ajax.php' );
		$ajax_nonce = wp_create_nonce( self::NONCE_FETCH_OG );
		?>
		<div class="aifirst-screenshot-field">
			<div class="aifirst-screenshot-field__preview"
				style="border:1px solid #c3c4c7; border-radius:6px; background:#f6f7f7; padding:4px; min-height:80px; display:flex; align-items:center; justify-content:center; margin-bottom:10px; overflow:hidden;">
				<?php if ( '' !== $url ) : ?>
					<img id="aifirst-screenshot-preview" src="<?php echo esc_url( $url ); ?>" alt="" style="max-width:100%; max-height:160px; object-fit:contain;" />
				<?php else : ?>
					<img id="aifirst-screenshot-preview" src="" alt="" style="display:none; max-width:100%; max-height:160px; object-fit:contain;" />
					<span id="aifirst-screenshot-empty" style="color:#787c82; font-size:11px;">
						<?php esc_html_e( 'No screenshot yet', 'aifirstsaas' ); ?>
					</span>
				<?php endif; ?>
			</div>

			<input type="hidden" id="aifirst-screenshot-url" name="aifirst_screenshot_url" value="<?php echo esc_attr( $url ); ?>" />

			<p style="margin:0 0 8px;">
				<button type="button" class="button button-secondary" id="aifirst-screenshot-choose">
					<?php echo '' !== $url ? esc_html__( 'Change screenshot', 'aifirstsaas' ) : esc_html__( 'Upload / choose screenshot', 'aifirstsaas' ); ?>
				</button>
				<button type="button" class="button-link" id="aifirst-screenshot-clear" style="margin-left:6px; color:#b32d2e; <?php echo '' !== $url ? '' : 'display:none;'; ?>">
					<?php esc_html_e( 'Clear', 'aifirstsaas' ); ?>
				</button>
			</p>

			<p style="margin:0 0 6px;">
				<label for="aifirst-screenshot-alt" style="display:block; font-weight:600; font-size:12px;">
					<?php esc_html_e( 'Screenshot Alt Text', 'aifirstsaas' ); ?>
				</label>
				<input type="text" id="aifirst-screenshot-alt" name="aifirst_screenshot_alt" value="<?php echo esc_attr( $alt ); ?>" style="width:100%;" placeholder="<?php esc_attr_e( 'e.g. Notion workspace with AI writer panel', 'aifirstsaas' ); ?>" />
			</p>

			<p style="margin:12px 0 0;">
				<button type="button" class="button" id="aifirst-screenshot-fetch" data-post-id="<?php echo (int) $post->ID; ?>">
					<?php esc_html_e( 'Fetch OG Image from website', 'aifirstsaas' ); ?>
				</button>
				<span id="aifirst-screenshot-fetch-status" style="margin-left:8px; font-size:12px;"></span>
			</p>
			<p class="description" style="margin-top:6px;">
				<?php esc_html_e( 'A manual upload always wins over the OG fetch. "Fetch OG Image" replaces the current screenshot for this tool only.', 'aifirstsaas' ); ?>
			</p>
		</div>
		<script>
		( function () {
			var chooseBtn = document.getElementById( 'aifirst-screenshot-choose' );
			var clearBtn  = document.getElementById( 'aifirst-screenshot-clear' );
			var fetchBtn  = document.getElementById( 'aifirst-screenshot-fetch' );
			var status    = document.getElementById( 'aifirst-screenshot-fetch-status' );
			var preview   = document.getElementById( 'aifirst-screenshot-preview' );
			var empty     = document.getElementById( 'aifirst-screenshot-empty' );
			var urlInput  = document.getElementById( 'aifirst-screenshot-url' );
			var altInput  = document.getElementById( 'aifirst-screenshot-alt' );
			if ( ! chooseBtn || ! window.wp || ! window.wp.media ) { return; }

			function showPreview( src ) {
				if ( ! preview ) { return; }
				preview.src = src;
				preview.style.display = src ? '' : 'none';
				if ( empty ) { empty.style.display = src ? 'none' : ''; }
				if ( clearBtn ) { clearBtn.style.display = src ? '' : 'none'; }
				chooseBtn.textContent = src
					? <?php echo wp_json_encode( __( 'Change screenshot', 'aifirstsaas' ) ); ?>
					: <?php echo wp_json_encode( __( 'Upload / choose screenshot', 'aifirstsaas' ) ); ?>;
			}

			var frame;
			chooseBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				if ( frame ) { frame.open(); return; }
				frame = wp.media( {
					title:    <?php echo wp_json_encode( __( 'Select tool screenshot', 'aifirstsaas' ) ); ?>,
					button:   { text: <?php echo wp_json_encode( __( 'Use this screenshot', 'aifirstsaas' ) ); ?> },
					library:  { type: 'image' },
					multiple: false
				} );
				frame.on( 'select', function () {
					var att = frame.state().get( 'selection' ).first().toJSON();
					urlInput.value = att.url;
					showPreview( att.url );
				} );
				frame.open();
			} );

			clearBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				urlInput.value = '';
				showPreview( '' );
			} );

			fetchBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				fetchBtn.disabled = true;
				status.textContent = <?php echo wp_json_encode( __( 'Fetching…', 'aifirstsaas' ) ); ?>;
				status.style.color = '#787c82';
				var form = new FormData();
				form.append( 'action',  'aifirst_fetch_tool_og' );
				form.append( '_wpnonce', <?php echo wp_json_encode( $ajax_nonce ); ?> );
				form.append( 'post_id', fetchBtn.getAttribute( 'data-post-id' ) );
				fetch( <?php echo wp_json_encode( $ajax ); ?>, { method: 'POST', credentials: 'same-origin', body: form } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( json ) {
						fetchBtn.disabled = false;
						if ( json && json.success ) {
							urlInput.value = json.data.screenshot_url || '';
							if ( json.data.screenshot_alt && altInput && ! altInput.value ) {
								altInput.value = json.data.screenshot_alt;
							}
							showPreview( json.data.screenshot_url || '' );
							status.textContent = <?php echo wp_json_encode( __( 'Fetched.', 'aifirstsaas' ) ); ?>;
							status.style.color = '#2a7a2a';
						} else {
							status.textContent = ( json && json.data && json.data.message ) ? json.data.message : <?php echo wp_json_encode( __( 'Fetch failed.', 'aifirstsaas' ) ); ?>;
							status.style.color = '#b32d2e';
						}
					} )
					.catch( function () {
						fetchBtn.disabled = false;
						status.textContent = <?php echo wp_json_encode( __( 'Network error.', 'aifirstsaas' ) ); ?>;
						status.style.color = '#b32d2e';
					} );
			} );
		} )();
		</script>
		<?php
	}

	/**
	 * Persist the manual screenshot URL + alt from the metabox straight
	 * into wp_aifirst_tool_meta. The media library picker already stored
	 * the image itself; we only carry the URL + alt.
	 *
	 * @since 0.11.0
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public function save_screenshot_meta( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['aifirst_tool_screenshot_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['aifirst_tool_screenshot_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_SCREENSHOT ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$url = isset( $_POST['aifirst_screenshot_url'] ) ? esc_url_raw( wp_unslash( $_POST['aifirst_screenshot_url'] ) ) : '';
		$alt = isset( $_POST['aifirst_screenshot_alt'] ) ? sanitize_text_field( wp_unslash( $_POST['aifirst_screenshot_alt'] ) ) : '';

		// If user cleared the URL and alt stayed, drop both — a stale
		// alt without an image is noise.
		if ( '' === $url ) {
			$alt = '';
		}

		AIFirst_OG_Fetch::update_screenshot( (int) $post_id, $url, $alt );
	}

	/**
	 * AJAX handler for the per-tool Fetch OG button.
	 *
	 * @since 0.11.0
	 * @return void
	 */
	public function ajax_fetch_tool_og() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden.', 'aifirstsaas' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_FETCH_OG );

		$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
		if ( $post_id <= 0 || 'aifirst_tool' !== get_post_type( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid tool.', 'aifirstsaas' ) ), 400 );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden.', 'aifirstsaas' ) ), 403 );
		}

		$result = AIFirst_OG_Fetch::fetch_for_tool( $post_id );
		if ( ! $result['ok'] ) {
			wp_send_json_error( array( 'message' => $result['message'], 'status' => $result['status'] ) );
		}
		$meta = AIFirst_Query::tool_meta( $post_id );
		wp_send_json_success(
			array(
				'screenshot_url' => $result['screenshot_url'],
				'screenshot_alt' => $meta && isset( $meta->screenshot_alt ) ? (string) $meta->screenshot_alt : '',
				'message'        => $result['message'],
			)
		);
	}
}
