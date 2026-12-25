<?php
/**
 * SEO glue: redirects, robots, head tags that aren't JSON-LD.
 *
 * Covers:
 *   - A4  /changelog/ → /ai-radar/ permanent redirect
 *   - A9  /tool/, /category/, /feature/ singular-prefix redirects
 *   - A11 noindex on /tools/ when any filter is active
 *   - A14 filter gate for SoftwareApplication so Rank Math can suppress
 *   - A6  rel="prev"/"next" for the paginated /ai-radar/
 *   - A1  canonical <link> for /compare/ runtime pages
 *
 * Nothing in here renders page content. Everything is wp_head or
 * template_redirect scope.
 *
 * @package AIFirst
 * @since   0.9.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_SEO.
 *
 * @since 0.9.0
 */
class AIFirst_SEO {

	/**
	 * Register hooks.
	 *
	 * @since 0.9.0
	 * @return void
	 */
	public function register() {
		// Redirects first — these fire early so they short-circuit
		// anything further down the request cycle.
		add_action( 'template_redirect', array( $this, 'redirect_legacy_changelog' ), 1 );
		add_action( 'template_redirect', array( $this, 'redirect_singular_prefixes' ), 2 );

		// Head-time: canonicals, noindex, rel next/prev.
		add_action( 'wp_head', array( $this, 'emit_tools_archive_noindex' ), 1 );
		add_action( 'wp_head', array( $this, 'emit_compare_canonical' ), 2 );
		add_action( 'wp_head', array( $this, 'emit_radar_pagination_links' ), 3 );
		// @since 0.9.3 — self-canonical on /ai-features/ and
		// /ai-features/<slug>/. Rank Math (when active) is
		// authoritative on taxonomy pages, so plugin emission is gated.
		add_action( 'wp_head', array( $this, 'emit_feature_canonical' ), 4 );

		// @since 0.13.0 — virtual pages look like the blog index to
		// WordPress, so Rank Math gives them /blog/ as canonical.
		add_filter( 'rank_math/frontend/canonical', array( $this, 'filter_rm_canonical' ) );
		add_filter( 'rank_math/frontend/robots', array( $this, 'filter_rm_robots' ) );
		add_filter( 'pre_handle_404', array( $this, 'prevent_false_radar_404' ), 10, 2 );
	}

	/**
	 * The correct canonical for the current virtual page, or ''.
	 *
	 * @since 0.13.0
	 * @return string
	 */
	public static function hub_canonical() {
		switch ( (string) get_query_var( AIFirst_Public::QV_PAGE, '' ) ) {
			case 'categories-index':
				return home_url( '/categories/' );
			case 'features-index':
				return home_url( '/ai-features/' );
			case 'submit':
				return home_url( '/submit/' );
			case 'changelog':
				$paged = (int) get_query_var( 'paged', 1 );
				return home_url( $paged > 1 ? '/ai-radar/page/' . $paged . '/' : '/ai-radar/' );
			case 'compare':
				$slugs = AIFirst_Compare_Router::slugs_from_request();
				$url   = count( $slugs ) >= 2 ? (string) AIFirst_Compare_Router::canonical_url( $slugs ) : '';
				return '' !== $url ? $url : home_url( '/compare/' );
		}
		return '';
	}

	/**
	 * Rank Math also builds og:url from this value.
	 *
	 * @since 0.13.0
	 * @param string $canonical Rank Math's canonical.
	 * @return string
	 */
	public function filter_rm_canonical( $canonical ) {
		$url = self::hub_canonical();
		return '' !== $url ? $url : $canonical;
	}

	/**
	 * Noindex the submit form, personal stacks and filtered /tools/ views.
	 *
	 * @since 0.13.0
	 * @param array $robots Rank Math robots directives.
	 * @return array
	 */
	public function filter_rm_robots( $robots ) {
		$page = (string) get_query_var( AIFirst_Public::QV_PAGE, '' );
		if ( in_array( $page, array( 'submit', 'stack' ), true ) || $this->is_filtered_tools_archive() ) {
			return array(
				'index'  => 'noindex',
				'follow' => 'follow',
			);
		}
		return $robots;
	}

