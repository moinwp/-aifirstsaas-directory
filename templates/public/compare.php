<?php
/**
 * Compare page (/compare/:a/:b/:c?).
 *
 * @package AIFirst
 * @since   0.4.0
 */

defined( 'ABSPATH' ) || exit;

get_header();

// @since 0.9.0 — the dash-vs URL (/compare/a-vs-b/) feeds QV_SET; the
// legacy slash URL (/compare/a/b/c/) feeds QV_CMP_A/B/C. slugs_from_request
// resolves either shape to an ordered slug list.
$req_slugs = AIFirst_Compare_Router::slugs_from_request();
$slug_a    = isset( $req_slugs[0] ) ? (string) $req_slugs[0] : '';
$slug_b    = isset( $req_slugs[1] ) ? (string) $req_slugs[1] : '';
$slug_c    = isset( $req_slugs[2] ) ? (string) $req_slugs[2] : '';

$all_tools = get_posts(
	array(
		'post_type'      => 'aifirst_tool',
		'posts_per_page' => -1,
		'post_status'    => 'publish',
		'orderby'        => 'title',
		'order'          => 'ASC',
	)
);

/**
 * Build a {meta, post, features} tuple for a tool slug.
 */
$load = function ( $slug ) {
	if ( '' === $slug ) {
		return null;
	}
	$meta = AIFirst_Query::tool_meta_by_id( $slug );
	if ( ! $meta ) {
		return null;
	}
	return array(
		'meta'     => $meta,
		'post'     => get_post( (int) $meta->post_id ),
		'features' => AIFirst_Query::tool_features( $slug ),
	);
};

$a = $load( $slug_a );
$b = $load( $slug_b );
$c = $load( $slug_c );

/**
 * Dedupe columns on tool_id so the same tool can't appear twice even if the
 * URL slots happen to carry the same slug.
 *
 * @since 0.4.1
 */
$cols       = array();
$seen_tools = array();
foreach ( array( $a, $b, $c ) as $tool ) {
	if ( ! $tool ) {
		continue;
	}
	$tid = (string) $tool['meta']->tool_id;
	if ( isset( $seen_tools[ $tid ] ) ) {
		continue;
	}
	$seen_tools[ $tid ] = true;
	$cols[]             = $tool;
}
$distinct_count = count( $cols );

// A duplicate was dropped — surface a warning so the viewer knows why.
// @since 0.4.1
$had_duplicate = ( $slug_a && $slug_b && ( $slug_a === $slug_b || $slug_a === $slug_c || ( $slug_b && $slug_b === $slug_c ) ) );

/**
 * Collect the union of feature slugs across the unique tool columns.
 */
$feature_union = array();
foreach ( $cols as $tool ) {
	foreach ( $tool['features'] as $f ) {
		$feature_union[ $f->feature_slug ] = $f->feature_name;
	}
}
ksort( $feature_union );

// Look up a curated comparison post for the current set of columns.
// @since 0.5.0
$curated          = null;
$curated_verdicts = null;
if ( $distinct_count >= 2 ) {
	$slug_set = array();
	foreach ( $cols as $tool ) {
		$slug_set[] = (string) $tool['meta']->tool_id;
	}
	$curated = AIFirst_Query::comparison_for_tool_pair( $slug_set );
	if ( $curated ) {
		$curated_verdicts = AIFirst_Comparison::get_verdicts( $curated->ID );
	}
}

/**
 * Look up a feature row within a tool's features list.
 */
$find_feat = function ( $tool, $slug ) {
	if ( ! $tool ) { return null; }
	foreach ( $tool['features'] as $f ) {
		if ( $f->feature_slug === $slug ) { return $f; }
	}
	return null;
};
?>

