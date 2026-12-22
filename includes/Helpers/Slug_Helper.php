<?php

namespace Clickwhale\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Slug conflict checks shared by the admin forms (AJAX), the services and the abilities.
 *
 * @since 2.9.0
 */
class Slug_Helper {

	/**
	 * Find what already uses a slug.
	 *
	 * Links and link pages share the URL space with WordPress itself, so their slugs are checked against
	 * ClickWhale links and link pages, posts, taxonomies, virtual URLs and finally with a loopback request.
	 * Category slugs only need to be unique among categories.
	 *
	 * @param string $type Entity type: `link`, `linkpage` or `category`.
	 * @param string $slug Sanitized slug.
	 * @param int    $id   ID of the item being edited, so its own slug isn't reported. 0 for new items.
	 *
	 * @return array|null Empty array if the slug is free, the conflicting item (`id`, `title`, `type`) if not,
	 *                    null for an unknown type.
	 */
	public static function find_conflict( string $type, string $slug, int $id = 0 ): ?array {
		switch ( $type ) {
			case 'link':
			case 'linkpage':
				return self::find_url_conflict( $type, $slug, $id );

			case 'category':
				$category = Categories_Helper::get_by_slug( $slug );

				if ( ! empty( $category ) && (int) $category['id'] !== $id ) {
					return self::conflict( (int) $category['id'], wp_unslash( $category['title'] ), 'CW category' );
				}

				return [];

			default:
				return null;
		}
	}

	/**
	 * Find what already uses a link or link page slug.
	 *
	 * @param string $type `link` or `linkpage`.
	 * @param string $slug Sanitized slug.
	 * @param int    $id   ID of the item being edited.
	 *
	 * @return array Empty if the slug is free.
	 */
	private static function find_url_conflict( string $type, string $slug, int $id ): array {
		// Search in CW `links` table.
		$link = Links_Helper::get_by_slug( $slug );

		if ( ! empty( $link['id'] ) ) {
			return ( 'link' !== $type || (int) $link['id'] !== $id )
				? self::conflict( (int) $link['id'], wp_unslash( $link['title'] ), 'CW link' )
				: [];
		}

		// Search in CW `linkpages` table.
		$linkpage = Linkpages_Helper::get_by_slug( $slug );

		if ( ! empty( $linkpage['id'] ) ) {
			return ( 'linkpage' !== $type || (int) $linkpage['id'] !== $id )
				? self::conflict( (int) $linkpage['id'], wp_unslash( $linkpage['title'] ), 'CW link page' )
				: [];
		}

		// Search in WP `posts` table.
		$post = Helper::get_post_by_slug( $slug );

		if ( ! empty( $post['id'] ) ) {
			return self::conflict( (int) $post['id'], wp_unslash( $post['title'] ), $post['type'] );
		}

		// Search in WP taxonomies.
		$taxonomy = Helper::get_taxonomy_by_slug( $slug );

		if ( ! empty( $taxonomy['id'] ) ) {
			return self::conflict( (int) $taxonomy['id'], wp_unslash( $taxonomy['title'] ), $taxonomy['type'] );
		}

		// Search in WP virtual URLs: posts page (blog archive) and CPT archives.
		$virtual = Helper::get_virtual_url_by_slug( $slug );

		if ( ! empty( $virtual ) ) {
			return self::conflict( (int) $virtual['id'], wp_unslash( $virtual['title'] ), $virtual['type'] );
		}

		return self::probe( $slug );
	}

