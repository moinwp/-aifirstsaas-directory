<?php
/**
 * Read-side query helpers for frontend templates.
 *
 * Every public query goes through here instead of inline SQL in templates,
 * so prepared statements stay in one place and template files stay readable.
 *
 * @package AIFirst
 * @since   0.4.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Query.
 *
 * @since 0.4.0
 */
class AIFirst_Query {

	/**
	 * Return the {prefix}aifirst_tool_meta row for a post.
	 *
	 * @since 0.4.0
	 * @param int $post_id Post ID.
	 * @return object|null
	 */
	public static function tool_meta( $post_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_tool_meta';
		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE post_id = %d LIMIT 1", (int) $post_id )
		);
	}

	/**
	 * Return the {prefix}aifirst_tool_meta row for a tool_id slug.
	 *
	 * @since 0.4.0
	 * @param string $tool_id Slug.
	 * @return object|null
	 */
	public static function tool_meta_by_id( $tool_id ) {
		// @since 0.9.2 — request-scope cache. The comparison grid,
		// single-tool "Compared with" section and schema emitter each
		// hit this many times per render; without a cache that's
		// 30+ DB round-trips per page view.
		static $cache = array();
		$tool_id = (string) $tool_id;
		if ( array_key_exists( $tool_id, $cache ) ) {
			return $cache[ $tool_id ];
		}
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_tool_meta';
		$cache[ $tool_id ] = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE tool_id = %s LIMIT 1", $tool_id )
		);
		return $cache[ $tool_id ];
	}

	/**
	 * Return all tool_features for a tool.
	 *
	 * @since 0.4.0
	 * @param string $tool_id Slug.
	 * @return array
	 */
	public static function tool_features( $tool_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_tool_features';
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE tool_id = %s ORDER BY feature_name ASC", (string) $tool_id )
		);
	}

	/**
	 * Pricing plans for a tool, ordered by tier.
	 *
	 * @since 0.4.0
	 * @param string $tool_id Slug.
	 * @return array
	 */
	public static function plans( $tool_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_plans';
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE tool_id = %s ORDER BY tier_order ASC", (string) $tool_id )
		);
	}

	/**
	 * AI Maturity breakdown rows for a tool.
	 *
	 * @since 0.4.0
	 * @param string $tool_id Slug.
	 * @return array
	 */
	public static function maturity_breakdown( $tool_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_maturity_breakdown';
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE tool_id = %s ORDER BY order_index ASC", (string) $tool_id )
		);
	}

	/**
	 * Cannot-do rows for a tool.
	 *
	 * @since 0.4.0
	 * @param string $tool_id Slug.
	 * @return array
	 */
	public static function cannot_do( $tool_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_cannot_do';
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE tool_id = %s ORDER BY order_index ASC", (string) $tool_id )
		);
	}

	/**
	 * Industry percentages for a tool.
	 *
	 * @since 0.4.0
	 * @param string $tool_id Slug.
	 * @return array
	 */
	public static function industries( $tool_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_industries';
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE tool_id = %s ORDER BY order_index ASC", (string) $tool_id )
		);
	}

	/**
	 * Review-source sentiment rows for a tool.
	 *
	 * @since 0.4.0
	 * @param string $tool_id Slug.
	 * @return array
	 */
	public static function sentiment( $tool_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_sentiment';
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE tool_id = %s ORDER BY source ASC", (string) $tool_id )
		);
	}

	/**
	 * User quotes for a tool.
	 *
	 * @since 0.4.0
	 * @param string $tool_id Slug.
	 * @return array
	 */
	public static function quotes( $tool_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_quotes';
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE tool_id = %s ORDER BY order_index ASC", (string) $tool_id )
		);
	}

	/**
	 * Radar entries for a tool, optionally limited.
	 *
	 * @since 0.4.0
	 * @param string $tool_id Slug.
	 * @param int    $limit   Max rows.
	 * @return array
	 */
	public static function radar_for_tool( $tool_id, $limit = 20 ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_radar';
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE tool_id = %s AND row_status IN ('verified','published')
				ORDER BY change_date DESC LIMIT %d",
				(string) $tool_id,
				(int) $limit
			)
		);
	}

	/**
	 * Recent published radar entries, optionally filtered.
	 *
	 * @since 0.4.0
	 * @param array $args {tool_id, change_type, days, limit}
	 * @return array
	 */
	public static function radar_recent( $args = array() ) {
		// @since 0.7.0 — transient-wrapped by hash-of-args.
		$cache_key = AIFirst_Cache::key( 'radar_' . md5( wp_json_encode( $args ) ) );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_radar';

		$where  = array( "row_status IN ('verified','published')" );
		$params = array();

		if ( ! empty( $args['tool_id'] ) ) {
			$where[]  = 'tool_id = %s';
			$params[] = $args['tool_id'];
		}
		if ( ! empty( $args['tool_ids'] ) && is_array( $args['tool_ids'] ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $args['tool_ids'] ), '%s' ) );
			$where[]      = 'tool_id IN (' . $placeholders . ')';
			$params       = array_merge( $params, $args['tool_ids'] );
		}
		if ( ! empty( $args['change_type'] ) ) {
			$where[]  = 'change_type = %s';
			$params[] = $args['change_type'];
		}
		if ( ! empty( $args['days'] ) ) {
			$where[] = 'change_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)';
			$params[] = (int) $args['days'];
		}

		$limit  = isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : 20;
		$offset = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;
		$params[] = $limit;
		$params[] = $offset;

		$sql = 'SELECT * FROM ' . $table . ' WHERE ' . implode( ' AND ', $where )
			. ' ORDER BY change_date DESC LIMIT %d OFFSET %d';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
		set_transient( $cache_key, $rows, 30 * MINUTE_IN_SECONDS );
		return $rows;
	}

	/**
	 * Count rows that radar_recent() would return (ignoring limit/offset).
	 *
	 * @since 0.9.0
	 * @param array $args Same filters as radar_recent().
	 * @return int
	 */
	public static function radar_recent_count( $args = array() ) {
		$cache_key = AIFirst_Cache::key( 'radar_cnt_' . md5( wp_json_encode( $args ) ) );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		global $wpdb;
		$table  = $wpdb->prefix . 'aifirst_radar';
		$where  = array( "row_status IN ('verified','published')" );
		$params = array();
		if ( ! empty( $args['tool_id'] ) ) {
			$where[]  = 'tool_id = %s';
			$params[] = $args['tool_id'];
		}
		if ( ! empty( $args['tool_ids'] ) && is_array( $args['tool_ids'] ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $args['tool_ids'] ), '%s' ) );
			$where[]      = 'tool_id IN (' . $placeholders . ')';
			$params       = array_merge( $params, $args['tool_ids'] );
		}
		if ( ! empty( $args['change_type'] ) ) {
			$where[]  = 'change_type = %s';
			$params[] = $args['change_type'];
		}
		if ( ! empty( $args['days'] ) ) {
			$where[] = 'change_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)';
			$params[] = (int) $args['days'];
		}
		$sql   = 'SELECT COUNT(*) FROM ' . $table . ' WHERE ' . implode( ' AND ', $where );
		$count = empty( $params )
			? (int) $wpdb->get_var( $sql ) // phpcs:ignore WordPress.DB
			: (int) $wpdb->get_var( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB
		set_transient( $cache_key, $count, 30 * MINUTE_IN_SECONDS );
		return $count;
	}

	/**
	 * Tools that appear in the radar table — for the AI Radar filter UI.
	 *
	 * @since 0.9.0
	 * @return array {tool_id, title}
	 */
	public static function radar_tool_facets() {
		global $wpdb;
		$radar = $wpdb->prefix . 'aifirst_radar';
		$meta  = $wpdb->prefix . 'aifirst_tool_meta';
		$posts = $wpdb->posts;
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB
			"SELECT DISTINCT r.tool_id, p.post_title AS title
			FROM {$radar} r
			INNER JOIN {$meta} m ON m.tool_id = r.tool_id
			INNER JOIN {$posts} p ON p.ID = m.post_id AND p.post_status = 'publish'
			WHERE r.row_status IN ('verified','published')
			ORDER BY p.post_title ASC"
		);
		return (array) $rows;
	}

	/**
	 * Category terms that at least one radar-visible tool belongs to.
	 *
	 * @since 0.9.0
	 * @return WP_Term[]
	 */
	public static function radar_category_facets() {
		global $wpdb;
		$radar = $wpdb->prefix . 'aifirst_radar';
		$meta  = $wpdb->prefix . 'aifirst_tool_meta';
		$tr    = $wpdb->term_relationships;
		$tt    = $wpdb->term_taxonomy;
		$tb    = $wpdb->terms;
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB
			"SELECT DISTINCT t.term_id, t.name, t.slug
			FROM {$radar} r
			INNER JOIN {$meta} m ON m.tool_id = r.tool_id
			INNER JOIN {$tr} rel ON rel.object_id = m.post_id
			INNER JOIN {$tt} tx ON tx.term_taxonomy_id = rel.term_taxonomy_id AND tx.taxonomy = 'aifirst_category'
			INNER JOIN {$tb} t ON t.term_id = tx.term_id
			WHERE r.row_status IN ('verified','published')
			ORDER BY t.name ASC"
		);
		return (array) $rows;
	}

	/**
	 * Return a tool's siblings (same company_group_id), excluding itself.
	 *
	 * @since 0.4.0
	 * @param string $tool_id Slug.
	 * @param string $group   company_group_id.
	 * @return array
	 */
	public static function same_company( $tool_id, $group ) {
		global $wpdb;
		if ( '' === $group ) {
			return array();
		}
		$table = $wpdb->prefix . 'aifirst_tool_meta';
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tool_id, post_id FROM {$table} WHERE company_group_id = %s AND tool_id <> %s ORDER BY tool_id ASC",
				(string) $group,
				(string) $tool_id
			)
		);
	}

	/**
	 * Outbound relationships for a tool.
	 *
	 * @since 0.4.0
	 * @param string $tool_id Slug.
	 * @param string $type    One of alternative|complement|competitor|integration or '' for all.
	 * @return array
	 */
	public static function relationships( $tool_id, $type = '' ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_relationships';
		if ( '' !== $type ) {
			return $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE source_tool_id = %s AND relationship_type = %s", (string) $tool_id, $type )
			);
		}
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE source_tool_id = %s", (string) $tool_id )
		);
	}

	/**
	 * FAQ entries for a tool OR a category.
	 *
	 * @since 0.4.0
	 * @param array $args {tool_id, category_id, limit}
	 * @return array
	 */
	public static function faq( $args = array() ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_faq';

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['tool_id'] ) ) {
			$where[]  = 'tool_id = %s';
			$params[] = $args['tool_id'];
		}
		if ( ! empty( $args['category_id'] ) ) {
			$where[]  = 'category_id = %s';
			$params[] = $args['category_id'];
		}
		if ( empty( $args['tool_id'] ) && empty( $args['category_id'] ) ) {
			// Site-wide FAQ: entries with no tool or category attached.
			$where[] = "tool_id = '' AND category_id = ''";
		}

		$limit    = isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : 10;
		$params[] = $limit;

		$sql = 'SELECT * FROM ' . $table . ' WHERE ' . implode( ' AND ', $where )
			. ' ORDER BY faq_order ASC LIMIT %d';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
	}

	/**
	 * Category meta row.
	 *
	 * @since 0.4.0
	 * @param int $term_id Term ID.
	 * @return object|null
	 */
	public static function category_meta( $term_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_category_meta';
		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE term_id = %d LIMIT 1", (int) $term_id )
		);
	}

	/**
	 * Feature meta row.
	 *
	 * @since 0.4.0
	 * @param int $term_id Term ID.
	 * @return object|null
	 */
	public static function feature_meta( $term_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_feature_meta';
		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE term_id = %d LIMIT 1", (int) $term_id )
		);
	}

	/**
	 * Count of tools that have a given feature.
	 *
	 * @since 0.4.0
	 * @param string $feature_slug Slug.
	 * @return int
	 */
	public static function count_tools_with_feature( $feature_slug ) {
		// @since 0.7.0 — transient-wrapped.
		$slug_key  = sanitize_title( (string) $feature_slug );
		$cache_key = AIFirst_Cache::key( 'featcount_' . $slug_key );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_tool_features';
		$count = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(DISTINCT tool_id) FROM {$table} WHERE feature_slug = %s", (string) $feature_slug )
		);
		set_transient( $cache_key, $count, 15 * MINUTE_IN_SECONDS );
		return $count;
	}

	/**
	 * Count of tools in a category (post → term relationship).
	 *
	 * @since 0.4.0
	 * @param int $term_id Term ID.
	 * @return int
	 */
	public static function count_tools_in_category( $term_id ) {
		// @since 0.7.0 — transient-wrapped.
		$term_id   = (int) $term_id;
		$cache_key = AIFirst_Cache::key( 'catcount_' . $term_id );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		$count = wp_count_terms(
			array(
				'taxonomy' => 'aifirst_category',
				'include'  => array( $term_id ),
			)
		);
		if ( is_wp_error( $count ) ) {
			set_transient( $cache_key, 0, 15 * MINUTE_IN_SECONDS );
			return 0;
		}
		$term = get_term( $term_id, 'aifirst_category' );
		if ( ! $term || is_wp_error( $term ) ) {
			set_transient( $cache_key, 0, 15 * MINUTE_IN_SECONDS );
			return 0;
		}
		$n = (int) $term->count;
		set_transient( $cache_key, $n, 15 * MINUTE_IN_SECONDS );
		return $n;
	}

	/**
	 * Category stat strip aggregates (avg maturity, free-AI %).
	 *
	 * @since 0.4.0
	 * @param int $term_id Term ID.
	 * @return array{tool_count:int, avg_maturity:float, free_pct:float}
	 */
	public static function category_stats( $term_id ) {
		// @since 0.7.0 — transient-wrapped.
		$term_id = (int) $term_id;
		$cache_key = AIFirst_Cache::key( 'catstats_' . $term_id );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		global $wpdb;
		$meta = $wpdb->prefix . 'aifirst_tool_meta';

		$posts = get_posts(
			array(
				'post_type'      => 'aifirst_tool',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'tax_query'      => array(
					array(
						'taxonomy' => 'aifirst_category',
						'field'    => 'term_id',
						'terms'    => (int) $term_id,
					),
				),
			)
		);

		if ( empty( $posts ) ) {
			$result = array(
				'tool_count'   => 0,
				'avg_maturity' => 0.0,
				'free_pct'     => 0.0,
			);
			set_transient( $cache_key, $result, 15 * MINUTE_IN_SECONDS );
			return $result;
		}

		$placeholders = implode( ',', array_fill( 0, count( $posts ), '%d' ) );
		$sql          = "SELECT COUNT(*) AS c,
			AVG(COALESCE(ai_maturity_score,0)) AS avg_m,
			SUM(CASE WHEN ai_on_free_plan = 1 THEN 1 ELSE 0 END) AS free_count
			FROM {$meta} WHERE post_id IN ({$placeholders})";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $posts ) );
		if ( ! $row || 0 === (int) $row->c ) {
			$result = array(
				'tool_count'   => count( $posts ),
				'avg_maturity' => 0.0,
				'free_pct'     => 0.0,
			);
			set_transient( $cache_key, $result, 15 * MINUTE_IN_SECONDS );
			return $result;
		}
		$result = array(
			'tool_count'   => (int) $row->c,
			'avg_maturity' => round( (float) $row->avg_m, 1 ),
			'free_pct'     => round( (float) $row->free_count * 100.0 / (float) $row->c, 1 ),
		);
		set_transient( $cache_key, $result, 15 * MINUTE_IN_SECONDS );
		return $result;
	}

	/**
	 * AI Maturity leaderboard — top N tools by score, optionally filtered by
	 * category term_id.
	 *
	 * @since 0.4.0
	 * @param array $args {limit, category_id}
	 * @return array Rows carrying post_id, tool_id, title, ai_maturity_score, meta…
	 */
	public static function leaderboard( $args = array() ) {
		// @since 0.7.0 — transient-wrapped.
		$limit       = isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : 10;
		$cat         = isset( $args['category_id'] ) ? (int) $args['category_id'] : 0;
		$cache_key   = AIFirst_Cache::key( sprintf( 'leaderboard_%d_%d', $limit, $cat ) );
		$cached      = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		global $wpdb;
		$meta  = $wpdb->prefix . 'aifirst_tool_meta';
		$posts = $wpdb->posts;

		$where  = array( "p.post_status = 'publish'", "p.post_type = 'aifirst_tool'" );
		$params = array();

		if ( ! empty( $args['category_id'] ) ) {
			$ids = get_posts(
				array(
					'post_type'      => 'aifirst_tool',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'tax_query'      => array(
						array(
							'taxonomy' => 'aifirst_category',
							'field'    => 'term_id',
							'terms'    => (int) $args['category_id'],
						),
					),
				)
			);
			if ( empty( $ids ) ) {
				set_transient( $cache_key, array(), HOUR_IN_SECONDS );
				return array();
			}
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$where[]      = 'p.ID IN (' . $placeholders . ')';
			$params       = array_merge( $params, $ids );
		}

		$params[] = $limit;

		$sql = "SELECT p.ID AS post_id, p.post_title, m.*
			FROM {$posts} p
			INNER JOIN {$meta} m ON m.post_id = p.ID
			WHERE " . implode( ' AND ', $where ) . "
			ORDER BY COALESCE(m.ai_maturity_score, 0) DESC, p.post_title ASC
			LIMIT %d";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
		set_transient( $cache_key, $rows, HOUR_IN_SECONDS );
		return $rows;
	}

	/**
	 * Tools that have a given feature, with their plan/status for that feature.
	 *
	 * @since 0.4.0
	 * @param string $feature_slug Slug.
	 * @return array
	 */
	public static function tools_with_feature( $feature_slug ) {
		global $wpdb;
		$meta  = $wpdb->prefix . 'aifirst_tool_meta';
		$tf    = $wpdb->prefix . 'aifirst_tool_features';
		$posts = $wpdb->posts;

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID AS post_id, p.post_title, m.*, f.plan AS feat_plan, f.status AS feat_status, f.is_native AS feat_is_native
				FROM {$tf} f
				INNER JOIN {$meta} m ON m.tool_id = f.tool_id
				INNER JOIN {$posts} p ON p.ID = m.post_id
				WHERE f.feature_slug = %s AND p.post_status = 'publish'
				ORDER BY COALESCE(m.ai_maturity_score, 0) DESC",
				$feature_slug
			)
		);
	}

	/**
	 * Aggregate stats for the "By the Numbers" block on a feature page.
	 *
	 * Returns a compact associative array with counts, averages, top
	 * tools and top categories for a given feature slug. Transient-
	 * cached for six hours; cache is keyed on the slug so multiple
	 * feature pages don't share state.
	 *
	 * Shape:
	 *   array(
	 *     'total'            => int,
	 *     'native_count'     => int,
	 *     'thirdparty_count' => int,
	 *     'free_count'       => int,
	 *     'avg_score'        => float|null,
	 *     'top_tools'        => array<{post_id,title,score}>,
	 *     'top_categories'   => array<{name,count,url}>,
	 *     'updated_at'       => string|null MYSQL datetime,
	 *     'total_tracked'    => int,
	 *   )
	 *
	 * @since 0.12.0
	 * @param string $feature_slug Feature term slug.
	 * @return array
	 */
	public static function feature_stats( $feature_slug ) {
		$feature_slug = (string) $feature_slug;
		if ( '' === $feature_slug ) {
			return array();
		}
		$cache_key = AIFirst_Cache::key( 'featstats_' . sanitize_title( $feature_slug ) );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		$rows = self::tools_with_feature( $feature_slug );

		$total            = 0;
		$native_count     = 0;
		$thirdparty_count = 0;
		$free_count       = 0;
		$score_sum        = 0.0;
		$score_n          = 0;
		$latest_updated   = null;
		$cat_counts       = array(); // term_id => array(name, count, url).
		$tools_for_top    = array();

		foreach ( (array) $rows as $r ) {
			++$total;
			if ( (int) $r->feat_is_native === 1 ) {
				++$native_count;
			} else {
				++$thirdparty_count;
			}
			$plan_norm = strtolower( (string) ( $r->feat_plan ?? '' ) );
			if ( 'free' === $plan_norm || 1 === (int) ( $r->ai_on_free_plan ?? 0 ) ) {
				++$free_count;
			}
			if ( null !== $r->ai_maturity_score ) {
				$score_sum += (float) $r->ai_maturity_score;
				++$score_n;
			}
			if ( ! empty( $r->updated_at ) ) {
				if ( null === $latest_updated || $r->updated_at > $latest_updated ) {
					$latest_updated = $r->updated_at;
				}
			}
			$tools_for_top[] = array(
				'post_id' => (int) $r->post_id,
				'title'   => (string) $r->post_title,
				'score'   => null !== $r->ai_maturity_score ? (float) $r->ai_maturity_score : null,
			);

			$cats = get_the_terms( (int) $r->post_id, 'aifirst_category' );
			if ( $cats && ! is_wp_error( $cats ) ) {
				foreach ( $cats as $cat ) {
					$id = (int) $cat->term_id;
					if ( ! isset( $cat_counts[ $id ] ) ) {
						$link = get_term_link( $cat );
						$cat_counts[ $id ] = array(
							'name'  => (string) $cat->name,
							'count' => 0,
							'url'   => is_wp_error( $link ) ? '' : (string) $link,
						);
					}
					++$cat_counts[ $id ]['count'];
				}
			}
		}

		usort(
			$tools_for_top,
			static function ( $a, $b ) {
				return (float) ( $b['score'] ?? 0 ) <=> (float) ( $a['score'] ?? 0 );
			}
		);
		$top_tools = array_slice( $tools_for_top, 0, 3 );

		usort(
			$cat_counts,
			static function ( $a, $b ) {
				return $b['count'] <=> $a['count'];
			}
		);
		$top_categories = array_slice( array_values( $cat_counts ), 0, 2 );

		$counters      = self::counters();
		$total_tracked = (int) ( $counters['tools'] ?? 0 );

		$out = array(
			'total'            => $total,
			'native_count'     => $native_count,
			'thirdparty_count' => $thirdparty_count,
			'free_count'       => $free_count,
			'avg_score'        => $score_n > 0 ? round( $score_sum / $score_n, 1 ) : null,
			'top_tools'        => $top_tools,
			'top_categories'   => $top_categories,
			'updated_at'       => $latest_updated,
			'total_tracked'    => $total_tracked,
		);

		set_transient( $cache_key, $out, 6 * HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * Tools that do NOT have a given feature.
	 *
	 * @since 0.4.0
	 * @param string $feature_slug Slug.
	 * @param int    $limit        Max rows.
	 * @return array
	 */
	public static function tools_without_feature( $feature_slug, $limit = 20 ) {
		global $wpdb;
		$meta  = $wpdb->prefix . 'aifirst_tool_meta';
		$tf    = $wpdb->prefix . 'aifirst_tool_features';
		$posts = $wpdb->posts;

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID AS post_id, p.post_title, m.tool_id
				FROM {$posts} p
				INNER JOIN {$meta} m ON m.post_id = p.ID
				WHERE p.post_type = 'aifirst_tool' AND p.post_status = 'publish'
				AND m.tool_id NOT IN (SELECT tool_id FROM {$tf} WHERE feature_slug = %s)
				ORDER BY COALESCE(m.ai_maturity_score, 0) DESC
				LIMIT %d",
				$feature_slug,
				$limit
			)
		);
	}

	/**
	 * Site-wide counters for the home / footer strip.
	 *
	 * @since 0.4.0
	 * @return array{tools:int, features:int, updated:string}
	 */
	public static function counters() {
		global $wpdb;
		$meta  = $wpdb->prefix . 'aifirst_tool_meta';
		$tf    = $wpdb->prefix . 'aifirst_tool_features';
		$posts = $wpdb->posts;

		// @since 0.10.4 — count only PUBLISHED tools so the homepage
		// counter matches /tools/. Pre-0.10.4 this counted every row
		// in tool_meta, including meta attached to draft or pending
		// posts, which inflated the public number vs the actual grid.
		$tools = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$meta} m
					INNER JOIN {$posts} p ON p.ID = m.post_id
					WHERE p.post_type = %s AND p.post_status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'aifirst_tool',
				'publish'
			)
		);

		// Likewise cap tool_features to those whose parent tool is
		// published — a draft tool's features shouldn't show up in the
		// "AI features mapped" number.
		$features = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$tf} tf
					INNER JOIN {$meta} m ON m.tool_id = tf.tool_id
					INNER JOIN {$posts} p ON p.ID = m.post_id
					WHERE p.post_type = %s AND p.post_status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'aifirst_tool',
				'publish'
			)
		);

		$last = $wpdb->get_var( "SELECT MAX(updated_at) FROM {$meta}" );

		return array(
			'tools'    => $tools,
			'features' => $features,
			'updated'  => $last ? mysql2date( get_option( 'date_format', 'M j, Y' ), $last ) : '',
		);
	}

	/**
	 * Return up to $limit published aifirst_comparison posts that include
	 * the given tool_id in their _aifirst_vs_tool_ids meta.
	 *
	 * @since 0.5.0
	 * @param string $tool_id Tool slug.
	 * @param int    $limit   Max rows.
	 * @return WP_Post[]
	 */
	public static function comparisons_for_tool( $tool_id, $limit = 5 ) {
		$tool_id = sanitize_title( (string) $tool_id );
		if ( '' === $tool_id ) {
			return array();
		}
		// @since 0.7.0 — transient-wrapped.
		$cache_key = AIFirst_Cache::key( 'cmp_for_' . $tool_id . '_' . (int) $limit );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}
		global $wpdb;
		// JSON stored as a slug array like ["jasper","grammarly"] — a slug
		// is URL-safe so double-quote wrapping is safe to match on.
		$needle = '%"' . $wpdb->esc_like( $tool_id ) . '"%';
		$ids    = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
				WHERE p.post_type = %s
					AND p.post_status = 'publish'
					AND pm.meta_key = %s
					AND pm.meta_value LIKE %s
				ORDER BY p.post_date DESC
				LIMIT %d",
				AIFirst_Comparison::POST_TYPE,
				AIFirst_Comparison::META_TOOLS,
				$needle,
				(int) $limit
			)
		);
		if ( empty( $ids ) ) {
			set_transient( $cache_key, array(), HOUR_IN_SECONDS );
			return array();
		}
		$posts_out = get_posts(
			array(
				'post_type'   => AIFirst_Comparison::POST_TYPE,
				'post_status' => 'publish',
				'include'     => array_map( 'intval', $ids ),
				'orderby'     => 'post__in',
			)
		);
		set_transient( $cache_key, $posts_out, HOUR_IN_SECONDS );
		return $posts_out;
	}

	/**
	 * Find the single published comparison whose tool_ids set equals the
	 * given set (order-independent).
	 *
	 * @since 0.5.0
	 * @param string[] $tool_ids 2 or 3 slugs.
	 * @return WP_Post|null
	 */
	public static function comparison_for_tool_pair( array $tool_ids ) {
		$slugs = array();
		foreach ( $tool_ids as $s ) {
			$s = sanitize_title( (string) $s );
			if ( '' !== $s && ! in_array( $s, $slugs, true ) ) {
				$slugs[] = $s;
			}
		}
		if ( count( $slugs ) < 2 ) {
			return null;
		}
		sort( $slugs );
		$wanted = count( $slugs );

		global $wpdb;
		// Candidates: every published comparison that contains the first
		// slug. Then filter in PHP by set equality (small result set).
		$needle = '%"' . $wpdb->esc_like( $slugs[0] ) . '"%';
		$ids    = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
				WHERE p.post_type = %s
					AND p.post_status = 'publish'
					AND pm.meta_key = %s
					AND pm.meta_value LIKE %s
				ORDER BY p.post_date DESC
				LIMIT 50",
				AIFirst_Comparison::POST_TYPE,
				AIFirst_Comparison::META_TOOLS,
				$needle
			)
		);
		foreach ( (array) $ids as $post_id ) {
			$row = AIFirst_Comparison::get_tool_ids( (int) $post_id );
			if ( count( $row ) !== $wanted ) {
				continue;
			}
			$row_sorted = $row;
			sort( $row_sorted );
			if ( $row_sorted === $slugs ) {
				return get_post( (int) $post_id );
			}
		}
		return null;
	}

	/**
	 * Most-recent published comparisons for the home "Trending" rail.
	 *
	 * @since 0.5.0
	 * @param int $limit Max rows.
	 * @return WP_Post[]
	 */
	public static function trending_comparisons( $limit = 6 ) {
		// @since 0.7.0 — transient-wrapped.
		$cache_key = AIFirst_Cache::key( 'trending_cmp_' . (int) $limit );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}
		$posts_out = get_posts(
			array(
				'post_type'      => AIFirst_Comparison::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => (int) $limit,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		set_transient( $cache_key, $posts_out, HOUR_IN_SECONDS );
		return $posts_out;
	}

	/**
	 * Categories ranked by the count of verified/published radar
	 * entries in the last N days. Backs the "Most Active Categories"
	 * rail on the Categories Index page.
	 *
	 * @since 0.8.5
	 * @param int $limit Max rows.
	 * @param int $days  Lookback window.
	 * @return object[] Each row: term_id, name, slug, change_count
	 */
	public static function most_active_categories( $limit = 3, $days = 30 ) {
		$limit = max( 1, (int) $limit );
		$days  = max( 1, (int) $days );
		$cache_key = AIFirst_Cache::key( sprintf( 'active_cats_%d_%d', $limit, $days ) );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}
		global $wpdb;
		$radar  = $wpdb->prefix . 'aifirst_radar';
		$meta   = $wpdb->prefix . 'aifirst_tool_meta';
		$sql    = "SELECT t.term_id, t.name, t.slug, COUNT(*) AS change_count
			FROM {$radar} r
			INNER JOIN {$meta} m ON m.tool_id = r.tool_id
			INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = m.post_id
			INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
			INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
			WHERE tt.taxonomy = %s
			AND r.row_status IN ('verified','published')
			AND r.change_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)
			GROUP BY t.term_id, t.name, t.slug
			ORDER BY change_count DESC, t.name ASC
			LIMIT %d";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, 'aifirst_category', $days, $limit ) );
		set_transient( $cache_key, $rows, HOUR_IN_SECONDS );
		return $rows;
	}

	/**
	 * Parse the stack-slug URL segment or the aifirst_stack cookie into a
	 * clean, deduped array of tool_id slugs.
	 *
	 * Precedence: URL slug segment wins; otherwise fall back to the cookie.
	 *
	 * @since 0.6.0
	 * @return array{slugs:string[], source:string}
	 */
	public static function stack_slugs_from_request() {
		$raw = get_query_var( AIFirst_Public::QV_STACK );
		if ( ! empty( $raw ) ) {
			$parts  = explode( '+', (string) $raw );
			$source = 'url';
		} elseif ( isset( $_COOKIE['aifirst_stack'] ) ) {
			$parts  = explode( ',', (string) wp_unslash( $_COOKIE['aifirst_stack'] ) );
			$source = 'cookie';
		} else {
			return array( 'slugs' => array(), 'source' => 'empty' );
		}

		$clean = array();
		foreach ( $parts as $p ) {
			$slug = sanitize_title( (string) $p );
			if ( '' === $slug || in_array( $slug, $clean, true ) ) {
				continue;
			}
			$clean[] = $slug;
			if ( count( $clean ) >= 50 ) {
				break;
			}
		}
		return array( 'slugs' => $clean, 'source' => $source );
	}

	/**
	 * Resolve slugs to [ post_id => (object) tool_meta row ] for published
	 * tools only. Order of result follows order of input slugs.
	 *
	 * @since 0.6.0
	 * @param string[] $slugs tool_id slugs.
	 * @return array<int, object>
	 */
	public static function stack_resolve_tool_ids( array $slugs ) {
		$slugs = array_values( array_filter( array_map( 'sanitize_title', $slugs ) ) );
		if ( empty( $slugs ) ) {
			return array();
		}
		global $wpdb;
		$meta  = $wpdb->prefix . 'aifirst_tool_meta';
		$posts = $wpdb->posts;

		$placeholders = implode( ',', array_fill( 0, count( $slugs ), '%s' ) );
		$sql          = "SELECT m.*, p.post_title FROM {$meta} m
			INNER JOIN {$posts} p ON p.ID = m.post_id
			WHERE m.tool_id IN ({$placeholders})
			AND p.post_type = 'aifirst_tool'
			AND p.post_status = 'publish'";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $slugs ) );

		// Re-order to match input order.
		$by_slug = array();
		foreach ( (array) $rows as $r ) {
			$by_slug[ $r->tool_id ] = $r;
		}
		$out = array();
		foreach ( $slugs as $s ) {
			if ( isset( $by_slug[ $s ] ) ) {
				$out[ (int) $by_slug[ $s ]->post_id ] = $by_slug[ $s ];
			}
		}
		return $out;
	}

	/**
	 * Aggregate unique features across a list of tools.
	 *
	 * @since 0.6.0
	 * @param int[]|string[] $post_ids_or_slugs post IDs or tool slugs.
	 * @return array{
	 *     features: array<string,object>, native: int, third_party: int,
	 *     total_unique: int, tools_with_free_ai: int, starting_price_sum: float
	 * }
	 */
	public static function stack_aggregate_features( array $post_ids_or_slugs ) {
		$resolved = self::stack_input_to_rows( $post_ids_or_slugs );
		$out      = array(
			'features'           => array(),
			'native'             => 0,
			'third_party'        => 0,
			'total_unique'       => 0,
			'tools_with_free_ai' => 0,
			'starting_price_sum' => 0.0,
		);
		if ( empty( $resolved ) ) {
			return $out;
		}

		global $wpdb;
		$tf = $wpdb->prefix . 'aifirst_tool_features';

		$tool_ids = array();
		foreach ( $resolved as $r ) {
			$tool_ids[] = $r->tool_id;
			if ( 1 === (int) $r->ai_on_free_plan ) {
				$out['tools_with_free_ai']++;
			}
			if ( null !== $r->starting_price_usd ) {
				$out['starting_price_sum'] += (float) $r->starting_price_usd;
			}
		}

		$placeholders = implode( ',', array_fill( 0, count( $tool_ids ), '%s' ) );
		$sql          = "SELECT feature_slug, feature_name, is_native, COUNT(*) AS tool_count
			FROM {$tf} WHERE tool_id IN ({$placeholders})
			GROUP BY feature_slug, feature_name, is_native
			ORDER BY tool_count DESC, feature_name ASC";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $tool_ids ) );

		foreach ( (array) $rows as $r ) {
			$slug = (string) $r->feature_slug;
			if ( ! isset( $out['features'][ $slug ] ) ) {
				$out['features'][ $slug ] = (object) array(
					'feature_slug' => $slug,
					'feature_name' => (string) $r->feature_name,
					'is_native'    => (int) $r->is_native,
					'tool_count'   => 0,
				);
			}
			$out['features'][ $slug ]->tool_count += (int) $r->tool_count;
			if ( (int) $r->is_native ) {
				$out['native'] += (int) $r->tool_count;
			} else {
				$out['third_party'] += (int) $r->tool_count;
			}
		}
		$out['total_unique'] = count( $out['features'] );
		return $out;
	}

	/**
	 * Features that are present in the same categories as the stack, but
	 * not present in any tool in the stack. Ranked by how many tools in
	 * those categories offer the feature (frequency = priority).
	 *
	 * @since 0.6.0
	 * @param int[]|string[] $post_ids_or_slugs Current stack.
	 * @param int            $limit             Max rows.
	 * @return object[] Each: feature_slug, feature_name, tool_count, top_tools[]
	 */
	public static function stack_missing_features( array $post_ids_or_slugs, $limit = 10 ) {
		$resolved = self::stack_input_to_rows( $post_ids_or_slugs );
		if ( empty( $resolved ) ) {
			return array();
		}

		// Categories currently represented.
		$post_ids_in_stack = array_keys( $resolved );
		$tool_ids_in_stack = array_map( static function ( $r ) { return $r->tool_id; }, array_values( $resolved ) );

		$category_ids = array();
		foreach ( $post_ids_in_stack as $pid ) {
			$terms = get_the_terms( (int) $pid, 'aifirst_category' );
			if ( ! $terms || is_wp_error( $terms ) ) { continue; }
			foreach ( $terms as $t ) {
				$category_ids[ (int) $t->term_id ] = true;
			}
		}
		if ( empty( $category_ids ) ) {
			return array();
		}

		// All published tools in those categories.
		$candidate_posts = get_posts(
			array(
				'post_type'      => 'aifirst_tool',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'tax_query'      => array(
					array(
						'taxonomy' => 'aifirst_category',
						'field'    => 'term_id',
						'terms'    => array_keys( $category_ids ),
					),
				),
			)
		);
		$candidate_posts = array_diff( $candidate_posts, $post_ids_in_stack );
		if ( empty( $candidate_posts ) ) {
			return array();
		}

		global $wpdb;
		$meta = $wpdb->prefix . 'aifirst_tool_meta';
		$tf   = $wpdb->prefix . 'aifirst_tool_features';

		// Map candidate post_ids → tool_ids.
		$pid_placeholders = implode( ',', array_fill( 0, count( $candidate_posts ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$cand_slugs = $wpdb->get_col(
			$wpdb->prepare( "SELECT tool_id FROM {$meta} WHERE post_id IN ({$pid_placeholders})", $candidate_posts )
		);
		if ( empty( $cand_slugs ) ) {
			return array();
		}

		$slug_placeholders = implode( ',', array_fill( 0, count( $cand_slugs ), '%s' ) );
		$stack_placeholders = implode( ',', array_fill( 0, count( $tool_ids_in_stack ), '%s' ) );
		$sql = "SELECT feature_slug, feature_name, COUNT(DISTINCT tool_id) AS tool_count
			FROM {$tf}
			WHERE tool_id IN ({$slug_placeholders})
			AND feature_slug NOT IN (
				SELECT feature_slug FROM {$tf} WHERE tool_id IN ({$stack_placeholders})
			)
			GROUP BY feature_slug, feature_name
			ORDER BY tool_count DESC, feature_name ASC
			LIMIT %d";

		$params = array_merge( $cand_slugs, $tool_ids_in_stack, array( (int) $limit ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );

		// For each missing feature, surface up to 3 top tools that have it.
		foreach ( (array) $rows as &$r ) {
			$top_slugs = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT f.tool_id FROM {$tf} f
					INNER JOIN {$meta} m ON m.tool_id = f.tool_id
					WHERE f.feature_slug = %s
					AND f.tool_id IN ({$slug_placeholders})
					ORDER BY COALESCE(m.ai_maturity_score, 0) DESC
					LIMIT 3",
					array_merge( array( $r->feature_slug ), $cand_slugs )
				)
			);
			$r->top_tools = array();
			foreach ( (array) $top_slugs as $slug ) {
				$row = self::tool_meta_by_id( $slug );
				if ( $row ) {
					$r->top_tools[] = (object) array(
						'tool_id'   => $slug,
						'name'      => get_the_title( (int) $row->post_id ),
						'permalink' => get_permalink( (int) $row->post_id ),
					);
				}
			}
		}
		unset( $r );

		return (array) $rows;
	}

	/**
	 * Categories NOT represented in the current stack, ranked by the
	 * category's tool count (biggest gaps first).
	 *
	 * @since 0.6.0
	 * @param int[]|string[] $post_ids_or_slugs Current stack.
	 * @param int            $limit             Max rows.
	 * @return object[] Each: term, tool_count, top_tools[]
	 */
	public static function stack_category_gaps( array $post_ids_or_slugs, $limit = 10 ) {
		$resolved = self::stack_input_to_rows( $post_ids_or_slugs );

		$have = array();
		foreach ( array_keys( $resolved ) as $pid ) {
			$terms = get_the_terms( (int) $pid, 'aifirst_category' );
			if ( ! $terms || is_wp_error( $terms ) ) { continue; }
			foreach ( $terms as $t ) {
				$have[ (int) $t->term_id ] = true;
			}
		}

		$all = get_terms(
			array(
				'taxonomy'   => 'aifirst_category',
				'hide_empty' => true,
			)
		);
		if ( is_wp_error( $all ) || empty( $all ) ) {
			return array();
		}

		$gaps = array();
		foreach ( $all as $t ) {
			if ( isset( $have[ (int) $t->term_id ] ) ) {
				continue;
			}
			$gaps[] = $t;
		}
		if ( empty( $gaps ) ) {
			return array();
		}

		usort( $gaps, static function ( $a, $b ) { return (int) $b->count - (int) $a->count; } );
		$gaps = array_slice( $gaps, 0, (int) $limit );

		$out = array();
		foreach ( $gaps as $t ) {
			$top = self::leaderboard( array( 'category_id' => (int) $t->term_id, 'limit' => 3 ) );
			$out[] = (object) array(
				'term'       => $t,
				'tool_count' => (int) $t->count,
				'top_tools'  => $top,
			);
		}
		return $out;
	}

	/**
	 * Accept either [post_id => row] arrays or a list of slugs; resolve
	 * to [post_id => tool_meta row].
	 *
	 * @since 0.6.0
	 * @param mixed[] $input Mixed slugs and/or post ids.
	 * @return array<int, object>
	 */
	protected static function stack_input_to_rows( array $input ) {
		if ( empty( $input ) ) {
			return array();
		}
		// If first element looks numeric treat as post_ids.
		$first = reset( $input );
		if ( is_object( $first ) && isset( $first->tool_id ) ) {
			$out = array();
			foreach ( $input as $row ) {
				$out[ (int) $row->post_id ] = $row;
			}
			return $out;
		}
		if ( is_numeric( $first ) && ! is_string( $first ) ) {
			global $wpdb;
			$meta         = $wpdb->prefix . 'aifirst_tool_meta';
			$placeholders = implode( ',', array_fill( 0, count( $input ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$meta} WHERE post_id IN ({$placeholders})", $input ) );
			$out  = array();
			foreach ( (array) $rows as $r ) {
				$out[ (int) $r->post_id ] = $r;
			}
			return $out;
		}
		return self::stack_resolve_tool_ids( array_map( 'strval', $input ) );
	}

	/**
	 * Split a JSON-encoded list back into a PHP array (safe).
	 *
	 * @since 0.4.0
	 * @param string $json Raw JSON array string.
	 * @return array
	 */
	public static function json_list( $json ) {
		$json = (string) $json;
		if ( '' === $json ) {
			return array();
		}
		$arr = json_decode( $json, true );
		return is_array( $arr ) ? $arr : array();
	}
}
