<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcdt_Slots' ) ) {
	class Wpcdt_Slots {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		protected function __construct() {}

		/**
		 * Get all configured time slots (active only by default).
		 *
		 * @param bool $active_only Return only active slots.
		 *
		 * @return array
		 */
		public static function get_slots( $active_only = true ) {
			$slots = Wpcdt_Helper::get_slots();

			if ( $active_only ) {
				$slots = array_filter( $slots, function ( $slot ) {
					return ! isset( $slot['status'] ) || $slot['status'] === 'active';
				} );
			}

			return array_values( $slots );
		}

		/**
		 * Check whether a slot is allowed for the given shipping context.
		 * Shipping restrictions are a Premium-only feature, so the Free edition always allows all shipping contexts.
		 *
		 * @param array $slot    Slot data.
		 * @param array $context { zone_id: int|null, instance_id: int } Shipping context.
		 *
		 * @return bool
		 */
		public static function matches_shipping( $slot, $context ) {
			return true;
		}

		/**
		 * Check whether a slot (by ID) is allowed for the shipping context of the current cart.
		 *
		 * @param string $slot_id Slot identifier.
		 *
		 * @return bool
		 */
		public static function is_slot_allowed_for_cart( $slot_id ) {
			$slot = self::get_slot( $slot_id );

			if ( ! $slot ) {
				return false;
			}

			return self::matches_shipping( $slot, Wpcdt_Helper::get_cart_shipping_context() );
		}

		/**
		 * Get slots available for a specific date (checks capacity, day-of-week,
		 * category and shipping zone / method restrictions).
		 *
		 * @param string $date   Y-m-d date.
		 * @param array  $args   Optional context args:
		 *                       - cart_category_ids    int[]    Product category IDs in the cart.
		 *                       - shipping_zone_id     int|null Shipping zone ID.
		 *                       - shipping_instance_id int      Shipping method instance ID.
		 *                       Shipping args fall back to the current cart session when omitted.
		 *
		 * @return array Slots with availability info.
		 */
		public static function get_available_slots( $date, $args = [] ) {
			$all_slots = self::get_slots( true );

			// Determine the 3-letter day abbreviation for this date (sun/mon/.../sat)
			$day_abbr = strtolower( gmdate( 'D', strtotime( $date ) ) );

			$result         = [];
			$can_view_stats = current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
			$has_max_fee    = array_key_exists( 'max_fee', $args ) && null !== $args['max_fee'];
			$max_fee        = $has_max_fee ? (float) $args['max_fee'] : 0.0;
			$fee_subtotal   = isset( $args['order_subtotal'] ) ? (float) $args['order_subtotal'] : 0.0;

			foreach ( $all_slots as $slot ) {
				// Filter by day-of-week if 'days' is configured and non-empty
				$slot_days = isset( $slot['days'] ) && is_array( $slot['days'] )
					? array_filter( $slot['days'] ) // remove empty values
					: [];

				if ( ! empty( $slot_days ) && ! in_array( $day_abbr, $slot_days, true ) ) {
					continue; // This slot is not available on this day
				}

				$slot_id = $slot['id'] ?? '';

				// Optional fee ceiling filter (used by customer rescheduling so higher-fee slots cannot be chosen for free)
				if ( $has_max_fee ) {
					$calculated_fee = self::calculate_slot_fee( $slot_id, $fee_subtotal );

					if ( $calculated_fee > ( $max_fee + 0.0001 ) ) {
						continue;
					}
				}

				$capacity = isset( $slot['capacity'] ) && $slot['capacity'] !== '' ? absint( $slot['capacity'] ) : 0;
				$booked   = Wpcdt_Capacity::get_booked_count( $date, $slot_id );
				$locked   = Wpcdt_Capacity::get_lock_count( $date, $slot_id, true );
				$is_full  = $capacity > 0 && ( $booked + $locked ) >= $capacity;
				$fee      = isset( $slot['fee'] ) ? floatval( $slot['fee'] ) : 0;
				$fee_type = $slot['fee_type'] ?? 'fixed';

				$slot_data = [
					'id'        => $slot_id,
					'name'      => $slot['name'] ?? '',
					'time_from' => $slot['time_from'] ?? '',
					'time_to'   => $slot['time_to'] ?? '',
					'fee'       => $fee,
					'fee_type'  => $fee_type,
					'is_full'   => $is_full,
					'available' => ! $is_full,
				];

				if ( $can_view_stats ) {
					$slot_data['capacity'] = $capacity;
					$slot_data['booked']   = $booked;
				}

				$result[] = apply_filters( 'wpcdt_slot_data', $slot_data, $date, $args );
			}

			return apply_filters( 'wpcdt_available_slots', $result, $date, $args );
		}

		/**
		 * Get a single slot by its ID.
		 *
		 * @param string $slot_id Slot identifier.
		 *
		 * @return array|null
		 */
		public static function get_slot( $slot_id ) {
			$slots = Wpcdt_Helper::get_slots();

			foreach ( $slots as $slot ) {
				if ( isset( $slot['id'] ) && $slot['id'] === $slot_id ) {
					return $slot;
				}
			}

			return null;
		}

		/**
		 * Calculate the fee amount for a given slot.
		 *
		 * @param string $slot_id Slot identifier.
		 * @param float  $cart_total Current cart total for percentage calculation.
		 *
		 * @return float
		 */
		public static function calculate_slot_fee( $slot_id, $cart_total = 0 ) {
			$slot = self::get_slot( $slot_id );

			if ( ! $slot ) {
				return 0;
			}

			$fee      = isset( $slot['fee'] ) ? floatval( $slot['fee'] ) : 0;
			$fee_type = $slot['fee_type'] ?? 'fixed';

			if ( $fee <= 0 ) {
				return 0;
			}

			if ( $fee_type === 'percent' && $cart_total > 0 ) {
				return round( $cart_total * $fee / 100, 2 );
			}

			return $fee;
		}

		/**
		 * Get default base slot structure.
		 *
		 * @return array
		 */
		public static function get_base_slot() {
			return [
				'id'                   => '',
				'name'                 => '',
				'time_from'            => '',
				'time_to'              => '',
				'fee'                  => '',
				'fee_type'             => 'fixed',
				'capacity'             => '',
				'status'               => 'active',
				'days'                 => [], // Empty = available on all days; fill with sun/mon/.../sat to restrict
				'restricted_categories' => [], // Empty = no restriction; fill with term_id to restrict by product category
				'restricted_shipping'  => [], // Empty = all shipping options; entries: "zone:{id}" (whole zone) or "method:{instance_id}"
			];
		}
	}

	/**
	 * Shortcut function for Wpcdt_Slots singleton.
	 *
	 * @return Wpcdt_Slots
	 */
	function Wpcdt_Slots() {
		return Wpcdt_Slots::instance();
	}
}
