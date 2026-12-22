<?php

namespace Clickwhale\Services;

use Clickwhale\Helpers\{Helper, Links_Helper, Smart_Displays_Helper};
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Create, update and delete Smart Displays.
 *
 * Shared by the Smart Display edit screen, its list table, the Minn Admin integration and the abilities.
 * The edit screen adds the Amazon (AMZ Connect) handling on top; callers of save() can't change it, and
 * the content an active integration fills in stays as it is unless a field is passed.
 *
 * @since 2.9.0
 */
class Smart_Displays_Service {

	/**
	 * Fields a caller of save() can set (unslashed).
	 *
	 * `button_text`, `price` and `is_title_linked` are stored in the `options` column.
	 */
	const FIELDS = [
		'name',
		'title',
		'description',
		'image',
		'link_id',
		'button_text',
		'price',
		'is_title_linked',
	];

	/**
	 * Default values of a new Smart Display.
	 *
	 * Filtered by `clickwhale_smart_display_defaults` where the edit screen uses them.
	 *
	 * @return array
	 */
	public static function get_defaults(): array {
		$smart_displays_options  = get_option( 'clickwhale_smart_displays_options' );
		$plugin_defaults         = clickwhale()->settings->default_options();
		$smart_displays_defaults = $plugin_defaults['smart_displays']['options'];

		return [
			'id'          => 0,
			'name'        => '',
			'title'       => '',
			'image'       => 0,
			'link_id'     => '',
			'description' => '',
			'disclosure'  => esc_textarea( wp_unslash( $smart_displays_options['disclosure'] ?? $smart_displays_defaults['disclosure'] ) ),
			'options'     => [
				'is_title_linked' => 0,
				'primary'         => [
					'text' => '',
				],
			],
			'created_at'  => '',
		];
	}

	/**
	 * Sanitize the content columns: name, title and description.
	 *
	 * @param array $item Unslashed values. Missing keys are left out.
	 *
	 * @return array
	 */
	public static function sanitize_content( array $item ): array {
		foreach ( [ 'name', 'title' ] as $key ) {
			if ( array_key_exists( $key, $item ) ) {
				$item[ $key ] = sanitize_text_field( (string) $item[ $key ] );
			}
		}

		if ( array_key_exists( 'description', $item ) ) {
			$description         = html_entity_decode( (string) $item['description'], ENT_QUOTES, 'UTF-8' );
			$item['description'] = wp_kses_post( $description );
		}

		return $item;
	}

	/**
	 * Sanitize the values in the `options` column that both the edit screen and save() write.
	 *
	 * @param array $options Unslashed options.
	 *
	 * @return array
	 */
	public static function sanitize_options( array $options ): array {
		if ( isset( $options['primary']['text'] ) ) {
			$options['primary']['text'] = sanitize_text_field( (string) $options['primary']['text'] );
		}

		$options['is_title_linked'] = ! empty( $options['is_title_linked'] ) ? 1 : 0;

		if ( isset( $options['price'] ) ) {
			$options['price'] = sanitize_text_field( (string) $options['price'] );
		}

		foreach ( [ 'image_url', 'link_url' ] as $key ) {
			if ( isset( $options[ $key ] ) ) {
				$options[ $key ] = esc_url_raw( (string) $options[ $key ] );
			}
		}

		return $options;
	}

	/**
	 * Create a Smart Display, or update one when an ID is passed. Only the passed fields change.
	 *
	 * @param array $data Field values, see FIELDS.
	 * @param int   $id   Smart Display ID to update, 0 to create.
	 *
	 * @return array|WP_Error The saved Smart Display row, or an error.
	 */
	public static function save( array $data, int $id = 0 ) {
		if ( $id ) {
			$current = Smart_Displays_Helper::get_by_id( $id );

			if ( empty( $current ) ) {
				return self::not_found();
			}
		} else {
			if ( Smart_Displays_Helper::is_limit() ) {
				return new WP_Error( 'clickwhale_smart_display_limit', Smart_Displays_Helper::get_limitation_notice(), [ 'status' => 403 ] );
			}

			$current = self::get_defaults();
		}

		$data    = array_intersect_key( $data, array_flip( self::FIELDS ) );
		$options = maybe_unserialize( $current['options'] ?? [] );
		$options = is_array( $options ) ? $options : [];
		$item    = self::sanitize_content( array_intersect_key( $data, array_flip( [ 'name', 'title', 'description' ] ) ) );
		$title   = $item['title'] ?? (string) $current['title'];

		// Existing displays without a title are inactive; other fields can still be changed on them.
		if ( '' === $title && ( ! $id || array_key_exists( 'title', $item ) ) ) {
			return new WP_Error( 'clickwhale_smart_display_title_required', __( 'Please enter a title.', 'clickwhale' ), [ 'status' => 400 ] );
		}

		// The daily Amazon refresh overwrites title and description unless they are overridden, the
		// same flags the "override" checkboxes of the edit screen set, and always overwrites the price.
		$amazon = $id ? Smart_Displays_Helper::get_integration_data( $id, 'amz_connect' ) : [];

		if ( ! empty( $amazon['is_active'] ) ) {
			if ( array_key_exists( 'price', $data ) ) {
				return new WP_Error( 'clickwhale_smart_display_price_from_amazon', __( 'The price of this Smart Display comes from Amazon and is updated daily, so it cannot be changed.', 'clickwhale' ), [ 'status' => 400 ] );
			}

			foreach ( [ 'title', 'description' ] as $field ) {
				if ( array_key_exists( $field, $item ) ) {
					$options['override'][ $field ] = true;
				}
			}
		}

		if ( array_key_exists( 'link_id', $data ) ) {
			$item['link_id'] = absint( $data['link_id'] );

			if ( $item['link_id'] && empty( Links_Helper::get_by_id( $item['link_id'] ) ) ) {
				return Links_Service::not_found();
			}
		}

		if ( array_key_exists( 'image', $data ) ) {
			$item['image'] = absint( $data['image'] );

			if ( $item['image'] && ! wp_attachment_is_image( $item['image'] ) ) {
				return new WP_Error( 'clickwhale_smart_display_invalid_image', __( 'The image must be the ID of an image in the media library.', 'clickwhale' ), [ 'status' => 400 ] );
			}
		}

		if ( array_key_exists( 'button_text', $data ) ) {
			$options['primary']         = is_array( $options['primary'] ?? null ) ? $options['primary'] : [];
			$options['primary']['text'] = $data['button_text'];
		}

		if ( array_key_exists( 'price', $data ) ) {
			$options['price'] = $data['price'];
		}

		if ( array_key_exists( 'is_title_linked', $data ) ) {
			$options['is_title_linked'] = $data['is_title_linked'];
		}

		$item['options'] = maybe_serialize( self::sanitize_options( $options ) );

		if ( ! $id ) {
			$item += [
				'name'        => '',
				'title'       => $title,
				'description' => '',
				'image'       => 0,
				'link_id'     => 0,
			];
		}

		return self::write( $item, $id );
	}

