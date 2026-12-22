<?php

namespace Clickwhale\Services;

use Clickwhale\Helpers\Helper;
use DateTimeImmutable;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Click statistics for links.
 *
 * Clicks are rows in the `track` table with `event_type` = click, stored with UTC timestamps. Smart
 * Displays don't track anything of their own yet; a click on one counts for the link it promotes.
 *
 * @since 2.9.0
 */
class Stats_Service {

	/**
	 * Default period length in days.
	 */
	const DEFAULT_DAYS = 30;

	/**
	 * Longest period in days.
	 */
	const MAX_DAYS = 3650;

	/**
	 * Resolve the stats period from `days` or `date_from` / `date_to`.
	 *
	 * Dates are calendar days in the site's timezone and both ends are included. A missing `date_to`
	 * means today, a missing `date_from` means 30 days before `date_to`.
	 *
	 * @param array $input {
	 *     Ability input.
	 *
	 *     @type int    $days      Last N days, up to now.
	 *     @type string $date_from First day, Y-m-d.
	 *     @type string $date_to   Last day, Y-m-d.
	 * }
	 *
	 * @return array|WP_Error {
	 *     @type string $from      Start, UTC (Y-m-d H:i:s), included.
	 *     @type string $to        End, UTC (Y-m-d H:i:s), excluded.
	 *     @type string $from_local Start in the site's timezone.
	 *     @type string $to_local   End in the site's timezone.
	 *     @type string $timezone  The site's timezone.
	 * }
	 */
	public static function resolve_period( array $input ) {
		$timezone = wp_timezone();
		$utc      = new \DateTimeZone( 'UTC' );

		if ( ! empty( $input['date_from'] ) || ! empty( $input['date_to'] ) ) {
			$to_day = ! empty( $input['date_to'] ) ? self::parse_day( (string) $input['date_to'], $timezone ) : new DateTimeImmutable( 'today', $timezone );

			if ( ! $to_day ) {
				return self::invalid_date( 'date_to' );
			}

			$from_day = ! empty( $input['date_from'] ) ? self::parse_day( (string) $input['date_from'], $timezone ) : $to_day->modify( '-' . ( self::DEFAULT_DAYS - 1 ) . ' days' );

			if ( ! $from_day ) {
				return self::invalid_date( 'date_from' );
			}

			if ( $from_day > $to_day ) {
				return new WP_Error( 'clickwhale_invalid_period', __( 'date_from must not be after date_to.', 'clickwhale' ), [ 'status' => 400 ] );
			}

			$from = $from_day;
			$to   = $to_day->modify( '+1 day' );
		} else {
			$days = isset( $input['days'] ) ? (int) $input['days'] : self::DEFAULT_DAYS;
			$days = max( 1, min( self::MAX_DAYS, $days ) );
			$now  = new DateTimeImmutable( 'now', $timezone );
			$from = $now->modify( "-{$days} days" );
			// The end is excluded, so include clicks of the current second.
			$to = $now->modify( '+1 second' );
		}//end if

		return [
			'from'       => $from->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'to'         => $to->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'from_local' => $from->format( 'Y-m-d H:i:s' ),
			'to_local'   => $to->format( 'Y-m-d H:i:s' ),
			'timezone'   => wp_timezone_string(),
		];
	}

	/**
	 * Total clicks and clicks in a period for each link.
	 *
	 * @param int[] $link_ids Link IDs.
	 * @param array $period   Period from resolve_period().
	 *
	 * @return array<int, array{total: int, period: int}> Keyed by link ID; links without clicks get zeros.
	 */
	public static function get_link_clicks( array $link_ids, array $period ): array {
		$link_ids = array_values( array_unique( array_filter( array_map( 'intval', $link_ids ) ) ) );
		$result   = array_fill_keys(
			$link_ids,
			[
				'total'  => 0,
				'period' => 0,
			]
		);

		if ( empty( $link_ids ) ) {
			return $result;
		}

		global $wpdb;
		$track        = Helper::get_db_table_name( 'track' );
		$placeholders = implode( ',', array_fill( 0, count( $link_ids ), '%d' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT link_id, COUNT(*) AS total, SUM(created_at >= %s AND created_at < %s) AS period
				FROM {$track}
				WHERE event_type = 'click' AND link_id IN ($placeholders)
				GROUP BY link_id",
				$period['from'],
				$period['to'],
				...$link_ids
			),
			ARRAY_A
		);
		// phpcs:enable

		foreach ( (array) $rows as $row ) {
			$result[ (int) $row['link_id'] ] = [
				'total'  => (int) $row['total'],
				'period' => (int) $row['period'],
			];
		}

		return $result;
	}

	/**
	 * The SQL join that adds `clicks_total` and `clicks_period` columns to a query on the links table
	 * aliased `links`.
	 *
	 * @param array $period Period from resolve_period().
	 *
	 * @return string Prepared SQL.
	 */
	public static function get_link_clicks_join( array $period ): string {
		global $wpdb;
		$track = Helper::get_db_table_name( 'track' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->prepare(
			"LEFT JOIN (
				SELECT link_id, COUNT(*) AS clicks_total, SUM(created_at >= %s AND created_at < %s) AS clicks_period
				FROM {$track}
				WHERE event_type = 'click'
				GROUP BY link_id
			) clicks ON links.id = clicks.link_id",
			$period['from'],
			$period['to']
		);
		// phpcs:enable
	}

	/**
	 * Parse a date.
	 *
	 * @param string        $day      Y-m-d.
	 * @param \DateTimeZone $timezone Timezone.
	 *
	 * @return DateTimeImmutable|null Start of the day, or null if the date isn't valid.
	 */
	private static function parse_day( string $day, \DateTimeZone $timezone ): ?DateTimeImmutable {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $day, $timezone );

		return ( $date && $date->format( 'Y-m-d' ) === $day ) ? $date : null;
	}

	/**
	 * Error for an invalid date.
	 *
	 * @param string $field Field name.
	 *
	 * @return WP_Error
	 */
	private static function invalid_date( string $field ): WP_Error {
		return new WP_Error(
			'clickwhale_invalid_date',
			/* translators: %s: field name */
			sprintf( __( '%s must be a date in the format YYYY-MM-DD.', 'clickwhale' ), $field ),
			[ 'status' => 400 ]
		);
	}
}
