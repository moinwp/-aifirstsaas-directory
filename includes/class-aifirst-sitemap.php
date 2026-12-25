<?php
/**
 * Custom WP sitemap provider for runtime comparison URLs.
 *
 * The aifirst_comparison CPT is public + show_in_rest, so WP's core
 * sitemaps pick it up automatically. The runtime /compare/a-vs-b/ URLs
 * are virtual — no post row — so they need their own provider.
 *
 * Emits a bounded set: see AIFirst_Compare_Router::popular_pair_urls().
 * Default target ~50 pairs across all aifirst_category terms, each a
 * canonical dash-vs URL. Lifts to the host-sitemap index as
 * `wp-sitemap-aifirst-comparisons-1.xml`.
 *
 * @package AIFirst
 * @since   0.9.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Sitemap.
 *
 * @since 0.9.0
 */
class AIFirst_Sitemap {

	/**
	 * Register the custom provider.
	 *
	 * @since 0.9.0
	 * @return void
	 */
	public function register() {
		add_filter( 'wp_sitemaps_add_provider', array( $this, 'add_provider' ), 10, 2 );
		// @since 0.13.0 — Rank Math replaces core sitemaps, so the providers
		// above never run while it is active. Give it the hub pages itself.
		add_filter( 'rank_math/sitemap/providers', array( $this, 'add_rank_math_provider' ) );
	}

	/**
	 * Add hubs-sitemap.xml to Rank Math's sitemap index.
	 *
	 * @since 0.13.0
	 * @param array $providers External providers.
	 * @return array
	 */
	public function add_rank_math_provider( $providers ) {
		$providers = (array) $providers;
		if ( interface_exists( '\\RankMath\\Sitemap\\Providers\\Provider' ) ) {
			$providers[] = new AIFirst_Rank_Math_Hubs();
		}
		return $providers;
	}

	/**
	 * Hub pages that belong in a sitemap. /submit/ and /stack/ are left out
	 * on purpose: both are noindex.
	 *
	 * @since 0.13.0
	 * @return string[]
	 */
	public static function hub_urls() {
		$list = array(
			home_url( '/tools/' ),
			home_url( '/categories/' ),
			home_url( '/ai-features/' ),
			home_url( '/ai-radar/' ),
			home_url( '/compare/' ),
		);
		// AI Pulse is a virtual page too, owned by the community plugin.
		if ( defined( 'AIFIRST_COMMUNITY_VERSION' ) ) {
			$list[] = home_url( '/pulse/' );
		}
		/** This filter is documented in AIFirst_Sitemap_Pages_Provider::urls(). */
		return array_values( array_unique( (array) apply_filters( 'aifirst_sitemap_virtual_pages', $list ) ) );
	}

	/**
	 * Attach our provider to the sitemap index.
	 *
	 * @since 0.9.0
	 * @param WP_Sitemaps_Provider $provider Default provider instance.
	 * @param string               $name     Provider slug.
	 * @return WP_Sitemaps_Provider
	 */
	public function add_provider( $provider, $name ) {
		// Early-return on our own providers so the one-shot flag below
		// isn't flipped by the re-entries from wp_register_sitemap_provider.
		if ( 'aifirst-comparisons' === $name || 'aifirst-pages' === $name ) {
			return $provider;
		}
		// Only run once (on first call), then hand back untouched.
		static $registered = false;
		if ( ! $registered ) {
			$registered = true;
			$comparisons = new AIFirst_Sitemap_Comparisons_Provider();
			wp_register_sitemap_provider( 'aifirst-comparisons', $comparisons );
			// @since 0.9.3 — the /ai-features/ index is a virtual
			// QV_PAGE route (no post, no term), so core sitemaps don't
			// cover it. Same reasoning for /ai-radar/ and /categories/.
			$pages = new AIFirst_Sitemap_Pages_Provider();
			wp_register_sitemap_provider( 'aifirst-pages', $pages );
		}
		return $provider;
	}
}

/**
 * Sitemap provider: emits the plugin's virtual QV_PAGE routes.
 *
 * Each is a real on-site URL served by one of the templates under
 * templates/public/ via the AIFirst_Public::QV_PAGE dispatcher. They
 * don't correspond to any WP post or term, so core sitemaps skip them.
 *
 * @since 0.9.3
 */
