<?php
/**
 * Per-page SEO for the plugin's custom query-var pages.
 *
 * Rank Math (and most SEO plugins) target posts and terms; the pages
 * served by AIFirst_Public's QV_PAGE dispatcher (/changelog/, /compare/,
 * /features/, /submit/, /categories/) are virtual — no post ID, no term
 * — so those plugins have nothing to hang meta on. This class fills the
 * gap by letting the admin set a title + description per page and
 * emitting them in wp_head.
 *
 * Storage: option `aifirst_page_seo` as an associative array keyed by
 * page slug (matches AIFirst_Public::QV_PAGE values), e.g.
 *   array(
 *       'changelog'        => array( 'title' => '…', 'description' => '…' ),
 *       'compare'          => array( 'title' => '…', 'description' => '…' ),
 *       'features-index'   => array( 'title' => '…', 'description' => '…' ),
 *       'submit'           => array( 'title' => '…', 'description' => '…' ),
 *       'categories-index' => array( 'title' => '…', 'description' => '…' ),
 *   );
 *
 * @package AIFirst
 * @since   0.8.7
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Page_SEO.
 *
 * @since 0.8.7
 */
class AIFirst_Page_SEO {

	const OPTION_NAME = 'aifirst_page_seo';

	/**
	 * Register hooks.
	 *
	 * @since 0.8.7
	 * @return void
	 */
	public function register() {
		add_filter( 'pre_get_document_title', array( $this, 'filter_title' ), 100 );
		add_filter( 'pre_get_document_title', array( $this, 'filter_term_title' ), 110 );
		add_filter( 'rank_math/frontend/title', array( $this, 'filter_rm_title' ) );
		add_action( 'wp_head', array( $this, 'print_meta_description' ), 2 );

		// @since 0.11.4 — tool/category/feature/archive meta via
		// Rank Math filters where active, with a wp_head fallback.
		add_filter( 'rank_math/opengraph/facebook/og_image', array( $this, 'filter_og_image' ) );
		add_filter( 'rank_math/opengraph/twitter/twitter_image', array( $this, 'filter_og_image' ) );
		add_filter( 'rank_math/frontend/description', array( $this, 'filter_rm_description' ) );
		add_action( 'wp_head', array( $this, 'print_fallback_og_image' ), 3 );
		add_action( 'wp_head', array( $this, 'print_fallback_auto_description' ), 3 );
	}

	/**
	 * Return the list of pages this class targets. The order drives the
	 * Settings UI; keys must match AIFirst_Public::QV_PAGE values.
	 *
	 * @since 0.8.7
	 * @return array<string, array{label:string, default_title:string, default_description:string}>
	 */
	public static function pages() {
		$site = get_bloginfo( 'name' );
		if ( '' === $site ) {
			$site = 'AIFirstSaaS';
		}

		return array(
			'changelog'        => array(
				'label'               => __( 'AI Radar (/ai-radar/)', 'aifirstsaas' ),
				'default_title'       => sprintf(
					/* translators: %s: site name */
					__( 'AI Radar — %s', 'aifirstsaas' ),
					$site
				),
				'default_description' => __(
					'Every verified AI change across the catalogue, newest first. Filter by tool, category, type, or period.',
					'aifirstsaas'
				),
			),
			'compare'          => array(
				'label'               => __( 'Compare (/compare/)', 'aifirstsaas' ),
				'default_title'       => sprintf(
					/* translators: %s: site name */
					__( 'Compare AI SaaS tools — %s', 'aifirstsaas' ),
					$site
				),
				'default_description' => __(
					'Pick two or three AI-first SaaS tools and see their AI maturity, features, and pricing side by side.',
					'aifirstsaas'
				),
			),
			'features-index'   => array(
				'label'               => __( 'Features Index (/ai-features/)', 'aifirstsaas' ),
				'default_title'       => sprintf(
					/* translators: %s: site name */
					__( 'AI Features — %s', 'aifirstsaas' ),
					$site
				),
				'default_description' => __(
					'Every AI capability we track across the directory, grouped by how widely it has shipped.',
					'aifirstsaas'
				),
			),
			'submit'           => array(
				'label'               => __( 'Submit (/submit/)', 'aifirstsaas' ),
				'default_title'       => sprintf(
					/* translators: %s: site name */
					__( 'Submit a tool — %s', 'aifirstsaas' ),
					$site
				),
				'default_description' => __(
					'Suggest a new AI-first SaaS tool for the directory or request an update to an existing listing.',
					'aifirstsaas'
				),
			),
			'categories-index' => array(
				'label'               => __( 'Categories Index (/categories/)', 'aifirstsaas' ),
				'default_title'       => sprintf(
					/* translators: %s: site name */
					__( 'Categories — %s', 'aifirstsaas' ),
					$site
				),
				'default_description' => __(
					'Browse every category of AI-first SaaS tools we track, with counts and the top contenders in each.',
					'aifirstsaas'
				),
			),
		);
	}