	/**
	 * /ai-radar/page/N/ is not backed by the main query, so WordPress sent
	 * a 404 status with a full page of entries. Use the radar's own count.
	 *
	 * @since 0.13.0
	 * @param bool     $handled Whether the 404 check is already handled.
	 * @param WP_Query $query   Main query.
	 * @return bool
	 */
	public function prevent_false_radar_404( $handled, $query ) {
		$paged = (int) $query->get( 'paged' );
		if ( $handled || 'changelog' !== $query->get( AIFirst_Public::QV_PAGE ) || $paged < 2 ) {
			return $handled;
		}
		// 30 = $per_page in templates/public/changelog.php.
		if ( $paged > (int) ceil( AIFirst_Query::radar_recent_count( array() ) / 30 ) ) {
			return $handled;
		}
		status_header( 200 );
		return true;
	}

	/**
	 * Emit a self-referencing canonical on the AI Features index and on
	 * each feature taxonomy archive.
	 *
	 * The /ai-features/ index is a virtual QV_PAGE route Rank Math
	 * cannot target, so it always emits from here. Term archives get
	 * plugin emission ONLY when Rank Math is not active — otherwise
	 * Rank Math's own canonical wins and we'd duplicate.
	 *
	 * @since 0.9.3
	 * @return void
	 */
	public function emit_feature_canonical() {
		$url = '';
		if ( 'features-index' === get_query_var( AIFirst_Public::QV_PAGE ) ) {
			// @since 0.11.4 — Rank Math canonicals on a virtual
			// QV_PAGE route follow the fallback WP query and point
			// at the wrong thing (usually home or the last match).
			// RM may still pin a canonical here from its UI — defer
			// to that too so we never double up.
			if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
				return;
			}
			$url = home_url( '/ai-features/' );
		} elseif ( is_tax( 'aifirst_feature' ) ) {
			if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
				return; // Rank Math owns taxonomy canonicals.
			}
			$term = get_queried_object();
			if ( $term && ! is_wp_error( $term ) ) {
				$link = get_term_link( $term );
				if ( ! is_wp_error( $link ) ) {
					$url = (string) $link;
				}
			}
		}
		if ( '' === $url ) {
			return;
		}
		echo '<link rel="canonical" href="' . esc_url( $url ) . '" />' . "\n";
	}

	// ---------------------------------------------------------------
	// A4 — /changelog/ → /ai-radar/
	// ---------------------------------------------------------------

	/**
	 * 301 anything under /changelog to /ai-radar, preserving subpath +
	 * query string. Only runs when WP's resolver couldn't find a real
	 * post called "changelog" — we never want to redirect over the
	 * user's own blog post.
	 *
	 * @since 0.9.0
	 * @return void
	 */
	public function redirect_legacy_changelog() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
		if ( '' === $uri ) {
			return;
		}
		// Only trip on /changelog[/...]/ — not on words that start
		// with "changelog" (there are none sensible, but belt + braces).
		if ( ! preg_match( '#^/changelog(/.*)?$#', $uri, $m ) ) {
			return;
		}
		// If WP resolved a REAL post or page with that slug, stand down.
		if ( is_singular() || is_page() ) {
			return;
		}
		$suffix = isset( $m[1] ) ? (string) $m[1] : '';
		$target = home_url( '/ai-radar' . $suffix );
		wp_safe_redirect( $target, 301 );
		exit;
	}

	// ---------------------------------------------------------------
	// A9 — /tool/, /category/, /feature/ → plural
	// ---------------------------------------------------------------

	/**
	 * Redirect singular prefixes to their plural counterparts for any
	 * old external links. Preserves subpath + query string.
	 *
	 * @since 0.9.0
	 * @return void
	 */
	public function redirect_singular_prefixes() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
		if ( '' === $uri ) {
			return;
		}
		// @since 0.9.3 — /features(...) retired in favour of
		// /ai-features(...). The singular /feature(...) rule still
		// applies (brief item A9).
		$map = array(
			'#^/tool(/.*)?$#'      => '/tools',
			'#^/category(/.*)?$#'  => '/categories',
			'#^/features(/.*)?$#'  => '/ai-features',
			'#^/feature(/.*)?$#'   => '/ai-features',
		);
		// @since 0.13.0 — a real blog category archive (/category/<slug>/)
		// is not an old directory URL. Redirecting it led to a 404.
		if ( is_category() ) {
			unset( $map['#^/category(/.*)?$#'] );
		}
		foreach ( $map as $pattern => $replacement ) {
			if ( preg_match( $pattern, $uri, $m ) ) {
				$target = home_url( $replacement . ( isset( $m[1] ) ? (string) $m[1] : '' ) );
				wp_safe_redirect( $target, 301 );
				exit;
			}
		}
	}

	// ---------------------------------------------------------------
	// A11 — noindex on filtered /tools/
	// ---------------------------------------------------------------

	/**
	 * Emit noindex,follow when /tools/ has any filter parameter.
	 *
	 * Unfiltered /tools/ stays indexable. Any of cat, free, min, s set
	 * to a non-default value → noindex. Also noindex paginated pages
	 * past page 1 (classic duplicate-content guard).
	 *
	 * @since 0.9.0
	 * @return void
	 */
	public function emit_tools_archive_noindex() {
		// @since 0.13.0 — Rank Math prints its own robots tag; see
		// filter_rm_robots(). Two tags contradicted each other.
		if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			return;
		}
		if ( $this->is_filtered_tools_archive() ) {
			echo '<meta name="robots" content="noindex, follow" />' . "\n";
		}
	}

	/**
	 * Is this /tools/ with an active filter, or past page 1?
	 *
	 * @since 0.13.0
	 * @return bool
	 */
	protected function is_filtered_tools_archive() {
		if ( ! is_post_type_archive( 'aifirst_tool' ) ) {
			return false;
		}
		$has_filter = false;
		if ( isset( $_GET['cat'] )  && '' !== trim( (string) $_GET['cat'] ) )  { $has_filter = true; }
		if ( isset( $_GET['s'] )    && '' !== trim( (string) $_GET['s'] ) )    { $has_filter = true; }
		if ( isset( $_GET['free'] ) && 'any' !== (string) $_GET['free'] && '' !== (string) $_GET['free'] ) { $has_filter = true; }
		if ( isset( $_GET['min'] )  && (int) $_GET['min'] > 0 ) { $has_filter = true; }
		$paged = (int) get_query_var( 'paged', 0 );
		if ( $paged > 1 ) { $has_filter = true; }

		return $has_filter;
	}

	// ---------------------------------------------------------------
	// A1 — canonical <link> for runtime /compare/
	// ---------------------------------------------------------------

	/**
	 * Emit a canonical link on runtime comparison URLs.
	 *
	 * The maybe_canonical_redirect in AIFirst_Compare_Router already
	 * 301s non-canonical shapes. This tag guards against proxies / CDNs
	 * that strip the redirect, and matches the SEO brief verbatim.
	 *
	 * @since 0.9.0
	 * @return void
	 */
	public function emit_compare_canonical() {
		if ( 'compare' !== get_query_var( AIFirst_Public::QV_PAGE ) ) {
			return;
		}
		// @since 0.11.4 — Rank Math canonicals follow the WP main
		// query, which on a virtual /compare/ route points at the
		// last matched CPT and so is already wrong, but if an admin
		// pins a canonical in Rank Math's UI for this URL we must
		// not duplicate it.
		if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			return;
		}
		$slugs = AIFirst_Compare_Router::slugs_from_request();
		if ( count( $slugs ) < 2 ) {
			return;
		}
		$canonical = AIFirst_Compare_Router::canonical_url( $slugs );
		if ( '' === $canonical ) {
			return;
		}
		echo '<link rel="canonical" href="' . esc_url( $canonical ) . '" />' . "\n";
	}

	// ---------------------------------------------------------------
	// A6 — rel="prev"/"next" for /ai-radar/
	// ---------------------------------------------------------------

	/**
	 * Emit rel="prev" / rel="next" on /ai-radar/ paginated pages.
	 *
	 * @since 0.9.0
	 * @return void
	 */
	public function emit_radar_pagination_links() {
		if ( 'changelog' !== get_query_var( AIFirst_Public::QV_PAGE ) ) {
			return;
		}
		$paged = max( 1, (int) get_query_var( 'paged', 1 ) );
		$total = (int) ( $GLOBALS['aifirst_radar_total_pages'] ?? 0 );
		if ( $total < 2 ) {
			return;
		}
		$base = home_url( '/ai-radar/' );
		if ( $paged > 1 ) {
			$prev = $paged - 1 === 1 ? $base : $base . 'page/' . ( $paged - 1 ) . '/';
			echo '<link rel="prev" href="' . esc_url( $prev ) . '" />' . "\n";
		}
		if ( $paged < $total ) {
			$next = $base . 'page/' . ( $paged + 1 ) . '/';
			echo '<link rel="next" href="' . esc_url( $next ) . '" />' . "\n";
		}
	}
}
