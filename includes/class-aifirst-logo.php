<?php
/**
 * Tool-logo resolver.
 *
 * Centralises the chain used to pick which image to render as a tool's
 * logo. Nothing here hits the network server-side: the resolver only
 * returns candidate URLs; the browser does the fetching and the
 * AIFirstLogoFallback JS helper in public.js walks the chain on <img>
 * error, finally removing the <img> so the initials circle shows
 * through.
 *
 * Priority (first non-empty wins):
 *   1. Manual attachment (post meta `_aifirst_manual_logo_id`)
 *   2. Manual URL        (post meta `_aifirst_manual_logo_url`,
 *                         back-compat with the legacy `logo_url` CSV
 *                         column — the CSV importer mirrors it here
 *                         on intake)
 *   3. WordPress featured image (set_post_thumbnail) — kept because
 *      editors have been using that path before this class existed
 *   4. WordPress.org plugin icon (if wp_org_slug is set AND the
 *      `aifirst_logo_use_wporg` toggle is on). Tries .png → .svg →
 *      .jpg → .gif in that order via the browser onerror chain.
 *   5. Google favicon (if website_url parses to a domain AND the
 *      `aifirst_logo_use_favicon` toggle is on).
 *   6. null — caller renders the initials circle.
 *
 * @package AIFirst
 * @since   0.8.8
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Logo.
 *
 * @since 0.8.8
 */
class AIFirst_Logo {

	const META_MANUAL_ID  = '_aifirst_manual_logo_id';
	const META_MANUAL_URL = '_aifirst_manual_logo_url';

	const OPT_USE_WPORG   = 'aifirst_logo_use_wporg';
	const OPT_USE_FAVICON = 'aifirst_logo_use_favicon';

	/**
	 * Returns the primary URL to render as the tool's logo, or null if
	 * no candidate exists (caller renders initials circle).
	 *
	 * @since 0.8.8
	 * @param int $post_id Tool post ID.
	 * @return string|null
	 */
	public static function resolve( $post_id ) {
		$chain = self::sources( $post_id );
		return empty( $chain ) ? null : $chain[0];
	}

	/**
	 * Return the full candidate chain. First entry is the preferred
	 * src; subsequent entries are fallbacks the browser walks on error.
	 *
	 * @since 0.8.8
	 * @param int $post_id Tool post ID.
	 * @return string[]
	 */
	public static function sources( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return array();
		}

		$out = array();

		// 1. Manual attachment.
		$aid = (int) get_post_meta( $post_id, self::META_MANUAL_ID, true );
		if ( $aid > 0 ) {
			$src = wp_get_attachment_image_url( $aid, 'medium' );
			if ( ! $src ) {
				$src = wp_get_attachment_image_url( $aid, 'full' );
			}
			if ( $src ) {
				$out[] = $src;
			}
		}

		// 2. Manual URL (legacy / CSV-filled).
		$manual_url = (string) get_post_meta( $post_id, self::META_MANUAL_URL, true );
		if ( '' !== $manual_url && filter_var( $manual_url, FILTER_VALIDATE_URL ) ) {
			$out[] = esc_url_raw( $manual_url );
		}

		// 3. Featured image.
		if ( has_post_thumbnail( $post_id ) ) {
			$thumb_id = (int) get_post_thumbnail_id( $post_id );
			if ( $thumb_id > 0 ) {
				$src = wp_get_attachment_image_url( $thumb_id, 'medium' );
				if ( ! $src ) {
					$src = wp_get_attachment_image_url( $thumb_id, 'full' );
				}
				if ( $src ) {
					$out[] = $src;
				}
			}
		}

		$meta = self::get_meta_row( $post_id );

		// 4. WordPress.org icon chain.
		if ( self::use_wporg() && $meta && ! empty( $meta->wp_org_slug ) ) {
			$slug = sanitize_title( (string) $meta->wp_org_slug );
			if ( '' !== $slug ) {
				// The ps.w.org asset service serves whichever asset
				// the plugin author uploaded; we try the canonical
				// filename first, then the three alternates so a
				// plugin with only an .svg icon still resolves.
				$base  = 'https://ps.w.org/' . rawurlencode( $slug ) . '/assets/';
				$out[] = $base . 'icon-256x256.png';
				$out[] = $base . 'icon.svg';
				$out[] = $base . 'icon-128x128.png';
				$out[] = $base . 'icon-256x256.jpg';
				$out[] = $base . 'icon-256x256.gif';
			}
		}

		// 5. Google favicon.
		if ( self::use_favicon() && $meta && ! empty( $meta->website_url ) ) {
			$domain = self::domain_from_url( (string) $meta->website_url );
			if ( '' !== $domain ) {
				$out[] = 'https://www.google.com/s2/favicons?domain=' . rawurlencode( $domain ) . '&sz=128';
			}
		}

		/**
		 * Filter: allow a theme or integration to adjust the chain.
		 *
		 * @since 0.8.8
		 * @param string[] $out     Candidate URLs.
		 * @param int      $post_id Tool post ID.
		 */
		return (array) apply_filters( 'aifirst_logo_sources', $out, $post_id );
	}

	/**
	 * Settings-aware wrapper: WP.org step enabled?
	 *
	 * @since 0.8.8
	 * @return bool
	 */
	public static function use_wporg() {
		return 1 === (int) get_option( self::OPT_USE_WPORG, 1 );
	}

	/**
	 * Settings-aware wrapper: Google favicon step enabled?
	 *
	 * @since 0.8.8
	 * @return bool
	 */
	public static function use_favicon() {
		return 1 === (int) get_option( self::OPT_USE_FAVICON, 1 );
	}

	/**
	 * Return the tool_meta row for a post ID, cached on the request
	 * (the callers typically hand it in already — we only re-fetch when
	 * avatar() is called without one, e.g. from the single-tool
	 * template).
	 *
	 * @since 0.8.8
	 * @param int $post_id Post ID.
	 * @return object|null
	 */
	protected static function get_meta_row( $post_id ) {
		static $cache = array();
		$post_id = (int) $post_id;
		if ( isset( $cache[ $post_id ] ) ) {
			return $cache[ $post_id ];
		}
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_tool_meta';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT wp_org_slug, website_url FROM {$table} WHERE post_id = %d LIMIT 1", $post_id ) );
		$cache[ $post_id ] = $row ?: null;
		return $cache[ $post_id ];
	}

	/**
	 * Extract the registrable domain component (strip scheme, path,
	 * www.) from a URL, returning '' if we can't.
	 *
	 * @since 0.8.8
	 * @param string $url Full URL.
	 * @return string
	 */
	public static function domain_from_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( false === strpos( $url, '://' ) ) {
			$url = 'http://' . $url;
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return '';
		}
		$host = strtolower( $host );
		if ( 0 === strpos( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}
		return $host;
	}

	/**
	 * Get the pipe-joined `data-sources` attribute value for the
	 * AIFirstLogoFallback JS helper. Pipe is safe: URLs encode it as
	 * %7C and we never introduce it ourselves.
	 *
	 * @since 0.8.8
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function data_sources_attr( $post_id ) {
		$list = self::sources( $post_id );
		if ( count( $list ) < 2 ) {
			return '';
		}
		return implode( '|', array_slice( $list, 1 ) );
	}
}
