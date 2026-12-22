<?php

namespace Clickwhale\Abilities;

use Clickwhale\Helpers\{Categories_Helper, Links_Helper, Smart_Displays_Helper};

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns database rows into the shapes the abilities return.
 *
 * @since 2.9.0
 */
class Formatter {

	/**
	 * Format a link.
	 *
	 * @param array              $row             Link row.
	 * @param array              $clicks          `total` and `period` click counts.
	 * @param array<int, string> $category_titles Category titles by ID, see category_titles().
	 *
	 * @return array
	 */
	public static function link( array $row, array $clicks, array $category_titles ): array {
		return [
			'id'          => (int) $row['id'],
			'title'       => wp_unslash( (string) $row['title'] ),
			'short_url'   => home_url( (string) $row['slug'] ),
			'slug'        => (string) $row['slug'],
			'target_url'  => (string) $row['url'],
			'redirection' => (int) $row['redirection'],
			'link_target' => (string) $row['link_target'],
			'nofollow'    => ! empty( $row['nofollow'] ),
			'sponsored'   => ! empty( $row['sponsored'] ),
			'description' => wp_unslash( (string) $row['description'] ),
			'categories'  => self::link_categories( (string) $row['categories'], $category_titles ),
			'clicks'      => [
				'total'  => (int) ( $clicks['total'] ?? 0 ),
				'period' => (int) ( $clicks['period'] ?? 0 ),
			],
			'edit_url'    => admin_url( 'admin.php?page=' . CLICKWHALE_SLUG . '-edit-link&id=' . (int) $row['id'] ),
			'created_at'  => (string) $row['created_at'],
			'updated_at'  => (string) $row['updated_at'],
		];
	}

	/**
	 * Format a category.
	 *
	 * @param array $row Category row, optionally with `link_count`.
	 *
	 * @return array
	 */
	public static function category( array $row ): array {
		return [
			'id'          => (int) $row['id'],
			'title'       => wp_unslash( (string) $row['title'] ),
			'slug'        => (string) $row['slug'],
			'description' => wp_unslash( (string) $row['description'] ),
			'link_count'  => (int) ( $row['link_count'] ?? 0 ),
		];
	}

	/**
	 * Format a Smart Display.
	 *
	 * @param array $row    Smart Display row.
	 * @param array $clicks `total` and `period` clicks of the linked link.
	 *
	 * @return array
	 */
	public static function smart_display( array $row, array $clicks ): array {
		$id      = (int) $row['id'];
		$options = maybe_unserialize( $row['options'] ?? '' );
		$options = is_array( $options ) ? $options : [];
		$image   = (int) $row['image'];
		$link    = ! empty( $row['link_id'] ) ? Links_Helper::get_by_id( (int) $row['link_id'] ) : [];
		$amazon  = Smart_Displays_Helper::get_integration_data( $id, 'amz_connect' );

		return [
			'id'              => $id,
			'name'            => wp_unslash( (string) $row['name'] ),
			'title'           => wp_unslash( (string) $row['title'] ),
			'status'          => '' !== (string) $row['title'] ? 'active' : 'inactive',
			'description'     => (string) $row['description'],
			'image'           => $image ? [
				'id'  => $image,
				'url' => (string) wp_get_attachment_image_url( $image, 'full' ),
			] : null,
			'link'            => ! empty( $link['id'] ) ? [
				'id'         => (int) $link['id'],
				'title'      => wp_unslash( (string) $link['title'] ),
				'short_url'  => home_url( (string) $link['slug'] ),
				'target_url' => (string) $link['url'],
			] : null,
			'button_text'     => (string) ( $options['primary']['text'] ?? '' ),
			'price'           => (string) ( $options['price'] ?? '' ),
			'is_title_linked' => ! empty( $options['is_title_linked'] ),
			'amazon'          => ! empty( $amazon['is_active'] ),
			'shortcode'       => Smart_Displays_Helper::get_shortcode( $id ),
			'block'           => sprintf( '<!-- wp:clickwhale/smart-display {"id":%d} /-->', $id ),
			'stats'           => [
				'total'  => (int) ( $clicks['total'] ?? 0 ),
				'period' => (int) ( $clicks['period'] ?? 0 ),
			],
			'edit_url'        => admin_url( 'admin.php?page=' . CLICKWHALE_SLUG . '-edit-smart-display&id=' . $id ),
			'created_at'      => (string) $row['created_at'],
		];
	}

	/**
	 * Format the stats period.
	 *
	 * @param array $period Period from Stats_Service::resolve_period().
	 *
	 * @return array
	 */
	public static function period( array $period ): array {
		return [
			'from'     => $period['from_local'],
			'to'       => $period['to_local'],
			'timezone' => $period['timezone'],
		];
	}

	/**
	 * Titles of all categories.
	 *
	 * @return array<int, string> Keyed by category ID.
	 */
	public static function category_titles(): array {
		$titles = [];

		foreach ( Categories_Helper::get_all( 'id' ) as $category ) {
			$titles[ (int) $category->id ] = wp_unslash( (string) $category->title );
		}

		return $titles;
	}

	/**
	 * The ID and title of each category of a link.
	 *
	 * @param string             $csv             Comma separated category IDs.
	 * @param array<int, string> $category_titles Category titles by ID.
	 *
	 * @return array[]
	 */
	private static function link_categories( string $csv, array $category_titles ): array {
		$result = [];

		foreach ( array_filter( array_map( 'intval', explode( ',', $csv ) ) ) as $id ) {
			if ( isset( $category_titles[ $id ] ) ) {
				$result[] = [
					'id'    => $id,
					'title' => $category_titles[ $id ],
				];
			}
		}

		return $result;
	}
}
