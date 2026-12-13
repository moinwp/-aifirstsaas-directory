<?php
/**
 * Radar-only CSV importer — upsert by default, destructive "Replace all" opt-in.
 *
 * Separate from the main tool importer (which is delete-and-insert on
 * sub-tables including radar).
 *
 * As of 0.10.2 the default behavior is a true UPSERT:
 *   - Match key: (tool_id, source_url, change_date). When source_url is
 *     blank (not every source carries a stable URL), fall back to
 *     (tool_id, what_changed, change_date) — matches the pre-0.10.2
 *     dedup contract.
 *   - On match: UPDATE the existing radar row with fields from the CSV
 *     (change_type, title, summary, source_url, version_label,
 *     confidence, row_status). created_at is NOT touched.
 *   - On no match: INSERT.
 *
 * This makes the importer additive AND idempotent — uploading the same
 * CSV twice produces one row per logical entry, not two.
 *
 * A separate "Replace all radar entries (destructive)" checkbox on the
 * admin form opts in to the old wipe-and-insert behavior. When checked,
 * the handler TRUNCATEs the radar table before running the same
 * upsert path. Guarded by a JavaScript confirm() prompt. Logged to the
 * activity log introduced in 0.10.0.
 *
 * Expected CSV columns:
 *   tool_id, change_type, change_date, title, summary, source_url,
 *   confidence, version_label
 *
 * Optional CSV column (0.8.14):
 *   row_status (draft | verified | published) — overrides the status
 *   selected on the import form.
 *
 * Column mapping to the `wp_aifirst_radar` table:
 *   title   -> what_changed
 *   summary -> why_it_matters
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

	const PAGE_SLUG       = 'aifirst-radar-import';
	const NONCE           = 'aifirst_radar_import';
	const NONCE_PROMOTE   = 'aifirst_radar_promote';
	const DEFAULT_STATUS  = 'published';
	const ALLOWED_STATUS  = array( 'draft', 'verified', 'published' );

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

		$report       = null;
		$promoted     = null;
		$chosen_status = self::DEFAULT_STATUS;

		if ( isset( $_POST['aifirst_radar_promote_nonce'] ) ) {
			$pnonce = sanitize_text_field( wp_unslash( $_POST['aifirst_radar_promote_nonce'] ) );
			if ( ! wp_verify_nonce( $pnonce, self::NONCE_PROMOTE ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Security check failed. Please try again.', 'aifirstsaas' ) . '</p></div>';
			} else {
				$promoted = self::promote_drafts();
			}
		} elseif ( isset( $_POST['aifirst_radar_import_nonce'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_POST['aifirst_radar_import_nonce'] ) );
			if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Security check failed. Please try again.', 'aifirstsaas' ) . '</p></div>';
			} elseif ( empty( $_FILES['aifirst_radar_csv']['tmp_name'] ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'No file uploaded.', 'aifirstsaas' ) . '</p></div>';
			} else {
				$chosen_status = self::sanitize_status(
					isset( $_POST['aifirst_radar_status'] ) ? sanitize_key( wp_unslash( $_POST['aifirst_radar_status'] ) ) : self::DEFAULT_STATUS
				);
				// @since 0.10.2 — explicit destructive opt-in. Server
				// requires BOTH the checkbox AND the typed "DELETE" text
				// confirmation, so a stray JS submit can't wipe the table.
				$replace_all = ! empty( $_POST['aifirst_radar_replace_all'] )
					&& isset( $_POST['aifirst_radar_replace_all_confirm'] )
					&& 'DELETE' === trim( (string) wp_unslash( $_POST['aifirst_radar_replace_all_confirm'] ) );
				$replace_requested = ! empty( $_POST['aifirst_radar_replace_all'] );
				if ( $replace_requested && ! $replace_all ) {
					echo '<div class="notice notice-error"><p>' . esc_html__( '"Replace all" was checked but the confirmation phrase was not typed exactly. Type DELETE in the confirmation field to proceed, or uncheck the box for the safe default.', 'aifirstsaas' ) . '</p></div>';
				}
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				$tmp = (string) $_FILES['aifirst_radar_csv']['tmp_name'];
				if ( ! is_uploaded_file( $tmp ) ) {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Upload failed.', 'aifirstsaas' ) . '</p></div>';
				} elseif ( $replace_requested && ! $replace_all ) {
					// Confirmation phrase missing — do not touch the table.
					$report = null;
				} else {
					$report = self::import_file( $tmp, $chosen_status, $replace_all );
				}
			}
		}

		$draft_count = self::count_drafts();

		?>
		<div class="wrap aifirst-wrap">
			<h1><?php esc_html_e( 'Import Radar Entries', 'aifirstsaas' ); ?></h1>

			<p class="description" style="max-width:720px;">
				<?php esc_html_e( 'Upserts each CSV row. New rows are inserted; existing rows (matched by tool_id + source_url + change_date, falling back to tool_id + title + change_date when source_url is blank) are updated in place. Rows for unknown tool_ids are skipped. Uploading the same CSV twice is a no-op — the importer is idempotent.', 'aifirstsaas' ); ?>
			</p>
			<p class="description" style="max-width:720px;">
				<strong><?php esc_html_e( 'Visibility:', 'aifirstsaas' ); ?></strong>
				<?php esc_html_e( 'The homepage, /ai-radar/ and tool pages only show rows with status "verified" or "published". Imports default to "published" so entries surface immediately.', 'aifirstsaas' ); ?>
			</p>

			<?php if ( null !== $promoted ) : ?>
				<div class="notice notice-success"><p>
					<?php
					printf(
						/* translators: %d: row count */
						esc_html( _n( 'Promoted %d draft radar entry to published.', 'Promoted %d draft radar entries to published.', (int) $promoted, 'aifirstsaas' ) ),
						(int) $promoted
					);
					?>
				</p></div>
			<?php endif; ?>

			<?php if ( $draft_count > 0 ) : ?>
				<div class="notice notice-warning" style="padding:12px 14px;">
					<p style="margin-top:0;">
						<?php
						printf(
							/* translators: %d: draft count */
							esc_html( _n( '%d radar entry is currently in draft status and will not appear on the site.', '%d radar entries are currently in draft status and will not appear on the site.', (int) $draft_count, 'aifirstsaas' ) ),
							(int) $draft_count
						);
						?>
					</p>
					<form method="post" style="margin:0;">
						<?php wp_nonce_field( self::NONCE_PROMOTE, 'aifirst_radar_promote_nonce' ); ?>
						<button type="submit" class="button button-secondary" onclick="return confirm('<?php echo esc_js( __( 'Promote every draft radar entry to published? This affects all tools.', 'aifirstsaas' ) ); ?>')">
							<?php esc_html_e( 'Publish all draft radar entries', 'aifirstsaas' ); ?>
						</button>
					</form>
				</div>
			<?php endif; ?>

			<h2 style="margin-top:20px;"><?php esc_html_e( 'CSV format', 'aifirstsaas' ); ?></h2>
			<p class="description" style="max-width:720px;">
				<?php esc_html_e( 'Header row required. Expected columns, in any order:', 'aifirstsaas' ); ?>
			</p>
			<pre style="background:#f6f7f7; padding:10px; border:1px solid #c3c4c7; border-radius:4px; font-size:12px; max-width:720px; overflow-x:auto;">tool_id, change_type, change_date, title, summary, source_url, confidence, version_label</pre>
			<p class="description" style="max-width:720px;">
				<?php esc_html_e( 'Optional column: row_status (draft | verified | published) — overrides the status chosen below for that specific row.', 'aifirstsaas' ); ?>
			</p>

			<form id="aifirst-radar-import-form" method="post" enctype="multipart/form-data" style="margin-top:20px;">
				<?php wp_nonce_field( self::NONCE, 'aifirst_radar_import_nonce' ); ?>
				<p>
					<label for="aifirst-radar-csv" style="font-weight:600; display:block; margin-bottom:6px;">
						<?php esc_html_e( 'CSV file', 'aifirstsaas' ); ?>
					</label>
					<input id="aifirst-radar-csv" type="file" name="aifirst_radar_csv" accept=".csv,text/csv" required />
				</p>
				<p>
					<label for="aifirst-radar-status" style="font-weight:600; display:block; margin-bottom:6px;">
						<?php esc_html_e( 'Publish status for imported rows', 'aifirstsaas' ); ?>
					</label>
					<select id="aifirst-radar-status" name="aifirst_radar_status">
						<option value="published" <?php selected( $chosen_status, 'published' ); ?>><?php esc_html_e( 'Published (visible on site)', 'aifirstsaas' ); ?></option>
						<option value="verified"  <?php selected( $chosen_status, 'verified'  ); ?>><?php esc_html_e( 'Verified (visible on site)', 'aifirstsaas' ); ?></option>
						<option value="draft"     <?php selected( $chosen_status, 'draft'     ); ?>><?php esc_html_e( 'Draft (hidden until promoted)', 'aifirstsaas' ); ?></option>
					</select>
				</p>

				<!-- @since 0.10.2 — Danger zone within the import form -->
				<fieldset style="border:1px solid #f0c0c0; background:#fff9f9; padding:12px 16px; margin:20px 0; max-width:720px;">
					<legend style="font-weight:700; color:#b32d2e; padding:0 6px;">
						<?php esc_html_e( '⚠ Danger zone', 'aifirstsaas' ); ?>
					</legend>
					<p style="margin-top:0;">
						<label>
							<input type="checkbox" id="aifirst-radar-replace-all" name="aifirst_radar_replace_all" value="1" />
							<strong><?php esc_html_e( 'Replace all radar entries (destructive)', 'aifirstsaas' ); ?></strong>
						</label>
					</p>
					<p class="description">
						<?php esc_html_e( 'When checked, every row currently in wp_aifirst_radar is deleted before the CSV is imported. Use only when you need a clean reset. The default (unchecked) upserts rows on top of existing data.', 'aifirstsaas' ); ?>
					</p>
					<p id="aifirst-radar-replace-confirm-wrap" style="display:none; margin-top:10px;">
						<label for="aifirst-radar-replace-confirm" style="display:block; font-weight:600; color:#b32d2e;">
							<?php esc_html_e( 'Type DELETE to confirm (case sensitive)', 'aifirstsaas' ); ?>
						</label>
						<input id="aifirst-radar-replace-confirm" type="text" name="aifirst_radar_replace_all_confirm" value="" autocomplete="off" />
					</p>
				</fieldset>

				<?php submit_button( __( 'Import radar entries', 'aifirstsaas' ), 'primary', 'submit', true, array( 'id' => 'aifirst-radar-submit' ) ); ?>
			</form>
			<script>
			(function(){
				var cb   = document.getElementById('aifirst-radar-replace-all');
				var wrap = document.getElementById('aifirst-radar-replace-confirm-wrap');
				var form = document.getElementById('aifirst-radar-import-form');
				if ( ! cb || ! form ) { return; }
				cb.addEventListener('change', function(){
					wrap.style.display = cb.checked ? 'block' : 'none';
				});
				form.addEventListener('submit', function(e){
					if ( ! cb.checked ) { return; }
					var ok = window.confirm(<?php echo wp_json_encode( __( 'This will delete all existing radar entries before importing the CSV. Are you sure?', 'aifirstsaas' ) ); ?>);
					if ( ! ok ) { e.preventDefault(); }
				});
			})();
			</script>

			<?php if ( null !== $report ) : ?>
				<h2 style="margin-top:28px;"><?php esc_html_e( 'Import report', 'aifirstsaas' ); ?></h2>
				<?php self::render_report( $report ); ?>
			<?php endif; ?>

			<h2 style="margin-top:28px;"><?php esc_html_e( 'REST endpoint', 'aifirstsaas' ); ?></h2>
			<p class="description" style="max-width:720px;">
				<?php
				printf(
					/* translators: %s: endpoint URL */
					esc_html__( 'Push CSV content directly to %s. Multipart (field name "csv") or raw-body CSV both work. Add a row_status query arg (published | verified | draft) to pick a default; the default is published. Authenticate with an application password or an in-session nonce (X-WP-Nonce). The response is the same JSON report shown above.', 'aifirstsaas' ),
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
		$updated   = (int) ( $report['updated'] ?? 0 );
		$unknown   = (int) ( $report['skipped_unknown'] ?? 0 );
		$invalid   = (int) ( $report['skipped_invalid'] ?? 0 );
		$total     = $inserted + $updated + $unknown + $invalid;

		if ( ! empty( $report['errors'] ) ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Import failed.', 'aifirstsaas' ) . '</strong></p>';
			foreach ( (array) $report['errors'] as $err ) {
				echo '<p>' . esc_html( (string) $err ) . '</p>';
			}
			echo '</div>';
			return;
		}

		if ( ! empty( $report['replaced_all'] ) ) {
			printf(
				'<div class="notice notice-warning"><p><strong>%s</strong> %s</p></div>',
				esc_html__( 'Replace all ran.', 'aifirstsaas' ),
				esc_html(
					sprintf(
						/* translators: %d: deleted row count */
						__( 'Deleted %d existing radar entries before importing the CSV.', 'aifirstsaas' ),
						(int) ( $report['deleted_rows'] ?? 0 )
					)
				)
			);
		}

		printf(
			'<div class="notice notice-%s"><p>%s</p></div>',
			( $inserted > 0 || $updated > 0 ) ? 'success' : 'warning',
			esc_html(
				sprintf(
					/* translators: 1: inserted, 2: updated, 3: unknown, 4: invalid, 5: total rows */
					__( 'Processed %5$d rows: %1$d inserted, %2$d updated, %3$d skipped (unknown tool), %4$d skipped (invalid).', 'aifirstsaas' ),
					$inserted,
					$updated,
					$unknown,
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
		$status_default = self::sanitize_status( (string) $request->get_param( 'row_status' ) );

		// @since 0.10.2 — destructive opt-in from REST. Requires BOTH
		// replace_all=1 AND confirm=DELETE to wipe the table, matching
		// the admin form's two-step confirmation.
		$replace_all = self::rest_replace_requested( $request );

		$files = $request->get_file_params();
		if ( ! empty( $files['csv']['tmp_name'] ) && is_uploaded_file( $files['csv']['tmp_name'] ) ) {
			$report = self::import_file( (string) $files['csv']['tmp_name'], $status_default, $replace_all );
			return new WP_REST_Response( array( 'ok' => empty( $report['errors'] ), 'report' => $report ), 200 );
		}

		$body       = (string) $request->get_body();
		$ct_info    = $request->get_content_type();
		$ct         = is_array( $ct_info ) && isset( $ct_info['value'] ) ? (string) $ct_info['value'] : '';
		$csv        = '';
		if ( false !== stripos( $ct, 'application/json' ) ) {
			$json = json_decode( (string) $body, true );
			if ( is_array( $json ) ) {
				if ( isset( $json['csv'] ) ) {
					$csv = (string) $json['csv'];
				}
				if ( isset( $json['row_status'] ) ) {
					$status_default = self::sanitize_status( (string) $json['row_status'] );
				}
				// JSON body can also carry replace_all + confirm.
				if ( ! $replace_all && ! empty( $json['replace_all'] ) ) {
					$confirm     = isset( $json['confirm'] ) ? (string) $json['confirm'] : '';
					$replace_all = 'DELETE' === trim( $confirm );
				}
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
					'hint'  => 'Upload as multipart "csv" field, a JSON body {"csv":"..."}, or raw body with Content-Type: text/csv. Optional row_status query arg (published | verified | draft) sets the default for rows that do not carry their own. Destructive replace-all requires BOTH replace_all=1 AND confirm=DELETE.',
				),
				400
			);
		}

		$report = self::import_string( $csv, $status_default, $replace_all );
		return new WP_REST_Response( array( 'ok' => empty( $report['errors'] ), 'report' => $report ), 200 );
	}

	/**
	 * Did this REST request opt into destructive replace-all?
	 *
	 * Requires BOTH replace_all=1 AND confirm=DELETE (case-sensitive) as
	 * query args, form fields, or top-level JSON keys. The explicit
	 * phrase is a guard against accidental scripts turning the flag on.
	 *
	 * @since 0.10.2
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	protected static function rest_replace_requested( WP_REST_Request $request ) {
		$flag    = $request->get_param( 'replace_all' );
		$confirm = $request->get_param( 'confirm' );
		if ( empty( $flag ) ) {
			return false;
		}
		return 'DELETE' === trim( (string) $confirm );
	}

	// ---------------------------------------------------------------
	// Importer core
	// ---------------------------------------------------------------

	/**
	 * Import from a file path on disk.
	 *
	 * @since 0.8.12
	 * @param string $path           Absolute path to a CSV file.
	 * @param string $status_default Default row_status for rows without one.
	 * @param bool   $replace_all    When true, TRUNCATE the radar table first.
	 * @return array
	 */
	public static function import_file( $path, $status_default = self::DEFAULT_STATUS, $replace_all = false ) {
		if ( ! is_readable( $path ) ) {
			return self::empty_report( array( __( 'CSV file is not readable.', 'aifirstsaas' ) ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$content = (string) file_get_contents( $path );
		if ( '' === trim( $content ) ) {
			return self::empty_report( array( __( 'CSV file is empty.', 'aifirstsaas' ) ) );
		}
		return self::import_string( $content, $status_default, $replace_all );
	}

	/**
	 * Import from an in-memory CSV string.
	 *
	 * @since 0.8.12
	 * @param string $content        Raw CSV text.
	 * @param string $status_default Default row_status for rows without one.
	 * @param bool   $replace_all    When true, delete all radar rows first.
	 * @return array
	 */
	public static function import_string( $content, $status_default = self::DEFAULT_STATUS, $replace_all = false ) {
		$content        = (string) $content;
		$status_default = self::sanitize_status( $status_default );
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

		// @since 0.10.2 — destructive opt-in. Wipe the radar table BEFORE
		// upserting rows, so the CSV is the sole source of truth after.
		if ( $replace_all ) {
			global $wpdb;
			$table = $wpdb->prefix . 'aifirst_radar';
			$deleted = (int) $wpdb->query( "DELETE FROM `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			$report['replaced_all']  = true;
			$report['deleted_rows']  = $deleted;
			if ( class_exists( 'AIFirst_Activity_Log' ) ) {
				AIFirst_Activity_Log::log(
					'drop',
					$table,
					sprintf( 'radar replace-all: deleted %d rows before CSV import', $deleted )
				);
			}
		}

		foreach ( $lines as $line ) {
			if ( '' === trim( (string) $line ) ) {
				continue;
			}
			$cols  = (array) str_getcsv( (string) $line );
			$assoc = array();
			foreach ( $header as $i => $col ) {
				$assoc[ $col ] = isset( $cols[ $i ] ) ? (string) $cols[ $i ] : '';
			}
			self::import_row( $assoc, $report, $status_default );
		}
		if ( ( (int) $report['inserted'] > 0 || (int) $report['updated'] > 0 || $replace_all ) && class_exists( 'AIFirst_Cache' ) && method_exists( 'AIFirst_Cache', 'flush_all' ) ) {
			AIFirst_Cache::flush_all();
		}
		return $report;
	}

	/**
	 * Upsert a single associative row.
	 *
	 * @since 0.8.12
	 * @since 0.10.2 Upsert (not skip-on-dup). Match by (tool_id + source_url
	 *               + change_date); fall back to (tool_id + what_changed +
	 *               change_date) when source_url is blank.
	 * @param array $assoc  Row keyed by lowercased header.
	 * @param array $report Mutated in place.
	 * @return void
	 */
	protected static function import_row( array $assoc, array &$report, $status_default = self::DEFAULT_STATUS ) {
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

		global $wpdb;
		$table       = $wpdb->prefix . 'aifirst_radar';
		$change_type = sanitize_text_field( (string) ( $assoc['change_type'] ?? '' ) );
		$summary     = (string) ( $assoc['summary'] ?? '' );
		$source_url  = esc_url_raw( (string) ( $assoc['source_url'] ?? '' ) );
		$version     = sanitize_text_field( (string) ( $assoc['version_label'] ?? '' ) );
		$confidence  = sanitize_key( (string) ( $assoc['confidence'] ?? '' ) );
		if ( ! in_array( $confidence, array( 'low', 'medium', 'high' ), true ) ) {
			$confidence = 'medium';
		}

		// Per-row row_status column overrides the batch default; both
		// are normalised through sanitize_status().
		$row_status = isset( $assoc['row_status'] ) && '' !== trim( (string) $assoc['row_status'] )
			? self::sanitize_status( (string) $assoc['row_status'] )
			: self::sanitize_status( $status_default );

		$existing_id = self::find_existing_row( $tool_id, $source_url, $title, $date );
		$data        = array(
			'tool_id'        => $tool_id,
			'change_date'    => '' === $date ? null : $date,
			'change_type'    => $change_type,
			'what_changed'   => $title,
			'why_it_matters' => '' === $summary ? null : $summary,
			'source_url'     => $source_url,
			'version_label'  => $version,
			'confidence'     => $confidence,
			'row_status'     => $row_status,
		);
		$formats = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' );

		if ( $existing_id > 0 ) {
			$ok = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$table,
				$data,
				array( 'radar_id' => $existing_id ),
				$formats,
				array( '%d' )
			);
			if ( false === $ok ) {
				$row_record['status']  = 'invalid';
				$row_record['message'] = __( 'Database update failed.', 'aifirstsaas' );
				$report['skipped_invalid']++;
				$report['rows'][] = $row_record;
				return;
			}
			$row_record['status']  = 'updated';
			$row_record['message'] = sprintf(
				/* translators: 1: existing radar row id, 2: row_status */
				__( 'Updated radar entry #%1$d (%2$s).', 'aifirstsaas' ),
				$existing_id,
				$row_status
			);
			$report['updated']++;
		} else {
			$data['created_at'] = current_time( 'mysql' );
			$formats[]          = '%s';
			$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$table,
				$data,
				$formats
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
				/* translators: 1: new radar row id, 2: row_status */
				__( 'New radar entry #%1$d (%2$s).', 'aifirstsaas' ),
				(int) $wpdb->insert_id,
				$row_status
			);
			$report['inserted']++;
		}

		$report['rows'][] = $row_record;

		// @since 0.9.0 — bump tool_meta.last_verified when this entry
		// advances the known-good date for that tool.
		self::bump_last_verified( $tool_id, $date );
	}

	/**
	 * Find an existing radar row to update, or 0 if none matches.
	 *
	 * Primary key: (tool_id, source_url, change_date). When source_url is
	 * blank the primary key is useless, so fall back to the pre-0.10.2
	 * dedup key (tool_id, what_changed, change_date) — keeps the import
	 * idempotent for sources that don't carry a stable URL.
	 *
	 * @since 0.10.2
	 * @param string $tool_id    Tool slug.
	 * @param string $source_url Row source URL (may be '').
	 * @param string $title      what_changed value (title).
	 * @param string $date       Y-m-d or ''.
	 * @return int radar_id, or 0 for no match.
	 */
	protected static function find_existing_row( $tool_id, $source_url, $title, $date ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_radar';

		if ( '' !== $source_url ) {
			if ( '' === $date ) {
				$id = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prepare(
						"SELECT radar_id FROM {$table}
						WHERE tool_id = %s AND source_url = %s AND change_date IS NULL LIMIT 1",
						$tool_id,
						$source_url
					)
				);
			} else {
				$id = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prepare(
						"SELECT radar_id FROM {$table}
						WHERE tool_id = %s AND source_url = %s AND change_date = %s LIMIT 1",
						$tool_id,
						$source_url,
						$date
					)
				);
			}
			return (int) $id;
		}

		// Fallback: no stable URL — match the older title-based key.
		if ( '' === $date ) {
			$id = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT radar_id FROM {$table}
					WHERE tool_id = %s AND what_changed = %s AND change_date IS NULL AND (source_url = '' OR source_url IS NULL) LIMIT 1",
					$tool_id,
					$title
				)
			);
		} else {
			$id = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT radar_id FROM {$table}
					WHERE tool_id = %s AND what_changed = %s AND change_date = %s AND (source_url = '' OR source_url IS NULL) LIMIT 1",
					$tool_id,
					$title,
					$date
				)
			);
		}
		return (int) $id;
	}

	/**
	 * Advance aifirst_tool_meta.last_verified to the max of its current
	 * value and $new_date. Safe to call with '' or NULL (no-op).
	 *
	 * @since 0.9.0
	 * @param string $tool_id  tool_id slug.
	 * @param string $new_date Y-m-d or ''.
	 * @return void
	 */
	public static function bump_last_verified( $tool_id, $new_date ) {
		$tool_id  = sanitize_title( (string) $tool_id );
		$new_date = trim( (string) $new_date );
		if ( '' === $tool_id || '' === $new_date ) {
			return;
		}
		global $wpdb;
		$meta = $wpdb->prefix . 'aifirst_tool_meta';
		// MySQL GREATEST(NULL, …) is NULL — COALESCE to a very old
		// date first so first-time bumps still write.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"UPDATE {$meta}
				SET last_verified = GREATEST( COALESCE(last_verified, '1970-01-01'), %s )
				WHERE tool_id = %s",
				$new_date,
				$tool_id
			)
		);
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
			'updated'           => 0, // @since 0.10.2
			'skipped_unknown'   => 0,
			'skipped_duplicate' => 0, // left in the shape for back-compat; always 0 in upsert mode.
			'skipped_invalid'   => 0,
			'replaced_all'      => false, // @since 0.10.2 — true when the destructive opt-in ran.
			'deleted_rows'      => 0,     // @since 0.10.2 — rows removed by the replace-all wipe.
			'rows'              => array(),
			'errors'            => $errors,
		);
	}

	/**
	 * Normalise a status string to one of draft | verified | published.
	 * Unknown values fall back to the import default (published).
	 *
	 * @since 0.8.14
	 * @param string $raw Raw status token.
	 * @return string
	 */
	public static function sanitize_status( $raw ) {
		$raw = strtolower( trim( (string) $raw ) );
		return in_array( $raw, self::ALLOWED_STATUS, true ) ? $raw : self::DEFAULT_STATUS;
	}

	/**
	 * How many radar rows are currently in draft? Used to surface the
	 * promote-drafts banner only when there is something to promote.
	 *
	 * @since 0.8.14
	 * @return int
	 */
	protected static function count_drafts() {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_radar';
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT COUNT(*) FROM {$table} WHERE row_status = 'draft'"
		);
	}

	/**
	 * Flip every row_status='draft' radar row to 'published', so that
	 * stuck imports become visible on the homepage and /changelog/.
	 *
	 * The homepage and /changelog/ cache lists of recent radar rows in
	 * object cache; bust them so promoted rows show on the next hit.
	 *
	 * @since 0.8.14
	 * @return int Rows affected.
	 */
	protected static function promote_drafts() {
		global $wpdb;
		$table    = $wpdb->prefix . 'aifirst_radar';
		$affected = (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"UPDATE {$table} SET row_status = 'published' WHERE row_status = 'draft'"
		);
		if ( $affected > 0 && class_exists( 'AIFirst_Cache' ) && method_exists( 'AIFirst_Cache', 'flush_all' ) ) {
			AIFirst_Cache::flush_all();
		}
		return $affected;
	}
}
