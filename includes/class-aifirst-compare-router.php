<?php
/**
 * Comparison URL router + selection helpers.
 *
 * One place that owns:
 *   - the canonical URL shape:  /compare/<slug-a>-vs-<slug-b>[-vs-<slug-c>]/
 *     with slugs ordered alphabetically (strcmp) to collapse A-vs-B and
 *     B-vs-A onto one URL
 *   - parsing: splits on the literal string "-vs-", NOT on dash, so slugs
 *     that contain dashes themselves (hubspot-crm, microsoft-365) survive
 *   - the "popular comparisons" selection used both by the sitemap (~50)
 *     and by the /compare/ grid (10–20), with per-category distribution
 *
 * Nothing in here renders anything. The /compare/ template + sitemap +
 * single-tool "Compared with" section + canonical tag all call these
 * statics so they agree on what the canonical URL is and what the
 * curated set is.
 *
 * @package AIFirst
 * @since   0.9.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Compare_Router.
 *
 * @since 0.9.0
 */
class AIFirst_Compare_Router {

	const QV_SET = 'aifirst_cmp_set';

	/**
	 * Hook registration.
	 *
	 * @since 0.9.0
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'add_rewrites' ), 21 );
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
		// template_redirect, priority 5 so canonicalisation happens
		// before the picker template paints anything.
		add_action( 'template_redirect', array( $this, 'maybe_canonical_redirect' ), 5 );
	}

	/**
	 * Register the dash-vs rewrite.
	 *
	 * Runs after AIFirst_Public::add_rewrites so our rule takes
	 * precedence over the slash-slot pattern when both match.
	 *
	 * The pattern is deliberately loose — `(.+?)` captures everything
	 * between /compare/ and the trailing slash as the "set". Parsing
	 * into 2 or 3 slugs happens in PHP by splitting on the literal
	 * string "-vs-", not on dashes.
	 *
	 * @since 0.9.0
	 * @return void
	 */
	public function add_rewrites() {
		add_rewrite_rule(
			'^compare/([^/]+)/?$',
			'index.php?' . AIFirst_Public::QV_PAGE . '=compare&' . self::QV_SET . '=$matches[1]',
			'top'
		);
	}

	/**
	 * Register our new query var.
	 *
	 * @since 0.9.0
	 * @param string[] $vars WP query vars.
	 * @return string[]
	 */
	public function add_query_vars( $vars ) {
		$vars[] = self::QV_SET;
		return $vars;
	}