<div class="aifirst-shell">
	<div class="aifirst-container">
		<?php require AIFIRST_TEMPLATES_DIR . 'public/partials/flash.php'; ?>

		<h1 class="aifirst-h1"><?php esc_html_e( 'Compare Tools', 'aifirstsaas' ); ?></h1>

		<form method="get" action="<?php echo esc_url( home_url( '/compare/' ) ); ?>" onsubmit="
			event.preventDefault();
			var a=this.a.value, b=this.b.value, c=this.c.value;
			if(!a||!b){return false;}
			var slugs=[a,b]; if(c){slugs.push(c);}
			slugs.sort();
			window.location.href='<?php echo esc_url( home_url( '/compare/' ) ); ?>'
				+ slugs.map(encodeURIComponent).join('-vs-')+'/';
			return false;
		" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:24px;">
			<select name="a">
				<option value=""><?php esc_html_e( '— pick tool A —', 'aifirstsaas' ); ?></option>
				<?php foreach ( $all_tools as $t ) :
					$s = get_post_meta( $t->ID, '_aifirst_tool_id', true ) ?: $t->post_name; ?>
					<option value="<?php echo esc_attr( $s ); ?>" <?php selected( $s, $slug_a ); ?>><?php echo esc_html( $t->post_title ); ?></option>
				<?php endforeach; ?>
			</select>
			<strong style="color:var(--aif-accent);">VS</strong>
			<select name="b">
				<option value=""><?php esc_html_e( '— pick tool B —', 'aifirstsaas' ); ?></option>
				<?php foreach ( $all_tools as $t ) :
					$s = get_post_meta( $t->ID, '_aifirst_tool_id', true ) ?: $t->post_name; ?>
					<option value="<?php echo esc_attr( $s ); ?>" <?php selected( $s, $slug_b ); ?>><?php echo esc_html( $t->post_title ); ?></option>
				<?php endforeach; ?>
			</select>
			<strong style="color:var(--aif-accent);">VS</strong>
			<select name="c">
				<option value=""><?php esc_html_e( '— optional —', 'aifirstsaas' ); ?></option>
				<?php foreach ( $all_tools as $t ) :
					$s = get_post_meta( $t->ID, '_aifirst_tool_id', true ) ?: $t->post_name; ?>
					<option value="<?php echo esc_attr( $s ); ?>" <?php selected( $s, $slug_c ); ?>><?php echo esc_html( $t->post_title ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="aifirst-btn aifirst-btn--primary"><?php esc_html_e( 'Compare', 'aifirstsaas' ); ?></button>
		</form>

		<?php if ( $had_duplicate ) : ?>
			<p class="aifirst-lead aifirst-flash aifirst-flash--error"><?php esc_html_e( 'Pick different tools to compare.', 'aifirstsaas' ); ?></p>
		<?php endif; ?>

		<?php if ( $distinct_count < 2 ) : ?>
			<p class="aifirst-lead"><?php esc_html_e( 'Pick at least two tools to compare.', 'aifirstsaas' ); ?></p>

			<?php
			// @since 0.9.0 — crawlable popular-comparisons grid so
			// /compare/ exposes real anchors for internal linking.
			$grid = AIFirst_Compare_Router::grid_entries( 15 );
			if ( ! empty( $grid ) ) :
				?>
				<section class="aifirst-popular-cmp" style="margin-top:28px;">
					<h2 class="aifirst-h2"><?php esc_html_e( 'Popular comparisons', 'aifirstsaas' ); ?></h2>
					<ul class="aifirst-popular-cmp__grid" style="list-style:none; padding:0; margin:12px 0 0; display:grid; gap:10px; grid-template-columns:repeat(auto-fill,minmax(260px,1fr));">
						<?php foreach ( $grid as $g ) : ?>
							<li>
								<a href="<?php echo esc_url( $g['url'] ); ?>" class="aifirst-card" style="display:block; padding:12px 14px; text-decoration:none;">
									<strong style="color:var(--aif-text);"><?php echo esc_html( $g['label'] ); ?></strong>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endif; ?>
		<?php else :
			$col_count = $distinct_count;
			$col_grid  = 'grid-template-columns: 180px ' . str_repeat( '1fr ', $col_count ) . ';';
			// @since 0.8.3 — class hook so responsive CSS can
			// swap the template columns without string hacks.
			$cmp_class = 'aifirst-cmp' . ( $distinct_count < 3 ? ' aifirst-cmp--no-c' : '' ); ?>

			<div class="<?php echo esc_attr( $cmp_class ); ?>" style="display:grid; <?php echo esc_attr( $col_grid ); ?> gap:0; margin-bottom:28px; border:1px solid var(--aif-border); border-radius:10px; overflow:hidden;">
				<div style="background:var(--aif-bg2); padding:10px; font-size:12px; color:var(--aif-sub); font-weight:600;"><?php esc_html_e( 'Metric', 'aifirstsaas' ); ?></div>
				<?php foreach ( $cols as $t ) : ?>
					<div style="background:var(--aif-bg2); padding:10px; font-weight:700; text-align:center;">
						<div style="display:flex; flex-direction:column; align-items:center; gap:6px;">
							<?php AIFirst_Components::avatar( (int) $t['post']->ID, isset( $t['meta']->initials ) ? $t['meta']->initials : '', isset( $t['meta']->avatar_color ) ? $t['meta']->avatar_color : '', 36 ); ?>
							<span><?php echo esc_html( $t['post']->post_title ); ?></span>
						</div>
					</div>
				<?php endforeach; ?>

				<?php
				$rows = array(
					array( __( 'AI Maturity', 'aifirstsaas' ),       function ( $t ) { return (int) $t['meta']->ai_maturity_score . '/10'; } ),
					array( __( 'Total AI features', 'aifirstsaas' ), function ( $t ) { return count( $t['features'] ); } ),
					array( __( 'Native / 3rd-party', 'aifirstsaas' ),function ( $t ) { return (int) $t['meta']->native_ai_count . ' / ' . (int) $t['meta']->thirdparty_ai_count; } ),
					array( __( 'Free AI', 'aifirstsaas' ),           function ( $t ) {
						$m = (int) $t['meta']->ai_on_free_plan;
						return 1 === $m ? __( 'Yes', 'aifirstsaas' ) : ( 2 === $m ? __( 'Add-on', 'aifirstsaas' ) : __( 'No', 'aifirstsaas' ) );
					} ),
					array( __( 'Starting price', 'aifirstsaas' ),    function ( $t ) {
						return null === $t['meta']->starting_price_usd ? '—' : '$' . number_format_i18n( (float) $t['meta']->starting_price_usd, 2 );
					} ),
					array( __( 'AI since', 'aifirstsaas' ),          function ( $t ) { return $t['meta']->ai_since ? (int) $t['meta']->ai_since : '—'; } ),
				);
				foreach ( $rows as $row ) : ?>
					<div style="padding:10px; border-top:1px solid var(--aif-border); font-size:12.5px; color:var(--aif-sub);"><?php echo esc_html( $row[0] ); ?></div>
					<?php foreach ( $cols as $t ) : ?>
						<div style="padding:10px; border-top:1px solid var(--aif-border); text-align:center;"><?php echo esc_html( call_user_func( $row[1], $t ) ); ?></div>
					<?php endforeach; ?>
				<?php endforeach; ?>
			</div>

			<h2 class="aifirst-h3"><?php esc_html_e( 'Feature matrix', 'aifirstsaas' ); ?></h2>
			<?php if ( empty( $feature_union ) ) : ?>
				<p class="aifirst-lead"><?php esc_html_e( 'No features catalogued on these tools yet.', 'aifirstsaas' ); ?></p>
			<?php else : ?>
				<div class="<?php echo esc_attr( $cmp_class ); ?>" style="display:grid; <?php echo esc_attr( $col_grid ); ?> border:1px solid var(--aif-border); border-radius:10px; overflow:hidden;">
					<div style="background:var(--aif-bg2); padding:9px 10px; font-size:12px; color:var(--aif-sub); font-weight:600;"><?php esc_html_e( 'Feature', 'aifirstsaas' ); ?></div>
					<?php foreach ( $cols as $t ) : ?>
						<div style="background:var(--aif-bg2); padding:9px; text-align:center; font-weight:700;"><?php echo esc_html( $t['post']->post_title ); ?></div>
					<?php endforeach; ?>

					<?php foreach ( $feature_union as $slug => $name ) : ?>
						<div style="padding:9px 10px; border-top:1px solid var(--aif-border); font-size:12.5px;"><?php echo esc_html( $name ); ?></div>
						<?php foreach ( $cols as $t ) :
							$hit = $find_feat( $t, $slug );
							if ( $hit ) {
								$cls   = 'aifirst-cmp-cell--yes';
								$label = esc_html( $hit->plan ? $hit->plan : __( 'Yes', 'aifirstsaas' ) );
							} else {
								$cls   = 'aifirst-cmp-cell--no';
								$label = '—';
							} ?>
							<div class="<?php echo esc_attr( $cls ); ?>" style="padding:9px; border-top:1px solid var(--aif-border);"><?php echo wp_kses_post( $label ); ?></div>
						<?php endforeach; ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php if ( $curated_verdicts && ( '' !== $curated_verdicts['budget'] || '' !== $curated_verdicts['enterprise'] ) ) : ?>
				<section class="aifirst-card" style="margin-top:28px; max-width:900px;">
					<?php if ( '' !== $curated_verdicts['budget'] ) : ?>
						<p><strong><?php esc_html_e( 'For AI on a budget:', 'aifirstsaas' ); ?></strong> <?php echo esc_html( $curated_verdicts['budget'] ); ?></p>
					<?php endif; ?>
					<?php if ( '' !== $curated_verdicts['enterprise'] ) : ?>
						<p><strong><?php esc_html_e( 'For enterprise:', 'aifirstsaas' ); ?></strong> <?php echo esc_html( $curated_verdicts['enterprise'] ); ?></p>
					<?php endif; ?>
					<?php if ( '' !== $curated_verdicts['use_case_a'] ) : ?>
						<p><strong><?php esc_html_e( 'Leans toward tool A:', 'aifirstsaas' ); ?></strong> <?php echo esc_html( $curated_verdicts['use_case_a'] ); ?></p>
					<?php endif; ?>
					<?php if ( '' !== $curated_verdicts['use_case_b'] ) : ?>
						<p><strong><?php esc_html_e( 'Leans toward tool B:', 'aifirstsaas' ); ?></strong> <?php echo esc_html( $curated_verdicts['use_case_b'] ); ?></p>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<section style="margin-top:28px; max-width:900px;">
				<h2 class="aifirst-h2"><?php esc_html_e( 'What This Comparison Actually Means', 'aifirstsaas' ); ?></h2>
				<?php if ( $curated ) : ?>
					<div class="aifirst-card aifirst-expert">
						<?php echo apply_filters( 'the_content', $curated->post_content ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					</div>
					<p style="margin-top:8px; font-size:12.5px; color:var(--aif-sub);">
						<a href="<?php echo esc_url( get_permalink( $curated ) ); ?>"><?php esc_html_e( 'Read the full comparison →', 'aifirstsaas' ); ?></a>
					</p>
				<?php else : ?>
					<div class="aifirst-card" style="color:var(--aif-sub);">
						<?php esc_html_e( 'No curated write-up yet. Use the metric strip and feature matrix above to see where each tool has coverage.', 'aifirstsaas' ); ?>
					</div>
				<?php endif; ?>
			</section>
		<?php endif; ?>
	</div>
</div>

<?php
get_footer();