	/**
	 * Insert or update a Smart Display row.
	 *
	 * @param array $item Sanitized columns. `options` must already be serialized.
	 * @param int   $id   Smart Display ID to update, 0 to insert.
	 *
	 * @return array|WP_Error The saved row, or an error.
	 */
	public static function write( array $item, int $id = 0 ) {
		unset( $item['id'] );

		/**
		 * Filters the Smart Display columns before they are saved.
		 *
		 * @param array $item Columns to write.
		 */
		$item = apply_filters( 'clickwhale_smart_display_data_before_save', $item );
		unset( $item['id'] );

		global $wpdb;
		$table = Helper::get_db_table_name( 'smart_displays' );

		if ( $id && Smart_Displays_Helper::get_by_id( $id ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->update( $table, $item, [ 'id' => $id ] );
		} else {
			if ( empty( $item['created_at'] ) ) {
				$item['created_at'] = current_time( 'mysql' );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$result = $wpdb->insert( $table, $item );
			$id     = (int) $wpdb->insert_id;
		}

		if ( false === $result || ! $id ) {
			return new WP_Error( 'clickwhale_smart_display_not_saved', __( 'There was an error saving the Smart Display.', 'clickwhale' ), [ 'status' => 500 ] );
		}

		return Smart_Displays_Helper::get_by_id( $id );
	}

	/**
	 * Search, filter and paginate Smart Displays, newest first.
	 *
	 * @param array $args {
	 *     Query arguments.
	 *
	 *     @type string $search   Searched in name and title.
	 *     @type int    $link_id  Only Smart Displays that use this link.
	 *     @type int    $page     Page number. Default 1.
	 *     @type int    $per_page Items per page. Default 20.
	 * }
	 *
	 * @return array{items: array[], total: int}
	 */
	public static function query( array $args ): array {
		global $wpdb;
		$table    = Helper::get_db_table_name( 'smart_displays' );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$where    = [ '1=1' ];
		$params   = [];
		$search   = trim( (string) ( $args['search'] ?? '' ) );

		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(name LIKE %s OR title LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		if ( ! empty( $args['link_id'] ) ) {
			$where[]  = 'link_id = %d';
			$params[] = (int) $args['link_id'];
		}

		$where = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
		$total     = (int) $wpdb->get_var( $params ? $wpdb->prepare( $count_sql, ...$params ) : $count_sql );
		$items     = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d",
				...array_merge( $params, [ $per_page, ( $page - 1 ) * $per_page ] )
			),
			ARRAY_A
		);
		// phpcs:enable

		return [
			'items' => (array) $items,
			'total' => $total,
		];
	}

	/**
	 * Delete Smart Displays and their integration data.
	 *
	 * @param int[] $ids Smart Display IDs.
	 *
	 * @return int Number of deleted Smart Displays.
	 */
	public static function delete( array $ids ): int {
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );

		if ( empty( $ids ) ) {
			return 0;
		}

		global $wpdb;
		$table        = Helper::get_db_table_name( 'smart_displays' );
		$data_table   = Helper::get_db_table_name( 'smart_display_data' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ($placeholders)", ...$ids ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$data_table} WHERE smart_display_id IN ($placeholders)", ...$ids ) );
		// phpcs:enable

		return (int) $result;
	}

	/**
	 * Error for a missing item.
	 *
	 * @return WP_Error
	 */
	public static function not_found(): WP_Error {
		return new WP_Error( 'clickwhale_smart_display_not_found', __( 'The requested Smart Display was not found.', 'clickwhale' ), [ 'status' => 404 ] );
	}
}