	/**
	 * Read the stored option and sanitise its shape.
	 *
	 * @since 0.8.7
	 * @return array<string, array{title:string, description:string}>
	 */
	public static function get_all() {
		$raw = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( array_keys( self::pages() ) as $slug ) {
			$row                 = isset( $raw[ $slug ] ) && is_array( $raw[ $slug ] ) ? $raw[ $slug ] : array();
			$out[ $slug ]        = array(
				'title'       => isset( $row['title'] ) ? (string) $row['title'] : '',
				'description' => isset( $row['description'] ) ? (string) $row['description'] : '',
			);
		}
		return $out;
	}

	/**
	 * Sanitize callback for register_setting.
	 *
	 * @since 0.8.7
	 * @param mixed $value Raw submission.
	 * @return array
	 */
	public static function sanitize( $value ) {
		$pages = self::pages();
		$out   = array();
		if ( ! is_array( $value ) ) {
			return $out;
		}
		foreach ( array_keys( $pages ) as $slug ) {
			$row   = isset( $value[ $slug ] ) && is_array( $value[ $slug ] ) ? $value[ $slug ] : array();
			$title = isset( $row['title'] ) ? sanitize_text_field( (string) $row['title'] ) : '';
			$desc  = isset( $row['description'] ) ? sanitize_text_field( (string) $row['description'] ) : '';
			// Trim overlong values at reasonable SEO bounds; the UI
			// already hints at these, so this is a defensive backstop
			// rather than hard enforcement.
			if ( strlen( $title ) > 180 ) {
				$title = substr( $title, 0, 180 );
			}
			if ( strlen( $desc ) > 320 ) {
				$desc = substr( $desc, 0, 320 );
			}
			$out[ $slug ] = array(
				'title'       => $title,
				'description' => $desc,
			);
		}
		return $out;
	}

	/**
	 * Return the current page slug if this request is a plugin
	 * query-var page, or '' otherwise.
	 *
	 * @since 0.8.7
	 * @return string
	 */
	protected function current_page() {
		if ( ! did_action( 'parse_query' ) ) {
			return '';
		}
		$slug = get_query_var( AIFirst_Public::QV_PAGE );
		if ( ! is_string( $slug ) || '' === $slug ) {
			return '';
		}
		$pages = self::pages();
		return isset( $pages[ $slug ] ) ? $slug : '';
	}

	/**
	 * Resolve the title + description for the current page, falling back
	 * to defaults when the admin left a field blank.
	 *
	 * @since 0.8.7
	 * @param string $slug Page slug.
	 * @return array{title:string, description:string}
	 */
	protected function resolve( $slug ) {
		$pages = self::pages();
		$saved = self::get_all();
		$title = isset( $saved[ $slug ]['title'] ) ? trim( (string) $saved[ $slug ]['title'] ) : '';
		$desc  = isset( $saved[ $slug ]['description'] ) ? trim( (string) $saved[ $slug ]['description'] ) : '';
		if ( '' === $title ) {
			$title = $pages[ $slug ]['default_title'];
		}
		if ( '' === $desc ) {
			$desc = $pages[ $slug ]['default_description'];
		}
		return array(
			'title'       => $title,
			'description' => $desc,
		);
	}

	/**
	 * Should this class emit tags on the current request? Returns false
	 * if an active SEO plugin is already handling this URL — belt and
	 * braces, since Rank Math can't target query-var pages today, but
	 * guards against a future release that might.
	 *
	 * @since 0.8.7
	 * @param string $slug Page slug.
	 * @return bool
	 */
	protected function should_emit( $slug ) {
		/**
		 * Filter: force-disable AIFirst page SEO output.
		 *
		 * @since 0.8.7
		 * @param bool   $disabled Default false.
		 * @param string $slug     Current page slug.
		 */
		if ( apply_filters( 'aifirst_page_seo_disable', false, $slug ) ) {
			return false;
		}
		// Rank Math exposes its RankMath class on the frontend; if
		// present AND this URL has been given a canonical override by
		// RM, back off. We detect RM's canonical hook because that's
		// the public signal that RM is emitting head tags for this
		// request. Absent that, we emit.
		if ( class_exists( 'RankMath' ) && has_filter( 'rank_math/frontend/canonical' ) && has_action( 'rank_math/head' ) ) {
			// Plugin's query-var pages are not addressable by Rank
			// Math (no post/term), so RM won't actually output for
			// them even when installed. We still allow the filter
			// above as the final override for sites that work around
			// this with custom RM code.
			return true;
		}
		return true;
	}

