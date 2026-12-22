<?php

namespace Clickwhale\Abilities;

use Clickwhale\Helpers\Links_Helper;
use Clickwhale\Services\Stats_Service;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * JSON schemas shared by the ClickWhale abilities.
 *
 * @since 2.9.0
 */
class Schema {

	/**
	 * Input properties that pick the stats period.
	 *
	 * @return array
	 */
	public static function period_input(): array {
		return [
			'days'      => [
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => Stats_Service::MAX_DAYS,
				'description' => __( 'Count clicks of the last N days (default 30). Ignored when date_from or date_to is set.', 'clickwhale' ),
			],
			'date_from' => [
				'type'        => 'string',
				'pattern'     => '^\d{4}-\d{2}-\d{2}$',
				'description' => __( 'First day of the stats period (YYYY-MM-DD, site timezone, included).', 'clickwhale' ),
			],
			'date_to'   => [
				'type'        => 'string',
				'pattern'     => '^\d{4}-\d{2}-\d{2}$',
				'description' => __( 'Last day of the stats period (YYYY-MM-DD, site timezone, included). Default today.', 'clickwhale' ),
			],
		];
	}

	/**
	 * Input properties for pagination.
	 *
	 * @param int $default_per_page Default page size.
	 * @param int $max_per_page     Maximum page size.
	 *
	 * @return array
	 */
	public static function pagination_input( int $default_per_page = 20, int $max_per_page = 100 ): array {
		return [
			'page'     => [
				'type'        => 'integer',
				'minimum'     => 1,
				'default'     => 1,
				'description' => __( 'Page number.', 'clickwhale' ),
			],
			'per_page' => [
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => $max_per_page,
				'default'     => $default_per_page,
				'description' => __( 'Items per page.', 'clickwhale' ),
			],
		];
	}

	/**
	 * Output schema of the stats period.
	 *
	 * @return array
	 */
	public static function period_output(): array {
		return [
			'type'        => 'object',
			'description' => __( 'The period the "period" click counts cover, in the site timezone. "from" is included, "to" is not.', 'clickwhale' ),
			'properties'  => [
				'from'     => [ 'type' => 'string' ],
				'to'       => [ 'type' => 'string' ],
				'timezone' => [ 'type' => 'string' ],
			],
		];
	}

	/**
	 * Output schema of click counts.
	 *
	 * @param string $description Description.
	 *
	 * @return array
	 */
	public static function clicks_output( string $description ): array {
		return [
			'type'        => 'object',
			'description' => $description,
			'properties'  => [
				'total'  => [
					'type'        => 'integer',
					'description' => __( 'All clicks ever recorded.', 'clickwhale' ),
				],
				'period' => [
					'type'        => 'integer',
					'description' => __( 'Clicks in the requested period.', 'clickwhale' ),
				],
			],
		];
	}

	/**
	 * Input properties of the link fields.
	 *
	 * @return array
	 */
	public static function link_fields_input(): array {
		return [
			'title'       => [
				'type'        => 'string',
				'minLength'   => 1,
				'maxLength'   => 255,
				'description' => __( 'Link title, only shown in the admin.', 'clickwhale' ),
			],
			'target_url'  => [
				'type'        => 'string',
				'minLength'   => 1,
				'maxLength'   => 1000,
				'description' => __( 'Where the link redirects to, e.g. the affiliate URL.', 'clickwhale' ),
			],
			'slug'        => [
				'type'        => 'string',
				'maxLength'   => 255,
				'description' => __( 'Path of the short link on this site, e.g. "go/kitchen-knife". Letters, numbers, "_" and "-", with "/" as separator. Must not be used by another link, page or post.', 'clickwhale' ),
			],
			'redirection' => [
				'type'        => 'integer',
				'enum'        => array_keys( Links_Helper::get_redirections() ),
				'description' => __( 'HTTP status code of the redirect. Defaults to the setting in ClickWhale.', 'clickwhale' ),
			],
			'link_target' => [
				'type'        => 'string',
				'enum'        => array_keys( Links_Helper::get_link_targets() ),
				'description' => __( 'Open the link in a new tab ("blank") or the same tab ("self"). Defaults to the setting in ClickWhale.', 'clickwhale' ),
			],
			'nofollow'    => [
				'type'        => 'boolean',
				'description' => __( 'Add rel="nofollow". Defaults to the setting in ClickWhale.', 'clickwhale' ),
			],
			'sponsored'   => [
				'type'        => 'boolean',
				'description' => __( 'Add rel="sponsored", recommended for affiliate links. Defaults to the setting in ClickWhale.', 'clickwhale' ),
			],
			'description' => [
				'type'        => 'string',
				'maxLength'   => 255,
				'description' => __( 'Internal note.', 'clickwhale' ),
			],
			'categories'  => [
				'type'        => 'array',
				'items'       => [
					'type'    => 'integer',
					'minimum' => 1,
				],
				'uniqueItems' => true,
				'description' => __( 'Category IDs (see clickwhale/list-categories). Replaces the current categories.', 'clickwhale' ),
			],
		];
	}

