<?php
/**
 * AI Radar (/ai-radar/).
 *
 * Renamed from /changelog/ in 0.9.0 — the rewrite and 301 redirect live
 * in AIFirst_Public::add_rewrites() and AIFirst_SEO::redirect_legacy_changelog().
 *
 * @package AIFirst
 * @since   0.4.0
 */

defined( 'ABSPATH' ) || exit;

get_header();

$tool_f    = isset( $_GET['tool'] )     ? sanitize_title( wp_unslash( $_GET['tool'] ) )     : '';
$cat_f     = isset( $_GET['category'] ) ? sanitize_title( wp_unslash( $_GET['category'] ) ) : '';
$type_f    = isset( $_GET['type'] )     ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : '';
$period_f  = isset( $_GET['days'] )     ? max( 0, (int) $_GET['days'] )                      : 0;

$paged    = max( 1, (int) get_query_var( 'paged', 1 ) );
$per_page = 30;
$offset   = ( $paged - 1 ) * $per_page;

// Translate the category filter to the tool_ids it covers.
$cat_tool_ids = array();
if ( '' !== $cat_f ) {
	$term = get_term_by( 'slug', $cat_f, 'aifirst_category' );
	if ( $term && ! is_wp_error( $term ) ) {
		$posts_in = get_posts(
			array(
				'post_type'      => 'aifirst_tool',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => 'aifirst_category',
						'field'    => 'slug',
						'terms'    => $cat_f,
					),
				),
			)
		);
		foreach ( $posts_in as $pid ) {
			$meta = AIFirst_Query::tool_meta( (int) $pid );
			if ( $meta ) {
				$cat_tool_ids[] = (string) $meta->tool_id;
			}
		}
		// Empty category selection = zero matches, show 'no results'.
		if ( empty( $cat_tool_ids ) ) {
			$cat_tool_ids = array( '__nope__' );
		}
	}
}

$args = array( 'limit' => $per_page, 'offset' => $offset );
if ( '' !== $tool_f )               { $args['tool_id']     = $tool_f; }
if ( ! empty( $cat_tool_ids ) )     { $args['tool_ids']    = $cat_tool_ids; }
if ( '' !== $type_f )               { $args['change_type'] = $type_f; }
if ( $period_f > 0 )                { $args['days']        = $period_f; }

$rows  = AIFirst_Query::radar_recent( $args );
$total = AIFirst_Query::radar_recent_count( $args );
$total_pages = $total > 0 ? (int) ceil( $total / $per_page ) : 0;

// Hoist total-pages into a global so AIFirst_SEO::emit_radar_pagination_links
// can read it from wp_head without re-querying.
$GLOBALS['aifirst_radar_total_pages'] = $total_pages;

$tool_facets = AIFirst_Query::radar_tool_facets();
$cat_facets  = AIFirst_Query::radar_category_facets();

$faq = AIFirst_Query::faq();

$base_url = home_url( '/ai-radar/' );
$keep     = array();
if ( '' !== $tool_f )   { $keep['tool']     = $tool_f; }
if ( '' !== $cat_f )    { $keep['category'] = $cat_f; }
if ( '' !== $type_f )   { $keep['type']     = $type_f; }
if ( $period_f > 0 )    { $keep['days']     = $period_f; }
$page_url = static function ( $n ) use ( $base_url, $keep ) {
	$path = $n > 1 ? $base_url . 'page/' . (int) $n . '/' : $base_url;
	return empty( $keep ) ? $path : add_query_arg( $keep, $path );
};
?>