	/**
	 * pre_get_document_title filter — short-circuit WP's title
	 * computation with our configured value.
	 *
	 * @since 0.8.7
	 * @param string $title Incoming title.
	 * @return string
	 */
	public function filter_title( $title ) {
		$slug = $this->current_page();
		if ( '' === $slug ) {
			return $title;
		}
		if ( ! $this->should_emit( $slug ) ) {
			return $title;
		}
		$resolved = $this->resolve( $slug );
		return $resolved['title'];
	}

	/**
	 * pre_get_document_title: honor term-meta `meta_title` on category/
	 * feature pages, replacing whatever WP (or filter_title) computed.
	 *
	 * @since 0.12.0
	 * @param string $title Incoming title.
	 * @return string
	 */
	public function filter_term_title( $title ) {
		if ( ! ( is_tax( 'aifirst_category' ) || is_tax( 'aifirst_feature' ) ) ) {
			return $title;
		}
		$override = $this->term_meta_title( get_queried_object() );
		return '' !== $override ? $override : $title;
	}

	/**
	 * Rank Math title filter: same override path, so a term's meta_title
	 * reaches the <title> tag whichever SEO plugin is active.
	 *
	 * @since 0.12.0
	 * @param string $title Rank Math's computed title.
	 * @return string
	 */
	public function filter_rm_title( $title ) {
		// @since 0.13.0 — hub pages: Rank Math builds og:title and
		// twitter:title from this value and used the blog's.
		$slug = $this->current_page();
		if ( '' !== $slug && $this->should_emit( $slug ) ) {
			return $this->resolve( $slug )['title'];
		}
		if ( ! ( is_tax( 'aifirst_category' ) || is_tax( 'aifirst_feature' ) ) ) {
			return $title;
		}
		$override = $this->term_meta_title( get_queried_object() );
		return '' !== $override ? $override : $title;
	}

	/**
	 * wp_head: emit <meta name="description">.
	 *
	 * @since 0.8.7
	 * @return void
	 */
	public function print_meta_description() {
		if ( $this->is_rank_math_active() ) {
			return; // Rank Math prints it; see filter_rm_description().
		}
		$slug = $this->current_page();
		if ( '' === $slug ) {
			return;
		}
		if ( ! $this->should_emit( $slug ) ) {
			return;
		}
		$resolved = $this->resolve( $slug );
		if ( '' === $resolved['description'] ) {
			return;
		}
		echo '<meta name="description" content="' . esc_attr( $resolved['description'] ) . '" />' . "\n";
	}

	// -------------------------------------------------------------------
	// @since 0.11.4 — tool/category/feature/archive meta
	// -------------------------------------------------------------------

	/**
	 * True when Rank Math is active on this install.
	 *
	 * @since 0.11.4
	 * @return bool
	 */
	protected function is_rank_math_active() {
		return class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' );
	}

	/**
	 * Resolve the best og:image URL for the current request.
	 *
	 * On a single tool: screenshot_url, falling back to logo_url.
	 * On everything else: '' (so callers fall back to the global default).
	 *
	 * @since 0.11.4
	 * @return string
	 */
	protected function resolve_og_image() {
		if ( ! is_singular( 'aifirst_tool' ) ) {
			return '';
		}
		$post = get_post();
		if ( ! $post ) {
			return '';
		}
		$meta = class_exists( 'AIFirst_Query' ) ? AIFirst_Query::tool_meta( $post->ID ) : null;
		if ( ! $meta ) {
			return '';
		}
		if ( isset( $meta->screenshot_url ) && '' !== (string) $meta->screenshot_url ) {
			return (string) $meta->screenshot_url;
		}
		if ( isset( $meta->logo_url ) && '' !== (string) $meta->logo_url ) {
			return (string) $meta->logo_url;
		}
		return '';
	}

	/**
	 * Filter: rank_math/opengraph/facebook/og_image and twitter_image.
	 *
	 * Only fires on single tool pages; returns the resolved image when
	 * one exists, otherwise passes the incoming value through so RM's
	 * own defaults still apply.
	 *
	 * @since 0.11.4
	 * @param string $image Incoming URL.
	 * @return string
	 */
	public function filter_og_image( $image ) {
		$resolved = $this->resolve_og_image();
		return '' !== $resolved ? $resolved : (string) $image;
	}

