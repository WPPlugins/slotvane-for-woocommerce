<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcdt_Capacity' ) ) {
	class Wpcdt_Capacity {
		protected static $instance = null;

		/** Option name prefix for capacity counters. */
		const OPTION_PREFIX = 'wpcdt_capacity_';

		/** Transient prefix for checkout slot locks. */
		const LOCK_PREFIX = 'wpcdt_lock_';

		/** Lock TTL in seconds (10 minutes). */
		const LOCK_TTL = 600;

		/** Maximum new slot locks an IP may acquire within RATE_LIMIT_WINDOW seconds. */
		const RATE_LIMIT_MAX = 20;

		/** Rate limit window in seconds. */
		const RATE_LIMIT_WINDOW = 60;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		protected function __construct() {
			add_action( 'wpcdt_cleanup_capacity', [ __CLASS__, 'cleanup_past_dates' ] );

			if ( ! wp_next_scheduled( 'wpcdt_cleanup_capacity' ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wpcdt_cleanup_capacity' );
			}
		}

		/**
		 * Build the option key for a date + slot combination.
		 *
		 * @param string $date    Y-m-d.
		 * @param string $slot_id Slot ID.
		 *
		 * @return string
		 */
		protected static function build_key( $date, $slot_id ) {
			return self::OPTION_PREFIX . sanitize_key( $date ) . '_' . sanitize_key( $slot_id );
		}

		/**
		 * Build the transient key for checkout slot locks on a specific date+slot.
		 *
		 * @param string $date    Y-m-d.
		 * @param string $slot_id Slot ID.
		 *
		 * @return string
		 */
		protected static function build_lock_key( $date, $slot_id ) {
			// md5 keeps key length safe for transient name limits
			return self::LOCK_PREFIX . md5( $date . '_' . $slot_id );
		}

		/**
		 * Get a verified identifier for the current customer session.
		 * Returns an empty string when no authenticated user or established WC session cookie exists,
		 * preventing cookie-less bots or spoofed cart-hash cookies from minting unlimited lock IDs.
		 *
		 * @return string
		 */
		protected static function get_session_id() {
			if ( function_exists( 'WC' ) && WC()->session ) {
				if ( is_user_logged_in() || WC()->session->has_session() ) {
					$id = WC()->session->get_customer_id();

					if ( $id ) {
						return (string) $id;
					}
				}
			}

			if ( is_user_logged_in() ) {
				return 'user_' . get_current_user_id();
			}

			return '';
		}

		/**
		 * Check and increment per-IP rate limit for new slot lock acquisitions.
		 *
		 * @return bool True when rate limit is exceeded.
		 */
		protected static function is_rate_limited() {
			$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

			if ( '' === $ip ) {
				return false;
			}

			$key   = 'wpcdt_rl_' . md5( $ip );
			$count = absint( get_transient( $key ) );

			if ( $count >= self::RATE_LIMIT_MAX ) {
				return true;
			}

			set_transient( $key, $count + 1, self::RATE_LIMIT_WINDOW );

			return false;
		}

		/**
		 * Get the number of orders booked for a given date and slot.
		 *
		 * @param string $date    Y-m-d.
		 * @param string $slot_id Slot ID.
		 *
		 * @return int
		 */
		public static function get_booked_count( $date, $slot_id ) {
			$key = self::build_key( $date, $slot_id );

			return absint( get_option( $key, 0 ) );
		}

		/**
		 * Get the total number of booked orders across all slots for a given date.
		 *
		 * @param string $date Y-m-d.
		 *
		 * @return int
		 */
		public static function get_daily_order_count( $date ) {
			global $wpdb;

			$prefix = self::OPTION_PREFIX . sanitize_key( $date ) . '_';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- real-time capacity count must not be cached
			$sum = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT SUM(CAST(option_value AS UNSIGNED)) FROM {$wpdb->options} WHERE option_name LIKE %s",
					$wpdb->esc_like( $prefix ) . '%'
				)
			);

			return absint( $sum );
		}

		/**
		 * Check whether a date has reached the global max-orders-per-day limit.
		 * Returns false when no limit is configured (0 = unlimited).
		 *
		 * @param string $date Y-m-d.
		 *
		 * @return bool
		 */
		public static function is_date_at_capacity( $date ) {
			$max = absint( Wpcdt_Helper::get_setting( 'max_orders_day', 0 ) );

			if ( $max === 0 ) {
				return false; // Unlimited
			}

			return self::get_daily_order_count( $date ) >= $max;
		}

		/**
		 * Get the number of active checkout locks for a given date+slot.
		 * Locks expire after LOCK_TTL seconds.
		 *
		 * @param string $date                Y-m-d.
		 * @param string $slot_id             Slot ID.
		 * @param bool   $exclude_own_session Whether to ignore the lock held by the current session.
		 *
		 * @return int
		 */
		public static function get_lock_count( $date, $slot_id, $exclude_own_session = false ) {
			$locks = get_transient( self::build_lock_key( $date, $slot_id ) );

			if ( ! is_array( $locks ) ) {
				return 0;
			}

			if ( $exclude_own_session ) {
				$own_sid = self::get_session_id();

				if ( '' !== $own_sid ) {
					unset( $locks[ $own_sid ] );
				}
			}

			$now    = time();
			$active = array_filter( $locks, static function ( $ts ) use ( $now ) {
				return ( $now - $ts ) <= self::LOCK_TTL;
			} );

			return count( $active );
		}

		/**
		 * Attempt to acquire a slot lock for the current session.
		 * Takes into account both committed orders and active locks from other sessions.
		 *
		 * @param string $date    Y-m-d.
		 * @param string $slot_id Slot ID.
		 *
		 * @return bool True if lock was acquired (or refreshed), false if slot is full.
		 */
		public static function acquire_slot_lock( $date, $slot_id ) {
			if ( ! $date || ! $slot_id ) {
				return true; // Nothing to lock
			}

			if ( ! Wpcdt_Helper::is_valid_date( $date ) ) {
				return false;
			}

			// Verify the slot actually exists and is active before touching transients
			$slot = Wpcdt_Slots::get_slot( $slot_id );

			if ( ! $slot || ( isset( $slot['status'] ) && 'active' !== $slot['status'] ) ) {
				return false;
			}

			$session_id = self::get_session_id();

			if ( '' === $session_id ) {
				return false;
			}

			$transient_key = self::build_lock_key( $date, $slot_id );
			$now           = time();

			// Fetch existing lock map
			$locks = get_transient( $transient_key );

			if ( ! is_array( $locks ) ) {
				$locks = [];
			}

			// Evict expired entries
			foreach ( $locks as $sid => $ts ) {
				if ( ( $now - $ts ) > self::LOCK_TTL ) {
					unset( $locks[ $sid ] );
				}
			}

			// If this session already holds a lock, just refresh the timestamp
			if ( isset( $locks[ $session_id ] ) ) {
				$locks[ $session_id ] = $now;
				set_transient( $transient_key, $locks, self::LOCK_TTL );

				return true;
			}

			// Throttle new lock acquisitions per IP to mitigate automated slot exhaustion
			if ( self::is_rate_limited() ) {
				return false;
			}

			// Check slot capacity before granting a new lock
			$capacity = isset( $slot['capacity'] ) && $slot['capacity'] !== '' ? absint( $slot['capacity'] ) : 0;

			if ( $capacity > 0 ) {
				$booked = self::get_booked_count( $date, $slot_id );
				$locked = count( $locks ); // already active locks (excluding current session)

				if ( $booked + $locked >= $capacity ) {
					return false; // Slot is effectively full
				}
			}

			// Grant new lock
			$locks[ $session_id ] = $now;
			set_transient( $transient_key, $locks, self::LOCK_TTL );

			return true;
		}

		/**
		 * Release the slot lock held by the current session.
		 *
		 * @param string $date    Y-m-d.
		 * @param string $slot_id Slot ID.
		 */
		public static function release_slot_lock( $date, $slot_id ) {
			if ( ! $date || ! $slot_id || ! Wpcdt_Helper::is_valid_date( $date ) ) {
				return;
			}

			$session_id = self::get_session_id();

			if ( '' === $session_id ) {
				return;
			}

			$transient_key = self::build_lock_key( $date, $slot_id );

			$locks = get_transient( $transient_key );

			if ( ! is_array( $locks ) ) {
				return;
			}

			unset( $locks[ $session_id ] );

			if ( empty( $locks ) ) {
				delete_transient( $transient_key );
			} else {
				set_transient( $transient_key, $locks, self::LOCK_TTL );
			}
		}

		/**
		 * Atomically increment the booked count for a date + slot.
		 * Uses autoload=no to keep memory lean for future-date keys.
		 *
		 * @param string $date    Y-m-d.
		 * @param string $slot_id Slot ID.
		 *
		 * @return int New count.
		 */
		public static function increment( $date, $slot_id ) {
			global $wpdb;

			if ( ! Wpcdt_Helper::is_valid_date( $date ) || '' === sanitize_key( $slot_id ) ) {
				return 0;
			}

			$key = self::build_key( $date, $slot_id );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic SQL counter increment
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no')
					 ON DUPLICATE KEY UPDATE option_value = CAST(option_value AS UNSIGNED) + 1",
					$key
				)
			);

			wp_cache_delete( $key, 'options' );
			wp_cache_delete( 'notoptions', 'options' );

			// The per-day order limit may now be reached; drop the cached available dates.
			Wpcdt_Calendar::invalidate_cache();

			return self::get_booked_count( $date, $slot_id );
		}

		/**
		 * Atomically decrement the booked count for a date + slot (e.g., on order cancel/refund).
		 *
		 * @param string $date    Y-m-d.
		 * @param string $slot_id Slot ID.
		 *
		 * @return int New count (minimum 0).
		 */
		public static function decrement( $date, $slot_id ) {
			global $wpdb;

			if ( ! Wpcdt_Helper::is_valid_date( $date ) || '' === sanitize_key( $slot_id ) ) {
				return 0;
			}

			$key = self::build_key( $date, $slot_id );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic SQL counter decrement
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->options}
					 SET option_value = IF(CAST(option_value AS UNSIGNED) > 0, CAST(option_value AS UNSIGNED) - 1, 0)
					 WHERE option_name = %s",
					$key
				)
			);

			wp_cache_delete( $key, 'options' );

			// A date may have been freed up; drop the cached available dates.
			Wpcdt_Calendar::invalidate_cache();

			return self::get_booked_count( $date, $slot_id );
		}

		/**
		 * Check if a given slot on a given date is available (not full).
		 * Counts both committed bookings and active checkout locks.
		 *
		 * @param string $date                Y-m-d.
		 * @param string $slot_id             Slot ID.
		 * @param bool   $exclude_own_session Ignore the current session's own lock (use at checkout validation,
		 *                                    where the customer's lock must not block their own order).
		 *
		 * @return bool
		 */
		public static function is_available( $date, $slot_id, $exclude_own_session = false ) {
			$slot = Wpcdt_Slots::get_slot( $slot_id );

			if ( ! $slot ) {
				return false;
			}

			$capacity = isset( $slot['capacity'] ) && $slot['capacity'] !== '' ? absint( $slot['capacity'] ) : 0;

			// Zero capacity = unlimited
			if ( $capacity === 0 ) {
				return true;
			}

			$booked = self::get_booked_count( $date, $slot_id );
			$locked = self::get_lock_count( $date, $slot_id, $exclude_own_session );

			return ( $booked + $locked ) < $capacity;
		}

		/**
		 * Clean up capacity entries for past dates (run via WP cron).
		 */
		public static function cleanup_past_dates() {
			global $wpdb;

			// Keep only entries for dates from 7 days ago onwards
			$cutoff = gmdate( 'Y-m-d', strtotime( '-7 days' ) );
			$prefix = self::OPTION_PREFIX;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cron cleanup query, caching not applicable
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
					$wpdb->esc_like( $prefix ) . '%'
				)
			);

			foreach ( $rows as $option_name ) {
				// Extract date portion from key: wpcdt_capacity_{date}_{slot_id}
				$suffix = substr( $option_name, strlen( $prefix ) );
				$parts  = explode( '_', $suffix );
				$date   = $parts[0] ?? '';

				if ( Wpcdt_Helper::is_valid_date( $date ) && $date < $cutoff ) {
					delete_option( $option_name );
				}
			}
		}
	}

	/**
	 * Shortcut function for Wpcdt_Capacity singleton.
	 *
	 * @return Wpcdt_Capacity
	 */
	function Wpcdt_Capacity() {
		return Wpcdt_Capacity::instance();
	}
}
