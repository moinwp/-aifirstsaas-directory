<?php
/**
 * OG image fetcher — pulls og:image / twitter:image from a tool's
 * website, sideloads it into the media library, and writes the local
 * URL to wp_aifirst_tool_meta.screenshot_url.
 *
 * Used by the per-tool "Fetch OG image" button in the admin metabox
 * and by the bulk "Fetch OG Images" admin page. The actual tool meta
 * write goes through update_screenshot() so both callers share one
 * code path.
 *
 * Failures are reported in the return value, never logged as warnings
 * that would halt a larger batch. The bulk UI shows per-row reasons.
 *
 * @package AIFirst
 * @since   0.11.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_OG_Fetch.
 *
 * @since 0.11.0
 */
class AIFirst_OG_Fetch {

	const HTTP_TIMEOUT = 15;

	/**
	 * Fetch and persist an OG image for a single tool.
	 *
	 * @since 0.11.0
	 * @param object|int $tool Tool meta row (object from AIFirst_Query)
	 *                         or post_id (int) — resolved to the row.
	 * @return array{ok:bool, status:string, message:string, screenshot_url:string}
	 */
	public static function fetch_for_tool( $tool ) {
		if ( is_numeric( $tool ) ) {
			$tool = AIFirst_Query::tool_meta( (int) $tool );
		}
		if ( ! $tool || empty( $tool->website_url ) ) {
			return self::result( false, 'no_website', __( 'Tool has no website_url.', 'aifirstsaas' ) );
		}

		$website = (string) $tool->website_url;
		$html    = self::fetch_html( $website );
		if ( is_wp_error( $html ) ) {
			return self::result( false, 'http_error', $html->get_error_message() );
		}

		$og = self::extract_og_image( $html, $website );
		if ( '' === $og ) {
			return self::result( false, 'no_og_image', __( 'No og:image or twitter:image meta tag on the page.', 'aifirstsaas' ) );
		}

		$attach_id = self::sideload_image( $og, (int) $tool->post_id );
		if ( is_wp_error( $attach_id ) ) {
			return self::result( false, 'sideload_failed', $attach_id->get_error_message() );
		}

		$url = (string) wp_get_attachment_image_url( (int) $attach_id, 'full' );
		if ( '' === $url ) {
			return self::result( false, 'no_url', __( 'Image saved but no URL returned.', 'aifirstsaas' ) );
		}

		$alt = self::auto_alt( $tool );
		self::update_screenshot( (int) $tool->post_id, $url, $alt );

		// Mirror the alt text onto the attachment itself so it's
		// discoverable via Media Library search / Rank Math schema.
		update_post_meta( (int) $attach_id, '_wp_attachment_image_alt', $alt );

		return self::result( true, 'fetched', __( 'Image fetched and saved.', 'aifirstsaas' ), $url );
	}

