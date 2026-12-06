<?php
/**
 * Radar-only, append-only CSV importer.
 *
 * Separate from the main tool importer (which is delete-and-insert on
 * sub-tables including radar). Each row is treated as a brand-new
 * draft radar entry — nothing is ever deleted and nothing is merged.
 *
 * Expected CSV columns:
 *   tool_id, change_type, change_date, title, summary, source_url,
 *   confidence, version_label
 *
 * Column mapping to the `wp_aifirst_radar` table (names kept in sync
 * with the Session 3 schema):
 *   title   -> what_changed
 *   summary -> why_it_matters
 *
 * Duplicate detection: a row is skipped when a radar row already
 * exists with the same (tool_id, what_changed, change_date) triple.
 *
 * @package AIFirst
 * @since   0.8.12
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Radar_Import.
 *
 * @since 0.8.12
 */
class AIFirst_Radar_Import {

	const PAGE_SLUG = 'aifirst-radar-import';
	const NONCE     = 'aifirst_radar_import';

	/**
	 * Admin-screen hook suffix (set after add_submenu_page returns).
	 *
	 * @since 0.8.12
	 * @var string
	 */
	protected $hook = '';

	/**
	 * Register hooks.
	 *
	 * @since 0.8.12
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 20 );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Add Tools → Import Radar.
	 *
	 * @since 0.8.12
	 * @return void
	 */
	public function add_menu() {
		$this->hook = (string) add_submenu_page(
			'edit.php?post_type=aifirst_tool',
			__( 'Import Radar Entries — AI First', 'aifirstsaas' ),
			__( 'Import Radar', 'aifirstsaas' ),
			AIFirst_Admin::CAP,
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Admin screen.
	 *
	 * @since 0.8.12
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( AIFirst_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'aifirstsaas' ) );
		}

		$report = null;

