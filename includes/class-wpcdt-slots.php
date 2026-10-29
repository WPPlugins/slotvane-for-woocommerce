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
		 *
		 * The slot's 'restricted_shipping' list holds entries of the form:
		 *  - "zone:{zone_id}"        => every shipping method of that zone
		 *  - "method:{instance_id}"   => one specific shipping method instance
		 * An empty list means no restriction. Otherwise the slot is allowed when ANY entry matches.
		 *
		 * @param array $slot    Slot data.
		 * @param array $context { zone_id: int|null, instance_id: int } Shipping context.
		 *
		 * @return bool
		 */
		public static function matches_shipping( $slot, $context ) {
			$restricted = isset( $slot['restricted_shipping'] ) ? (array) $slot['restricted_shipping'] : [];

			if ( empty( $restricted ) ) {
				return true;
			}

			// Zone ID 0 is valid ("Locations not covered by your other zones")
			$zone_id     = $context['zone_id'] ?? null;
			$instance_id = absint( $context['instance_id'] ?? 0 );

			if ( null !== $zone_id && in_array( 'zone:' . (int) $zone_id, $restricted, true ) ) {
				return true;
			}

			if ( $instance_id && in_array( 'method:' . $instance_id, $restricted, true ) ) {
				return true;
			}

			return false;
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

			$result = [];

			// Category IDs present in the cart (passed via $args or collected from WC cart)
			$cart_category_ids = [];

			if ( isset( $args['cart_category_ids'] ) ) {
				$cart_category_ids = array_map( 'absint', (array) $args['cart_category_ids'] );
			} elseif ( function_exists( 'WC' ) && WC()->cart ) {
				foreach ( WC()->cart->get_cart() as $item ) {
					$terms = get_the_terms( $item['product_id'], 'product_cat' );
					if ( $terms && ! is_wp_error( $terms ) ) {
						foreach ( $terms as $term ) {
							$cart_category_ids[] = $term->term_id;
						}
					}
				}
				$cart_category_ids = array_unique( $cart_category_ids );
			}

			// Shipping context (zone + chosen method instance), resolved lazily only when a slot needs it
			$shipping_context = null;

			if ( array_key_exists( 'shipping_zone_id', $args ) || array_key_exists( 'shipping_instance_id', $args ) ) {
				$shipping_context = [
					'zone_id'     => isset( $args['shipping_zone_id'] ) ? (int) $args['shipping_zone_id'] : null,
					'instance_id' => absint( $args['shipping_instance_id'] ?? 0 ),
				];
			}

			foreach ( $all_slots as $slot ) {
				// Filter by day-of-week if 'days' is configured and non-empty
				$slot_days = isset( $slot['days'] ) && is_array( $slot['days'] )
					? array_filter( $slot['days'] ) // remove empty values
					: [];

				if ( ! empty( $slot_days ) && ! in_array( $day_abbr, $slot_days, true ) ) {
					continue; // This slot is not available on this day
				}

				// Filter by product category restrictions
				$restricted_cats = isset( $slot['restricted_categories'] )
					? array_filter( array_map( 'absint', (array) $slot['restricted_categories'] ) )
					: [];

				if ( ! empty( $restricted_cats ) ) {
					// Slot is restricted — cart must contain at least one matching category
					if ( empty( array_intersect( $restricted_cats, $cart_category_ids ) ) ) {
						continue;
					}
				}

				// Filter by shipping zone / shipping method restrictions
				if ( ! empty( $slot['restricted_shipping'] ) ) {
					if ( null === $shipping_context ) {
						$shipping_context = Wpcdt_Helper::get_cart_shipping_context();
					}

					if ( ! self::matches_shipping( $slot, $shipping_context ) ) {
						continue;
					}
				}

				$slot_id  = $slot['id'] ?? '';
				$capacity = isset( $slot['capacity'] ) && $slot['capacity'] !== '' ? absint( $slot['capacity'] ) : 0;
				$booked   = Wpcdt_Capacity::get_booked_count( $date, $slot_id );
				$is_full  = $capacity > 0 && $booked >= $capacity;
				$fee      = isset( $slot['fee'] ) ? floatval( $slot['fee'] ) : 0;
				$fee_type = $slot['fee_type'] ?? 'fixed';

				$result[] = apply_filters( 'wpcdt_slot_data', [
					'id'        => $slot_id,
					'name'      => $slot['name'] ?? '',
					'time_from' => $slot['time_from'] ?? '',
					'time_to'   => $slot['time_to'] ?? '',
					'fee'       => $fee,
					'fee_type'  => $fee_type,
					'capacity'  => $capacity,
					'booked'    => $booked,
					'is_full'   => $is_full,
					'available' => ! $is_full,
				], $date, $args );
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
