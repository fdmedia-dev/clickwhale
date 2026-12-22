<?php
namespace Clickwhale\Helpers;

use Exception;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Links_Helper extends Helper_Abstract {

    /**
     * @var string
     */
    protected static string $single = 'link';

    /**
     * @var string
     */
    protected static string $plural = 'links';

    /**
     * Links limitation
     * @var int
     */
    protected static int $limit = 9999;

    /**
     * Return links limitation notice string
     * @return string
     * @since 1.4.0
     */
    public static function get_limitation_notice(): string {
        $count = self::get_limit();

        /* translators: %1$d: maximum number of link pages */
        $text = _n(
            'Currently, a maximum of %1$d link can be added.',
            'Currently, a maximum of %1$d links can be added.',
            $count,
            'clickwhale'
        );

        return sprintf( $text, intval( $count ) );
    }

    /**
     * @param int $length
     * @return string
     */
    public static function generate_random_slug( int $length = 6 ): string {
        $characters = 'abcdefghijklmnopqrstuvwxyz';
        $string     = '';

        try {
            for ( $i = 0; $i < $length; $i ++ ) {
                $string .= $characters[ random_int( 0, strlen( $characters ) - 1 ) ];
            }

        } catch ( Exception $e ) {
            return $string;
        }

        return $string;
    }

	/**
	 * Find a title or description that doesn't fit its column once stored slashed
	 *
	 * Both columns are TINYTEXT (255 bytes), and slashing adds a byte per quote or backslash.
	 *
	 * @param array $fields Unslashed values, keyed by column name.
	 *
	 * @return string The first column whose value is too long, or an empty string.
	 * @since 2.8.5
	 */
	public static function find_too_long_text( array $fields ): string {
		foreach ( [ 'title', 'description' ] as $column ) {
			if ( isset( $fields[ $column ] ) && strlen( wp_slash( (string) $fields[ $column ] ) ) > 255 ) {
				return $column;
			}
		}

		return '';
	}

    /**
     * @param int $link_id
     * @param string $meta_key
     * @return array
     */
    public static function get_meta( int $link_id, string $meta_key ): array {
        global $wpdb;
        $table = Helper::get_db_table_name( 'meta' );

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return (array) $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table}
                WHERE link_id=%d
                AND meta_key=%s",
                $link_id,
                sanitize_text_field( $meta_key )
            ),
            ARRAY_A
        );
        // phpcs:enable
    }

    /**
     * @return array
     */
    public static function get_redirections(): array {
        return array(
            301 => __( '301: Moved permanently', 'clickwhale' ),
            302 => __( '302: Found / Moved temporarily', 'clickwhale' ),
            303 => __( '303: See other', 'clickwhale' ),
            307 => __( '307: Temporarily redirect', 'clickwhale' ),
            308 => __( '308: Permanent redirect', 'clickwhale' )
        );
    }

    /**
     * @return array
     */
    public static function get_link_targets(): array {
        return array(
            'blank' => __( 'New tab/window', 'clickwhale' ),
            'self' => __( 'Same tab/window', 'clickwhale' )
        );
    }

	/**
	 * Sanitize a space-separated list of CSS classes.
	 *
	 * @param string $classes Space-separated class names.
	 * @return string
	 */
	public static function sanitize_css_classes( string $classes ): string {
		$sanitized = [];

		foreach ( preg_split( '/\s+/', $classes, -1, PREG_SPLIT_NO_EMPTY ) as $class ) {
			$class = sanitize_html_class( $class );

			if ( '' !== $class ) {
				$sanitized[ $class ] = $class;
			}
		}

		return implode( ' ', $sanitized );
	}

	/**
	 * CSS classes to add to a ClickWhale link placed inside content.
	 *
	 * @since 2.9.0
	 *
	 * @param array $link Link row.
	 * @return string[]
	 */
	public static function get_content_link_classes( array $link ): array {
		$options = get_option( 'clickwhale_link_manager_options' );
		$classes = is_array( $options ) ? (string) ( $options['link_class'] ?? '' ) : '';

		/**
		 * Filters the CSS classes added to a ClickWhale link inside content.
		 *
		 * Runs once for every ClickWhale link found in the content, so a link that appears
		 * several times (or content that is filtered more than once) calls it several times.
		 *
		 * @since 2.9.0
		 *
		 * @param string $classes Space-separated classes from the "CSS Class" setting. Return '' to skip the link.
		 * @param array  $link    Link row.
		 */
		$classes = (string) apply_filters( 'clickwhale_content_link_class', $classes, $link );

		$classes = self::sanitize_css_classes( $classes );

		return '' === $classes ? [] : explode( ' ', $classes );
	}

	/**
	 * Get the ClickWhale slug an internal URL points to, e.g. `https://example.com/go/amazon?x=1` → `go/amazon`.
	 * Returns '' for external, anchor, non-http and relative-to-page URLs.
	 *
	 * @since 2.9.0
	 *
	 * @param string $url URL from an `href` attribute.
	 * @return string
	 */
	public static function get_slug_from_url( string $url ): string {
		$url = trim( $url );

		if ( '' === $url || '#' === $url[0] ) {
			return '';
		}

		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['path'] ) ) {
			return '';
		}

		$home = wp_parse_url( home_url() );

		if ( isset( $parts['host'] ) ) {
			if ( empty( $home['host'] ) || strtolower( $parts['host'] ) !== strtolower( $home['host'] ) ) {
				return '';
			}

			if ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), [ 'http', 'https' ], true ) ) {
				return '';
			}

			// A protocol-relative URL (`//host:port/…`) uses the page's scheme; assume the site's.
			if ( ! isset( $parts['scheme'] ) && isset( $home['scheme'] ) ) {
				$parts['scheme'] = $home['scheme'];
			}

			if ( self::get_url_port( $parts ) !== self::get_url_port( $home ) ) {
				return '';
			}
		} elseif ( isset( $parts['scheme'] ) || '/' !== $parts['path'][0] ) {
			// `mailto:`, `tel:` etc., or a path relative to the current page.
			return '';
		}//end if

		$path      = $parts['path'];
		$home_path = rtrim( $home['path'] ?? '', '/' );

		if ( '' !== $home_path ) {
			if ( 0 !== strpos( $path . '/', $home_path . '/' ) ) {
				return '';
			}

			$path = substr( $path, strlen( $home_path ) );
		}

		return self::sanitize_slug( (string) $path );
	}

	/**
	 * Explicit, non-default port of a parsed URL, or null when the URL uses its scheme's default port.
	 * `http` and `https` without a port are treated alike, so links keep matching across both schemes.
	 *
	 * @param array $parts Result of `wp_parse_url()`.
	 * @return int|null
	 */
	private static function get_url_port( array $parts ): ?int {
		if ( empty( $parts['port'] ) ) {
			return null;
		}

		$port    = (int) $parts['port'];
		$default = [
			'http'  => 80,
			'https' => 443,
		];
		$scheme  = strtolower( $parts['scheme'] ?? '' );

		return ( isset( $default[ $scheme ] ) && $default[ $scheme ] === $port ) ? null : $port;
	}

	/**
	 * Get several links by slug with one query.
	 *
	 * @since 2.9.0
	 *
	 * @param string[] $slugs Link slugs.
	 * @return array<string, array> Link rows keyed by the requested slug. Slugs are compared by the database
	 *                              collation, like `get_by_slug()` does. Slugs without a link are left out.
	 */
	public static function get_by_slugs( array $slugs ): array {
		global $wpdb;

		$slugs = array_values(
			array_unique(
				array_filter(
					array_map( 'strval', $slugs ),
					static function ( string $slug ): bool {
						return '' !== $slug;
					}
				)
			)
		);

		if ( empty( $slugs ) ) {
			return [];
		}

		$table = Helper::get_db_table_name( static::$plural );

		/*
		 * Join the requested slugs as a derived table instead of `WHERE slug IN (…)`, so every row
		 * comes back with the spelling that matched it. The comparison uses the column's collation,
		 * exactly like `WHERE slug=%s` in `get_by_slug()`.
		 */
		$requested = implode( ' UNION ALL ', array_fill( 0, count( $slugs ), 'SELECT %s AS cw_requested_slug' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT links.*, requested.cw_requested_slug FROM {$table} links INNER JOIN ( {$requested} ) requested ON links.slug = requested.cw_requested_slug ORDER BY links.id",
				...$slugs
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		$links = [];

		foreach ( (array) $rows as $row ) {
			$slug = (string) $row['cw_requested_slug'];
			unset( $row['cw_requested_slug'] );

			// Same row as `get_by_slug()` would return if several links match.
			if ( ! isset( $links[ $slug ] ) ) {
				$links[ $slug ] = $row;
			}
		}

		return $links;
	}

    /**
     * Sanitize Link slug.
     * Allowed: `-`, `_`, `/`, a-z, A-Z, 0-9
     *
     * @param string $slug
     * @return string
     */
    public static function sanitize_slug( string $slug ): string {
        $slug = trim( $slug );
        $slug = sanitize_text_field( $slug );
        $slug = str_replace( ' ', '-', $slug ); // replace inner `spaces` with `-`
        $slug = preg_replace( '#[^a-zA-Z0-9_/-]#', '', $slug );
        $slug = preg_replace( '#/{2,}#', '/', $slug ); // replace repeated slashes with a single one
        $slug = trim( $slug, '/' ); // trim leading and lagging `slashes`
        return $slug;
    }

    /**
     * Fetch links data with click counts.
     *
     * @param string $clauses
     * @param array $params
     * @return string
     */
    private static function query_links_with_click_data( string $clauses = '', array $params = array() ): string {
        global $wpdb;
        $table_links = Helper::get_db_table_name( 'links' );
        $table_track = Helper::get_db_table_name( 'track' );

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$sql = "SELECT links.*, COALESCE(track.clicks,0) AS clicks_count
            FROM {$table_links} links
            LEFT JOIN (
              SELECT link_id, COUNT(*) clicks
              FROM {$table_track}
              WHERE event_type='click'
              GROUP BY link_id
            ) track ON links.id = track.link_id
            $clauses";

		// wpdb::prepare() needs at least one placeholder, the plain list has none.
		return $params ? $wpdb->prepare( $sql, ...$params ) : $sql; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table names only, no input.
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
    }

    /**
     * @return array
     */
    public static function get_links_with_click_data(): array {
        global $wpdb;

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return (array) $wpdb->get_results(
            self::query_links_with_click_data( "ORDER BY links.id DESC" ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
    }

    /**
     * @param int $id
     * @return array
     */
    public static function get_link_by_id_with_click_data( int $id ): array {
        global $wpdb;

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return (array) $wpdb->get_row(
            self::query_links_with_click_data( "WHERE links.id = %d LIMIT 1", array( $id ) ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
    }

    /**
     * @param string $slug
     * @return array
     */
    public static function get_link_by_slug_with_click_data( string $slug ): array {
        global $wpdb;

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return (array) $wpdb->get_row(
            self::query_links_with_click_data( "WHERE links.slug = %s LIMIT 1", array( $slug ) ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
    }

    public static function render_link_rows( array $rows ): string {
        $links_per_row_limit = 5;
        $html = '';

        foreach ( $rows as $row ) {
            $post_id = intval( $row['ID'] );
            $edit = '<a href="' . esc_url( get_edit_post_link( $post_id ) ) . '" target="_blank" rel="noopener" title="' . esc_html__( 'Edit post', 'clickwhale' ) . '"><svg class="feather"><use href="' . CLICKWHALE_ADMIN_ASSETS_DIR . '/images/feather-sprite.svg#edit-2"></use></svg></a>';
            $view = '<a href="' . esc_url( get_permalink( $post_id ) ) . '" target="_blank" rel="noopener" title="' . esc_html__( 'View post', 'clickwhale' ) . '"><svg class="feather"><use href="' . CLICKWHALE_ADMIN_ASSETS_DIR . '/images/feather-sprite.svg#eye"></use></svg></a>';
            $titles = $row['titles'];
            $total = $row['total'];

            $html .= '<tr>';
            $html .= '<td>' . $post_id . '</td>';
            $html .= '<td>' . esc_html( $row['post_type'] ) . '</td>';
            $html .= '<td>' . esc_html( wp_unslash( $row['post_title'] ) ) . '</td>';
            $html .= '<td class="link_scanner-titles">';
            $html .= '<ol>';

            for ( $i = 0; $i < $total; $i++ ) {
                $title = $titles[$i];
                $li_class = ( $i >= $links_per_row_limit ) ? ' class="limited hidden"' : '';
                $html .= '<li' . $li_class . '>' . esc_html( $title ) . '</li>';
            }

            $html .= '</ol>';

            if ( $total > $links_per_row_limit ) {
                $html .= '<a href="#" class="link_scanner-toggle-titles" data-show-all="' . esc_attr__( 'Show all', 'clickwhale' ) . '" data-show-less="' . esc_attr__( 'Show less', 'clickwhale' ) . '">' . esc_html__( 'Show all', 'clickwhale' ) . '</a>';
            }

            $html .= '</td>';
            $html .= '<td class="link_scanner-actions">' . $edit . $view . '</td>';
            $html .= '</tr>';
        }

        return $html;
    }
}
