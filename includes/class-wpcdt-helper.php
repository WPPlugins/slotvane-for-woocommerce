<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcdt_Helper' ) ) {
	class Wpcdt_Helper {
		protected static $instance = null;

		// Cached settings array
		protected static $settings = [];

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		protected function __construct() {
			self::$settings = (array) get_option( 'wpcdt_settings', [] );
		}

		/**
		 * Get a specific setting value with a fallback default.
		 *
		 * @param string $key     Option key.
		 * @param mixed  $default Default value.
		 *
		 * @return mixed
		 */
		public static function get_setting( $key, $default = '' ) {
			self::$settings = (array) get_option( 'wpcdt_settings', [] );

			return isset( self::$settings[ $key ] ) ? self::$settings[ $key ] : $default;
		}

		/**
		 * Get all settings.
		 *
		 * @return array
		 */
		public static function get_settings() {
			self::$settings = (array) get_option( 'wpcdt_settings', [] );

			return self::$settings;
		}

		/**
		 * Recursively sanitize an array.
		 *
		 * @param array $arr Input array.
		 *
		 * @return array
		 */
		public static function sanitize_array( $arr ) {
			foreach ( (array) $arr as $k => $v ) {
				if ( is_array( $v ) ) {
					$arr[ $k ] = self::sanitize_array( $v );
				} else {
					$arr[ $k ] = sanitize_text_field( $v );
				}
			}

			return $arr;
		}

		/**
		 * Generate a unique random key.
		 *
		 * @return string
		 */
		public static function generate_key() {
			$key         = '';
			$key_str     = apply_filters( 'wpcdt_key_characters', 'abcdefghijklmnopqrstuvwxyz0123456789' );
			$key_str_len = strlen( $key_str );

			for ( $i = 0; $i < apply_filters( 'wpcdt_key_length', 8 ); $i++ ) {
				$key .= $key_str[ random_int( 0, $key_str_len - 1 ) ];
			}

			if ( is_numeric( $key ) ) {
				$key = self::generate_key();
			}

			return apply_filters( 'wpcdt_generate_key', $key );
		}

		/**
		 * Get list of available time slots.
		 *
		 * @return array
		 */
		public static function get_slots() {
			$slots = (array) get_option( 'wpcdt_slots', [] );

			return apply_filters( 'wpcdt_get_slots', $slots );
		}

		/**
		 * Get blocked/holiday dates list.
		 *
		 * @return array
		 */
		public static function get_blocked_dates() {
			return (array) get_option( 'wpcdt_blocked_dates', [] );
		}

		/**
		 * Get list of working days as 3-letter lowercase abbreviations (sun/mon/tue/wed/thu/fri/sat).
		 *
		 * @return array
		 */
		public static function get_working_days() {
			$default = [ 'mon', 'tue', 'wed', 'thu', 'fri' ]; // Mon-Fri by default

			return (array) self::get_setting( 'working_days', $default );
		}

		/**
		 * Get minimum lead time in days.
		 *
		 * @return int
		 */
		public static function get_min_lead_time() {
			return absint( self::get_setting( 'min_lead_time', 1 ) );
		}

		/**
		 * Compute effective minimum lead time for the current cart.
		 *
		 * Scans per-category lead time rules. For each rule whose categories
		 * intersect with categories in the cart, the rule's lead time is
		 * considered. The result is the MAX of all matching rule lead times,
		 * with the global default as a minimum floor.
		 *
		 * Falls back to global min_lead_time when:
		 * - No rules are configured, OR
		 * - Cart is empty or unavailable, OR
		 * - No rule category matches any cart item category.
		 *
		 * @return int Lead time in days.
		 */
		public static function get_cart_lead_time() {
			$global_lead = self::get_min_lead_time();
			$rules       = (array) get_option( 'wpcdt_lead_time_rules', [] );

			if ( empty( $rules ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
				return $global_lead;
			}

			// Collect all product category term IDs from the cart
			$cart_cat_ids = [];

			foreach ( WC()->cart->get_cart() as $item ) {
				$terms = get_the_terms( $item['product_id'], 'product_cat' );

				if ( $terms && ! is_wp_error( $terms ) ) {
					foreach ( $terms as $term ) {
						$cart_cat_ids[] = $term->term_id;
					}
				}
			}

			if ( empty( $cart_cat_ids ) ) {
				return $global_lead;
			}

			$cart_cat_ids    = array_unique( $cart_cat_ids );
			$matched_max     = null;

			foreach ( $rules as $rule ) {
				$rule_cats = array_filter( array_map( 'absint', (array) ( $rule['categories'] ?? [] ) ) );

				if ( empty( $rule_cats ) ) {
					continue;
				}

				if ( ! empty( array_intersect( $rule_cats, $cart_cat_ids ) ) ) {
					$rule_lead   = absint( $rule['lead_time'] ?? 0 );
					$matched_max = ( $matched_max === null ) ? $rule_lead : max( $matched_max, $rule_lead );
				}
			}

			// If at least one rule matched, use MAX(matched_lead, global_default)
			// so the global default still acts as a floor
			if ( $matched_max !== null ) {
				return max( $matched_max, $global_lead );
			}

			return $global_lead;
		}

		/**
		 * Get maximum bookable days ahead.
		 *
		 * @return int
		 */
		public static function get_max_days_ahead() {
			return absint( self::get_setting( 'max_days_ahead', 30 ) );
		}

		/**
		 * Get cutoff time (H:i format, e.g. "14:00").
		 *
		 * @return string
		 */
		public static function get_cutoff_time() {
			return sanitize_text_field( self::get_setting( 'cutoff_time', '' ) );
		}

		/**
		 * Check if a given date (Y-m-d) is blocked.
		 *
		 * @param string $date Date in Y-m-d format.
		 *
		 * @return bool
		 */
		public static function is_date_blocked( $date ) {
			$blocked = self::get_blocked_dates();

			foreach ( $blocked as $blocked_date ) {
				if ( isset( $blocked_date['date'] ) && $blocked_date['date'] === $date ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Check if a given date timestamp is a working day.
		 * Accepts either a Unix timestamp or a day abbreviation string (sun/mon/tue/...).
		 *
		 * @param int|string $dow Unix timestamp OR 3-letter day abbreviation.
		 *
		 * @return bool
		 */
		public static function is_working_day( $dow ) {
			// Accept a timestamp: convert to lowercase 3-letter abbreviation
			if ( is_int( $dow ) ) {
				$dow = strtolower( gmdate( 'D', $dow ) );
			}

			return in_array( strtolower( (string) $dow ), self::get_working_days(), true );
		}

		/**
		 * Format a date for display using configured format.
		 *
		 * @param string $date Date in Y-m-d format.
		 *
		 * @return string
		 */
		public static function format_date( $date ) {
			$format = sanitize_text_field( self::get_setting( 'date_format', 'D, M j, Y' ) );

			return date_i18n( $format, strtotime( $date ) );
		}

		/**
		 * Get the label for a slot by its ID.
		 *
		 * @param string $slot_id Slot identifier.
		 *
		 * @return string
		 */
		public static function get_slot_label( $slot_id ) {
			$slots = self::get_slots();

			foreach ( $slots as $slot ) {
				if ( isset( $slot['id'] ) && $slot['id'] === $slot_id ) {
					return ! empty( $slot['name'] ) ? $slot['name'] : $slot_id;
				}
			}

			return $slot_id;
		}

		/**
		 * Get the instance ID of the shipping method currently chosen in the cart session.
		 *
		 * @return int Shipping method instance ID, or 0 if none is chosen.
		 */
		public static function get_chosen_shipping_instance_id() {
			if ( ! function_exists( 'WC' ) || ! WC()->session ) {
				return 0;
			}

			$chosen = WC()->session->get( 'chosen_shipping_methods' );

			if ( empty( $chosen ) || ! is_array( $chosen ) ) {
				return 0;
			}

			// Rate ID format: "flat_rate:19" => method id : instance id
			$parts = explode( ':', (string) reset( $chosen ) );

			return isset( $parts[1] ) ? absint( $parts[1] ) : 0;
		}

		/**
		 * Get the shipping zone ID matching the current cart.
		 *
		 * @return int|null Zone ID (0 = "Locations not covered by your other zones"), or null if unknown.
		 */
		public static function get_cart_shipping_zone_id() {
			if ( ! function_exists( 'WC' ) || ! class_exists( 'WC_Shipping_Zones' ) ) {
				return null;
			}

			if ( WC()->cart ) {
				$packages = WC()->cart->get_shipping_packages();
				$package  = is_array( $packages ) ? reset( $packages ) : false;

				if ( ! empty( $package ) ) {
					$zone = wc_get_shipping_zone( $package );

					if ( $zone instanceof WC_Shipping_Zone ) {
						return (int) $zone->get_id();
					}
				}
			}

			// Fallback: derive the zone from the chosen shipping method instance
			$instance_id = self::get_chosen_shipping_instance_id();

			if ( $instance_id ) {
				$zone = WC_Shipping_Zones::get_zone_by( 'instance_id', $instance_id );

				if ( $zone instanceof WC_Shipping_Zone ) {
					return (int) $zone->get_id();
				}
			}

			return null;
		}

		/**
		 * Get the shipping context (zone + chosen method instance) of the current cart.
		 *
		 * @return array { zone_id: int|null, instance_id: int }
		 */
		public static function get_cart_shipping_context() {
			return [
				'zone_id'     => self::get_cart_shipping_zone_id(),
				'instance_id' => self::get_chosen_shipping_instance_id(),
			];
		}

		/**
		 * Get a string key identifying the shipping zone + chosen method of the current cart.
		 * Used by checkout JS to detect when slots need to be reloaded.
		 *
		 * @return string Format "zone:instance" (zone is empty when unknown).
		 */
		public static function get_cart_shipping_key() {
			$context = self::get_cart_shipping_context();

			return ( null === $context['zone_id'] ? '' : (int) $context['zone_id'] ) . ':' . (int) $context['instance_id'];
		}

		/**
		 * Get the shipping context (zone + shipping method instance) of an existing order.
		 *
		 * @param \WC_Order $order WooCommerce order.
		 *
		 * @return array { zone_id: int|null, instance_id: int }
		 */
		public static function get_order_shipping_context( $order ) {
			$context = [
				'zone_id'     => null,
				'instance_id' => 0,
			];

			if ( ! $order instanceof WC_Order || ! class_exists( 'WC_Shipping_Zones' ) ) {
				return $context;
			}

			foreach ( $order->get_shipping_methods() as $item ) {
				$context['instance_id'] = absint( $item->get_instance_id() );
				break;
			}

			if ( $context['instance_id'] ) {
				$zone = WC_Shipping_Zones::get_zone_by( 'instance_id', $context['instance_id'] );

				if ( $zone instanceof WC_Shipping_Zone ) {
					$context['zone_id'] = (int) $zone->get_id();

					return $context;
				}
			}

			// Fallback: match the zone using the order's shipping destination
			$zone = WC_Shipping_Zones::get_zone_matching_package( [
				'destination' => [
					'country'  => $order->get_shipping_country(),
					'state'    => $order->get_shipping_state(),
					'postcode' => $order->get_shipping_postcode(),
				],
			] );

			if ( $zone instanceof WC_Shipping_Zone ) {
				$context['zone_id'] = (int) $zone->get_id();
			}

			return $context;
		}

		/**
		 * Get all shipping zones with their shipping methods (used by the admin slot editor).
		 *
		 * @return array Zone ID => [ 'name' => string, 'methods' => [ instance_id => title ] ]
		 */
		public static function get_shipping_zones_with_methods() {
			static $cache = null;

			if ( null !== $cache ) {
				return $cache;
			}

			$cache = [];

			if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
				return $cache;
			}

			$zones = WC_Shipping_Zones::get_zones();

			// "Locations not covered by your other zones" (ID 0)
			$zones[0] = [ 'zone_id' => 0 ];

			foreach ( $zones as $zone_data ) {
				$zone = new WC_Shipping_Zone( $zone_data['zone_id'] );

				$methods = [];

				foreach ( $zone->get_shipping_methods() as $method ) {
					$title = $method->get_title() ?: $method->get_method_title();
					$title = sprintf( '%s (#%d)', $title, (int) $method->get_instance_id() );

					if ( 'yes' !== $method->enabled ) {
						/* translators: %s: shipping method title */
						$title = sprintf( esc_html__( '%s (disabled)', 'slotvane-for-woocommerce' ), $title );
					}

					$methods[ (int) $method->get_instance_id() ] = $title;
				}

				$cache[ (int) $zone->get_id() ] = [
					'name'    => $zone->get_zone_name(),
					'methods' => $methods,
				];
			}

			return $cache;
		}

		/**
		 * Check if wpced (WPC Estimated Delivery Date) is active.
		 *
		 * @return bool
		 */
		public static function is_wpced_active() {
			return defined( 'WPCED_VERSION' );
		}
	}

	/**
	 * Shortcut function for Wpcdt_Helper singleton.
	 *
	 * @return Wpcdt_Helper
	 */
	function Wpcdt_Helper() {
		return Wpcdt_Helper::instance();
	}
}