	/**
	 * Parse a single dash-vs "set" string into slug tokens.
	 *
	 * Splits on the LITERAL string "-vs-" so slugs with their own
	 * hyphens survive intact. Trims, lowercases, drops empties, and
	 * dedupes. Does NOT validate that the slugs correspond to real
	 * tools — do that at the call site.
	 *
	 * @since 0.9.0
	 * @param string $set e.g. "hubspot-crm-vs-salesforce".
	 * @return string[]
	 */
	public static function parse_set( $set ) {
		$set = strtolower( trim( (string) $set, " /\t\n\r\0\x0B" ) );
		if ( '' === $set ) {
			return array();
		}
		$parts = explode( '-vs-', $set );
		$out   = array();
		foreach ( $parts as $p ) {
			$slug = sanitize_title( $p );
			if ( '' === $slug || in_array( $slug, $out, true ) ) {
				continue;
			}
			$out[] = $slug;
			if ( count( $out ) >= 3 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Canonical URL for a list of slugs: alphabetical, joined by "-vs-".
	 *
	 * @since 0.9.0
	 * @param string[] $slugs Tool slugs.
	 * @return string Absolute URL or '' when fewer than 2 distinct slugs.
	 */
	public static function canonical_url( array $slugs ) {
		$clean = array();
		foreach ( $slugs as $s ) {
			$s = sanitize_title( (string) $s );
			if ( '' === $s || in_array( $s, $clean, true ) ) {
				continue;
			}
			$clean[] = $s;
		}
		if ( count( $clean ) < 2 ) {
			return '';
		}
		sort( $clean, SORT_STRING );
		return home_url( '/compare/' . implode( '-vs-', $clean ) . '/' );
	}

	/**
	 * Resolve the slug set for the current request.
	 *
	 * Reads either the new QV_SET (dash-vs rule) or the legacy slot
	 * query vars (QV_CMP_A/B/C from the pre-0.9.0 slash rule). Returns
	 * slugs in the ORIGINAL request order — canonicalisation and
	 * dedupe is a separate step so the caller can decide whether to
	 * redirect.
	 *
	 * @since 0.9.0
	 * @return string[]
	 */
	public static function slugs_from_request() {
		$set = (string) get_query_var( self::QV_SET, '' );
		if ( '' !== $set ) {
			return self::parse_set( $set );
		}

		// @since 0.9.1 — the legacy slot rule (/compare/a/b/c/) may
		// swallow /compare/a-vs-b/ requests when rewrite rules haven't
		// been flushed yet on the host. Detect that by content: if any
		// slot contains the literal "-vs-" token, treat the whole string
		// as a dash-vs set.
		$slot_a = (string) get_query_var( AIFirst_Public::QV_CMP_A, '' );
		$slot_b = (string) get_query_var( AIFirst_Public::QV_CMP_B, '' );
		$slot_c = (string) get_query_var( AIFirst_Public::QV_CMP_C, '' );
		foreach ( array( $slot_a, $slot_b, $slot_c ) as $slot ) {
			if ( '' !== $slot && false !== strpos( $slot, '-vs-' ) ) {
				return self::parse_set( $slot );
			}
		}

		// Final fallback: read REQUEST_URI directly in case neither the
		// new nor the legacy rewrite rule matched and the slugs are
		// sitting in the URL path untouched. Guards against rewrite
		// caching on the host.
		if ( '' === $slot_a && isset( $_SERVER['REQUEST_URI'] ) ) {
			$path = (string) wp_parse_url( (string) $_SERVER['REQUEST_URI'], PHP_URL_PATH );
			if ( preg_match( '#^/compare/([^/]+)/?$#', (string) $path, $m ) && false !== strpos( $m[1], '-vs-' ) ) {
				return self::parse_set( (string) $m[1] );
			}
		}

		$out = array();
		foreach ( array( $slot_a, $slot_b, $slot_c ) as $s ) {
			$s = sanitize_title( $s );
			if ( '' === $s || in_array( $s, $out, true ) ) {
				continue;
			}
			$out[] = $s;
		}
		return $out;
	}

	/**
	 * 301 every non-canonical shape onto the canonical one.
	 *
	 * Triggers when:
	 *   - the request was the legacy /compare/a/b/ slot shape
	 *   - the slugs aren't in alphabetical order
	 *   - a slug didn't survive dedupe
	 *
	 * Never redirects when fewer than 2 valid tool slugs resolve — in
	 * that case the picker is the correct response.
	 *
	 * @since 0.9.0
	 * @return void
	 */
	public function maybe_canonical_redirect() {
		if ( 'compare' !== get_query_var( AIFirst_Public::QV_PAGE ) ) {
			return;
		}
		$slugs = self::slugs_from_request();
		// Strip to slugs that resolve to a real published tool.
		$valid = array();
		foreach ( $slugs as $s ) {
			if ( self::tool_exists( $s ) ) {
				$valid[] = $s;
			}
		}
		if ( count( $valid ) < 2 ) {
			return;
		}
		$canonical = self::canonical_url( $valid );
		if ( '' === $canonical ) {
			return;
		}
		// Compare the request's path (no query string) against the
		// canonical's path only. home_url() is applied at both ends so
		// subdir installs line up correctly.
		$req_path = isset( $_SERVER['REQUEST_URI'] )
			? (string) wp_parse_url( (string) $_SERVER['REQUEST_URI'], PHP_URL_PATH )
			: '';
		$can_path = (string) wp_parse_url( $canonical, PHP_URL_PATH );
		if ( '' !== $req_path && '' !== $can_path && rtrim( $req_path, '/' ) === rtrim( $can_path, '/' ) ) {
			return;
		}
		wp_safe_redirect( $canonical, 301 );
		exit;
	}

	/**
	 * Does a tool slug resolve to a published aifirst_tool?
	 *
	 * Request-scope cache — the single-tool "Compared with" section
	 * and the sitemap both hit this repeatedly.
	 *
	 * @since 0.9.0
	 * @param string $slug tool_id.
	 * @return bool
	 */
	public static function tool_exists( $slug ) {
		static $cache = array();
		$slug = sanitize_title( (string) $slug );
		if ( '' === $slug ) {
			return false;
		}
		if ( array_key_exists( $slug, $cache ) ) {
			return $cache[ $slug ];
		}
		global $wpdb;
		$meta = $wpdb->prefix . 'aifirst_tool_meta';
		$posts = $wpdb->posts;
		$id = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT m.post_id FROM {$meta} m
				INNER JOIN {$posts} p ON p.ID = m.post_id
				WHERE m.tool_id = %s AND p.post_type = 'aifirst_tool' AND p.post_status = 'publish'
				LIMIT 1",
				$slug
			)
		);
		$cache[ $slug ] = ! empty( $id );
		return $cache[ $slug ];
	}

	// ---------------------------------------------------------------
	// Curated-pair selection — top-N by per-category distribution
	// ---------------------------------------------------------------

	/**
	 * Return a list of canonical pair URLs worth indexing.
	 *
	 * Per-category distribution: for each aifirst_category term with
	 * at least 2 tools, take the top $per_cat tools by
	 * ai_maturity_score and emit every pair among them. Returns
	 * distinct canonical URLs across all categories, capped at
	 * $target_total.
	 *
	 * Deterministic (no randomness) — same inputs always give the
	 * same list, so the sitemap and the on-page grid agree.
	 *
	 * Filter: aifirst_comparison_pair_pool
	 *
	 * @since 0.9.0
	 * @param int $target_total Soft cap on total pair URLs.
	 * @param int $per_cat      How many top tools per category.
	 * @return string[]         Canonical URLs.
	 */
	public static function popular_pair_urls( $target_total = 50, $per_cat = 3 ) {
		static $cache = array();
		$ck = $target_total . ':' . $per_cat;
		if ( isset( $cache[ $ck ] ) ) {
			return $cache[ $ck ];
		}

		$trans_key = AIFirst_Cache::key( 'cmp_pairs_' . $ck );
		$hit       = get_transient( $trans_key );
		if ( is_array( $hit ) ) {
			$cache[ $ck ] = $hit;
			return $hit;
		}

		global $wpdb;
		$meta  = $wpdb->prefix . 'aifirst_tool_meta';
		$posts = $wpdb->posts;
		$tr    = $wpdb->term_relationships;
		$tt    = $wpdb->term_taxonomy;
		$terms = $wpdb->terms;

		// For each category term, get its tools ranked by maturity
		// (then by name as the stable tiebreaker).
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT t.slug AS cat_slug, t.name AS cat_name,
				m.tool_id, m.ai_maturity_score, p.post_title
			FROM {$meta} m
			INNER JOIN {$posts} p ON p.ID = m.post_id AND p.post_status = 'publish'
			INNER JOIN {$tr} tr ON tr.object_id = p.ID
			INNER JOIN {$tt} tx ON tx.term_taxonomy_id = tr.term_taxonomy_id AND tx.taxonomy = 'aifirst_category'
			INNER JOIN {$terms} t ON t.term_id = tx.term_id
			WHERE m.ai_maturity_score IS NOT NULL AND m.ai_maturity_score > 0
			ORDER BY m.ai_maturity_score DESC, p.post_title ASC"
		);

		// Group by category, take top per_cat per category, emit every
		// pair within each category.
		$by_cat = array();
		foreach ( (array) $rows as $r ) {
			$by_cat[ $r->cat_slug ][] = $r->tool_id;
		}

		$urls = array();
		foreach ( $by_cat as $cat_slug => $tool_ids ) {
			$top = array_slice( $tool_ids, 0, max( 2, (int) $per_cat ) );
			if ( count( $top ) < 2 ) {
				continue;
			}
			// Every pair within this category's top slice.
			for ( $i = 0; $i < count( $top ); $i++ ) {
				for ( $j = $i + 1; $j < count( $top ); $j++ ) {
					$url = self::canonical_url( array( $top[ $i ], $top[ $j ] ) );
					if ( '' === $url ) {
						continue;
					}
					$urls[ $url ] = true;
				}
			}
		}

		$list = array_keys( $urls );
		// Deterministic top-cut: sort by URL (which is slug-based)
		// then take the first $target_total. Beats random for
		// sitemap stability.
		sort( $list, SORT_STRING );
		if ( count( $list ) > $target_total ) {
			$list = array_slice( $list, 0, $target_total );
		}

		/**
		 * Filter the generated comparison pair URL pool.
		 *
		 * @since 0.9.0
		 * @param string[] $list          Canonical URLs.
		 * @param int      $target_total  Soft cap.
		 * @param int      $per_cat       Per-category top slice.
		 */
		$list = (array) apply_filters( 'aifirst_comparison_pair_pool', $list, $target_total, $per_cat );

		set_transient( $trans_key, $list, 6 * HOUR_IN_SECONDS );
		$cache[ $ck ] = $list;
		return $list;
	}