	/**
	 * wp_head fallback: emit og:image when Rank Math is not present.
	 *
	 * @since 0.11.4
	 * @return void
	 */
	public function print_fallback_og_image() {
		if ( $this->is_rank_math_active() ) {
			return;
		}
		$url = $this->resolve_og_image();
		if ( '' === $url ) {
			return;
		}
		echo '<meta property="og:image" content="' . esc_url( $url ) . '" />' . "\n";
		echo '<meta name="twitter:image" content="' . esc_url( $url ) . '" />' . "\n";
	}

	/**
	 * Auto-generated meta description for category/feature/archive
	 * pages when no manual description has been set.
	 *
	 * @since 0.11.4
	 * @return string
	 */
	protected function auto_description() {
		$month_year = date_i18n( 'F Y' );

		// @since 0.12.0 — honor editor-authored meta_description on the
		// term meta row first. If absent, fall back to the first ~160
		// chars of intro (category) or description (feature) before the
		// generic templated strings below.
		if ( is_tax( 'aifirst_category' ) || is_tax( 'aifirst_feature' ) ) {
			$override = $this->term_meta_description( get_queried_object() );
			if ( '' !== $override ) {
				return $override;
			}
		}

		if ( is_tax( 'aifirst_category' ) ) {
			$term = get_queried_object();
			if ( ! $term instanceof WP_Term ) {
				return '';
			}
			$count = (int) $term->count;
			$avg   = class_exists( 'AIFirst_Query' )
				? (string) AIFirst_Query::category_stats( (int) $term->term_id )['avg_maturity']
				: '';
			if ( '' !== $avg ) {
				return sprintf(
					/* translators: 1: category name 2: count 3: avg score 4: month+year */
					__( '%1$s AI tools: compare %2$d SaaS tools with %3$s average AI Maturity Score. Updated %4$s.', 'aifirstsaas' ),
					$term->name,
					$count,
					$avg,
					$month_year
				);
			}
			return sprintf(
				/* translators: 1: category name 2: count 3: month+year */
				__( '%1$s AI tools: compare %2$d SaaS tools by AI maturity, pricing, and features. Updated %3$s.', 'aifirstsaas' ),
				$term->name,
				$count,
				$month_year
			);
		}

		if ( is_tax( 'aifirst_feature' ) ) {
			$term = get_queried_object();
			if ( ! $term instanceof WP_Term ) {
				return '';
			}
			$count   = (int) $term->count;
			$top     = array();
			if ( class_exists( 'AIFirst_Query' ) ) {
				$tools = AIFirst_Query::tools_with_feature( $term->slug );
				foreach ( (array) $tools as $t ) {
					$pid = isset( $t->post_id ) ? (int) $t->post_id : ( isset( $t->ID ) ? (int) $t->ID : 0 );
					if ( ! $pid ) { continue; }
					$title = (string) get_the_title( $pid );
					if ( '' !== $title ) {
						$top[] = $title;
						if ( 3 === count( $top ) ) { break; }
					}
				}
			}
			if ( ! empty( $top ) ) {
				return sprintf(
					/* translators: 1: feature name 2: count 3: top tool names */
					__( '%1$s in SaaS: %2$d tools offer this feature, including %3$s. Compare plans, maturity scores, and availability.', 'aifirstsaas' ),
					$term->name,
					$count,
					implode( ', ', $top )
				);
			}
			return sprintf(
				/* translators: 1: feature name 2: count */
				__( '%1$s in SaaS: %2$d tools offer this feature. Compare plans, maturity scores, and availability.', 'aifirstsaas' ),
				$term->name,
				$count
			);
		}

		if ( is_post_type_archive( 'aifirst_tool' ) ) {
			$counts = class_exists( 'AIFirst_Query' ) ? AIFirst_Query::counters() : array();
			$total  = (int) ( $counts['tools'] ?? 0 );
			$cats   = (int) wp_count_terms( array( 'taxonomy' => 'aifirst_category', 'hide_empty' => true ) );
			return sprintf(
				/* translators: 1: tool count 2: category count */
				__( 'Browse %1$d AI-powered SaaS tools across %2$d categories, rated by AI Maturity Score. Updated weekly.', 'aifirstsaas' ),
				$total,
				$cats
			);
		}

		return '';
	}

