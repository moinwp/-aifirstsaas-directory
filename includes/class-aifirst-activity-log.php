<?php
/**
 * Activity log — forensic trail for destructive / schema actions.
 *
 * Records CREATE TABLE, DROP TABLE, schema migrations, exports and
 * uninstall events. Viewable at Tools CPT → Activity Log. Added after
 * the 2026-12-12 incident so any future accidental drop leaves a record
 * that pinpoints when, which table, and which user did it.
 *
 * The log table itself is created on activation. If writing fails
 * because the table doesn't exist yet (e.g. during the first create_tables
 * call on a fresh install), the log call is a no-op — never let logging
 * take the whole plugin down.
 *
 * @package AIFirst
 * @since   0.10.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Activity_Log.
 *
 * @since 0.10.0
 */
class AIFirst_Activity_Log {

	const TABLE_SUFFIX = 'aifirst_activity_log';
	const PAGE_SLUG    = 'aifirst-activity-log';

	/**
	 * Return the fully-qualified table name.
	 *
	 * @since 0.10.0
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	/**
	 * Log an action. Fails silently on insert error.
	 *
	 * @since 0.10.0
	 * @param string $action     create|drop|migrate|export|uninstall|notice
	 * @param string $table_name Target table (may be empty for non-table events).
	 * @param string $details    Free-text context (first 500 chars kept).
	 * @return void
	 */
	public static function log( $action, $table_name = '', $details = '' ) {
		global $wpdb;

		$table = self::table();

		// Guard against logging before the log table itself exists.
		$exists = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s',
				DB_NAME,
				$table
			)
		);
		if ( 0 === (int) $exists ) {
			return;
		}

		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;

		$wpdb->insert(
			$table,
			array(
				'action'     => substr( (string) $action, 0, 32 ),
				'table_name' => substr( (string) $table_name, 0, 191 ),
				'user_id'    => $user_id,
				'details'    => substr( (string) $details, 0, 500 ),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%d', '%s', '%s' )
		);
	}

	/**
	 * Render the Activity Log admin page.
	 *
	 * @since 0.10.0
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( AIFirst_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'aifirstsaas' ) );
		}

		global $wpdb;
		$table = self::table();

		// Pagination.
		$per_page = 50;
		$paged    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$offset   = ( $paged - 1 ) * $per_page;

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT log_id, action, table_name, user_id, details, created_at
				 FROM `{$table}`
				 ORDER BY log_id DESC
				 LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$per_page,
				$offset
			)
		);

		$total_pages = max( 1, (int) ceil( $total / $per_page ) );
		?>
		<div class="wrap aifirst-wrap">
			<h1><?php esc_html_e( 'AI First — Activity Log', 'aifirstsaas' ); ?></h1>
			<p class="description" style="max-width:720px;">
				<?php esc_html_e( 'A forensic trail of schema changes (CREATE / DROP / migrate), exports, and uninstall events. Added so any future accidental deletion leaves a record of when it happened and which user triggered it.', 'aifirstsaas' ); ?>
			</p>

			<?php if ( empty( $rows ) ) : ?>
				<p><em><?php esc_html_e( 'No activity recorded yet.', 'aifirstsaas' ); ?></em></p>
			<?php else : ?>
				<table class="widefat striped" style="margin-top:12px;">
					<thead>
						<tr>
							<th style="width:160px;"><?php esc_html_e( 'Timestamp (site time)', 'aifirstsaas' ); ?></th>
							<th style="width:100px;"><?php esc_html_e( 'Action', 'aifirstsaas' ); ?></th>
							<th><?php esc_html_e( 'Table', 'aifirstsaas' ); ?></th>
							<th style="width:140px;"><?php esc_html_e( 'User', 'aifirstsaas' ); ?></th>
							<th><?php esc_html_e( 'Details', 'aifirstsaas' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) :
							$user_label = __( 'system / cli', 'aifirstsaas' );
							if ( (int) $row->user_id > 0 ) {
								$u = get_userdata( (int) $row->user_id );
								if ( $u ) {
									$user_label = $u->user_login . ' (#' . (int) $row->user_id . ')';
								} else {
									$user_label = '#' . (int) $row->user_id;
								}
							}
							$action_class = 'drop' === $row->action || 'uninstall' === $row->action ? 'color:#b32d2e;font-weight:600;' : '';
							?>
							<tr>
								<td><code><?php echo esc_html( $row->created_at ); ?></code></td>
								<td style="<?php echo esc_attr( $action_class ); ?>"><?php echo esc_html( $row->action ); ?></td>
								<td><code><?php echo esc_html( $row->table_name ); ?></code></td>
								<td><?php echo esc_html( $user_label ); ?></td>
								<td><?php echo esc_html( $row->details ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ( $total_pages > 1 ) : ?>
					<div class="tablenav" style="margin-top:12px;">
						<div class="tablenav-pages">
							<?php
							echo paginate_links( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								array(
									'base'      => add_query_arg( 'paged', '%#%' ),
									'format'    => '',
									'prev_text' => '&laquo;',
									'next_text' => '&raquo;',
									'total'     => $total_pages,
									'current'   => $paged,
								)
							);
							?>
						</div>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}
}