	/**
	 * A curated subset for the picker-page grid. 10–20 real anchors.
	 *
	 * Draws the first $limit URLs from the popular pool, then merges
	 * in every published aifirst_comparison CPT (which are editorial
	 * and higher-signal than a runtime pair).
	 *
	 * @since 0.9.0
	 * @param int $limit Soft cap.
	 * @return array {url, label}
	 */
	public static function grid_entries( $limit = 15 ) {
		$out = array();
		// Curated CPT first.
		$cpt_posts = get_posts(
			array(
				'post_type'      => AIFirst_Comparison::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		foreach ( $cpt_posts as $cp ) {
			$slugs = AIFirst_Comparison::get_tool_ids( $cp->ID );
			$url   = self::canonical_url( $slugs );
			if ( '' === $url ) {
				continue;
			}
			$out[ $url ] = array(
				'url'   => $url,
				'label' => get_the_title( $cp ),
			);
			if ( count( $out ) >= $limit ) {
				break;
			}
		}

		// Then auto-generated pairs to fill.
		if ( count( $out ) < $limit ) {
			$pool = self::popular_pair_urls( max( $limit * 2, 30 ), 3 );
			foreach ( $pool as $url ) {
				if ( isset( $out[ $url ] ) ) {
					continue;
				}
				$label = self::label_from_url( $url );
				if ( '' === $label ) {
					continue;
				}
				$out[ $url ] = array(
					'url'   => $url,
					'label' => $label,
				);
				if ( count( $out ) >= $limit ) {
					break;
				}
			}
		}

		return array_values( $out );
	}

	/**
	 * Pairs in which a specific tool participates, up to $limit.
	 *
	 * Used by the single-tool "Compared with" section to seed internal
	 * links that let crawlers discover comparison URLs from tool pages.
	 *
	 * @since 0.9.0
	 * @param string $tool_id The anchor tool.
	 * @param int    $limit   How many partners.
	 * @return array {url, partner_slug, partner_title}
	 */
	public static function comparisons_for_tool( $tool_id, $limit = 5 ) {
		$tool_id = sanitize_title( (string) $tool_id );
		if ( '' === $tool_id ) {
			return array();
		}
		$pool = self::popular_pair_urls( 150, 4 );
		$prefix = home_url( '/compare/' );
		$out = array();
		foreach ( $pool as $url ) {
			$path = substr( $url, strlen( $prefix ) );
			$path = trim( (string) $path, '/' );
			$slugs = explode( '-vs-', $path );
			if ( ! in_array( $tool_id, $slugs, true ) ) {
				continue;
			}
			$partner_slug = '';
			foreach ( $slugs as $s ) {
				if ( $s !== $tool_id ) {
					$partner_slug = $s;
					break;
				}
			}
			if ( '' === $partner_slug ) {
				continue;
			}
			$partner_meta = AIFirst_Query::tool_meta_by_id( $partner_slug );
			$partner_title = $partner_meta ? get_the_title( (int) $partner_meta->post_id ) : $partner_slug;
			$out[] = array(
				'url'           => $url,
				'partner_slug'  => $partner_slug,
				'partner_title' => $partner_title,
			);
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Human label for a canonical URL — "Tool A vs Tool B".
	 *
	 * @since 0.9.0
	 * @param string $url Canonical URL.
	 * @return string
	 */
	public static function label_from_url( $url ) {
		$prefix = home_url( '/compare/' );
		if ( 0 !== strpos( $url, $prefix ) ) {
			return '';
		}
		$path  = trim( substr( $url, strlen( $prefix ) ), '/' );
		$slugs = explode( '-vs-', $path );
		$names = array();
		foreach ( $slugs as $s ) {
			$m = AIFirst_Query::tool_meta_by_id( $s );
			if ( $m ) {
				$names[] = get_the_title( (int) $m->post_id );
			}
		}
		if ( count( $names ) < 2 ) {
			return '';
		}
		return implode( ' vs ', $names );
	}
}