	/**
	 * Filter: rank_math/frontend/description.
	 *
	 * Rank Math calls this with its already-computed description. When
	 * that is empty (no manual description configured for the page),
	 * drop in the auto-generated one from counts in the plugin's DB.
	 *
	 * @since 0.11.4
	 * @param string $description Incoming description.
	 * @return string
	 */
	public function filter_rm_description( $description ) {
		// @since 0.13.0 — hub pages: also feeds og:description.
		$slug = $this->current_page();
		if ( '' !== $slug && $this->should_emit( $slug ) ) {
			return $this->resolve( $slug )['description'];
		}
		if ( '' !== trim( (string) $description ) ) {
			return $description;
		}
		return $this->auto_description();
	}

	/**
	 * wp_head fallback: emit a meta description when Rank Math is not
	 * active (otherwise filter_rm_description already handled it).
	 *
	 * @since 0.11.4
	 * @return void
	 */
	/**
	 * Resolve a description for a category/feature term, preferring
	 * the editor-authored meta_description, then falling back to the
	 * first ~160 chars of the intro/description column.
	 *
	 * @since 0.12.0
	 * @param mixed $term Queried object.
	 * @return string
	 */
	protected function term_meta_description( $term ) {
		if ( ! ( $term instanceof WP_Term ) || ! class_exists( 'AIFirst_Query' ) ) {
			return '';
		}
		if ( 'aifirst_category' === $term->taxonomy ) {
			$row = AIFirst_Query::category_meta( (int) $term->term_id );
			if ( $row && isset( $row->meta_description ) && '' !== trim( (string) $row->meta_description ) ) {
				return trim( (string) $row->meta_description );
			}
			$intro = $row && isset( $row->intro ) ? (string) $row->intro : '';
			return $this->trim_to_desc( $intro );
		}
		if ( 'aifirst_feature' === $term->taxonomy ) {
			$row = AIFirst_Query::feature_meta( (int) $term->term_id );
			if ( $row && isset( $row->meta_description ) && '' !== trim( (string) $row->meta_description ) ) {
				return trim( (string) $row->meta_description );
			}
			$def = $row && isset( $row->description ) ? (string) $row->description : '';
			return $this->trim_to_desc( $def );
		}
		return '';
	}

	/**
	 * Resolve a term's meta_title override, or '' when none set.
	 *
	 * @since 0.12.0
	 * @param mixed $term Queried object.
	 * @return string
	 */
	protected function term_meta_title( $term ) {
		if ( ! ( $term instanceof WP_Term ) || ! class_exists( 'AIFirst_Query' ) ) {
			return '';
		}
		if ( 'aifirst_category' === $term->taxonomy ) {
			$row = AIFirst_Query::category_meta( (int) $term->term_id );
		} elseif ( 'aifirst_feature' === $term->taxonomy ) {
			$row = AIFirst_Query::feature_meta( (int) $term->term_id );
		} else {
			return '';
		}
		if ( $row && isset( $row->meta_title ) && '' !== trim( (string) $row->meta_title ) ) {
			return trim( (string) $row->meta_title );
		}
		return '';
	}

	/**
	 * Strip tags + whitespace and cap at ~160 chars without cutting
	 * mid-word.
	 *
	 * @since 0.12.0
	 * @param string $html Raw HTML.
	 * @return string
	 */
	protected function trim_to_desc( $html ) {
		$plain = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $html ) ) );
		if ( '' === $plain ) {
			return '';
		}
		if ( function_exists( 'mb_strlen' ) ? mb_strlen( $plain ) <= 160 : strlen( $plain ) <= 160 ) {
			return $plain;
		}
		$short = function_exists( 'mb_substr' ) ? mb_substr( $plain, 0, 160 ) : substr( $plain, 0, 160 );
		$pos   = strrpos( $short, ' ' );
		if ( false !== $pos && $pos > 100 ) {
			$short = substr( $short, 0, $pos );
		}
		return rtrim( $short, " \t\n\r\0\x0B.,;:" ) . '…';
	}

	public function print_fallback_auto_description() {
		if ( $this->is_rank_math_active() ) {
			return;
		}
		// Only emit on taxonomy + archive pages; singular pages carry
		// a human-authored excerpt via the_excerpt flows.
		if ( ! ( is_tax( 'aifirst_category' ) || is_tax( 'aifirst_feature' ) || is_post_type_archive( 'aifirst_tool' ) ) ) {
			return;
		}
		$desc = $this->auto_description();
		if ( '' === $desc ) {
			return;
		}
		echo '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
	}
}