		if ( isset( $_POST['aifirst_radar_import_nonce'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_POST['aifirst_radar_import_nonce'] ) );
			if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Security check failed. Please try again.', 'aifirstsaas' ) . '</p></div>';
			} elseif ( empty( $_FILES['aifirst_radar_csv']['tmp_name'] ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'No file uploaded.', 'aifirstsaas' ) . '</p></div>';
			} else {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				$tmp = (string) $_FILES['aifirst_radar_csv']['tmp_name'];
				if ( ! is_uploaded_file( $tmp ) ) {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Upload failed.', 'aifirstsaas' ) . '</p></div>';
				} else {
					$report = self::import_file( $tmp );
				}
			}
		}

		?>
		<div class="wrap aifirst-wrap">
			<h1><?php esc_html_e( 'Import Radar Entries', 'aifirstsaas' ); ?></h1>

			<p class="description" style="max-width:720px;">
				<?php esc_html_e( 'Appends each CSV row as a new radar draft. Existing radar entries are never touched: no delete, no merge. Rows for unknown tool_ids are skipped, and rows that duplicate an existing entry on (tool_id + title + change_date) are skipped with a note.', 'aifirstsaas' ); ?>
			</p>

			<h2 style="margin-top:20px;"><?php esc_html_e( 'CSV format', 'aifirstsaas' ); ?></h2>
			<p class="description" style="max-width:720px;">
				<?php esc_html_e( 'Header row required. Expected columns, in any order:', 'aifirstsaas' ); ?>
			</p>
			<pre style="background:#f6f7f7; padding:10px; border:1px solid #c3c4c7; border-radius:4px; font-size:12px; max-width:720px; overflow-x:auto;">tool_id, change_type, change_date, title, summary, source_url, confidence, version_label</pre>

			<form method="post" enctype="multipart/form-data" style="margin-top:20px;">
				<?php wp_nonce_field( self::NONCE, 'aifirst_radar_import_nonce' ); ?>
				<p>
					<label for="aifirst-radar-csv" style="font-weight:600; display:block; margin-bottom:6px;">
						<?php esc_html_e( 'CSV file', 'aifirstsaas' ); ?>
					</label>
					<input id="aifirst-radar-csv" type="file" name="aifirst_radar_csv" accept=".csv,text/csv" required />
				</p>
				<?php submit_button( __( 'Append radar entries', 'aifirstsaas' ) ); ?>
			</form>

			<?php if ( null !== $report ) : ?>
				<h2 style="margin-top:28px;"><?php esc_html_e( 'Import report', 'aifirstsaas' ); ?></h2>
				<?php self::render_report( $report ); ?>
			<?php endif; ?>

			<h2 style="margin-top:28px;"><?php esc_html_e( 'REST endpoint', 'aifirstsaas' ); ?></h2>
			<p class="description" style="max-width:720px;">
				<?php
				printf(
					/* translators: %s: endpoint URL */
					esc_html__( 'Push CSV content directly to %s. Multipart (field name "csv") or raw-body CSV both work. Authenticate with an application password or an in-session nonce (X-WP-Nonce). The response is the same JSON report shown above.', 'aifirstsaas' ),
					'<code>' . esc_html( rest_url( AIFirst_REST::NAMESPACE_V1 . '/radar/import' ) ) . '</code>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Render a report array as an admin table + summary line.
	 *
	 * @since 0.8.12
	 * @param array $report Return value from import_file / import_string.
	 * @return void
	 */
	protected static function render_report( array $report ) {
		$inserted  = (int) ( $report['inserted'] ?? 0 );
		$unknown   = (int) ( $report['skipped_unknown'] ?? 0 );
		$duplicate = (int) ( $report['skipped_duplicate'] ?? 0 );
		$invalid   = (int) ( $report['skipped_invalid'] ?? 0 );
		$total     = $inserted + $unknown + $duplicate + $invalid;

		if ( ! empty( $report['errors'] ) ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Import failed.', 'aifirstsaas' ) . '</strong></p>';
			foreach ( (array) $report['errors'] as $err ) {
				echo '<p>' . esc_html( (string) $err ) . '</p>';
			}
			echo '</div>';
			return;
		}

		printf(
			'<div class="notice notice-%s"><p>%s</p></div>',
			$inserted > 0 ? 'success' : 'warning',
			esc_html(
				sprintf(
					/* translators: 1: inserted, 2: unknown, 3: duplicate, 4: invalid, 5: total rows */
					__( 'Processed %5$d rows: %1$d inserted, %2$d skipped (unknown tool), %3$d skipped (duplicate), %4$d skipped (invalid).', 'aifirstsaas' ),
					$inserted,
					$unknown,
					$duplicate,
					$invalid,
					$total
				)
			)
		);

		$rows = (array) ( $report['rows'] ?? array() );
		if ( empty( $rows ) ) {
			return;
		}
		echo '<table class="widefat striped" style="margin-top:12px;">';
		echo '<thead><tr><th>#</th><th>tool_id</th><th>title</th><th>change_date</th><th>' . esc_html__( 'Result', 'aifirstsaas' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $i => $r ) {
			$status = (string) ( $r['status'] ?? '' );
			$msg    = (string) ( $r['message'] ?? '' );
			printf(
				'<tr><td>%d</td><td><code>%s</code></td><td>%s</td><td>%s</td><td>%s%s</td></tr>',
				(int) ( $i + 1 ),
				esc_html( (string) ( $r['tool_id'] ?? '' ) ),
				esc_html( (string) ( $r['title'] ?? '' ) ),
				esc_html( (string) ( $r['change_date'] ?? '' ) ),
				esc_html( $status ),
				'' !== $msg ? ' <small style="color:#787c82;">' . esc_html( $msg ) . '</small>' : ''
			);
		}
		echo '</tbody></table>';
	}

	// ---------------------------------------------------------------
	// REST surface
	// ---------------------------------------------------------------

	/**
	 * Register POST /aifirst/v1/radar/import.
	 *
	 * @since 0.8.12
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			AIFirst_REST::NAMESPACE_V1,
			'/radar/import',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'handle_rest' ),
					'permission_callback' => array( $this, 'rest_permissions' ),
				),
			)
		);
	}

	/**
	 * manage_options is the baseline guard. Application passwords, a
	 * valid cookie + X-WP-Nonce, or any other WP auth that maps the
	 * current user to an admin all satisfy this.
	 *
	 * @since 0.8.12
	 * @return bool
	 */
	public function rest_permissions() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * REST handler. Accepts the CSV three ways:
	 *   1. multipart upload under field name "csv"
	 *   2. a JSON body { "csv": "...raw CSV text..." }
	 *   3. a raw request body with Content-Type: text/csv
	 *
	 * @since 0.8.12
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_rest( WP_REST_Request $request ) {
		$files = $request->get_file_params();
		if ( ! empty( $files['csv']['tmp_name'] ) && is_uploaded_file( $files['csv']['tmp_name'] ) ) {
			$report = self::import_file( (string) $files['csv']['tmp_name'] );
			return new WP_REST_Response( array( 'ok' => empty( $report['errors'] ), 'report' => $report ), 200 );
		}

		$body       = (string) $request->get_body();
		$ct_info    = $request->get_content_type();
		$ct         = is_array( $ct_info ) && isset( $ct_info['value'] ) ? (string) $ct_info['value'] : '';
		$csv        = '';
		if ( false !== stripos( $ct, 'application/json' ) ) {
			$json = json_decode( (string) $body, true );
			if ( is_array( $json ) && isset( $json['csv'] ) ) {
				$csv = (string) $json['csv'];
			}
		}
		if ( '' === $csv && '' !== $body && false !== stripos( $ct, 'csv' ) ) {
			$csv = (string) $body;
		}
		if ( '' === $csv ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => 'missing_csv',
					'hint'  => 'Upload as multipart "csv" field, a JSON body {"csv":"..."}, or raw body with Content-Type: text/csv.',
				),
				400
			);
		}

		$report = self::import_string( $csv );
		return new WP_REST_Response( array( 'ok' => empty( $report['errors'] ), 'report' => $report ), 200 );
	}

	// ---------------------------------------------------------------
	// Importer core
	// ---------------------------------------------------------------

	/**
	 * Import from a file path on disk.
	 *
	 * @since 0.8.12
	 * @param string $path Absolute path to a CSV file.
	 * @return array
	 */
	public static function import_file( $path ) {
		if ( ! is_readable( $path ) ) {
			return self::empty_report( array( __( 'CSV file is not readable.', 'aifirstsaas' ) ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$content = (string) file_get_contents( $path );
		if ( '' === trim( $content ) ) {
			return self::empty_report( array( __( 'CSV file is empty.', 'aifirstsaas' ) ) );
		}
		return self::import_string( $content );
	}

	/**
	 * Import from an in-memory CSV string.
	 *
	 * @since 0.8.12
	 * @param string $content Raw CSV text.
	 * @return array
	 */
	public static function import_string( $content ) {
		$content = (string) $content;
		if ( '' === trim( $content ) ) {
			return self::empty_report( array( __( 'CSV content is empty.', 'aifirstsaas' ) ) );
		}

		// str_getcsv per line, after splitting on CR/LF — portable
		// without needing a temp file.
		$lines = preg_split( "/\r\n|\n|\r/", $content );
		if ( ! is_array( $lines ) || empty( $lines ) ) {
			return self::empty_report( array( __( 'CSV has no rows.', 'aifirstsaas' ) ) );
		}

		$header_line = null;
		while ( null !== ( $candidate = array_shift( $lines ) ) ) {
			if ( '' !== trim( (string) $candidate ) ) {
				$header_line = (string) $candidate;
				break;
			}
		}
		if ( null === $header_line ) {
			return self::empty_report( array( __( 'CSV has no header row.', 'aifirstsaas' ) ) );
		}
		$header = array_map(
			static function ( $h ) {
				return strtolower( trim( (string) $h ) );
			},
			(array) str_getcsv( $header_line )
		);

		foreach ( array( 'tool_id', 'title', 'change_date' ) as $must ) {
			if ( ! in_array( $must, $header, true ) ) {
				return self::empty_report(
					array(
						sprintf(
							/* translators: %s: column name */
							__( 'CSV header is missing required column "%s".', 'aifirstsaas' ),
							$must
						),
					)
				);
			}
		}

		$report = self::empty_report();
		foreach ( $lines as $line ) {
			if ( '' === trim( (string) $line ) ) {
				continue;
			}
			$cols = (array) str_getcsv( (string) $line );
			$assoc = array();
			foreach ( $header as $i => $col ) {
				$assoc[ $col ] = isset( $cols[ $i ] ) ? (string) $cols[ $i ] : '';
			}
			self::import_row( $assoc, $report );
		}
		return $report;
	}

	/**
	 * Import a single associative row.
	 *
	 * @since 0.8.12
	 * @param array $assoc  Row keyed by lowercased header.
	 * @param array $report Mutated in place.
	 * @return void
	 */
	protected static function import_row( array $assoc, array &$report ) {
		$tool_id = sanitize_title( trim( (string) ( $assoc['tool_id'] ?? '' ) ) );
		$title   = trim( (string) ( $assoc['title'] ?? '' ) );
		$date    = self::normalise_date( (string) ( $assoc['change_date'] ?? '' ) );

		$row_record = array(
			'tool_id'     => $tool_id,
			'title'       => $title,
			'change_date' => $date,
		);

		if ( '' === $tool_id || '' === $title ) {
			$row_record['status']  = 'invalid';
			$row_record['message'] = __( 'tool_id and title are required.', 'aifirstsaas' );
			$report['skipped_invalid']++;
			$report['rows'][] = $row_record;
			return;
		}

		if ( ! self::tool_exists( $tool_id ) ) {
			$row_record['status']  = 'unknown_tool';
			$row_record['message'] = __( 'No published tool with that tool_id.', 'aifirstsaas' );
			$report['skipped_unknown']++;
			$report['rows'][] = $row_record;
			return;
		}

		if ( self::duplicate_exists( $tool_id, $title, $date ) ) {
			$row_record['status']  = 'duplicate';
			$row_record['message'] = __( 'Radar entry already exists for this tool_id + title + change_date.', 'aifirstsaas' );
			$report['skipped_duplicate']++;
			$report['rows'][] = $row_record;
			return;
		}

		global $wpdb;
		$table      = $wpdb->prefix . 'aifirst_radar';
		$change_type = sanitize_text_field( (string) ( $assoc['change_type'] ?? '' ) );
		$summary     = (string) ( $assoc['summary'] ?? '' );
		$source_url  = esc_url_raw( (string) ( $assoc['source_url'] ?? '' ) );
		$version     = sanitize_text_field( (string) ( $assoc['version_label'] ?? '' ) );
		$confidence  = sanitize_key( (string) ( $assoc['confidence'] ?? '' ) );
		if ( ! in_array( $confidence, array( 'low', 'medium', 'high' ), true ) ) {
			$confidence = 'medium';
		}

		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$table,
			array(
				'tool_id'        => $tool_id,
				'change_date'    => '' === $date ? null : $date,
				'change_type'    => $change_type,
				'what_changed'   => $title,
				'why_it_matters' => '' === $summary ? null : $summary,
				'source_url'     => $source_url,
				'version_label'  => $version,
				'confidence'     => $confidence,
				'row_status'     => 'draft',
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $ok ) {
			$row_record['status']  = 'invalid';
			$row_record['message'] = __( 'Database insert failed.', 'aifirstsaas' );
			$report['skipped_invalid']++;
			$report['rows'][] = $row_record;
			return;
		}

		$row_record['status']  = 'inserted';
		$row_record['message'] = sprintf(
			/* translators: %d: new radar row id */
			__( 'New radar entry #%d (draft).', 'aifirstsaas' ),
			(int) $wpdb->insert_id
		);
		$report['inserted']++;
		$report['rows'][] = $row_record;
	}

	/**
	 * Does a published tool_id resolve to a post?
	 *
	 * @since 0.8.12
	 * @param string $tool_id Slug.
	 * @return bool
	 */
	protected static function tool_exists( $tool_id ) {
		static $cache = array();
		if ( array_key_exists( $tool_id, $cache ) ) {
			return $cache[ $tool_id ];
		}
		global $wpdb;
		$meta  = $wpdb->prefix . 'aifirst_tool_meta';
		$posts = $wpdb->posts;
		$row   = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT m.post_id FROM {$meta} m
				INNER JOIN {$posts} p ON p.ID = m.post_id
				WHERE m.tool_id = %s AND p.post_type = 'aifirst_tool' AND p.post_status = 'publish'
				LIMIT 1",
				$tool_id
			)
		);
		$cache[ $tool_id ] = ! empty( $row );
		return $cache[ $tool_id ];
	}

	/**
	 * Does a radar row already exist for (tool_id + what_changed + change_date)?
	 *
	 * @since 0.8.12
	 * @param string $tool_id Slug.
	 * @param string $title   Title / what_changed.
	 * @param string $date    Change date (Y-m-d) or ''.
	 * @return bool
	 */
	protected static function duplicate_exists( $tool_id, $title, $date ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_radar';
		if ( '' === $date ) {
			$row = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT radar_id FROM {$table}
					WHERE tool_id = %s AND what_changed = %s AND change_date IS NULL LIMIT 1",
					$tool_id,
					$title
				)
			);
		} else {
			$row = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT radar_id FROM {$table}
					WHERE tool_id = %s AND what_changed = %s AND change_date = %s LIMIT 1",
					$tool_id,
					$title,
					$date
				)
			);
		}
		return ! empty( $row );
	}

	/**
	 * Normalise a change_date string into Y-m-d, or return '' when
	 * we can't parse it. Keeps '' valid — not every radar entry has a
	 * dated source.
	 *
	 * @since 0.8.12
	 * @param string $raw Raw cell.
	 * @return string
	 */
	protected static function normalise_date( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}
		$ts = strtotime( $raw );
		if ( false === $ts ) {
			return '';
		}
		return gmdate( 'Y-m-d', $ts );
	}

	/**
	 * Fresh empty report skeleton.
	 *
	 * @since 0.8.12
	 * @param string[] $errors Hard errors.
	 * @return array
	 */
	protected static function empty_report( array $errors = array() ) {
		return array(
			'inserted'          => 0,
			'skipped_unknown'   => 0,
			'skipped_duplicate' => 0,
			'skipped_invalid'   => 0,
			'rows'              => array(),
			'errors'            => $errors,
		);
	}
}
