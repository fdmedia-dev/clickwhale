<?php

namespace Clickwhale\Services;

use Clickwhale\Helpers\{Categories_Helper, Helper, Links_Helper, Slug_Helper};
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Create, update and delete links.
 *
 * Shared by the link edit screen, the REST API, the Minn Admin integration and the abilities, so every
 * write path validates the same way and fires the same hooks.
 *
 * Text columns (`title`, `description`) are stored slashed, the same way the edit screen has always
 * stored them from `$_POST`. Everything that displays them runs them through wp_unslash().
 *
 * @since 2.9.0
 */
class Links_Service {

	/**
	 * Fields a caller can set, in the shape the service accepts (unslashed).
	 *
	 * `categories` is an array of category IDs (a comma separated string works too).
	 */
	const FIELDS = [
		'title',
		'url',
		'slug',
		'redirection',
		'link_target',
		'nofollow',
		'sponsored',
		'description',
		'categories',
	];

	/**
	 * Maximum attempts to find a free slug when the slug is generated from the title.
	 */
	const MAX_SLUG_ATTEMPTS = 50;

	/**
	 * Default values of a new link, the same the edit screen starts with.
	 *
	 * @return array
	 */
	public static function get_defaults(): array {
		$defaults             = clickwhale()->settings->default_options();
		$link_manager_options = get_option( 'clickwhale_link_manager_options' );

		return [
			'id'             => 0,
			'title'          => '',
			'url'            => '',
			'slug'           => '',
			'redirection'    => $link_manager_options['redirect_type'] ?? $defaults['link_manager']['options']['redirect_type'],
			'link_target'    => $link_manager_options['link_target'] ?? $defaults['link_manager']['options']['link_target'],
			'nofollow'       => '',
			'sponsored'      => '',
			'description'    => '',
			'categories'     => '',
			'created_by_api' => 0,
			'author'         => 0,
			'created_at'     => '',
			'updated_at'     => '',
		];
	}

	/**
	 * Create a link.
	 *
	 * Fields that aren't passed get the defaults of the edit screen, including the "nofollow" and
	 * "sponsored" defaults from the settings. Without a slug, one is generated from the title.
	 *
	 * @param array $data         Field values, see FIELDS.
	 * @param array $args         {
	 *     Optional.
	 *
	 *     @type bool       $created_by_api Mark the link as created through an API. Default false.
	 *     @type array|null $hook_payload   Data passed to `clickwhale_link_inserted`. Defaults to the full
	 *                                      form shape the edit screen would post.
	 * }
	 *
	 * @return array|WP_Error The saved link row, or an error.
	 */
	public static function create( array $data, array $args = [] ) {
		if ( Links_Helper::is_limit() ) {
			return new WP_Error( 'clickwhale_link_limit', Links_Helper::get_limitation_notice(), [ 'status' => 403 ] );
		}

		$current              = self::get_defaults();
		$current['nofollow']  = (bool) Helper::get_clickwhale_option( 'link_manager', 'nofollow' );
		$current['sponsored'] = (bool) Helper::get_clickwhale_option( 'link_manager', 'sponsored' );

		$item = self::prepare( $data, $current, 0 );

		if ( is_wp_error( $item ) ) {
			return $item;
		}

		$now                    = current_time( 'mysql' );
		$item['created_by_api'] = ! empty( $args['created_by_api'] ) ? 1 : 0;
		$item['author']         = get_current_user_id();
		$item['created_at']     = $now;
		$item['updated_at']     = $now;

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( Helper::get_db_table_name( 'links' ), $item );
		$id = (int) $wpdb->insert_id;

		if ( ! $id ) {
			return new WP_Error( 'clickwhale_link_not_saved', __( 'There was an error saving the ClickWhale link.', 'clickwhale' ), [ 'status' => 500 ] );
		}

		$payload = $args['hook_payload'] ?? self::get_hook_payload( $id, $item, false );

		/**
		 * Fires after a link was created.
		 *
		 * @param int   $id      Link ID.
		 * @param array $payload The posted edit form, or the same shape for links created elsewhere.
		 */
		do_action( 'clickwhale_link_inserted', $id, $payload );

		return Links_Helper::get_by_id( $id );
	}