	/**
	 * Output schema of a link.
	 *
	 * @return array
	 */
	public static function link_output(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'id'          => [ 'type' => 'integer' ],
				'title'       => [ 'type' => 'string' ],
				'short_url'   => [
					'type'        => 'string',
					'description' => __( 'The tracked short link to place in content.', 'clickwhale' ),
				],
				'slug'        => [ 'type' => 'string' ],
				'target_url'  => [ 'type' => 'string' ],
				'redirection' => [ 'type' => 'integer' ],
				'link_target' => [ 'type' => 'string' ],
				'nofollow'    => [ 'type' => 'boolean' ],
				'sponsored'   => [ 'type' => 'boolean' ],
				'description' => [ 'type' => 'string' ],
				'categories'  => [
					'type'  => 'array',
					'items' => [
						'type'       => 'object',
						'properties' => [
							'id'    => [ 'type' => 'integer' ],
							'title' => [ 'type' => 'string' ],
						],
					],
				],
				'clicks'      => self::clicks_output( __( 'Clicks on this link.', 'clickwhale' ) ),
				'edit_url'    => [ 'type' => 'string' ],
				'created_at'  => [ 'type' => 'string' ],
				'updated_at'  => [ 'type' => 'string' ],
			],
		];
	}

	/**
	 * Output schema of a category.
	 *
	 * @return array
	 */
	public static function category_output(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'id'          => [ 'type' => 'integer' ],
				'title'       => [ 'type' => 'string' ],
				'slug'        => [ 'type' => 'string' ],
				'description' => [ 'type' => 'string' ],
				'link_count'  => [ 'type' => 'integer' ],
			],
		];
	}

	/**
	 * Input properties of the Smart Display fields.
	 *
	 * @return array
	 */
	public static function smart_display_fields_input(): array {
		return [
			'name'            => [
				'type'        => 'string',
				'maxLength'   => 255,
				'description' => __( 'Internal name, only shown in the admin.', 'clickwhale' ),
			],
			'title'           => [
				'type'        => 'string',
				'minLength'   => 1,
				'maxLength'   => 255,
				'description' => __( 'Headline shown in the box.', 'clickwhale' ),
			],
			'description'     => [
				'type'        => 'string',
				'description' => __( 'Text shown in the box. Basic HTML is allowed, e.g. <p>, <ul>, <strong>.', 'clickwhale' ),
			],
			'link_id'         => [
				'type'        => 'integer',
				'minimum'     => 0,
				'description' => __( 'ID of the ClickWhale link the button points to. 0 removes the link.', 'clickwhale' ),
			],
			'image'           => [
				'type'        => 'integer',
				'minimum'     => 0,
				'description' => __( 'Attachment ID of an image from the media library. 0 removes the image.', 'clickwhale' ),
			],
			'button_text'     => [
				'type'        => 'string',
				'maxLength'   => 255,
				'description' => __( 'Button label. Empty uses the default from the Smart Display settings.', 'clickwhale' ),
			],
			'price'           => [
				'type'        => 'string',
				'maxLength'   => 100,
				'description' => __( 'Price text shown in the box, e.g. "$49.99".', 'clickwhale' ),
			],
			'is_title_linked' => [
				'type'        => 'boolean',
				'description' => __( 'Link the title to the link, too.', 'clickwhale' ),
			],
		];
	}

	/**
	 * Output schema of a Smart Display.
	 *
	 * @return array
	 */
	public static function smart_display_output(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'id'              => [ 'type' => 'integer' ],
				'name'            => [ 'type' => 'string' ],
				'title'           => [ 'type' => 'string' ],
				'status'          => [
					'type'        => 'string',
					'enum'        => [ 'active', 'inactive' ],
					'description' => __( 'Smart Displays without a title are inactive and not shown.', 'clickwhale' ),
				],
				'description'     => [ 'type' => 'string' ],
				'image'           => [
					'type'       => [ 'object', 'null' ],
					'properties' => [
						'id'  => [ 'type' => 'integer' ],
						'url' => [ 'type' => 'string' ],
					],
				],
				'link'            => [
					'type'       => [ 'object', 'null' ],
					'properties' => [
						'id'         => [ 'type' => 'integer' ],
						'title'      => [ 'type' => 'string' ],
						'short_url'  => [ 'type' => 'string' ],
						'target_url' => [ 'type' => 'string' ],
					],
				],
				'button_text'     => [ 'type' => 'string' ],
				'price'           => [ 'type' => 'string' ],
				'is_title_linked' => [ 'type' => 'boolean' ],
				'amazon'          => [
					'type'        => 'boolean',
					'description' => __( 'Whether the content is filled from Amazon (AMZ Connect). That can only be changed in the admin.', 'clickwhale' ),
				],
				'shortcode'       => [
					'type'        => 'string',
					'description' => __( 'Shortcode to place the box in classic content.', 'clickwhale' ),
				],
				'block'           => [
					'type'        => 'string',
					'description' => __( 'Block markup to place the box in block editor content.', 'clickwhale' ),
				],
				'stats'           => self::clicks_output( __( 'Clicks of the linked link (Smart Displays have no tracking of their own yet), so they include clicks from anywhere else the link is used.', 'clickwhale' ) ),
				'edit_url'        => [ 'type' => 'string' ],
				'created_at'      => [ 'type' => 'string' ],
			],
		];
	}

	/**
	 * Output schema of a paginated list.
	 *
	 * @param array $item_schema Schema of one item.
	 * @param array $extra       Extra properties.
	 *
	 * @return array
	 */
	public static function list_output( array $item_schema, array $extra = [] ): array {
		return [
			'type'       => 'object',
			'properties' => array_merge(
				[
					'items'       => [
						'type'  => 'array',
						'items' => $item_schema,
					],
					'total'       => [ 'type' => 'integer' ],
					'total_pages' => [ 'type' => 'integer' ],
					'page'        => [ 'type' => 'integer' ],
				],
				$extra
			),
		];
	}

	/**
	 * Output schema of a delete.
	 *
	 * @return array
	 */
	public static function deleted_output(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'deleted' => [ 'type' => 'boolean' ],
				'id'      => [ 'type' => 'integer' ],
			],
		];
	}
}
