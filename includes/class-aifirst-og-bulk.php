<?php
/**
 * Bulk "Fetch OG Images" admin page + AJAX chunked worker.
 *
 * Loops over every published tool whose screenshot_url is empty and
 * whose website_url is set, calls AIFirst_OG_Fetch::fetch_for_tool()
 * on each, and streams progress back to the page via AJAX chunks of
 * 5 so a long run never trips the PHP max_execution_time.
 *
 * @package AIFirst
 * @since   0.11.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_OG_Bulk.
 *
 * @since 0.11.0
 */
class AIFirst_OG_Bulk {

	const PAGE_SLUG  = 'aifirst-fetch-og';
	const NONCE      = 'aifirst_fetch_og_bulk';
	const CHUNK_SIZE = 5;

	/**
	 * Hooks.
	 *
	 * @since 0.11.0
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 25 );
		add_action( 'wp_ajax_aifirst_fetch_og_chunk', array( $this, 'ajax_chunk' ) );
		add_action( 'wp_ajax_aifirst_fetch_og_queue', array( $this, 'ajax_queue' ) );
	}

	/**
	 * Add Tools → Fetch OG Images.
	 *
	 * @since 0.11.0
	 * @return void
	 */
	public function add_menu() {
		add_submenu_page(
			'edit.php?post_type=aifirst_tool',
			__( 'Fetch OG Images — AI First', 'aifirstsaas' ),
			__( 'Fetch OG Images', 'aifirstsaas' ),
			AIFirst_Admin::CAP,
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Admin page.
	 *
	 * @since 0.11.0
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( AIFirst_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'aifirstsaas' ) );
		}

		$pending      = AIFirst_OG_Fetch::get_pending_post_ids();
		$pending_n    = count( $pending );
		$ajax         = admin_url( 'admin-ajax.php' );
		$ajax_nonce   = wp_create_nonce( self::NONCE );
		$chunk_size   = self::CHUNK_SIZE;
		?>
		<div class="wrap aifirst-wrap">
			<h1><?php esc_html_e( 'Fetch OG Images', 'aifirstsaas' ); ?></h1>

			<p class="description" style="max-width:720px;">
				<?php esc_html_e( 'Loops through every published tool whose screenshot is still empty, fetches the og:image / twitter:image meta tag from the tool\'s website, and saves it to the WordPress media library. Alt text is auto-generated as "{tool} interface — {category} tool". Manual uploads via the per-tool Screenshot metabox always win and are skipped here.', 'aifirstsaas' ); ?>
			</p>

			<p id="aifirst-og-queue" style="font-size:14px; margin:14px 0;">
				<?php
				printf(
					/* translators: %d: pending count */
					esc_html( _n( '%d tool pending.', '%d tools pending.', $pending_n, 'aifirstsaas' ) ),
					$pending_n
				);
				?>
			</p>

			<p>
				<button type="button" class="button button-primary" id="aifirst-og-start" <?php echo 0 === $pending_n ? 'disabled' : ''; ?>>
					<?php esc_html_e( 'Fetch OG Images', 'aifirstsaas' ); ?>
				</button>
				<button type="button" class="button" id="aifirst-og-stop" disabled>
					<?php esc_html_e( 'Stop', 'aifirstsaas' ); ?>
				</button>
				<button type="button" class="button-link" id="aifirst-og-refresh" style="margin-left:8px;">
					<?php esc_html_e( 'Refresh pending count', 'aifirstsaas' ); ?>
				</button>
			</p>

			<div id="aifirst-og-progress" style="display:none; margin-top:16px; max-width:720px;">
				<div style="background:#e5e7eb; height:10px; border-radius:6px; overflow:hidden; margin-bottom:8px;">
					<div id="aifirst-og-bar" style="background:#2271b1; height:100%; width:0; transition:width .25s ease;"></div>
				</div>
				<p id="aifirst-og-counter" style="font-size:12px; color:#50575e; margin:4px 0;"></p>
			</div>