	/**
	 * Direct write for the manual-upload metabox. Does not fetch anything.
	 *
	 * @since 0.11.0
	 * @param int    $post_id       Tool post ID.
	 * @param string $url           Image URL (empty clears).
	 * @param string $alt           Alt text.
	 * @return int Rows affected by the UPDATE.
	 */
	public static function update_screenshot( $post_id, $url, $alt ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_tool_meta';
		return (int) $wpdb->update(
			$table,
			array(
				'screenshot_url' => (string) $url,
				'screenshot_alt' => (string) $alt,
			),
			array( 'post_id' => (int) $post_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Build the auto-generated alt text per the brief:
	 *   "{tool_name} interface — {category_name} tool"
	 *
	 * When the tool has no primary category, falls back to just
	 * "{tool_name} interface" rather than emitting an empty "— tool".
	 *
	 * @since 0.11.0
	 * @param object $tool tool_meta row (must carry post_id).
	 * @return string
	 */
	public static function auto_alt( $tool ) {
		$name = (string) get_the_title( (int) $tool->post_id );
		if ( '' === $name ) {
			$name = (string) $tool->tool_id;
		}
		$cat_label = '';
		$cats      = get_the_terms( (int) $tool->post_id, 'aifirst_category' );
		if ( $cats && ! is_wp_error( $cats ) ) {
			$cat_label = (string) $cats[0]->name;
		}
		if ( '' !== $cat_label ) {
			/* translators: 1: tool name, 2: category name */
			return sprintf( __( '%1$s interface — %2$s tool', 'aifirstsaas' ), $name, $cat_label );
		}
		/* translators: %s: tool name */
		return sprintf( __( '%s interface', 'aifirstsaas' ), $name );
	}

	/**
	 * GET the website's HTML.
	 *
	 * @since 0.11.0
	 * @param string $url Target URL.
	 * @return string|WP_Error HTML or error.
	 */
	protected static function fetch_html( $url ) {
		$resp = wp_remote_get(
			$url,
			array(
				'timeout'     => self::HTTP_TIMEOUT,
				'redirection' => 3,
				'user-agent'  => 'Mozilla/5.0 (compatible; AIFirstBot/1.0; +' . home_url() . ')',
				'headers'     => array( 'Accept' => 'text/html,application/xhtml+xml' ),
			)
		);
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		if ( $code < 200 || $code >= 400 ) {
			return new WP_Error(
				'http_status',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'HTTP %d from website.', 'aifirstsaas' ),
					$code
				)
			);
		}
		$body = (string) wp_remote_retrieve_body( $resp );
		if ( '' === $body ) {
			return new WP_Error( 'empty_body', __( 'Empty response body.', 'aifirstsaas' ) );
		}
		return $body;
	}

	/**
	 * Pull the first usable og:image / twitter:image URL from an HTML
	 * string. Accepts either attribute order (content="..." name="…" or
	 * name="…" content="..."). Returns an absolute URL (resolved
	 * against $base) or ''.
	 *
	 * @since 0.11.0
	 * @param string $html HTML source.
	 * @param string $base Base URL used to resolve relative image srcs.
	 * @return string
	 */
	public static function extract_og_image( $html, $base = '' ) {
		// Only look inside <head>…</head> to avoid picking up
		// article images with og:image in body. Fall back to full doc
		// if <head> isn't closed.
		$head = $html;
		if ( preg_match( '#<head\b[^>]*>(.*?)</head>#is', $html, $m ) ) {
			$head = $m[1];
		}

		$candidates = array(
			'/<meta[^>]+property=[\'"]og:image(?::secure_url)?[\'"][^>]+content=[\'"]([^\'"]+)[\'"]/i',
			'/<meta[^>]+content=[\'"]([^\'"]+)[\'"][^>]+property=[\'"]og:image(?::secure_url)?[\'"]/i',
			'/<meta[^>]+name=[\'"]twitter:image(?::src)?[\'"][^>]+content=[\'"]([^\'"]+)[\'"]/i',
			'/<meta[^>]+content=[\'"]([^\'"]+)[\'"][^>]+name=[\'"]twitter:image(?::src)?[\'"]/i',
		);
		foreach ( $candidates as $pattern ) {
			if ( preg_match( $pattern, $head, $mm ) ) {
				$url = html_entity_decode( trim( $mm[1] ), ENT_QUOTES | ENT_HTML5 );
				if ( '' !== $url ) {
					return self::absolutize( $url, $base );
				}
			}
		}
		return '';
	}

	/**
	 * Resolve a possibly-relative URL against a base.
	 *
	 * @since 0.11.0
	 * @param string $url  Raw.
	 * @param string $base Base URL.
	 * @return string
	 */
	protected static function absolutize( $url, $base ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $url ) ) {
			return $url;
		}
		if ( 0 === strpos( $url, '//' ) ) {
			$scheme = parse_url( $base, PHP_URL_SCHEME );
			return ( $scheme ?: 'https' ) . ':' . $url;
		}
		$parts = wp_parse_url( $base );
		if ( empty( $parts['host'] ) ) {
			return '';
		}
		$root = ( $parts['scheme'] ?? 'https' ) . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		if ( 0 === strpos( $url, '/' ) ) {
			return $root . $url;
		}
		$path = isset( $parts['path'] ) ? rtrim( dirname( $parts['path'] ), '/' ) : '';
		return $root . $path . '/' . $url;
	}

	/**
	 * Sideload an image URL into the media library.
	 *
	 * @since 0.11.0
	 * @param string $url     Remote image URL.
	 * @param int    $post_id Parent post ID.
	 * @return int|WP_Error Attachment ID or error.
	 */
	protected static function sideload_image( $url, $post_id ) {
		if ( ! function_exists( 'media_sideload_image' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		// media_sideload_image( ..., 'id' ) returns an attachment ID.
		$res = media_sideload_image( $url, (int) $post_id, null, 'id' );
		return $res;
	}

	/**
	 * Uniform return shape for both callers.
	 *
	 * @since 0.11.0
	 * @param bool   $ok      Success.
	 * @param string $status  Short slug ('fetched', 'no_og_image', ...).
	 * @param string $message Human reason.
	 * @param string $url     Local media URL on success.
	 * @return array
	 */
	protected static function result( $ok, $status, $message, $url = '' ) {
		return array(
			'ok'             => (bool) $ok,
			'status'         => (string) $status,
			'message'        => (string) $message,
			'screenshot_url' => (string) $url,
		);
	}

	/**
	 * Queue helpers for the bulk UI — returns tool post_ids that still
	 * lack a screenshot and have a website_url to fetch from.
	 *
	 * @since 0.11.0
	 * @return int[]
	 */
	public static function get_pending_post_ids() {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_tool_meta';
		$posts = $wpdb->posts;
		$rows  = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT m.post_id
				FROM {$table} m
				INNER JOIN {$posts} p ON p.ID = m.post_id
				WHERE p.post_type = %s
				  AND p.post_status = %s
				  AND m.website_url <> ''
				  AND m.screenshot_url = ''
				ORDER BY m.post_id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'aifirst_tool',
				'publish'
			)
		);
		return array_map( 'intval', (array) $rows );
	}
}
