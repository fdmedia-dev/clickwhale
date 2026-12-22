<?php

namespace Clickwhale\Services;

use Clickwhale\Helpers\{Categories_Helper, Helper, Slug_Helper};
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Create and update link categories.
 *
 * Shared by the category edit screen and the abilities. Like links, `title` and `description` are
 * stored slashed, the way the edit screen has always stored them.
 *
 * @since 2.9.0
 */
class Categories_Service {

	/**
	 * Fields a caller can set (unslashed).
	 */
	const FIELDS = [ 'title', 'slug', 'description' ];

	/**
	 * Default values of a new category.
	 *
	 * @return array
	 */
	public static function get_defaults(): array {
		return [
			'id'          => 0,
			'title'       => '',
			'slug'        => '',
			'description' => '',
		];
	}

	/**
	 * Create a category, or update one when an ID is passed.
	 *
	 * Without a slug, the slug is generated from the title.
	 *
	 * @param array $data Field values, see FIELDS.
	 * @param int   $id   Category ID to update, 0 to create.
	 *
	 * @return array|WP_Error The saved category row, or an error.
	 */
	public static function save( array $data, int $id = 0 ) {
		$current = self::get_defaults();

		if ( $id ) {
			$existing = Categories_Helper::get_by_id( $id );

			if ( empty( $existing ) ) {
				return new WP_Error( 'clickwhale_category_not_found', __( 'The requested ClickWhale category was not found.', 'clickwhale' ), [ 'status' => 404 ] );
			}

			$current                = $existing;
			$current['title']       = wp_unslash( (string) $existing['title'] );
			$current['description'] = wp_unslash( (string) $existing['description'] );
		} elseif ( Categories_Helper::is_limit() ) {
			return new WP_Error( 'clickwhale_category_limit', Categories_Helper::get_limitation_notice(), [ 'status' => 403 ] );
		}

		$data  = array_intersect_key( $data, array_flip( self::FIELDS ) );
		$title = sanitize_text_field( (string) ( $data['title'] ?? $current['title'] ) );

		if ( '' === $title ) {
			return new WP_Error( 'clickwhale_category_title_required', __( 'Please enter a title.', 'clickwhale' ), [ 'status' => 400 ] );
		}

		$slug = isset( $data['slug'] ) && '' !== trim( (string) $data['slug'] )
			? sanitize_title( (string) $data['slug'] )
			: ( $id ? (string) $current['slug'] : sanitize_title( $title ) );

		if ( '' === $slug ) {
			return new WP_Error( 'clickwhale_category_invalid_slug', __( 'Please enter a valid slug.', 'clickwhale' ), [ 'status' => 400 ] );
		}

		$conflict = Slug_Helper::find_conflict( 'category', $slug, $id );

		if ( ! empty( $conflict ) ) {
			return new WP_Error(
				'clickwhale_category_slug_exists',
				sprintf(
					/* translators: 1: slug, 2: title of the category using it */
					__( 'The slug "%1$s" is already used by the category "%2$s". Please use another slug.', 'clickwhale' ),
					$slug,
					wp_specialchars_decode( $conflict['title'], ENT_QUOTES )
				),
				[
					'status'   => 409,
					'conflict' => $conflict,
				]
			);
		}

		$item = [
			'title'       => wp_slash( $title ),
			'slug'        => $slug,
			'description' => wp_slash( sanitize_textarea_field( (string) ( $data['description'] ?? $current['description'] ) ) ),
		];

		global $wpdb;
		$table = Helper::get_db_table_name( 'categories' );

		if ( $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->update( $table, $item, [ 'id' => $id ] );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$result = $wpdb->insert( $table, $item );
			$id     = (int) $wpdb->insert_id;
		}

		if ( false === $result || ! $id ) {
			return new WP_Error( 'clickwhale_category_not_saved', __( 'There was an error saving the ClickWhale category.', 'clickwhale' ), [ 'status' => 500 ] );
		}

		return Categories_Helper::get_by_id( $id );
	}

	/**
	 * All categories with the number of links in each.
	 *
	 * @return array[] Category rows with a `link_count` column, ordered by title.
	 */
	public static function get_all_with_link_counts(): array {
		global $wpdb;
		$categories = Helper::get_db_table_name( 'categories' );
		$links      = Helper::get_db_table_name( 'links' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (array) $wpdb->get_results(
			"SELECT c.*, COUNT(l.id) AS link_count
			FROM {$categories} c
			LEFT JOIN {$links} l ON FIND_IN_SET(c.id, l.categories)
			GROUP BY c.id
			ORDER BY c.title ASC",
			ARRAY_A
		);
		// phpcs:enable
	}
}
