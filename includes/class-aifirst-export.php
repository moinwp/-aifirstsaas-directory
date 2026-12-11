<?php
/**
 * Export / Backup — download every wp_aifirst_* table as SQL or CSV-zip.
 *
 * Added after the 2026-12-12 data-loss incident so admins can produce a
 * portable snapshot before updates, major changes, or plugin deletion.
 *
 * Output formats:
 *   SQL  — a single .sql file with DROP IF EXISTS + CREATE TABLE +
 *          INSERT statements per table (importable via phpMyAdmin or
 *          `mysql <file.sql`).
 *   ZIP  — a .zip containing one <table>.csv per table (header row +
 *          data rows), portable to any spreadsheet tool.
 *
 * Streams output directly; no row-by-row PHP processing of the whole
 * dataset in memory beyond one table at a time.
 *
 * @package AIFirst
 * @since   0.10.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Export.
 *
 * @since 0.10.0
 */
class AIFirst_Export {

	const PAGE_SLUG = 'aifirst-export';
	const NONCE_KEY = 'aifirst_export';

	/**
	 * Full list of plugin tables (suffix only; prefix added at runtime).
	 *
	 * @since 0.10.0
	 * @return array
	 */
	public static function table_suffixes() {
		return array(
			'aifirst_tool_meta',
			'aifirst_plans',
			'aifirst_faq',
			'aifirst_radar',
			'aifirst_cannot_do',
			'aifirst_relationships',
			'aifirst_tool_features',
			'aifirst_maturity_breakdown',
			'aifirst_industries',
			'aifirst_sentiment',
			'aifirst_quotes',
			'aifirst_category_meta',
			'aifirst_feature_meta',
			'aifirst_submissions',
			'aifirst_reports',
			'aifirst_subscribers',
			'aifirst_activity_log',
		);
	}

	/**
	 * Register the admin_post download handlers.
	 *
	 * @since 0.10.0
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_aifirst_export_sql', array( $this, 'handle_sql' ) );
		add_action( 'admin_post_aifirst_export_csv', array( $this, 'handle_csv' ) );
	}

	/**
	 * Render the admin page.
	 *
	 * @since 0.10.0
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( AIFirst_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'aifirstsaas' ) );
		}

		global $wpdb;
		$rows = array();
		foreach ( self::table_suffixes() as $suffix ) {
			$t    = $wpdb->prefix . $suffix;
			$cnt  = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s', DB_NAME, $t ) );
			$exist = (int) $cnt > 0;
			$n    = $exist ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}`" ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows[] = array(
				'table'  => $t,
				'exists' => $exist,
				'count'  => $n,
			);
		}

		$action = esc_url( admin_url( 'admin-post.php' ) );
		?>
		<div class="wrap aifirst-wrap">
			<h1><?php esc_html_e( 'AI First — Export / Backup', 'aifirstsaas' ); ?></h1>

			<div class="notice notice-info inline" style="margin:12px 0;">
				<p>
					<strong><?php esc_html_e( 'Use this before plugin updates, major changes, or if you plan to delete the plugin.', 'aifirstsaas' ); ?></strong>
					<?php esc_html_e( 'Downloaded files are plain SQL/CSV and can be re-imported manually via phpMyAdmin or a future import feature. Deactivating the plugin is always safe; this page is for extra protection when you intend to make large changes or remove the plugin entirely.', 'aifirstsaas' ); ?>
				</p>
			</div>

			<h2 style="margin-top:20px;"><?php esc_html_e( 'Download a snapshot', 'aifirstsaas' ); ?></h2>

			<form method="post" action="<?php echo $action; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" style="margin:0 0 12px 0;">
				<?php wp_nonce_field( self::NONCE_KEY ); ?>
				<input type="hidden" name="action" value="aifirst_export_sql" />
				<button type="submit" class="button button-primary">
					<?php esc_html_e( 'Export all plugin data as SQL', 'aifirstsaas' ); ?>
				</button>
				<span class="description" style="margin-left:8px;">
					<?php esc_html_e( 'One .sql file. DROP IF EXISTS + CREATE + INSERT per table.', 'aifirstsaas' ); ?>
				</span>
			</form>

			<form method="post" action="<?php echo $action; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" style="margin:0 0 20px 0;">
				<?php wp_nonce_field( self::NONCE_KEY ); ?>
				<input type="hidden" name="action" value="aifirst_export_csv" />
				<button type="submit" class="button">
					<?php esc_html_e( 'Export all plugin data as CSV (.zip)', 'aifirstsaas' ); ?>
				</button>
				<span class="description" style="margin-left:8px;">
					<?php esc_html_e( 'One CSV per table bundled into a .zip. Portable to spreadsheets.', 'aifirstsaas' ); ?>
				</span>
			</form>

			<h2 style="margin-top:20px;"><?php esc_html_e( 'Tables included', 'aifirstsaas' ); ?></h2>
			<table class="widefat striped" style="max-width:720px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Table', 'aifirstsaas' ); ?></th>
						<th style="width:120px; text-align:right;"><?php esc_html_e( 'Rows', 'aifirstsaas' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $rows as $r ) : ?>
					<tr>
						<td><code><?php echo esc_html( $r['table'] ); ?></code></td>
						<td style="text-align:right;">
							<?php if ( $r['exists'] ) : ?>
								<?php echo esc_html( number_format_i18n( $r['count'] ) ); ?>
							<?php else : ?>
								<em style="color:#b32d2e;"><?php esc_html_e( 'missing', 'aifirstsaas' ); ?></em>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Verify the request can proceed to download.
	 *
	 * @since 0.10.0
	 * @return void
	 */
	protected function verify() {
		if ( ! current_user_can( AIFirst_Admin::CAP ) ) {
			wp_die( esc_html__( 'Forbidden.', 'aifirstsaas' ), 403 );
		}
		check_admin_referer( self::NONCE_KEY );
	}