	/**
	 * HTTP probe to the URL: detect if the slug is handled by custom endpoints, rewrite rules, .htaccess rules, etc.
	 *
	 * Strategy:
	 * - Use HEAD (fallback to GET) with redirection disabled to observe raw status and Location.
	 * - 200 → occupied (custom endpoint), unless a random path returns 200 too (catch-all).
	 * - 3xx → compare Location with the control redirect of a random non-existing path:
	 *   if equal → catch-all (free); if different → specific redirect (occupied).
	 * - 404/410 → free.
	 * - 401/403/406/429 or 5xx → occupied, unless a random path is blocked too (server-wide rule).
	 * - Loopback requests failing → free.
	 *
	 * @param string $slug Sanitized slug.
	 *
	 * @return array Empty if the slug is free.
	 */
	private static function probe( string $slug ): array {
		$response = self::request( home_url( ltrim( $slug, '/' ) ) );

		if ( null === $response ) {
			return [];
		}

		$code     = (int) wp_remote_retrieve_response_code( $response );
		$occupied = self::conflict( 0, $slug, 'custom endpoint' );

		$is_success  = 200 === $code;
		$is_redirect = $code >= 300 && $code < 400;
		$is_blocked  = in_array( $code, [ 401, 403, 406, 429 ], true ) || $code >= 500;

		if ( ! $is_success && ! $is_redirect && ! $is_blocked ) {
			// 404/410 or other non-success, non-redirect codes → free.
			return [];
		}

		$location = $is_redirect ? self::get_location( $response ) : '';

		// 3xx without Location → specific handler.
		if ( $is_redirect && '' === $location ) {
			return $occupied;
		}

		// Build the control probe at the same path prefix as the slug so that prefix-based handlers
		// (e.g. AAWP's /link/* endpoint) respond the same way for the control request as for the slug.
		$slug_prefix = ( false !== strrpos( $slug, '/' ) ) ? substr( $slug, 0, strrpos( $slug, '/' ) + 1 ) : '';
		$control     = self::request( home_url( $slug_prefix . '__cw_probe__' . wp_rand( 100000, 999999 ) . '__' ) );

		if ( null === $control ) {
			// Loopback unreliable — treat as free.
			return [];
		}

		$control_code = (int) wp_remote_retrieve_response_code( $control );

		if ( $is_success ) {
			// Some hosts return 200 for every URL (soft/theme 404): a catch-all → free.
			return 200 === $control_code ? [] : $occupied;
		}

		if ( $is_redirect ) {
			// The same random path redirecting to the same destination is a catch-all rule
			// (http→https, www→non-www, etc.) → free. Per-slug redirects (e.g. blog → blog/) differ → occupied.
			$control_location = self::get_location( $control );
			$is_catch_all     = $control_code >= 300 && $control_code < 400
				&& '' !== $control_location
				&& Helper::urls_effectively_equal( $location, $control_location );

			return $is_catch_all ? [] : $occupied;
		}

		// Could be a WAF/security plugin blocking all loopback requests: if a random path is blocked
		// too (not a plain 404/410), it's a server-wide rule → free.
		return ( $control_code >= 400 && ! in_array( $control_code, [ 404, 410 ], true ) ) ? [] : $occupied;
	}

	/**
	 * Loopback request without following redirects: HEAD, with GET as fallback when HEAD fails or
	 * isn't allowed (405).
	 *
	 * @param string $url URL.
	 *
	 * @return array|null Response, or null if the request failed.
	 */
	private static function request( string $url ): ?array {
		$args = [
			'timeout'     => 5,
			'redirection' => 0,
		];

		$response = wp_remote_head( $url, $args );

		if ( is_wp_error( $response ) ) {
			$response = wp_remote_get( $url, $args );

			if ( is_wp_error( $response ) ) {
				return null;
			}
		}

		if ( 405 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$response = wp_remote_get( $url, $args );

			if ( is_wp_error( $response ) ) {
				return null;
			}
		}

		return $response;
	}

	/**
	 * The Location header of a response.
	 *
	 * @param array $response Response.
	 *
	 * @return string
	 */
	private static function get_location( array $response ): string {
		$location = wp_remote_retrieve_header( $response, 'location' );

		if ( is_array( $location ) ) {
			$location = reset( $location );
		}

		return (string) $location;
	}

	/**
	 * Describe the item using a slug.
	 *
	 * @param int    $id    Item ID, 0 if it has none.
	 * @param string $title Item title.
	 * @param string $type  Item type.
	 *
	 * @return array
	 */
	private static function conflict( int $id, string $title, string $type ): array {
		return [
			'id'    => $id,
			'title' => esc_html( $title ),
			'type'  => esc_html( $type ),
		];
	}
}
