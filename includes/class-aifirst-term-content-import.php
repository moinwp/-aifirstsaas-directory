<?php
/**
 * CSV content importer for category and feature term meta.
 *
 * Owns two near-identical admin pages (Categories -> Bulk Import Content,
 * AI Features -> Bulk Import Content) that read a CSV of editorial
 * fields keyed by term slug and upsert rows into {prefix}category_meta
 * / {prefix}feature_meta. Non-empty cells overwrite; blanks preserve.
 *
 * Why this and not AIFirst_CSV_Importer?
 *   The tool importer is write-tool-record-shaped: it validates against
 *   AIFirst_Record and feeds AIFirst_Intake, which expects a Tool
 *   payload. Term content lives in a different schema (category_meta,
 *   feature_meta, both keyed on term_id) and has a different cadence —
 *   editors update categories independently from tools — so routing it
 *   through the tool pipeline would have to invent a Tool shell for
 *   each row. One shared class, two taxonomies, keeps the surface
 *   small while letting each taxonomy declare its own column schema.
 *
 * @package AIFirst
 * @since   0.12.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Term_Content_Import.
 *
 * @since 0.12.0
 */
class AIFirst_Term_Content_Import {

	const NONCE_CAT  = 'aifirst_cat_content_import';
	const NONCE_FEAT = 'aifirst_feat_content_import';

