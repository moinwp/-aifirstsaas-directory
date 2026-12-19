<?php
/**
 * All Tools archive.
 *
 * @package AIFirst
 * @since   0.4.0
 */

defined( 'ABSPATH' ) || exit;

get_header();

$cat_f  = isset( $_GET['cat'] )  ? sanitize_text_field( wp_unslash( $_GET['cat'] ) ) : '';
$free_f = isset( $_GET['free'] ) ? sanitize_key( wp_unslash( $_GET['free'] ) ) : 'any';
$min_f  = isset( $_GET['min'] )  ? max( 0, min( 10, (int) $_GET['min'] ) ) : 0;
// @since 0.8.13 — honour ?s= so the homepage hero search box lands
// on a filtered archive instead of an unfiltered one. Match against
// post title, tool meta company_name and subcategory.
$s_f   = isset( $_GET['s'] ) ? trim( (string) sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
$s_cmp = '' !== $s_f ? mb_strtolower( $s_f ) : '';

$args = array(
	'post_type'      => 'aifirst_tool',
	'post_status'    => 'publish',
	'posts_per_page' => -1,
	'orderby'        => 'title',
	'order'          => 'ASC',
);
if ( '' !== $cat_f ) {
	$args['tax_query'] = array(
		array(
			'taxonomy' => 'aifirst_category',
			'field'    => 'slug',
			'terms'    => $cat_f,
		),
	);
}
$q = new WP_Query( $args );

// Group by first letter + apply free/min/search filters.
$groups = array();
foreach ( $q->posts as $p ) {
	$m = AIFirst_Query::tool_meta( $p->ID );
	if ( ! $m ) { continue; }
	if ( 'yes'   === $free_f && 1 !== (int) $m->ai_on_free_plan ) { continue; }
	if ( 'addon' === $free_f && 2 !== (int) $m->ai_on_free_plan ) { continue; }
	if ( 'no'    === $free_f && 0 !== (int) $m->ai_on_free_plan ) { continue; }
	if ( $min_f > 0 && (int) $m->ai_maturity_score < $min_f ) { continue; }
	if ( '' !== $s_cmp ) {
		$haystack = mb_strtolower(
			implode(
				' ',
				array_filter(
					array(
						(string) get_the_title( $p ),
						(string) ( $m->company_name ?? '' ),
						(string) ( $m->subcategory ?? '' ),
					)
				)
			)
		);
		if ( false === mb_strpos( $haystack, $s_cmp ) ) { continue; }
	}
	$letter = strtoupper( substr( get_the_title( $p ), 0, 1 ) );
	if ( '' === $letter || ! ctype_alpha( $letter ) ) { $letter = '#'; }
	$groups[ $letter ][] = array( $p, $m );
}
ksort( $groups );
$total = array_sum( array_map( 'count', $groups ) );

$all_cats = get_terms( array( 'taxonomy' => 'aifirst_category', 'hide_empty' => false ) );
$faq      = AIFirst_Query::faq();
?>

<div class="aifirst-shell">
	<div class="aifirst-container">
		<?php require AIFIRST_TEMPLATES_DIR . 'public/partials/flash.php'; ?>

		<h1 class="aifirst-h1"><?php esc_html_e( 'All Tools', 'aifirstsaas' ); ?></h1>
		<?php if ( '' !== $s_f ) : ?>
			<p class="aifirst-lead">
				<?php
				printf(
					/* translators: 1: match count, 2: search term */
					esc_html__( '%1$d match for "%2$s".', 'aifirstsaas' ),
					(int) $total,
					esc_html( $s_f )
				);
				?>
				<a href="<?php echo esc_url( add_query_arg( array_diff_key( $_GET, array( 's' => '' ) ), get_post_type_archive_link( 'aifirst_tool' ) ) ); ?>" style="margin-left:8px; font-size:13px;">
					<?php esc_html_e( 'Clear search', 'aifirstsaas' ); ?>
				</a>
			</p>
		<?php else : ?>
			<p class="aifirst-lead"><?php echo esc_html( sprintf( /* translators: %d: count */ __( '%d tools tracked', 'aifirstsaas' ), $total ) ); ?></p>
		<?php endif; ?>

		<form method="get" action="<?php echo esc_url( get_post_type_archive_link( 'aifirst_tool' ) ); ?>" style="display:flex; gap:8px; margin:0 0 20px; max-width:560px;">
			<input type="search" name="s" value="<?php echo esc_attr( $s_f ); ?>" placeholder="<?php esc_attr_e( 'Search tools…', 'aifirstsaas' ); ?>" style="flex:1; padding:10px 12px; border:1px solid var(--aif-border); border-radius:8px; background:var(--aif-card); color:var(--aif-text); font-size:14px;" />
			<?php if ( '' !== $cat_f ) : ?><input type="hidden" name="cat" value="<?php echo esc_attr( $cat_f ); ?>" /><?php endif; ?>
			<?php if ( 'any' !== $free_f ) : ?><input type="hidden" name="free" value="<?php echo esc_attr( $free_f ); ?>" /><?php endif; ?>
			<?php if ( $min_f > 0 ) : ?><input type="hidden" name="min" value="<?php echo esc_attr( (string) $min_f ); ?>" /><?php endif; ?>
			<button type="submit" class="aifirst-btn aifirst-btn--primary"><?php esc_html_e( 'Search', 'aifirstsaas' ); ?></button>
		</form>

		<div style="display:flex; gap:6px; flex-wrap:wrap; margin-bottom:20px;">
			<?php foreach ( range( 'A', 'Z' ) as $letter ) :
				$active = isset( $groups[ $letter ] ); ?>
				<a href="#aifirst-letter-<?php echo esc_attr( $letter ); ?>"
					style="width:26px; height:26px; display:flex; align-items:center; justify-content:center; border-radius:6px; font-size:12px; background:<?php echo $active ? 'var(--aif-accent)' : 'var(--aif-bg2)'; ?>; color:<?php echo $active ? '#fff' : 'var(--aif-sub)'; ?>;">
					<?php echo esc_html( $letter ); ?>
				</a>
			<?php endforeach; ?>
		</div>

		<?php
		// @since 0.8.3 — mobile filter toggle.
		$aifirst_active_filters = 0;
		if ( '' !== $cat_f )           { $aifirst_active_filters++; }
		if ( 'any' !== $free_f )       { $aifirst_active_filters++; }
		if ( $min_f > 0 )              { $aifirst_active_filters++; }
		$aifirst_filter_label = $aifirst_active_filters > 0
			? sprintf( /* translators: %d: count */ __( '⚙ Filters (%d)', 'aifirstsaas' ), $aifirst_active_filters )
			: __( '⚙ Filters', 'aifirstsaas' );
		?>
		<div class="aifirst-threecol" x-data="AIFirstFilterToggle({})" x-init="init()">
			<button type="button"
				class="aifirst-filter-toggle"
				@click="toggle()"
				:aria-expanded="open ? 'true' : 'false'">
				<?php echo esc_html( $aifirst_filter_label ); ?>
			</button>
			<aside class="aifirst-filters" :class="!open && mobile && 'is-closed'">
				<form method="get">
					<?php if ( '' !== $s_f ) : ?>
						<input type="hidden" name="s" value="<?php echo esc_attr( $s_f ); ?>" />
					<?php endif; ?>
					<strong><?php esc_html_e( 'Filters', 'aifirstsaas' ); ?></strong>

					<div class="aifirst-filters__h"><?php esc_html_e( 'Category', 'aifirstsaas' ); ?></div>
					<select name="cat" onchange="this.form.submit()">
						<option value=""><?php esc_html_e( 'Any', 'aifirstsaas' ); ?></option>
						<?php foreach ( $all_cats as $c ) : ?>
							<option value="<?php echo esc_attr( $c->slug ); ?>" <?php selected( $cat_f, $c->slug ); ?>><?php echo esc_html( $c->name ); ?></option>
						<?php endforeach; ?>
					</select>

					<div class="aifirst-filters__h"><?php esc_html_e( 'AI on Free Plan', 'aifirstsaas' ); ?></div>
					<?php foreach ( array( 'any' => __( 'Any', 'aifirstsaas' ), 'yes' => __( 'Yes', 'aifirstsaas' ), 'addon' => __( 'Add-on', 'aifirstsaas' ), 'no' => __( 'No', 'aifirstsaas' ) ) as $k => $l ) : ?>
						<label class="aifirst-filters__option <?php echo $free_f === $k ? 'is-active' : ''; ?>">
							<input type="radio" name="free" value="<?php echo esc_attr( $k ); ?>" <?php checked( $free_f, $k ); ?> onchange="this.form.submit()" style="margin-right:6px;" />
							<?php echo esc_html( $l ); ?>
						</label>
					<?php endforeach; ?>

					<div class="aifirst-filters__h"><?php esc_html_e( 'Min AI Maturity', 'aifirstsaas' ); ?></div>
					<input type="number" name="min" min="0" max="10" value="<?php echo esc_attr( $min_f ); ?>" onchange="this.form.submit()" style="width:80px;" />

					<p style="margin-top:14px;">
						<a href="<?php echo esc_url( get_post_type_archive_link( 'aifirst_tool' ) ); ?>" style="font-size:12.5px;">
							<?php esc_html_e( 'Clear all filters', 'aifirstsaas' ); ?>
						</a>
					</p>
				</form>
			</aside>

			<section class="aifirst-archive-main" style="grid-column: 2 / span 2;" aria-label="<?php esc_attr_e( 'Tools index', 'aifirstsaas' ); ?>">
				<?php if ( empty( $groups ) ) : ?>
					<?php if ( '' !== $s_f ) : ?>
						<p class="aifirst-lead">
							<?php
							printf(
								/* translators: %s: search term */
								esc_html__( 'No tools match "%s" with the current filters. Try a shorter query, or clear filters.', 'aifirstsaas' ),
								esc_html( $s_f )
							);
							?>
						</p>
					<?php else : ?>
						<p class="aifirst-lead"><?php esc_html_e( 'No tools match these filters.', 'aifirstsaas' ); ?></p>
					<?php endif; ?>
				<?php else : ?>
					<?php foreach ( $groups as $letter => $rows ) : ?>
						<h2 class="aifirst-letter" id="aifirst-letter-<?php echo esc_attr( $letter ); ?>"><?php echo esc_html( $letter ); ?></h2>
						<div style="display:flex; flex-direction:column; gap:10px;">
							<?php foreach ( $rows as $row ) : ?>
								<?php AIFirst_Components::tool_card( $row[0], $row[1] ); ?>
							<?php endforeach; ?>
						</div>
					<?php endforeach; ?>
				<?php endif; ?>
			</section>
		</div>

		<?php AIFirst_Components::faq_block( $faq ); ?>
	</div>
</div>

<?php
get_footer();