	/**
	 * Handle the SQL download.
	 *
	 * @since 0.10.0
	 * @return void
	 */
	public function handle_sql() {
		$this->verify();
		global $wpdb;

		$fname = 'aifirst-backup-' . gmdate( 'Y-m-d-His' ) . '.sql';
		nocache_headers();
		header( 'Content-Type: application/sql; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $fname . '"' );

		echo "-- AI First SaaS Directory — database export\n";
		echo '-- Generated: ' . gmdate( 'Y-m-d H:i:s' ) . " UTC\n";
		echo '-- Plugin version: ' . ( defined( 'AIFIRST_VERSION' ) ? AIFIRST_VERSION : '?' ) . "\n";
		echo "-- Import: `mysql -u user -p dbname < this-file.sql` or via phpMyAdmin.\n\n";
		echo "SET NAMES utf8mb4;\n";
		echo "SET FOREIGN_KEY_CHECKS = 0;\n\n";

		foreach ( self::table_suffixes() as $suffix ) {
			$table = $wpdb->prefix . $suffix;
			$this->dump_table_sql( $table );
		}

		echo "\nSET FOREIGN_KEY_CHECKS = 1;\n";

		AIFirst_Activity_Log::log( 'export', '', 'sql export, ' . count( self::table_suffixes() ) . ' tables' );

		exit;
	}

	/**
	 * Dump one table as SQL to stdout.
	 *
	 * @since 0.10.0
	 * @param string $table Full table name.
	 * @return void
	 */
	protected function dump_table_sql( $table ) {
		global $wpdb;

		$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s', DB_NAME, $table ) );
		if ( 0 === (int) $exists ) {
			echo "-- Skipped: `{$table}` does not exist.\n\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}

		echo "-- --------------------------------------------------\n";
		echo "-- Table: `{$table}`\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo "-- --------------------------------------------------\n";
		echo "DROP TABLE IF EXISTS `{$table}`;\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		$create = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_array( $create ) && isset( $create[1] ) ) {
			echo $create[1] . ";\n\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		// Stream rows in chunks of 500 to avoid blowing memory on big tables.
		$chunk  = 500;
		$offset = 0;
		while ( true ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM `{$table}` LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$chunk,
					$offset
				),
				ARRAY_A
			);
			if ( empty( $rows ) ) {
				break;
			}
			foreach ( $rows as $row ) {
				$cols = array_keys( $row );
				$vals = array();
				foreach ( $row as $v ) {
					if ( null === $v ) {
						$vals[] = 'NULL';
					} else {
						$vals[] = "'" . esc_sql( (string) $v ) . "'";
					}
				}
				echo 'INSERT INTO `' . $table . '` (`' . implode( '`,`', $cols ) . '`) VALUES (' . implode( ',', $vals ) . ");\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			$offset += $chunk;
			if ( count( $rows ) < $chunk ) {
				break;
			}
		}

		echo "\n";
	}

	/**
	 * Handle the CSV-zip download.
	 *
	 * @since 0.10.0
	 * @return void
	 */
	public function handle_csv() {
		$this->verify();
		global $wpdb;

		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_die( esc_html__( 'ZipArchive PHP extension is not available on this server. Use the SQL export instead.', 'aifirstsaas' ) );
		}

		$tmp = wp_tempnam( 'aifirst-export' );
		$zip = new ZipArchive();
		if ( true !== $zip->open( $tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			wp_die( esc_html__( 'Could not create zip archive.', 'aifirstsaas' ) );
		}

		foreach ( self::table_suffixes() as $suffix ) {
			$table   = $wpdb->prefix . $suffix;
			$exists  = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s', DB_NAME, $table ) );
			if ( 0 === (int) $exists ) {
				continue;
			}
			$csv = $this->table_to_csv( $table );
			$zip->addFromString( $suffix . '.csv', $csv );
		}

		$readme  = "AI First SaaS Directory — CSV export\n";
		$readme .= 'Generated: ' . gmdate( 'Y-m-d H:i:s' ) . " UTC\n";
		$readme .= 'Plugin version: ' . ( defined( 'AIFIRST_VERSION' ) ? AIFIRST_VERSION : '?' ) . "\n\n";
		$readme .= "Each .csv contains one table: first row is column names, subsequent rows are data.\n";
		$readme .= "For re-import into MySQL, see the SQL export (aifirst-backup-*.sql) instead.\n";
		$zip->addFromString( 'README.txt', $readme );

		$zip->close();

		$fname = 'aifirst-backup-' . gmdate( 'Y-m-d-His' ) . '.zip';
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $fname . '"' );
		header( 'Content-Length: ' . filesize( $tmp ) );

		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_readfile
		@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		AIFirst_Activity_Log::log( 'export', '', 'csv-zip export, ' . count( self::table_suffixes() ) . ' tables' );

		exit;
	}

	/**
	 * Build CSV for a single table.
	 *
	 * @since 0.10.0
	 * @param string $table Full table name.
	 * @return string CSV content.
	 */
	protected function table_to_csv( $table ) {
		global $wpdb;

		$fh = fopen( 'php://temp', 'w+' );

		$cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! empty( $cols ) ) {
			fputcsv( $fh, $cols );
		}

		$chunk  = 500;
		$offset = 0;
		while ( true ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM `{$table}` LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$chunk,
					$offset
				),
				ARRAY_A
			);
			if ( empty( $rows ) ) {
				break;
			}
			foreach ( $rows as $row ) {
				$line = array();
				foreach ( $cols as $c ) {
					$v = isset( $row[ $c ] ) ? $row[ $c ] : '';
					$line[] = null === $v ? '' : (string) $v;
				}
				fputcsv( $fh, $line );
			}
			$offset += $chunk;
			if ( count( $rows ) < $chunk ) {
				break;
			}
		}

		rewind( $fh );
		$content = stream_get_contents( $fh );
		fclose( $fh );
		return (string) $content;
	}
}