<div class="aifirst-shell">
	<div class="aifirst-container">
		<?php require AIFIRST_TEMPLATES_DIR . 'public/partials/flash.php'; ?>

		<?php
		AIFirst_Components::breadcrumbs(
			array(
				array( 'label' => __( 'Home', 'aifirstsaas' ), 'url' => home_url( '/' ) ),
				array( 'label' => __( 'AI Radar', 'aifirstsaas' ) ),
			)
		);
		?>

		<h1 class="aifirst-h1"><?php esc_html_e( 'AI Radar', 'aifirstsaas' ); ?></h1>
		<p class="aifirst-lead"><?php esc_html_e( 'Every verified change across the catalogue, newest first.', 'aifirstsaas' ); ?></p>

		<form method="get" style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:20px;">
			<select name="tool">
				<option value=""><?php esc_html_e( 'Any tool', 'aifirstsaas' ); ?></option>
				<?php foreach ( $tool_facets as $tf ) : ?>
					<option value="<?php echo esc_attr( $tf->tool_id ); ?>" <?php selected( $tool_f, $tf->tool_id ); ?>><?php echo esc_html( $tf->title ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="category">
				<option value=""><?php esc_html_e( 'Any category', 'aifirstsaas' ); ?></option>
				<?php foreach ( $cat_facets as $cf ) : ?>
					<option value="<?php echo esc_attr( $cf->slug ); ?>" <?php selected( $cat_f, $cf->slug ); ?>><?php echo esc_html( $cf->name ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="type">
				<option value=""><?php esc_html_e( 'Any change type', 'aifirstsaas' ); ?></option>
				<option value="new-feature" <?php selected( $type_f, 'new-feature' ); ?>><?php esc_html_e( 'New Feature', 'aifirstsaas' ); ?></option>
				<option value="upgraded" <?php selected( $type_f, 'upgraded' ); ?>><?php esc_html_e( 'Upgraded', 'aifirstsaas' ); ?></option>
				<option value="pricing-change" <?php selected( $type_f, 'pricing-change' ); ?>><?php esc_html_e( 'Plan Change', 'aifirstsaas' ); ?></option>
				<option value="deprecated" <?php selected( $type_f, 'deprecated' ); ?>><?php esc_html_e( 'Removed', 'aifirstsaas' ); ?></option>
				<option value="launch" <?php selected( $type_f, 'launch' ); ?>><?php esc_html_e( 'Launch', 'aifirstsaas' ); ?></option>
			</select>
			<select name="days">
				<option value="0" <?php selected( $period_f, 0 ); ?>><?php esc_html_e( 'All time', 'aifirstsaas' ); ?></option>
				<option value="7" <?php selected( $period_f, 7 ); ?>><?php esc_html_e( 'Last 7 days', 'aifirstsaas' ); ?></option>
				<option value="30" <?php selected( $period_f, 30 ); ?>><?php esc_html_e( 'Last 30 days', 'aifirstsaas' ); ?></option>
				<option value="90" <?php selected( $period_f, 90 ); ?>><?php esc_html_e( 'Last 3 months', 'aifirstsaas' ); ?></option>
			</select>
			<button type="submit" class="aifirst-btn aifirst-btn--primary"><?php esc_html_e( 'Apply', 'aifirstsaas' ); ?></button>
		</form>

		<div class="aifirst-twocol">
			<section class="aifirst-changelog-main" aria-label="<?php esc_attr_e( 'Changelog entries', 'aifirstsaas' ); ?>">
				<?php if ( empty( $rows ) ) : ?>
					<p class="aifirst-lead"><?php esc_html_e( 'No changes match these filters.', 'aifirstsaas' ); ?></p>
				<?php else : ?>
					<?php foreach ( $rows as $r ) :
						$tm       = AIFirst_Query::tool_meta_by_id( (string) $r->tool_id );
						$name     = $tm ? get_the_title( (int) $tm->post_id ) : $r->tool_id;
						$tool_url = $tm ? get_permalink( (int) $tm->post_id ) : '';
						?>
						<div class="aifirst-radar-row">
							<div class="aifirst-radar-row__date"><?php echo esc_html( AIFirst_Components::date_display( $r->change_date ) ); ?></div>
							<div class="aifirst-radar-row__logo">
								<?php if ( $tm ) : ?>
									<a href="<?php echo esc_url( $tool_url ); ?>" aria-label="<?php echo esc_attr( $name ); ?>">
										<?php AIFirst_Components::avatar( (int) $tm->post_id, $tm->initials, $tm->avatar_color, 32 ); ?>
									</a>
								<?php endif; ?>
							</div>
							<div class="aifirst-radar-row__body">
								<div class="aifirst-radar-row__title">
									<?php if ( $tm ) : ?>
										<a href="<?php echo esc_url( $tool_url ); ?>"><strong><?php echo esc_html( $name ); ?></strong></a>
									<?php else : ?>
										<strong><?php echo esc_html( $name ); ?></strong>
									<?php endif; ?>
									—
									<?php if ( '' !== $tool_url ) : ?>
										<a href="<?php echo esc_url( $tool_url ); ?>"><?php echo esc_html( $r->what_changed ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $r->what_changed ); ?>
									<?php endif; ?>
								</div>
								<?php if ( '' !== (string) $r->why_it_matters ) : ?>
									<div class="aifirst-radar-row__why"><?php echo esc_html( sprintf( /* translators: %s: reason */ __( 'Why it matters: %s', 'aifirstsaas' ), $r->why_it_matters ) ); ?></div>
								<?php endif; ?>
							</div>
							<div class="aifirst-radar-row__type aifirst-radar-row__type--<?php echo esc_attr( sanitize_html_class( $r->change_type ) ); ?>"><?php echo esc_html( $r->change_type ); ?></div>
						</div>
					<?php endforeach; ?>

					<?php if ( $total_pages > 1 ) : ?>
						<nav class="aifirst-pagination" style="display:flex; gap:8px; margin:24px 0; flex-wrap:wrap;">
							<?php if ( $paged > 1 ) : ?>
								<a href="<?php echo esc_url( $page_url( $paged - 1 ) ); ?>" class="aifirst-btn" rel="prev"><?php esc_html_e( '← Previous', 'aifirstsaas' ); ?></a>
							<?php endif; ?>
							<?php
							$window = 2;
							for ( $i = 1; $i <= $total_pages; $i++ ) :
								// Compact pagination: 1, …, paged-2 .. paged+2, …, last.
								if ( $i !== 1 && $i !== $total_pages && ( $i < $paged - $window || $i > $paged + $window ) ) {
									if ( $i === 2 || $i === $total_pages - 1 ) {
										echo '<span style="padding:6px 10px; color:var(--aif-sub);">…</span>';
									}
									continue;
								}
								if ( $i === $paged ) : ?>
									<span class="aifirst-btn aifirst-btn--primary" aria-current="page"><?php echo esc_html( (string) $i ); ?></span>
								<?php else : ?>
									<a href="<?php echo esc_url( $page_url( $i ) ); ?>" class="aifirst-btn"><?php echo esc_html( (string) $i ); ?></a>
								<?php endif; ?>
							<?php endfor; ?>
							<?php if ( $paged < $total_pages ) : ?>
								<a href="<?php echo esc_url( $page_url( $paged + 1 ) ); ?>" class="aifirst-btn" rel="next"><?php esc_html_e( 'Next →', 'aifirstsaas' ); ?></a>
							<?php endif; ?>
						</nav>
					<?php endif; ?>
				<?php endif; ?>
			</section>

			<aside>
				<?php AIFirst_Components::newsletter_form( 'radar', 'all', '' ); ?>
			</aside>
		</div>

		<?php AIFirst_Components::faq_block( $faq ); ?>
	</div>
</div>

<?php
get_footer();
