<?php

namespace Clickwhale\Abilities;

use Clickwhale\Helpers\Smart_Displays_Helper;
use Clickwhale\Services\{Smart_Displays_Service, Stats_Service};
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Smart Display abilities: list, get, create, update, delete.
 *
 * Smart Displays are product boxes that promote one ClickWhale link. The abilities return the shortcode
 * and block markup; placing them into a post is left to the agent's WordPress tools.
 *
 * @since 2.9.0
 */
class Smart_Display_Abilities {

	/**
	 * Ability definitions.
	 *
	 * @return array Ability arguments keyed by name.
	 */
	public function get_abilities(): array {
		$fields = Schema::smart_display_fields_input();
		$id     = [
			'id' => [
				'type'    => 'integer',
				'minimum' => 1,
			],
		];

		return [
			'list-smart-displays'  => [
				'label'            => __( 'List ClickWhale Smart Displays', 'clickwhale' ),
				'description'      => __( 'Lists Smart Displays (product boxes that promote a ClickWhale link) with their link, shortcode, block markup and the clicks of their link. Also returns how many Smart Displays can be created.', 'clickwhale' ),
				'input_schema'     => [
					'type'                 => 'object',
					'default'              => [],
					'properties'           => array_merge(
						[
							'search'  => [
								'type'        => 'string',
								'description' => __( 'Searched in name and title.', 'clickwhale' ),
							],
							'link_id' => [
								'type'        => 'integer',
								'minimum'     => 1,
								'description' => __( 'Only Smart Displays that use this link.', 'clickwhale' ),
							],
						],
						Schema::pagination_input(),
						Schema::period_input()
					),
					'additionalProperties' => false,
				],
				'output_schema'    => Schema::list_output(
					Schema::smart_display_output(),
					[
						'period' => Schema::period_output(),
						'limit'  => [
							'type'        => 'integer',
							'description' => __( 'Maximum number of Smart Displays.', 'clickwhale' ),
						],
					]
				),
				'execute_callback' => [ $this, 'list_smart_displays' ],
				'meta'             => Abilities::readonly(),
			],
			'get-smart-display'    => [
				'label'            => __( 'Get a ClickWhale Smart Display', 'clickwhale' ),
				'description'      => __( 'Gets one Smart Display with its link, shortcode, block markup and the clicks of its link.', 'clickwhale' ),
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => array_merge( $id, Schema::period_input() ),
					'required'             => [ 'id' ],
					'additionalProperties' => false,
				],
				'output_schema'    => [
					'type'       => 'object',
					'properties' => [
						'smart_display' => Schema::smart_display_output(),
						'period'        => Schema::period_output(),
					],
				],
				'execute_callback' => [ $this, 'get_smart_display' ],
				'meta'             => Abilities::readonly(),
			],
			'create-smart-display' => [
				'label'            => __( 'Create a ClickWhale Smart Display', 'clickwhale' ),
				'description'      => __( 'Creates a Smart Display (product box) for a ClickWhale link. Returns its shortcode and block markup; to show it, insert one of them into a post with your WordPress tools. The number of Smart Displays is limited, see clickwhale/list-smart-displays.', 'clickwhale' ),
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => $fields,
					'required'             => [ 'title' ],
					'additionalProperties' => false,
				],
				'output_schema'    => Schema::smart_display_output(),
				'execute_callback' => [ $this, 'create_smart_display' ],
				'meta'             => Abilities::creates(),
			],
			'update-smart-display' => [
				'label'            => __( 'Update a ClickWhale Smart Display', 'clickwhale' ),
				'description'      => __( 'Changes a Smart Display. Only the passed fields change. Posts that show it update automatically. For Smart Displays filled from Amazon ("amazon": true), a changed title or description is kept from then on instead of being refreshed from Amazon, and the price cannot be changed.', 'clickwhale' ),
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => array_merge( $id, $fields ),
					'required'             => [ 'id' ],
					'additionalProperties' => false,
				],
				'output_schema'    => Schema::smart_display_output(),
				'execute_callback' => [ $this, 'update_smart_display' ],
				'meta'             => Abilities::updates(),
			],
			'delete-smart-display' => [
				'label'            => __( 'Delete a ClickWhale Smart Display', 'clickwhale' ),
				'description'      => __( 'Permanently deletes a Smart Display. Posts that contain its shortcode or block show nothing in its place. The link it promotes is kept.', 'clickwhale' ),
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => $id,
					'required'             => [ 'id' ],
					'additionalProperties' => false,
				],
				'output_schema'    => Schema::deleted_output(),
				'execute_callback' => [ $this, 'delete_smart_display' ],
				'meta'             => Abilities::deletes(),
			],
		];
	}

	/**
	 * List Smart Displays.
	 *
	 * @param array $input Input.
	 *
	 * @return array|WP_Error
	 */
	public function list_smart_displays( array $input = [] ) {
		$period = Stats_Service::resolve_period( $input );

		if ( is_wp_error( $period ) ) {
			return $period;
		}

		$per_page = (int) ( $input['per_page'] ?? 20 );
		$page     = (int) ( $input['page'] ?? 1 );
		$result   = Smart_Displays_Service::query(
			[
				'search'   => $input['search'] ?? '',
				'link_id'  => $input['link_id'] ?? 0,
				'page'     => $page,
				'per_page' => $per_page,
			]
		);
		$clicks   = Stats_Service::get_link_clicks( wp_list_pluck( $result['items'], 'link_id' ), $period );
		$items    = [];

		foreach ( $result['items'] as $row ) {
			$items[] = Formatter::smart_display( $row, $clicks[ (int) $row['link_id'] ] ?? [] );
		}

		return [
			'items'       => $items,
			'total'       => $result['total'],
			'total_pages' => (int) ceil( $result['total'] / max( 1, $per_page ) ),
			'page'        => $page,
			'period'      => Formatter::period( $period ),
			'limit'       => Smart_Displays_Helper::get_limit(),
		];
	}

	/**
	 * Get a Smart Display.
	 *
	 * @param array $input Input.
	 *
	 * @return array|WP_Error
	 */
	public function get_smart_display( array $input ) {
		$row = Smart_Displays_Helper::get_by_id( (int) $input['id'] );

		if ( empty( $row ) ) {
			return Smart_Displays_Service::not_found();
		}

		$period = Stats_Service::resolve_period( $input );

		if ( is_wp_error( $period ) ) {
			return $period;
		}

		return [
			'smart_display' => $this->format( $row, $period ),
			'period'        => Formatter::period( $period ),
		];
	}

	/**
	 * Create a Smart Display.
	 *
	 * @param array $input Input.
	 *
	 * @return array|WP_Error
	 */
	public function create_smart_display( array $input ) {
		$row = Smart_Displays_Service::save( $input );

		return is_wp_error( $row ) ? $row : $this->format( $row );
	}

	/**
	 * Update a Smart Display.
	 *
	 * @param array $input Input.
	 *
	 * @return array|WP_Error
	 */
	public function update_smart_display( array $input ) {
		$id = (int) $input['id'];
		unset( $input['id'] );

		$row = Smart_Displays_Service::save( $input, $id );

		return is_wp_error( $row ) ? $row : $this->format( $row );
	}

	/**
	 * Delete a Smart Display.
	 *
	 * @param array $input Input.
	 *
	 * @return array|WP_Error
	 */
	public function delete_smart_display( array $input ) {
		$id = (int) $input['id'];

		if ( empty( Smart_Displays_Helper::get_by_id( $id ) ) ) {
			return Smart_Displays_Service::not_found();
		}

		return [
			'deleted' => Smart_Displays_Service::delete( [ $id ] ) > 0,
			'id'      => $id,
		];
	}

	/**
	 * Format an item with its click counts.
	 *
	 * @param array      $row    Smart Display row.
	 * @param array|null $period Period, defaults to the last 30 days.
	 *
	 * @return array
	 */
	private function format( array $row, ?array $period = null ): array {
		$period  = $period ?? Stats_Service::resolve_period( [] );
		$link_id = (int) $row['link_id'];
		$clicks  = $link_id ? Stats_Service::get_link_clicks( [ $link_id ], $period ) : [];

		return Formatter::smart_display( $row, $clicks[ $link_id ] ?? [] );
	}
}
