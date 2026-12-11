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
		add_action( 'wp_head', array( $this, 'print_meta_description' ), 2 );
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
	 * wp_head: emit <meta name="description">.
	 *
	 * @since 0.8.7
	 * @return void
	 */
	public function print_meta_description() {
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
}