	/**
	 * Update a link. Only the passed fields change.
	 *
	 * @param int   $id   Link ID.
	 * @param array $data Field values, see FIELDS.
	 * @param array $args {
	 *     Optional.
	 *
	 *     @type array|null $hook_payload Data passed to `clickwhale_link_updated`. Defaults to the full
	 *                                    form shape the edit screen would post, with the stored values.
	 * }
	 *
	 * @return array|WP_Error The saved link row, or an error.
	 */
	public static function update( int $id, array $data, array $args = [] ) {
		$existing = $id ? Links_Helper::get_by_id( $id ) : [];

		if ( empty( $existing ) ) {
			return self::not_found();
		}

		$current                = $existing;
		$current['title']       = wp_unslash( (string) $existing['title'] );
		$current['description'] = wp_unslash( (string) $existing['description'] );

		$item = self::prepare( $data, $current, $id );

		if ( is_wp_error( $item ) ) {
			return $item;
		}

		$item['author']     = get_current_user_id();
		$item['updated_at'] = current_time( 'mysql' );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->update( Helper::get_db_table_name( 'links' ), $item, [ 'id' => $id ] );

		if ( false === $result ) {
			return new WP_Error( 'clickwhale_link_not_saved', __( 'There was an error saving the ClickWhale link.', 'clickwhale' ), [ 'status' => 500 ] );
		}

		$payload = $args['hook_payload'] ?? self::get_hook_payload( $id, array_merge( $existing, $item ), true );

		/**
		 * Fires after a link was updated.
		 *
		 * @param int   $id      Link ID.
		 * @param array $payload The posted edit form, or the same shape for links updated elsewhere.
		 */
		do_action( 'clickwhale_link_updated', $id, $payload );

		return Links_Helper::get_by_id( $id );
	}

	/**
	 * Delete links and their meta.
	 *
	 * @param int[] $ids Link IDs.
	 *
	 * @return int Number of deleted links.
	 */
	public static function delete( array $ids ): int {
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );

		if ( empty( $ids ) ) {
			return 0;
		}

		global $wpdb;
		$links_table  = Helper::get_db_table_name( 'links' );
		$meta_table   = Helper::get_db_table_name( 'meta' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->query( $wpdb->prepare( "DELETE FROM {$links_table} WHERE id IN ($placeholders)", ...$ids ) );

		if ( false === $result ) {
			return 0;
		}

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$meta_table} WHERE link_id IN ($placeholders)", ...$ids ) );
		// phpcs:enable

		/**
		 * Fires after links were deleted.
		 *
		 * @param int[] $ids Link IDs.
		 */
		do_action( 'clickwhale_link_deleted', $ids );

