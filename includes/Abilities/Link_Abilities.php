<?php

namespace Clickwhale\Abilities;

use Clickwhale\Helpers\Links_Helper;
use Clickwhale\Services\{Links_Service, Stats_Service};
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Link abilities: list, get, create, update, delete.
 *
 * @since 2.9.0
 */
class Link_Abilities {

	/**
	 * Ability definitions.
	 *
	 * @return array Ability arguments keyed by name.
	 */
	public function get_abilities(): array {
		$link_fields = Schema::link_fields_input();

		return [
			'list-links'  => [
				'label'            => __( 'List ClickWhale links', 'clickwhale' ),
				'description'      => __( 'Lists ClickWhale links (tracked short links that redirect to a target URL) with their click counts: all-time and in a period (default: last 30 days). Search, filter by category, sort (e.g. orderby "clicks_period" to find the most clicked links) and paginate.', 'clickwhale' ),
				'input_schema'     => [
					'type'                 => 'object',
					'default'              => [],
					'properties'           => array_merge(
						[
							'search'   => [
								'type'        => 'string',
								'description' => __( 'Searched in title, slug and target URL.', 'clickwhale' ),
							],
							'category' => [
								'type'        => 'integer',
								'minimum'     => 1,
								'description' => __( 'Only links in this category ID.', 'clickwhale' ),
							],
							'orderby'  => [
								'type'    => 'string',
								'enum'    => array_keys( Links_Service::ORDERBY ),
								'default' => 'id',
							],
							'order'    => [
								'type'    => 'string',
								'enum'    => [ 'asc', 'desc' ],
								'default' => 'desc',
							],
						],
						Schema::pagination_input(),
						Schema::period_input()
					),
					'additionalProperties' => false,
				],
				'output_schema'    => Schema::list_output( Schema::link_output(), [ 'period' => Schema::period_output() ] ),
				'execute_callback' => [ $this, 'list_links' ],
				'meta'             => Abilities::readonly(),
			],
			'get-link'    => [
				'label'            => __( 'Get a ClickWhale link', 'clickwhale' ),
				'description'      => __( 'Gets one ClickWhale link with its click counts, found by ID, slug or target URL. Look up the target URL before creating a link to avoid duplicates; "found" is false when no link matches.', 'clickwhale' ),
				'input_schema'     => [
					'type'                 => 'object',
					'default'              => [],
					'properties'           => array_merge(
						[
							'id'         => [
								'type'    => 'integer',
								'minimum' => 1,
							],
							'slug'       => [ 'type' => 'string' ],
							'target_url' => [ 'type' => 'string' ],
						],
						Schema::period_input()
					),
					'additionalProperties' => false,
				],
				'output_schema'    => [
					'type'       => 'object',
					'properties' => [
						'found'  => [ 'type' => 'boolean' ],
						'link'   => array_merge( Schema::link_output(), [ 'type' => [ 'object', 'null' ] ] ),
						'period' => Schema::period_output(),
					],
				],
				'execute_callback' => [ $this, 'get_link' ],
				'meta'             => Abilities::readonly(),
			],
			'create-link' => [
				'label'            => __( 'Create a ClickWhale link', 'clickwhale' ),
				'description'      => __( 'Creates a tracked short link that redirects to the target URL. Without a slug, one is generated from the title. Returns the link with its short_url, which is what you place in content. Check with clickwhale/get-link (target_url) first if the link may already exist.', 'clickwhale' ),
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => $link_fields,
					'required'             => [ 'title', 'target_url' ],
					'additionalProperties' => false,
				],
				'output_schema'    => Schema::link_output(),
				'execute_callback' => [ $this, 'create_link' ],
				'meta'             => Abilities::creates(),
			],
			'update-link' => [
				'label'            => __( 'Update a ClickWhale link', 'clickwhale' ),
				'description'      => __( 'Changes a ClickWhale link. Only the passed fields change. Changing the slug changes the short URL, so existing links to the old URL stop working.', 'clickwhale' ),
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => array_merge(
						[
							'id' => [
								'type'    => 'integer',
								'minimum' => 1,
							],
						],
						$link_fields
					),
					'required'             => [ 'id' ],
					'additionalProperties' => false,
				],
				'output_schema'    => Schema::link_output(),
				'execute_callback' => [ $this, 'update_link' ],
				'meta'             => Abilities::updates(),
			],
			'delete-link' => [
				'label'            => __( 'Delete a ClickWhale link', 'clickwhale' ),
				'description'      => __( 'Permanently deletes a ClickWhale link. Its short URL stops working everywhere it is used, and Smart Displays that use it lose their button. Recorded clicks are kept in the statistics.', 'clickwhale' ),
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => [
						'id' => [
							'type'    => 'integer',
							'minimum' => 1,
						],
					],
					'required'             => [ 'id' ],
					'additionalProperties' => false,
				],
				'output_schema'    => Schema::deleted_output(),
				'execute_callback' => [ $this, 'delete_link' ],
				'meta'             => Abilities::deletes(),
			],
		];
	}

	/**
	 * List links.
	 *
	 * @param array $input Input.
	 *
	 * @return array|WP_Error
	 */
	public function list_links( array $input = [] ) {
		$period = Stats_Service::resolve_period( $input );

		if ( is_wp_error( $period ) ) {
			return $period;
		}

		$per_page = (int) ( $input['per_page'] ?? 20 );
		$page     = (int) ( $input['page'] ?? 1 );
		$result   = Links_Service::query(
			[
				'search'   => $input['search'] ?? '',
				'category' => $input['category'] ?? 0,
				'orderby'  => $input['orderby'] ?? 'id',
				'order'    => $input['order'] ?? 'desc',
				'page'     => $page,
				'per_page' => $per_page,
			],
			$period
		);
		$titles   = Formatter::category_titles();
		$items    = [];

		foreach ( $result['items'] as $row ) {
			$items[] = Formatter::link(
				$row,
				[
					'total'  => $row['clicks_total'],
					'period' => $row['clicks_period'],
				],
				$titles
			);
		}

		return [
			'items'       => $items,
			'total'       => $result['total'],
			'total_pages' => (int) ceil( $result['total'] / max( 1, $per_page ) ),
			'page'        => $page,
			'period'      => Formatter::period( $period ),
		];
	}

	/**
	 * Get a link.
	 *
	 * @param array $input Input.
	 *
	 * @return array|WP_Error
	 */
	public function get_link( array $input ) {
		if ( ! empty( $input['id'] ) ) {
			$row = Links_Helper::get_by_id( (int) $input['id'] );
		} elseif ( isset( $input['slug'] ) && '' !== trim( $input['slug'] ) ) {
			$row = Links_Helper::get_by_slug( Links_Helper::sanitize_slug( $input['slug'] ) );
		} elseif ( isset( $input['target_url'] ) && '' !== trim( $input['target_url'] ) ) {
			$row = Links_Service::get_by_target_url( $input['target_url'] );
		} else {
			return new WP_Error( 'clickwhale_missing_identifier', __( 'Pass id, slug or target_url.', 'clickwhale' ), [ 'status' => 400 ] );
		}

		$period = Stats_Service::resolve_period( $input );

		if ( is_wp_error( $period ) ) {
			return $period;
		}

		return [
			'found'  => ! empty( $row ),
			'link'   => ! empty( $row ) ? $this->format( $row, $period ) : null,
			'period' => Formatter::period( $period ),
		];
	}

	/**
	 * Create a link.
	 *
	 * @param array $input Input.
	 *
	 * @return array|WP_Error
	 */
	public function create_link( array $input ) {
		$link = Links_Service::create( $this->to_fields( $input ), [ 'created_by_api' => true ] );

		return is_wp_error( $link ) ? $link : $this->format( $link );
	}

	/**
	 * Update a link.
	 *
	 * @param array $input Input.
	 *
	 * @return array|WP_Error
	 */
	public function update_link( array $input ) {
		$link = Links_Service::update( (int) $input['id'], $this->to_fields( $input ) );

		return is_wp_error( $link ) ? $link : $this->format( $link );
	}

	/**
	 * Delete a link.
	 *
	 * @param array $input Input.
	 *
	 * @return array|WP_Error
	 */
	public function delete_link( array $input ) {
		$id = (int) $input['id'];

		if ( empty( Links_Helper::get_by_id( $id ) ) ) {
			return Links_Service::not_found();
		}

		return [
			'deleted' => Links_Service::delete( [ $id ] ) > 0,
			'id'      => $id,
		];
	}

	/**
	 * Map ability input to service fields.
	 *
	 * @param array $input Input.
	 *
	 * @return array
	 */
	private function to_fields( array $input ): array {
		if ( array_key_exists( 'target_url', $input ) ) {
			$input['url'] = $input['target_url'];
		}

		return array_intersect_key( $input, array_flip( Links_Service::FIELDS ) );
	}

	/**
	 * Format an item with its click counts.
	 *
	 * @param array      $row    Link row.
	 * @param array|null $period Period, defaults to the last 30 days.
	 *
	 * @return array
	 */
	private function format( array $row, ?array $period = null ): array {
		$period = $period ?? Stats_Service::resolve_period( [] );
		$clicks = Stats_Service::get_link_clicks( [ (int) $row['id'] ], $period );

		return Formatter::link( $row, $clicks[ (int) $row['id'] ], Formatter::category_titles() );
	}
}
