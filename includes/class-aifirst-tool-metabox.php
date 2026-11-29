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
		add_action( 'save_post_aifirst_tool', array( $this, 'save_meta' ), 10, 2 );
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
