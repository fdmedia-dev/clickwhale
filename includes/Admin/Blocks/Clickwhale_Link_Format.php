<?php

namespace Clickwhale\Admin\Blocks;

use Clickwhale\Helpers\Helper;
use Clickwhale\Helpers\Links_Helper;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block editor toolbar button that turns selected text into a ClickWhale link (#468).
 *
 * The button searches existing links, or creates a new one through the Quick Add
 * route (Clickwhale_Dashboard_Widget::quick_add()) and inserts it.
 *
 * @since 2.9.0
 */
class Clickwhale_Link_Format {

	/**
	 * Maximum number of links returned by a search.
	 */
	const SEARCH_LIMIT = 20;

	/**
	 * Load the toolbar script in the block editor for users who can manage links.
	 *
	 * @return void
	 */
	public function enqueue_block_editor_assets() {
		if ( ! clickwhale()->user->is_current_user_role_access_granted() ) {
			return;
		}

		$handle = 'clickwhale-link-format';

		wp_enqueue_script(
			$handle,
			CLICKWHALE_ADMIN_ASSETS_DIR . '/js/blocks/cw-link-format.js',
			[ 'wp-rich-text', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-element', 'wp-i18n', 'wp-api-fetch' ],
			CLICKWHALE_VERSION,
			true
		);

		wp_localize_script(
			$handle,
			'clickwhaleLinkFormat',
			[
				'homeUrl'    => trailingslashit( home_url() ),
				'iconUrl'    => CLICKWHALE_ADMIN_ASSETS_DIR . '/images/whale.svg',
				'slugPrefix' => $this->get_slug_prefix(),
				'nofollow'   => (bool) Helper::get_clickwhale_option( 'link_manager', 'nofollow' ),
				'sponsored'  => (bool) Helper::get_clickwhale_option( 'link_manager', 'sponsored' ),
				'newTab'     => 'self' !== $this->get_default_target(),
			]
		);

		wp_set_script_translations( $handle, 'clickwhale' );

		wp_register_style( $handle, false, [], CLICKWHALE_VERSION );
		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, $this->get_styles() );
	}

	/**
	 * Popover styles. The popover renders outside the editor canvas, so they load with the editor.
	 *
	 * @return string
	 */
	private function get_styles(): string {
		return '.clickwhale-link-format__body{width:320px;max-width:100%;padding:12px;box-sizing:border-box}'
			. '.clickwhale-link-format__body .components-base-control{margin-bottom:12px}'
			. '.clickwhale-link-format__results{margin:0 0 12px;padding:0;list-style:none;max-height:240px;overflow-y:auto}'
			. '.clickwhale-link-format__results li{margin:0}'
			. '.clickwhale-link-format__result.components-button{display:flex;flex-direction:column;align-items:flex-start;width:100%;height:auto;padding:6px 8px;text-align:left;white-space:normal}'
			. '.clickwhale-link-format__result span{color:#757575;font-size:12px;word-break:break-all}'
			. '.clickwhale-link-format__status{margin:0 0 12px;color:#757575}'
			. '.clickwhale-link-format__new.components-button{width:100%;justify-content:center}'
			. '.clickwhale-link-format__actions{display:flex;justify-content:space-between;gap:8px}';
	}

	/**
	 * Register the search route the toolbar popover uses.
	 *
	 * @return void
	 */
	public function register_route() {
		register_rest_route(
			'clickwhale/v1',
			'/link-search',
			[
				'methods'             => 'GET',
				'permission_callback' => function () {
					return clickwhale()->user->is_current_user_role_access_granted();
				},
				'callback'            => [ $this, 'search' ],
				'args'                => [
					'search' => [
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			]
		);
	}

	/**
	 * Search links by title, slug or target URL. Without a search term, return the newest links.
	 *
	 * @param WP_REST_Request $request Request with an optional `search` param.
	 * @return WP_REST_Response
	 */
	public function search( WP_REST_Request $request ) {
		global $wpdb;

		$table  = Helper::get_db_table_name( 'links' );
		$search = trim( (string) $request['search'] );

		if ( '' === $search ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", self::SEARCH_LIMIT ), ARRAY_A );
		} else {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT * FROM {$table} WHERE title LIKE %s OR slug LIKE %s OR url LIKE %s ORDER BY id DESC LIMIT %d",
					$like,
					$like,
					$like,
					self::SEARCH_LIMIT
				),
				ARRAY_A
			);
		}

		return rest_ensure_response( array_map( [ $this, 'prepare_link' ], (array) $rows ) );
	}

	/**
	 * Link data the popover needs to insert a link.
	 *
	 * @param array $link Link row.
	 * @return array
	 */
	public function prepare_link( array $link ): array {
		$target = in_array( $link['link_target'] ?? '', [ 'blank', 'self' ], true )
			? $link['link_target']
			: $this->get_default_target();

		return [
			'id'        => (int) $link['id'],
			'title'     => (string) $link['title'],
			'slug'      => (string) $link['slug'],
			'targetUrl' => (string) $link['url'],
			'url'       => home_url( Links_Helper::sanitize_slug( (string) $link['slug'] ) ),
			'newTab'    => 'blank' === $target,
			'nofollow'  => ! empty( $link['nofollow'] ),
			'sponsored' => ! empty( $link['sponsored'] ),
		];
	}

	/**
	 * Default link target from the Link Manager settings (`blank` or `self`).
	 *
	 * @return string
	 */
	private function get_default_target(): string {
		$target = Helper::get_clickwhale_option( 'link_manager', 'link_target' );

		return 'self' === $target ? 'self' : 'blank';
	}

	/**
	 * Link Prefix setting with a trailing slash, or '' when not set.
	 *
	 * @return string
	 */
	private function get_slug_prefix(): string {
		$prefix = Links_Helper::sanitize_slug( (string) Helper::get_clickwhale_option( 'link_manager', 'slug' ) );

		return '' === $prefix ? '' : $prefix . '/';
	}
}
