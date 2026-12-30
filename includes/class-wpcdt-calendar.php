<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcdt_Calendar' ) ) {
	class Wpcdt_Calendar {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		protected function __construct() {}

		/**
		 * Get a list of available delivery dates.
		 * Considers lead time, cutoff time, working days, blocked dates and max ahead.
		 *
		 * @param array $args {
		 *     Optional overrides.
		 *     @type int    $min_lead_time  Minimum buffer days.
		 *     @type int    $max_days_ahead Maximum days ahead to scan.
		 *     @type string $cutoff_time    Cutoff time (H:i), adds extra day if exceeded.
		 *     @type array  $working_days   Numeric weekday strings allowed.
		 * }
		 *
		 * @return array List of Y-m-d date strings.
		 */
		public static function get_available_dates( $args = [] ) {
			$cutoff_time = isset( $args['cutoff_time'] ) ? $args['cutoff_time'] : Wpcdt_Helper::get_cutoff_time();

			// Apply cutoff time — add extra buffer day if past cutoff
			$extra_day = 0;
			if ( ! empty( $cutoff_time ) && current_time( 'H:i' ) > $cutoff_time ) {
				$extra_day = 1;
			}

			// The cache key includes a cache version, today's date, and the cutoff state, so a cached list
			// can never outlive midnight, the daily cutoff, or an external object-cache invalidation.
			$cache_ver     = absint( get_option( 'wpcdt_dates_cache_ver', 1 ) );
			$transient_key = 'wpcdt_dates_' . md5( $cache_ver . '|' . wp_json_encode( $args ) . '|' . current_time( 'Y-m-d' ) . '|' . $extra_day );
			$cached        = get_transient( $transient_key );

			if ( false !== $cached ) {
				return apply_filters( 'wpcdt_available_dates', $cached, $args );
			}

			$min_lead_time  = isset( $args['min_lead_time'] ) ? absint( $args['min_lead_time'] ) : Wpcdt_Helper::get_min_lead_time();
			$max_days_ahead = isset( $args['max_days_ahead'] ) ? absint( $args['max_days_ahead'] ) : Wpcdt_Helper::get_max_days_ahead();
			$working_days   = isset( $args['working_days'] ) ? $args['working_days'] : Wpcdt_Helper::get_working_days();

			$start_offset = $min_lead_time + $extra_day;
			$dates        = [];
			$today_ts     = strtotime( current_time( 'Y-m-d' ) );
			$scanned      = 0;

			// Scan up to max_days_ahead * 3 calendar days to fill max_days_ahead delivery days
			$scan_limit = max( 365, $max_days_ahead * 3 );

			for ( $i = 1; $i <= $scan_limit; $i++ ) {
				if ( count( $dates ) >= $max_days_ahead ) {
					break;
				}

				$ts  = $today_ts + ( $i * DAY_IN_SECONDS );
				$ymd = gmdate( 'Y-m-d', $ts );

				$scanned++;

				// Must be past min lead time offset
				if ( $scanned <= $start_offset ) {
					continue;
				}

				// Must be a working day (pass timestamp so helper resolves the day name)
				if ( ! Wpcdt_Helper::is_working_day( $ts ) ) {
					continue;
				}

				// Must not be blocked
				if ( Wpcdt_Helper::is_date_blocked( $ymd ) ) {
					continue;
				}

				// Must not have reached the global max-orders-per-day limit
				if ( Wpcdt_Capacity::is_date_at_capacity( $ymd ) ) {
					continue;
				}

				$dates[] = $ymd;
			}

			$dates = apply_filters( 'wpcdt_available_dates', $dates, $args );
			set_transient( $transient_key, $dates, 30 * MINUTE_IN_SECONDS );

			return $dates;
		}

		/**
		 * Check if a specific date is available for delivery.
		 *
		 * @param string $date Y-m-d date.
		 * @param array  $args Override args same as get_available_dates().
		 *
		 * @return bool
		 */
		public static function is_date_available( $date, $args = [] ) {
			if ( ! Wpcdt_Helper::is_valid_date( $date ) ) {
				return false;
			}

			$available = self::get_available_dates( $args );

			return in_array( $date, $available, true );
		}

		/**
		 * Get the earliest available delivery date.
		 *
		 * @param array $args Override args.
		 *
		 * @return string|null Y-m-d or null if none.
		 */
		public static function get_earliest_date( $args = [] ) {
			$dates = self::get_available_dates( $args );

			return ! empty( $dates ) ? reset( $dates ) : null;
		}

		/**
		 * Invalidate the available dates cache.
		 * Called when settings change.
		 */
		public static function invalidate_cache() {
			global $wpdb;

			// Bump cache version so persistent object caches (Redis/Memcached) invalidate immediately
			$ver = absint( get_option( 'wpcdt_dates_cache_ver', 1 ) );
			update_option( 'wpcdt_dates_cache_ver', $ver + 1, 'yes' );

			// Delete database-backed transients with our prefix to keep wp_options clean
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- bulk transient cleanup, caching not applicable
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
					$wpdb->esc_like( '_transient_wpcdt_dates_' ) . '%',
					$wpdb->esc_like( '_transient_timeout_wpcdt_dates_' ) . '%'
				)
			);
		}
	}

	/**
	 * Shortcut function for Wpcdt_Calendar singleton.
	 *
	 * @return Wpcdt_Calendar
	 */
	function Wpcdt_Calendar() {
		return Wpcdt_Calendar::instance();
	}
}
