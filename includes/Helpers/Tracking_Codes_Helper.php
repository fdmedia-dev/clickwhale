<?php
namespace Clickwhale\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * @since 1.2.0
 */
class Tracking_Codes_Helper extends Helper_Abstract {

    /**
     * @var string
     */
    protected static string $single = 'tracking_code';

    /**
     * @var string
     */
    protected static string $plural = 'tracking_codes';

    /**
     * @var int
     */
    protected static int $limit = 9999;

    /**
     * @var int
     */
    protected static int $active_limit = 3;

    /**
     * Filter function
     * return number of available items
     *
     * @return int
     * @since 1.6.0
     */
    public static function get_active_limit(): int {
        return apply_filters( 'clickwhale_active_' . static::$plural . '_limit', static::$active_limit );
    }

    public static function is_active_limit(): bool {
        return count( self::get_active() ) >= self::get_active_limit();
    }

	/**
	 * Whether a tracking code may be active: it already is, or the active limit isn't reached yet
	 *
	 * @param int $id Tracking code ID, 0 for a new one.
	 *
	 * @return bool
	 * @since 2.8.5
	 */
	public static function can_be_active( int $id ): bool {
		if ( $id && in_array( $id, array_map( 'intval', wp_list_pluck( self::get_active(), 'id' ) ), true ) ) {
			return true;
		}

		return ! self::is_active_limit();
	}

    /**
     * @return array
     */
    public static function get_active(): array {
        global $wpdb;
        $table = Helper::get_db_table_name( 'tracking_codes' );
        $table_escaped = '`' . esc_sql( $table ) . '`';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (array) $wpdb->get_results( "SELECT * FROM {$table_escaped} WHERE is_active = '1' OR is_active = 1", ARRAY_A );
    }

    /**
     * Return limitation notice string
     * @return string
     */
    public static function get_limitation_notice(): string {
        $count = self::get_active_limit();

        /* translators: %1$d: maximum number of links */
        $text = _n(
            'Currently, a maximum of %1$d tracking code can be added.',
            'Currently, a maximum of %1$d tracking codes can be added.',
            $count,
            'clickwhale'
        );

        return sprintf( $text, intval( $count ) );
    }

    public static function get_default_post_types() {
        return apply_filters( 'clickwhale_tracking_code_default_post_types', Helper::get_post_types( 'name' ) );
    }

    public static function get_default_terms_tax() {
        return apply_filters( 'clickwhale_tracking_code_default_archives', array( 'category' ) );
    }

    /**
     * Hooks a tracking code can be printed on
     *
     * @return array hook => label
     * @since 2.8.4
     */
    public static function get_positions(): array {
        return array(
            'wp_head'      => esc_html__( 'Before </head>', 'clickwhale' ),
            'wp_body_open' => esc_html__( 'After <body>', 'clickwhale' ),
            'wp_footer'    => esc_html__( 'Before </body>', 'clickwhale' )
        );
    }

    /**
     * Whether the hook is one a tracking code may be printed on
     *
     * @param mixed $position
     *
     * @return bool
     * @since 2.8.4
     */
    public static function is_valid_position( $position ): bool {
        return is_string( $position ) && array_key_exists( $position, self::get_positions() );
    }
}