class AIFirst_Sitemap_Pages_Provider extends WP_Sitemaps_Provider {

	/**
	 * Provider slug.
	 *
	 * @since 0.9.3
	 * @var string
	 */
	public $name = 'aifirst-pages';

	/**
	 * Object type label.
	 *
	 * @since 0.9.3
	 * @var string
	 */
	public $object_type = 'aifirst_virtual_page';

	/**
	 * URLs per sub-sitemap page.
	 *
	 * @since 0.9.3
	 * @var int
	 */
	public $url_count_per_page = 1000;

	/**
	 * Return the URLs for one sub-sitemap page.
	 *
	 * @since 0.9.3
	 * @param int    $page_num    1-based.
	 * @param string $object_type Unused.
	 * @return array
	 */
	public function get_url_list( $page_num, $object_type = '' ) {
		if ( (int) $page_num !== 1 ) {
			return array();
		}
		$out = array();
		foreach ( $this->urls() as $url ) {
			$out[] = array( 'loc' => $url );
		}
		return $out;
	}

	/**
	 * Single-page provider.
	 *
	 * @since 0.9.3
	 * @param string $object_type Unused.
	 * @return int
	 */
	public function get_max_num_pages( $object_type = '' ) {
		return empty( $this->urls() ) ? 0 : 1;
	}

	/**
	 * The virtual-page URLs this plugin owns.
	 *
	 * @since 0.9.3
	 * @return string[]
	 */
	protected function urls() {
		$list = array(
			home_url( '/ai-features/' ),
			home_url( '/ai-radar/' ),
			home_url( '/categories/' ),
			home_url( '/compare/' ),
		);
		/**
		 * Filter the virtual-page URL list emitted in the plugin sitemap.
		 *
		 * @since 0.9.3
		 * @param string[] $list Absolute URLs.
		 */
		return (array) apply_filters( 'aifirst_sitemap_virtual_pages', $list );
	}
}

/**
 * Sitemap provider: emits top-N runtime comparison URLs, paginated.
 *
 * @since 0.9.0
 */
class AIFirst_Sitemap_Comparisons_Provider extends WP_Sitemaps_Provider {

	/**
	 * Provider slug.
	 *
	 * @since 0.9.0
	 * @var string
	 */
	public $name = 'aifirst-comparisons';

	/**
	 * Object type label (used by WP internally; single bucket is fine).
	 *
	 * @since 0.9.0
	 * @var string
	 */
	public $object_type = 'aifirst_comparison_pair';

	/**
	 * URLs per sub-sitemap page.
	 *
	 * @since 0.9.0
	 * @var int
	 */
	public $url_count_per_page = 1000;

	/**
	 * Return the URLs for one sub-sitemap page.
	 *
	 * @since 0.9.0
	 * @param int    $page_num    1-based.
	 * @param string $object_type Unused.
	 * @return array
	 */
	public function get_url_list( $page_num, $object_type = '' ) {
		$all = $this->pool();
		if ( empty( $all ) ) {
			return array();
		}
		$offset = ( max( 1, (int) $page_num ) - 1 ) * $this->url_count_per_page;
		$slice  = array_slice( $all, $offset, $this->url_count_per_page );
		$out    = array();
		foreach ( $slice as $url ) {
			$out[] = array( 'loc' => $url );
		}
		return $out;
	}

	/**
	 * How many sub-sitemap pages this provider has.
	 *
	 * @since 0.9.0
	 * @param string $object_type Unused.
	 * @return int
	 */
	public function get_max_num_pages( $object_type = '' ) {
		$total = count( $this->pool() );
		if ( 0 === $total ) {
			return 0;
		}
		return (int) ceil( $total / $this->url_count_per_page );
	}

	/**
	 * Pool of canonical URLs — filterable via the router's own filter.
	 *
	 * @since 0.9.0
	 * @return string[]
	 */
	protected function pool() {
		$target = (int) apply_filters( 'aifirst_sitemap_comparison_target', 50 );
		$perc   = (int) apply_filters( 'aifirst_sitemap_comparison_per_category', 3 );
		return AIFirst_Compare_Router::popular_pair_urls( $target, $perc );
	}
}