		return (int) $result;
	}

	/**
	 * Columns list() can sort by.
	 */
	const ORDERBY = [
		'id'            => 'links.id',
		'title'         => 'links.title',
		'slug'          => 'links.slug',
		'created_at'    => 'links.created_at',
		'clicks_total'  => 'clicks_total',
		'clicks_period' => 'clicks_period',
	];

	/**
	 * Search, filter, sort and paginate links, with their click counts.
	 *
	 * @param array $args   {
	 *     Query arguments.
	 *
	 *     @type string $search   Searched in title, slug and target URL.
	 *     @type int    $category Only links in this category.
	 *     @type string $orderby  One of the ORDERBY keys. Default `id`.
	 *     @type string $order    `asc` or `desc`. Default `desc`.
	 *     @type int    $page     Page number. Default 1.
	 *     @type int    $per_page Links per page. Default 20.
	 * }
	 * @param array $period Period from Stats_Service::resolve_period().
	 *
	 * @return array{items: array[], total: int} Rows with `clicks_total` and `clicks_period` columns.
	 */
	public static function query( array $args, array $period ): array {
		global $wpdb;
		$table    = Helper::get_db_table_name( 'links' );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$orderby  = self::ORDERBY[ $args['orderby'] ?? 'id' ] ?? self::ORDERBY['id'];
		$order    = 'asc' === strtolower( (string) ( $args['order'] ?? 'desc' ) ) ? 'ASC' : 'DESC';
		$where    = [ '1=1' ];
		$params   = [];
		$search   = trim( (string) ( $args['search'] ?? '' ) );

		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(links.title LIKE %s OR links.slug LIKE %s OR links.url LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		if ( ! empty( $args['category'] ) ) {
			$where[]  = 'FIND_IN_SET(%d, links.categories)';
			$params[] = (int) $args['category'];
		}

		$where = implode( ' AND ', $where );
		$join  = Stats_Service::get_link_clicks_join( $period );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count_sql = "SELECT COUNT(*) FROM {$table} links WHERE {$where}";
		$total     = (int) $wpdb->get_var( $params ? $wpdb->prepare( $count_sql, ...$params ) : $count_sql );
		$items     = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT links.*, COALESCE(clicks.clicks_total, 0) AS clicks_total, COALESCE(clicks.clicks_period, 0) AS clicks_period
				FROM {$table} links
				{$join}
				WHERE {$where}
				ORDER BY {$orderby} {$order}, links.id DESC
				LIMIT %d OFFSET %d",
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
	 * Find a link by its target URL.
	 *
	 * Trailing slashes are ignored, so `https://example.com/a` finds a link to `https://example.com/a/`.
	 *
	 * @param string $url Target URL.
	 *
	 * @return array Newest matching link row, or an empty array.
	 */
	public static function get_by_target_url( string $url ): array {
		$url = esc_url_raw( trim( $url ) );

		if ( '' === $url ) {
			return [];
		}

		global $wpdb;
		$table = Helper::get_db_table_name( 'links' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE url = %s OR url = %s ORDER BY id DESC LIMIT 1",
				untrailingslashit( $url ),
				trailingslashit( $url )
			),
			ARRAY_A
		);
		// phpcs:enable

		return $row ? $row : [];
	}

	/**
	 * Validate and sanitize the passed fields on top of the current values.
	 *
	 * @param array $data    Passed field values (unslashed).
	 * @param array $current Current values (unslashed): defaults for new links, the stored row otherwise.
	 * @param int   $id      Link ID, 0 for new links.
	 *
	 * @return array|WP_Error Columns to write, or an error.
	 */
	private static function prepare( array $data, array $current, int $id ) {
		$data = array_intersect_key( $data, array_flip( self::FIELDS ) );

		$title = sanitize_text_field( (string) ( $data['title'] ?? $current['title'] ) );

		if ( '' === $title ) {
			return self::invalid( 'clickwhale_link_title_required', __( 'Please enter a title.', 'clickwhale' ) );
		}

		$description = sanitize_textarea_field( (string) ( $data['description'] ?? $current['description'] ) );

		// Both columns are TINYTEXT; slashing on save adds a byte per quote or backslash.
		$too_long = Links_Helper::find_too_long_text(
			[
				'title'       => $title,
				'description' => $description,
			]
		);

		if ( '' !== $too_long ) {
			/* translators: %s: field name */
			return self::invalid( 'cw_link_text_too_long', sprintf( __( 'The %s is too long.', 'clickwhale' ), $too_long ) );
		}

		$url = esc_url_raw( trim( (string) ( $data['url'] ?? $current['url'] ) ) );

		// esc_url_raw() returns an empty string for unsupported protocols such as javascript:.
		if ( '' === $url ) {
			return self::invalid( 'clickwhale_link_url_required', __( 'Please enter a valid target URL.', 'clickwhale' ) );
		}

		// Only passed values are checked, so links with legacy values (e.g. an empty link target from an
		// import) can still be updated.
		$redirection = (int) ( $data['redirection'] ?? $current['redirection'] );

		if ( isset( $data['redirection'] ) && ! array_key_exists( $redirection, Links_Helper::get_redirections() ) ) {
			return self::invalid(
				'clickwhale_link_invalid_redirection',
				/* translators: %s: allowed redirection codes */
				sprintf( __( 'Invalid redirection type. Allowed: %s.', 'clickwhale' ), implode( ', ', array_keys( Links_Helper::get_redirections() ) ) )
			);
		}

		$link_target = (string) ( $data['link_target'] ?? $current['link_target'] );

		if ( isset( $data['link_target'] ) && ! array_key_exists( $link_target, Links_Helper::get_link_targets() ) ) {
			return self::invalid(
				'clickwhale_link_invalid_target',
				/* translators: %s: allowed link targets */
				sprintf( __( 'Invalid link target. Allowed: %s.', 'clickwhale' ), implode( ', ', array_keys( Links_Helper::get_link_targets() ) ) )
			);
		}

		$slug = self::prepare_slug( $data, $current, $title, $id );

		if ( is_wp_error( $slug ) ) {
			return $slug;
		}

		$categories = array_key_exists( 'categories', $data )
			? self::prepare_categories( $data['categories'] )
			: (string) $current['categories'];

		return [
			'title'       => wp_slash( $title ),
			'url'         => $url,
			'slug'        => $slug,
			'redirection' => $redirection,
			'link_target' => $link_target,
			'nofollow'    => ! empty( $data['nofollow'] ?? $current['nofollow'] ) ? 1 : 0,
			'sponsored'   => ! empty( $data['sponsored'] ?? $current['sponsored'] ) ? 1 : 0,
			'description' => wp_slash( $description ),
			'categories'  => $categories,
		];
	}

	/**
	 * Sanitize the slug and make sure nothing else uses it.
	 *
	 * A passed slug must be free. Without a slug, new links get one from the title (with the slug prefix
	 * from the settings), and a number is appended until it's free.
	 *
	 * @param array  $data    Passed field values.
	 * @param array  $current Current values.
	 * @param string $title   Sanitized title.
	 * @param int    $id      Link ID, 0 for new links.
	 *
	 * @return string|WP_Error
	 */
	private static function prepare_slug( array $data, array $current, string $title, int $id ) {
		$passed = isset( $data['slug'] ) && '' !== trim( (string) $data['slug'] );

		if ( ! $passed && $id ) {
			return (string) $current['slug'];
		}

		// An unchanged slug is kept as stored: links imported from other plugins can have slugs with
		// characters the sanitizer drops (e.g. "go/foo.html"), and rewriting them would break their URLs.
		if ( $passed && $id && trim( (string) $data['slug'] ) === (string) $current['slug'] ) {
			return (string) $current['slug'];
		}

		if ( $passed ) {
			$slug = Links_Helper::sanitize_slug( (string) $data['slug'] );

			if ( '' === $slug ) {
				return self::invalid(
					'clickwhale_link_invalid_slug',
					__( 'Please enter a valid slug. Allowed are letters, numbers, underscores and dashes, with slashes as separators.', 'clickwhale' )
				);
			}

			if ( $slug === $current['slug'] ) {
				return $slug;
			}

			$conflict = Slug_Helper::find_conflict( 'link', $slug, $id );

			if ( ! empty( $conflict ) ) {
				return new WP_Error(
					'clickwhale_link_slug_exists',
					sprintf(
						/* translators: 1: slug, 2: type of the item using it, 3: its title */
						__( 'The slug "%1$s" is already used by %2$s "%3$s". Please use another slug.', 'clickwhale' ),
						$slug,
						$conflict['type'],
						wp_specialchars_decode( $conflict['title'], ENT_QUOTES )
					),
					[
						'status'   => 409,
						'conflict' => $conflict,
					]
				);
			}

			return $slug;
		}//end if

		$prefix = Helper::get_clickwhale_option( 'link_manager', 'slug' );
		$base   = Links_Helper::sanitize_slug( ( $prefix ? untrailingslashit( $prefix ) . '/' : '' ) . sanitize_title( $title ) );

		if ( '' === $base || ( $prefix && Links_Helper::sanitize_slug( $prefix ) === $base ) ) {
			$base = Links_Helper::sanitize_slug( ( $prefix ? untrailingslashit( $prefix ) . '/' : '' ) . Links_Helper::generate_random_slug() );
		}

		for ( $i = 1; $i <= self::MAX_SLUG_ATTEMPTS; $i++ ) {
			$slug = 1 === $i ? $base : $base . '-' . $i;

			if ( empty( Slug_Helper::find_conflict( 'link', $slug, $id ) ) ) {
				return $slug;
			}
		}

		return self::invalid( 'clickwhale_link_invalid_slug', __( 'Could not find a free slug for this title. Please pass a slug.', 'clickwhale' ) );
	}

	/**
	 * Keep the IDs of existing categories only.
	 *
	 * @param mixed $categories Array of IDs or a comma separated string.
	 *
	 * @return string Comma separated IDs.
	 */
	private static function prepare_categories( $categories ): string {
		if ( ! is_array( $categories ) ) {
			$categories = explode( ',', (string) $categories );
		}

		$ids      = array_filter( array_map( 'intval', $categories ) );
		$existing = array_map( 'intval', wp_list_pluck( Categories_Helper::get_all( 'id' ), 'id' ) );

		return implode( ',', array_values( array_unique( array_intersect( $ids, $existing ) ) ) );
	}

	/**
	 * Build the `clickwhale_link_inserted` / `clickwhale_link_updated` payload for saves that don't come
	 * from the edit screen.
	 *
	 * Listeners expect the posted form (ClickWhale Pro reads its UTM fields from it and fails when they
	 * are missing). Fields that extensions add to the form via `clickwhale_link_defaults` live in the meta
	 * table, so they keep their stored values on update and start empty on insert.
	 *
	 * @param int   $id        Link ID.
	 * @param array $row       Saved columns.
	 * @param bool  $is_update Whether the link existed before.
	 *
	 * @return array
	 */
	private static function get_hook_payload( int $id, array $row, bool $is_update ): array {
		$fields  = apply_filters( 'clickwhale_link_defaults', self::get_defaults() );
		$payload = [];

		foreach ( $fields as $key => $default ) {
			if ( array_key_exists( $key, $row ) ) {
				$payload[ $key ] = $row[ $key ];
				continue;
			}

			$meta            = $is_update ? Links_Helper::get_meta( $id, (string) $key ) : [];
			$payload[ $key ] = isset( $meta['meta_value'] ) ? (string) $meta['meta_value'] : ( is_scalar( $default ) ? (string) $default : '' );
		}

		$payload['id'] = $id;

		return $payload;
	}

	/**
	 * Error for invalid input.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 *
	 * @return WP_Error
	 */
	private static function invalid( string $code, string $message ): WP_Error {
		return new WP_Error( $code, $message, [ 'status' => 400 ] );
	}

	/**
	 * Error for a missing item.
	 *
	 * @return WP_Error
	 */
	public static function not_found(): WP_Error {
		return new WP_Error( 'clickwhale_link_not_found', __( 'The requested ClickWhale link was not found.', 'clickwhale' ), [ 'status' => 404 ] );
	}
}
