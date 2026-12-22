<?php

namespace Clickwhale\Abilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers ClickWhale abilities with the WordPress Abilities API (WP 6.9+).
 *
 * MCP clients (Claude, ChatGPT, Cursor, ...) reach them through the official MCP Adapter plugin, which
 * exposes public abilities. Each ability is described in Link_Abilities, Category_Abilities and
 * Smart_Display_Abilities. The writes go through the same services the admin screens use.
 *
 * @since 2.9.0
 */
class Abilities {

	/**
	 * Ability category slug, also the ability name prefix.
	 */
	const CATEGORY = 'clickwhale';

	/**
	 * Hook into the Abilities API. Does nothing before WP 6.9.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		add_action( 'wp_abilities_api_categories_init', [ $this, 'register_category' ] );
		add_action( 'wp_abilities_api_init', [ $this, 'register_abilities' ] );
	}

	/**
	 * Register the ClickWhale ability category.
	 *
	 * @return void
	 */
	public function register_category(): void {
		wp_register_ability_category(
			self::CATEGORY,
			[
				'label'       => __( 'ClickWhale', 'clickwhale' ),
				'description' => __( 'Short links with click tracking, link categories and Smart Displays (product boxes) managed by ClickWhale.', 'clickwhale' ),
			]
		);
	}

	/**
	 * Register all ClickWhale abilities.
	 *
	 * @return void
	 */
	public function register_abilities(): void {
		$abilities = array_merge(
			( new Link_Abilities() )->get_abilities(),
			( new Category_Abilities() )->get_abilities(),
			( new Smart_Display_Abilities() )->get_abilities()
		);

		foreach ( $abilities as $name => $args ) {
			$args['category']            = self::CATEGORY;
			$args['permission_callback'] = [ self::class, 'current_user_can_manage' ];
			$args['meta']                = array_merge(
				[
					'show_in_rest' => true,
					// `public` is read by the MCP Adapter 0.6+, `mcp.public` by older versions.
					'public'       => true,
					'mcp'          => [ 'public' => true ],
				],
				$args['meta'] ?? []
			);

			/**
			 * Filters the arguments of a ClickWhale ability before it is registered.
			 *
			 * @param array  $args Ability arguments.
			 * @param string $name Ability name without the `clickwhale/` prefix.
			 */
			wp_register_ability( self::CATEGORY . '/' . $name, apply_filters( 'clickwhale_ability_args', $args, $name ) );
		}//end foreach
	}

	/**
	 * Same access check as the ClickWhale admin screens: administrators, plus the roles granted
	 * access under Settings → General.
	 *
	 * @return bool
	 */
	public static function current_user_can_manage(): bool {
		return clickwhale()->user->is_current_user_role_access_granted();
	}

	/**
	 * Annotations of abilities that only read.
	 *
	 * @return array
	 */
	public static function readonly(): array {
		return [
			'annotations' => [
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			],
		];
	}

	/**
	 * Annotations of abilities that create something.
	 *
	 * @return array
	 */
	public static function creates(): array {
		return [
			'annotations' => [
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => false,
			],
		];
	}

	/**
	 * Annotations of abilities that change something.
	 *
	 * @return array
	 */
	public static function updates(): array {
		return [
			'annotations' => [
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			],
		];
	}

	/**
	 * Annotations of abilities that delete something.
	 *
	 * @return array
	 */
	public static function deletes(): array {
		return [
			'annotations' => [
				'readonly'    => false,
				'destructive' => true,
				'idempotent'  => true,
			],
		];
	}
}
