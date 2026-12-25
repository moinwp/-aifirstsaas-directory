<?php
/**
 * Rank Math sitemap provider for the directory's hub pages.
 *
 * /tools/ is a post type archive and the other hubs are query-var routes,
 * so Rank Math has no post or term to list them from. This adds
 * hubs-sitemap.xml to its sitemap index.
 *
 * Loaded only from the rank_math/sitemap/providers filter, because the
 * interface below exists only when Rank Math's sitemap module is running.
 *
 * @package AIFirst
 * @since   0.13.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Rank_Math_Hubs.
 *
 * @since 0.13.0
 */
class AIFirst_Rank_Math_Hubs implements \RankMath\Sitemap\Providers\Provider {

	/**
	 * @param string $type Requested sitemap type.
	 * @return bool
	 */
	public function handles_type( $type ) {
		return 'hubs' === $type;
	}

	/**
	 * @param int $max_entries Entries per sitemap (unused).
	 * @return array
	 */
	public function get_index_links( $max_entries ) {
		$link    = array( 'loc' => \RankMath\Sitemap\Router::get_base_url( 'hubs-sitemap.xml' ) );
		$lastmod = $this->lastmod();
		if ( '' !== $lastmod ) {
			$link['lastmod'] = $lastmod;
		}
		return array( $link );
	}

	/**
	 * @param string $type         Requested sitemap type.
	 * @param int    $max_entries  Entries per sitemap (unused).
	 * @param int    $current_page Sitemap page number.
	 * @return array
	 */
	public function get_sitemap_links( $type, $max_entries, $current_page ) {
		if ( (int) $current_page > 1 ) {
			return array();
		}
		$lastmod = $this->lastmod();
		$links   = array();
		foreach ( AIFirst_Sitemap::hub_urls() as $url ) {
			$link = array( 'loc' => $url );
			if ( '' !== $lastmod ) {
				$link['mod'] = $lastmod;
			}
			$links[] = $link;
		}
		return $links;
	}

	/**
	 * When the directory last really changed. A "now" timestamp on every
	 * request would teach Google to ignore the value.
	 *
	 * @return string GMT datetime, or ''.
	 */
	private function lastmod() {
		return (string) get_lastpostmodified( 'gmt', 'aifirst_tool' );
	}
}