			<h2 style="margin-top:28px;"><?php esc_html_e( 'Result log', 'aifirstsaas' ); ?></h2>
			<div id="aifirst-og-summary" style="font-weight:600; margin-bottom:6px;"></div>
			<table class="widefat striped" id="aifirst-og-table" style="display:none; margin-top:8px;">
				<thead>
					<tr>
						<th style="width:60px;">#</th>
						<th style="width:220px;"><?php esc_html_e( 'Tool', 'aifirstsaas' ); ?></th>
						<th style="width:110px;"><?php esc_html_e( 'Result', 'aifirstsaas' ); ?></th>
						<th><?php esc_html_e( 'Message', 'aifirstsaas' ); ?></th>
					</tr>
				</thead>
				<tbody id="aifirst-og-tbody"></tbody>
			</table>
		</div>
		<script>
		( function () {
			var AJAX  = <?php echo wp_json_encode( $ajax ); ?>;
			var NONCE = <?php echo wp_json_encode( $ajax_nonce ); ?>;
			var CHUNK = <?php echo (int) $chunk_size; ?>;

			var state = {
				queue:    <?php echo wp_json_encode( $pending ); ?>,
				total:    <?php echo (int) $pending_n; ?>,
				done:     0,
				fetched:  0,
				failed:   0,
				stopping: false
			};

			var startBtn   = document.getElementById( 'aifirst-og-start' );
			var stopBtn    = document.getElementById( 'aifirst-og-stop' );
			var refreshBtn = document.getElementById( 'aifirst-og-refresh' );
			var queueLine  = document.getElementById( 'aifirst-og-queue' );
			var progress   = document.getElementById( 'aifirst-og-progress' );
			var bar        = document.getElementById( 'aifirst-og-bar' );
			var counter    = document.getElementById( 'aifirst-og-counter' );
			var summary    = document.getElementById( 'aifirst-og-summary' );
			var tbl        = document.getElementById( 'aifirst-og-table' );
			var tbody      = document.getElementById( 'aifirst-og-tbody' );

			function updateUI() {
				counter.textContent =
					state.done + ' / ' + state.total + ' processed · ' +
					state.fetched + ' fetched · ' + state.failed + ' failed';
				bar.style.width = state.total ? ( ( state.done / state.total ) * 100 ).toFixed( 1 ) + '%' : '0';
				summary.textContent = state.fetched + ' fetched · ' + state.failed + ' failed';
			}

			function appendRow( row ) {
				var tr = document.createElement( 'tr' );
				tr.innerHTML =
					'<td>' + ( tbody.childNodes.length + 1 ) + '</td>' +
					'<td>' + ( row.title || ( '#' + row.post_id ) ) + '</td>' +
					'<td><span style="color:' + ( row.ok ? '#2a7a2a' : '#b32d2e' ) + ';">' + row.status + '</span></td>' +
					'<td style="font-size:12px;">' + ( row.message || '' ) + '</td>';
				tbody.appendChild( tr );
			}

			function runChunk() {
				if ( state.stopping || state.queue.length === 0 ) {
					finish();
					return;
				}
				var ids = state.queue.splice( 0, CHUNK );
				var form = new FormData();
				form.append( 'action',  'aifirst_fetch_og_chunk' );
				form.append( '_wpnonce', NONCE );
				ids.forEach( function ( id ) { form.append( 'post_ids[]', id ); } );
				fetch( AJAX, { method: 'POST', credentials: 'same-origin', body: form } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( json ) {
						if ( ! json || ! json.success ) {
							// Treat the whole chunk as failed; put ids back to log, then stop.
							ids.forEach( function ( id ) {
								state.done += 1; state.failed += 1;
								appendRow( { post_id: id, title: '#' + id, ok: false, status: 'chunk-error', message: json && json.data && json.data.message ? json.data.message : 'Chunk failed' } );
							} );
							updateUI();
							finish();
							return;
						}
						( json.data.rows || [] ).forEach( function ( row ) {
							state.done += 1;
							if ( row.ok ) { state.fetched += 1; } else { state.failed += 1; }
							appendRow( row );
						} );
						updateUI();
						runChunk();
					} )
					.catch( function ( err ) {
						ids.forEach( function ( id ) {
							state.done += 1; state.failed += 1;
							appendRow( { post_id: id, title: '#' + id, ok: false, status: 'network', message: String( err ) } );
						} );
						updateUI();
						finish();
					} );
			}

			function finish() {
				startBtn.disabled = state.queue.length === 0;
				stopBtn.disabled  = true;
				state.stopping = false;
			}

			startBtn.addEventListener( 'click', function () {
				if ( state.queue.length === 0 ) { return; }
				tbl.style.display = '';
				progress.style.display = '';
				startBtn.disabled = true;
				stopBtn.disabled  = false;
				state.stopping = false;
				updateUI();
				runChunk();
			} );

			stopBtn.addEventListener( 'click', function () {
				state.stopping = true;
				stopBtn.disabled = true;
			} );

			refreshBtn.addEventListener( 'click', function () {
				var form = new FormData();
				form.append( 'action',  'aifirst_fetch_og_queue' );
				form.append( '_wpnonce', NONCE );
				fetch( AJAX, { method: 'POST', credentials: 'same-origin', body: form } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( json ) {
						if ( json && json.success ) {
							state.queue = json.data.queue;
							state.total = json.data.queue.length;
							state.done = 0; state.fetched = 0; state.failed = 0;
							queueLine.textContent = state.total + ' tools pending.';
							startBtn.disabled = state.total === 0;
							updateUI();
						}
					} );
			} );
		} )();
		</script>
		<?php
	}

	/**
	 * AJAX: refresh the pending queue (post_ids without a screenshot).
	 *
	 * @since 0.11.0
	 * @return void
	 */
	public function ajax_queue() {
		if ( ! current_user_can( AIFirst_Admin::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden.', 'aifirstsaas' ) ), 403 );
		}
		check_ajax_referer( self::NONCE );
		wp_send_json_success( array( 'queue' => AIFirst_OG_Fetch::get_pending_post_ids() ) );
	}

	/**
	 * AJAX: fetch OG image for a chunk of post IDs.
	 *
	 * @since 0.11.0
	 * @return void
	 */
	public function ajax_chunk() {
		if ( ! current_user_can( AIFirst_Admin::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden.', 'aifirstsaas' ) ), 403 );
		}
		check_ajax_referer( self::NONCE );

		$ids = isset( $_POST['post_ids'] ) && is_array( $_POST['post_ids'] ) ? array_map( 'intval', (array) $_POST['post_ids'] ) : array();
		$ids = array_filter( $ids );
		// Hard cap at 20 per chunk even if the browser asks for more.
		$ids = array_slice( $ids, 0, 20 );

		$rows = array();
		foreach ( $ids as $post_id ) {
			if ( 'aifirst_tool' !== get_post_type( $post_id ) ) {
				$rows[] = array(
					'post_id' => $post_id,
					'title'   => '#' . $post_id,
					'ok'      => false,
					'status'  => 'not_tool',
					'message' => __( 'Not an aifirst_tool.', 'aifirstsaas' ),
				);
				continue;
			}

			// Skip if a screenshot already exists (another admin may
			// have manually uploaded one while the chunk was queued).
			$meta = AIFirst_Query::tool_meta( $post_id );
			$title = (string) get_the_title( $post_id );
			if ( $meta && '' !== (string) $meta->screenshot_url ) {
				$rows[] = array(
					'post_id' => $post_id,
					'title'   => $title,
					'ok'      => false, // "not fetched" from the counter's POV
					'status'  => 'already_has',
					'message' => __( 'Screenshot already set — skipped.', 'aifirstsaas' ),
				);
				continue;
			}

			$res = AIFirst_OG_Fetch::fetch_for_tool( $meta ?: $post_id );
			$rows[] = array(
				'post_id' => $post_id,
				'title'   => $title,
				'ok'      => (bool) $res['ok'],
				'status'  => $res['status'],
				'message' => $res['message'],
			);
		}

		wp_send_json_success( array( 'rows' => $rows ) );
	}
}
