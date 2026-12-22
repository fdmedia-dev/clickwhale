<?php

namespace Clickwhale\Abilities;

use Clickwhale\Helpers\Categories_Helper;
use Clickwhale\Services\Categories_Service;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Category abilities: list and create.
 *
 * @since 2.9.0
 */
class Category_Abilities {

	/**
	 * Ability definitions.
	 *
	 * @return array Ability arguments keyed by name.
	 */
	public function get_abilities(): array {
		return [
			'list-categories' => [
				'label'            => __( 'List ClickWhale categories', 'clickwhale' ),
				'description'      => __( 'Lists all ClickWhale link categories with the number of links in each, and how many more categories can be created.', 'clickwhale' ),
				'input_schema'     => [
					'type'                 => 'object',
					'default'              => [],
					'additionalProperties' => false,
				],
				'output_schema'    => [
					'type'       => 'object',
					'properties' => [
						'items' => [
							'type'  => 'array',
							'items' => Schema::category_output(),
						],
						'total' => [ 'type' => 'integer' ],
						'limit' => [
							'type'        => 'integer',
							'description' => __( 'Maximum number of categories.', 'clickwhale' ),
						],
					],
				],
				'execute_callback' => [ $this, 'list_categories' ],
				'meta'             => Abilities::readonly(),
			],
			'create-category' => [
				'label'            => __( 'Create a ClickWhale category', 'clickwhale' ),
				'description'      => __( 'Creates a ClickWhale link category. Without a slug, one is generated from the title. List the categories first, the category may already exist.', 'clickwhale' ),
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => [
						'title'       => [
							'type'      => 'string',
							'minLength' => 1,
							'maxLength' => 255,
						],
						'slug'        => [
							'type'      => 'string',
							'maxLength' => 255,
						],
						'description' => [
							'type'      => 'string',
							'maxLength' => 255,
						],
					],
					'required'             => [ 'title' ],
					'additionalProperties' => false,
				],
				'output_schema'    => Schema::category_output(),
				'execute_callback' => [ $this, 'create_category' ],
				'meta'             => Abilities::creates(),
			],
		];
	}

	/**
	 * List categories.
	 *
	 * @return array
	 */
	public function list_categories(): array {
		$items = array_map( [ Formatter::class, 'category' ], Categories_Service::get_all_with_link_counts() );

		return [
			'items' => $items,
			'total' => count( $items ),
			'limit' => Categories_Helper::get_limit(),
		];
	}

	/**
	 * Create a category.
	 *
	 * @param array $input Input.
	 *
	 * @return array|WP_Error
	 */
	public function create_category( array $input ) {
		$category = Categories_Service::save( $input );

		return is_wp_error( $category ) ? $category : Formatter::category( $category );
	}
}