	/**
	 * Register the two admin pages + their POST handlers.
	 *
	 * @since 0.12.0
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menus' ), 30 );
		add_action( 'admin_post_aifirst_import_cat_content', array( $this, 'handle_post_cat' ) );
		add_action( 'admin_post_aifirst_import_feat_content', array( $this, 'handle_post_feat' ) );
		add_action( 'admin_post_aifirst_download_term_skipped', array( $this, 'download_skipped' ) );
	}

	/**
	 * Stream a one-off CSV of skipped rows from a transient token.
	 *
	 * @since 0.12.0
	 * @return void
	 */
	public function download_skipped() {
		if ( ! current_user_can( AIFirst_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'aifirstsaas' ) );
		}
		$token = isset( $_GET['token'] ) ? sanitize_key( wp_unslash( $_GET['token'] ) ) : '';
		if ( '' === $token || 0 !== strpos( $token, 'aifirst_import_skipped_' ) ) {
			wp_die( esc_html__( 'Invalid token.', 'aifirstsaas' ) );
		}
		$rows = get_transient( $token );
		if ( ! is_array( $rows ) ) {
			wp_die( esc_html__( 'Report has expired. Re-run the import.', 'aifirstsaas' ) );
		}
		delete_transient( $token );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="aifirst-skipped.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, array( 'slug', 'reason' ) );
		foreach ( $rows as $r ) {
			fputcsv( $out, array( (string) ( $r['slug'] ?? '' ), (string) ( $r['reason'] ?? '' ) ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Add submenus under the two taxonomy edit screens.
	 *
	 * @since 0.12.0
	 * @return void
	 */
	public function add_menus() {
		add_submenu_page(
			'edit-tags.php?taxonomy=aifirst_category&post_type=aifirst_tool',
			__( 'Bulk Import Category Content', 'aifirstsaas' ),
			__( 'Bulk Import Content', 'aifirstsaas' ),
			AIFirst_Admin::CAP,
			'aifirst-cat-content-import',
			array( $this, 'render_cat_page' )
		);
		add_submenu_page(
			'edit-tags.php?taxonomy=aifirst_feature&post_type=aifirst_tool',
			__( 'Bulk Import Feature Content', 'aifirstsaas' ),
			__( 'Bulk Import Content', 'aifirstsaas' ),
			AIFirst_Admin::CAP,
			'aifirst-feat-content-import',
			array( $this, 'render_feat_page' )
		);

		// @since 0.12.2 — WP hides submenus nested under the taxonomy
		// edit-tags.php parent, so register the same page callbacks
		// under the plugin's main Tools CPT menu as well; the slug is
		// identical, so both entry points render the same screen and
		// no duplicate page renders.
		add_submenu_page(
			'edit.php?post_type=aifirst_tool',
			__( 'Bulk Import Category Content', 'aifirstsaas' ),
			__( 'Bulk Import Category Content', 'aifirstsaas' ),
			AIFirst_Admin::CAP,
			'aifirst-cat-content-import',
			array( $this, 'render_cat_page' )
		);
		add_submenu_page(
			'edit.php?post_type=aifirst_tool',
			__( 'Bulk Import Feature Content', 'aifirstsaas' ),
			__( 'Bulk Import Feature Content', 'aifirstsaas' ),
			AIFirst_Admin::CAP,
			'aifirst-feat-content-import',
			array( $this, 'render_feat_page' )
		);
	}

	/**
	 * Column spec for category_meta.
	 *
	 * @since 0.12.0
	 * @return array
	 */
	protected function category_spec() {
		return array(
			'taxonomy'    => 'aifirst_category',
			'table'       => 'aifirst_category_meta',
			'slug_column' => 'category_slug',
			'string_cols' => array( 'intro', 'ai_adoption', 'what_we_track', 'meta_title', 'meta_description' ),
			'pipe_cols'   => array( 'key_features' ), // JSON array of slugs.
			'faq_cols'    => array( 'faq' ),
		);
	}

	/**
	 * Column spec for feature_meta.
	 *
	 * @since 0.12.0
	 * @return array
	 */
	protected function feature_spec() {
		return array(
			'taxonomy'    => 'aifirst_feature',
			'table'       => 'aifirst_feature_meta',
			'slug_column' => 'feature_slug',
			// `description` is the legacy pre-0.12 column we reuse for
			// "definition"; `evaluate` for "evaluation_methodology";
			// `vendors_dont_tell_you` for the brief's identically-shaped
			// column. One row holds both old and new content so editors
			// can migrate incrementally.
			'string_cols' => array( 'description', 'vendors_dont_tell_you', 'evaluate', 'meta_title', 'meta_description' ),
			'pipe_cols'   => array( 'what_to_look_for' ), // JSON array of bullet strings.
			'faq_cols'    => array( 'faq' ),
			// CSV column aliases: brief's names on the left, DB columns on the right.
			'aliases'     => array(
				'definition'                 => 'description',
				'what_vendors_dont_tell_you' => 'vendors_dont_tell_you',
				'evaluation_methodology'     => 'evaluate',
			),
		);
	}

	/**
	 * Render the category import page.
	 *
	 * @since 0.12.0
	 * @return void
	 */
	public function render_cat_page() {
		$this->render_page(
			array(
				'title'     => __( 'Bulk Import Category Content', 'aifirstsaas' ),
				'action'    => 'aifirst_import_cat_content',
				'nonce'     => self::NONCE_CAT,
				'desc'      => __( 'Upload a CSV with one row per category. Columns: category_slug, intro, ai_adoption, key_features, faq, what_we_track, meta_title, meta_description. Blank cells preserve existing content.', 'aifirstsaas' ),
				'fmt_hint'  => __( 'key_features = pipe-separated feature slugs. faq = question=…~answer=…||question=…~answer=…', 'aifirstsaas' ),
			)
		);
	}

	/**
	 * Render the feature import page.
	 *
	 * @since 0.12.0
	 * @return void
	 */
	public function render_feat_page() {
		$this->render_page(
			array(
				'title'    => __( 'Bulk Import Feature Content', 'aifirstsaas' ),
				'action'   => 'aifirst_import_feat_content',
				'nonce'    => self::NONCE_FEAT,
				'desc'     => __( 'Upload a CSV with one row per feature. Columns: feature_slug, definition, what_to_look_for, what_vendors_dont_tell_you, faq, evaluation_methodology, meta_title, meta_description. Blank cells preserve existing content.', 'aifirstsaas' ),
				'fmt_hint' => __( 'what_to_look_for = pipe-separated bullet strings. faq = question=…~answer=…||question=…~answer=…', 'aifirstsaas' ),
			)
		);
	}

	/**
	 * Shared render for both pages.
	 *
	 * @since 0.12.0
	 * @param array $cfg Page config.
	 * @return void
	 */
	protected function render_page( array $cfg ) {
		if ( ! current_user_can( AIFirst_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'aifirstsaas' ) );
		}

		$notice = $this->get_flash_notice( $cfg['nonce'] );
		?>
		<div class="wrap aifirst-wrap">
			<h1><?php echo esc_html( $cfg['title'] ); ?></h1>
			<p class="description" style="max-width:720px;"><?php echo esc_html( $cfg['desc'] ); ?></p>
			<p class="description" style="max-width:720px; font-family: Menlo, monospace; font-size: 12px;"><?php echo esc_html( $cfg['fmt_hint'] ); ?></p>

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['level'] ); ?>" style="margin-top:14px;"><p><?php echo wp_kses_post( $notice['message'] ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="margin-top:14px;">
				<?php wp_nonce_field( $cfg['nonce'] ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( $cfg['action'] ); ?>" />
				<p>
					<label>
						<strong><?php esc_html_e( 'CSV file', 'aifirstsaas' ); ?></strong><br/>
						<input type="file" name="aifirst_csv" accept=".csv" required />
					</label>
				</p>
				<p>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Import', 'aifirstsaas' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * admin-post: category import.
	 *
	 * @since 0.12.0
	 * @return void
	 */
	public function handle_post_cat() {
		$this->handle_post( $this->category_spec(), self::NONCE_CAT, 'aifirst-cat-content-import', 'aifirst_tool', 'aifirst_category' );
	}

	/**
	 * admin-post: feature import.
	 *
	 * @since 0.12.0
	 * @return void
	 */
	public function handle_post_feat() {
		$this->handle_post( $this->feature_spec(), self::NONCE_FEAT, 'aifirst-feat-content-import', 'aifirst_tool', 'aifirst_feature' );
	}

	/**
	 * Shared POST handler. Reads the upload, iterates rows, upserts.
	 *
	 * @since 0.12.0
	 * @param array  $spec Column spec.
	 * @param string $nonce Nonce action.
	 * @param string $page_slug Admin page slug to redirect back to.
	 * @param string $post_type Admin page CPT prefix.
	 * @param string $taxonomy Taxonomy for the page.
	 * @return void
	 */
	protected function handle_post( array $spec, $nonce, $page_slug, $post_type, $taxonomy ) {
		if ( ! current_user_can( AIFirst_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to run this import.', 'aifirstsaas' ) );
		}
		check_admin_referer( $nonce );

		$redirect = add_query_arg(
			array(
				'page'      => $page_slug,
				'taxonomy'  => $taxonomy,
				'post_type' => $post_type,
			),
			admin_url( 'edit-tags.php' )
		);

		if ( empty( $_FILES['aifirst_csv']['tmp_name'] ) ) {
			$this->flash( $nonce, 'error', __( 'No file uploaded.', 'aifirstsaas' ) );
			wp_safe_redirect( $redirect );
			exit;
		}

		$tmp = (string) $_FILES['aifirst_csv']['tmp_name'];
		$fh  = fopen( $tmp, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			$this->flash( $nonce, 'error', __( 'Could not open the uploaded CSV.', 'aifirstsaas' ) );
			wp_safe_redirect( $redirect );
			exit;
		}

		$header = fgetcsv( $fh );
		if ( ! is_array( $header ) ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			$this->flash( $nonce, 'error', __( 'CSV is missing its header row.', 'aifirstsaas' ) );
			wp_safe_redirect( $redirect );
			exit;
		}
		$header = array_map( static function ( $h ) { return strtolower( trim( (string) $h ) ); }, $header );

		$aliases = isset( $spec['aliases'] ) ? (array) $spec['aliases'] : array();
		foreach ( $aliases as $csv_name => $db_col ) {
			$key = array_search( $csv_name, $header, true );
			if ( false !== $key ) {
				$header[ $key ] = $db_col;
			}
		}

		$updated     = 0;
		$unchanged   = 0;
		$skipped     = array();

		while ( ( $row = fgetcsv( $fh ) ) !== false ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
			if ( count( array_filter( $row, static function ( $v ) { return '' !== trim( (string) $v ); } ) ) === 0 ) {
				continue;
			}
			$assoc = array();
			foreach ( $header as $i => $col ) {
				$assoc[ $col ] = isset( $row[ $i ] ) ? (string) $row[ $i ] : '';
			}

			$slug = isset( $assoc[ $spec['slug_column'] ] ) ? sanitize_title( trim( $assoc[ $spec['slug_column'] ] ) ) : '';
			if ( '' === $slug ) {
				$skipped[] = array( 'slug' => '', 'reason' => 'empty-slug' );
				continue;
			}
			$term = get_term_by( 'slug', $slug, $spec['taxonomy'] );
			if ( ! $term || is_wp_error( $term ) ) {
				$skipped[] = array( 'slug' => $slug, 'reason' => 'unknown-term' );
				continue;
			}

			$payload = $this->build_payload( $assoc, $spec );
			if ( empty( $payload ) ) {
				++$unchanged;
				continue;
			}
			$ok = $this->upsert( $spec['table'], (int) $term->term_id, $payload );
			if ( $ok ) {
				++$updated;
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		// Flush per-term/term-aware caches bumped by the version counter.
		if ( class_exists( 'AIFirst_Cache' ) ) {
			AIFirst_Cache::flush_tool_caches();
		}

		$msg = sprintf(
			/* translators: 1: updated 2: unchanged 3: skipped */
			__( 'Done. %1$d updated, %2$d unchanged, %3$d skipped (unknown slug).', 'aifirstsaas' ),
			$updated,
			$unchanged,
			count( $skipped )
		);
		if ( ! empty( $skipped ) ) {
			$key = 'aifirst_import_skipped_' . get_current_user_id() . '_' . wp_generate_password( 10, false, false );
			set_transient( $key, $skipped, HOUR_IN_SECONDS );
			$msg .= ' <a href="' . esc_url( add_query_arg( array( 'action' => 'aifirst_download_term_skipped', 'token' => $key ), admin_url( 'admin-post.php' ) ) ) . '">' . esc_html__( 'Download skipped-rows CSV', 'aifirstsaas' ) . '</a>';
		}
		$this->flash( $nonce, 'success', $msg );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Build the subset of columns to upsert for this row. Omits any
	 * column whose source cell trimmed empty, so a blank preserves
	 * the stored value.
	 *
	 * @since 0.12.0
	 * @param array $assoc Row keyed by header.
	 * @param array $spec  Column spec.
	 * @return array
	 */
	protected function build_payload( array $assoc, array $spec ) {
		$out = array();

		foreach ( (array) $spec['string_cols'] as $col ) {
			if ( ! isset( $assoc[ $col ] ) ) {
				continue;
			}
			$v = trim( (string) $assoc[ $col ] );
			if ( '' === $v ) {
				continue;
			}
			// meta_title / meta_description stored as plain text; the
			// others may carry inline HTML (allowed set via wp_kses_post).
			if ( in_array( $col, array( 'meta_title', 'meta_description' ), true ) ) {
				$out[ $col ] = sanitize_text_field( $v );
			} else {
				$out[ $col ] = wp_kses_post( $v );
			}
		}

		foreach ( (array) $spec['pipe_cols'] as $col ) {
			if ( ! isset( $assoc[ $col ] ) ) {
				continue;
			}
			$raw = trim( (string) $assoc[ $col ] );
			if ( '' === $raw ) {
				continue;
			}
			$items = array_values( array_filter( array_map( 'trim', explode( '|', $raw ) ) ) );
			if ( empty( $items ) ) {
				continue;
			}
			$out[ $col ] = wp_json_encode( $items );
		}

		foreach ( (array) $spec['faq_cols'] as $col ) {
			if ( ! isset( $assoc[ $col ] ) ) {
				continue;
			}
			$pairs = $this->parse_faq( (string) $assoc[ $col ] );
			if ( empty( $pairs ) ) {
				continue;
			}
			$out[ $col ] = wp_json_encode( $pairs );
		}

		return $out;
	}

	/**
	 * Parse a `question=…~answer=…||question=…~answer=…` string into
	 * an array of {q, a} objects. Empty question or empty answer
	 * drops the pair silently.
	 *
	 * @since 0.12.0
	 * @param string $raw CSV cell.
	 * @return array
	 */
	protected function parse_faq( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return array();
		}
		$pairs = array();
		foreach ( explode( '||', $raw ) as $sub ) {
			$sub = trim( $sub );
			if ( '' === $sub ) {
				continue;
			}
			$q = '';
			$a = '';
			foreach ( explode( '~', $sub ) as $kv ) {
				$kv = trim( $kv );
				if ( '' === $kv ) { continue; }
				$eq = strpos( $kv, '=' );
				if ( false === $eq ) { continue; }
				$k = strtolower( trim( substr( $kv, 0, $eq ) ) );
				$v = trim( substr( $kv, $eq + 1 ) );
				if ( 'question' === $k ) { $q = $v; }
				if ( 'answer' === $k ) { $a = $v; }
			}
			if ( '' !== $q && '' !== $a ) {
				$pairs[] = array( 'q' => $q, 'a' => $a );
			}
		}
		return $pairs;
	}

	/**
	 * INSERT ON DUPLICATE KEY UPDATE on a *_meta table keyed by term_id.
	 *
	 * @since 0.12.0
	 * @param string $table   Unprefixed table name.
	 * @param int    $term_id Term ID.
	 * @param array  $cols    Column map.
	 * @return bool
	 */
	protected function upsert( $table, $term_id, array $cols ) {
		global $wpdb;
		$table = $wpdb->prefix . preg_replace( '/[^a-z_0-9]/i', '', $table );
		if ( empty( $cols ) ) {
			return false;
		}

		$existing = $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$table} WHERE term_id = %d LIMIT 1", $term_id ) );
		if ( null !== $existing ) {
			$cols['updated_at'] = current_time( 'mysql' );
			$where = array( 'term_id' => (int) $term_id );
			return false !== $wpdb->update( $table, $cols, $where );
		}

		$cols['term_id']    = (int) $term_id;
		$cols['created_at'] = current_time( 'mysql' );
		$cols['updated_at'] = current_time( 'mysql' );
		return false !== $wpdb->insert( $table, $cols );
	}

	/**
	 * Flash-notice helpers (transient keyed per user + nonce action).
	 *
	 * @since 0.12.0
	 */
	protected function flash( $nonce, $level, $message ) {
		set_transient( $this->flash_key( $nonce ), array( 'level' => $level, 'message' => $message ), 60 );
	}
	protected function get_flash_notice( $nonce ) {
		$key = $this->flash_key( $nonce );
		$v   = get_transient( $key );
		if ( $v ) {
			delete_transient( $key );
			return $v;
		}
		return null;
	}
	protected function flash_key( $nonce ) {
		return 'aifirst_term_import_flash_' . get_current_user_id() . '_' . md5( (string) $nonce );
	}
}
