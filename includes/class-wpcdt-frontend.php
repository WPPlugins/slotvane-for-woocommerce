<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcdt_Frontend' ) ) {
	class Wpcdt_Frontend {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		protected function __construct() {
			if ( ! Wpcdt_Helper::is_enabled() ) {
				return;
			}

			// Enqueue frontend assets
			add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );

			// Render the date/slot picker on checkout (classic) — validate against strict hook allowlist
			$position          = Wpcdt_Helper::get_setting( 'checkout_position', 'woocommerce_review_order_before_payment' );
			$allowed_positions = Wpcdt_Helper::get_allowed_checkout_positions();

			if ( $position && 'none' !== $position && in_array( $position, $allowed_positions, true ) ) {
				add_action( $position, [ $this, 'render_checkout_picker' ], 20 );
			}

			// Handle AJAX: get available slots for a selected date
			add_action( 'wc_ajax_wpcdt_get_slots', [ $this, 'ajax_get_slots' ] );

			// Handle AJAX: set selected date/slot in session
			add_action( 'wc_ajax_wpcdt_set_selection', [ $this, 'ajax_set_selection' ] );

			// Handle AJAX: get updated available dates (called on checkout cart update)
			add_action( 'wc_ajax_wpcdt_get_cart_dates', [ $this, 'ajax_get_cart_dates' ] );

			// Inject updated available dates into WC order-review fragments
			add_filter( 'woocommerce_update_order_review_fragments', [ $this, 'inject_date_fragment' ] );

			// Validate selection at checkout
			add_action( 'woocommerce_checkout_process', [ $this, 'validate_checkout' ] );

			// Shortcodes for custom placement (e.g. when checkout position is set to None)
			add_shortcode( 'wpcdt_picker', [ $this, 'shortcode_picker' ] );
			add_shortcode( 'wpcdt_delivery_picker', [ $this, 'shortcode_picker' ] );
			add_shortcode( 'wpcdt_delivery_date_picker', [ $this, 'shortcode_picker' ] );

			// Inject wpced integration if wpced is active
			if ( Wpcdt_Helper::is_wpced_active() ) {
				add_filter( 'wpced_get_date', [ $this, 'wpced_override_date' ], 20, 3 );
			}
		}

		/**
		 * Enqueue frontend scripts and styles.
		 *
		 * @param bool $force Force enqueue even if not on standard checkout/cart page.
		 */
		public function enqueue_scripts( $force = false ) {
			if ( ! $force && ! is_checkout() && ! is_cart() ) {
				return;
			}

			wp_enqueue_style(
				'wpcdt-frontend',
				WPCDT_URI . 'assets/css/frontend.css',
				[],
				WPCDT_VERSION
			);

			wp_enqueue_script(
				'wpcdt-frontend',
				WPCDT_URI . 'assets/js/frontend.js',
				[],
				WPCDT_VERSION,
				true
			);

			$available_dates = Wpcdt_Calendar::get_available_dates( [
				'min_lead_time' => Wpcdt_Helper::get_cart_lead_time(),
			] );
			$slots_enabled   = Wpcdt_Helper::get_setting( 'slots_enabled', 'yes' ) === 'yes';
			$slot_required   = Wpcdt_Helper::get_setting( 'slot_required', 'no' ) === 'yes';
			$required        = Wpcdt_Helper::get_setting( 'date_required', 'yes' ) === 'yes';
			$first_day       = absint( Wpcdt_Helper::get_setting( 'first_day_of_week', 1 ) );
			$slot_style      = Wpcdt_Helper::get_setting( 'slot_style', 'grid' );

			wp_localize_script( 'wpcdt-frontend', 'wpcdt_vars', [
				'wc_ajax_url'          => WC_AJAX::get_endpoint( '%%endpoint%%' ),
				'nonce'                => wp_create_nonce( 'wpcdt-security' ),
				'available_dates'      => $available_dates,
				'slots_enabled'        => $slots_enabled,
				'slot_required'        => $slot_required,
				'slot_style'           => $slot_style,
				'required'             => $required,
				'first_day'            => $first_day,
				'i18n'                 => [
					'select_date'          => esc_html__( 'Please select a delivery date.', 'slotvane-for-woocommerce' ),
					'select_slot'          => esc_html__( 'Please select a time slot.', 'slotvane-for-woocommerce' ),
					'slot_required_notice' => esc_html__( 'Selecting a time slot is required.', 'slotvane-for-woocommerce' ),
					'no_slots'             => esc_html__( 'No slots available for this date.', 'slotvane-for-woocommerce' ),
					'no_slots_notice'      => esc_html__( 'No time slots available for this date. Please select another date.', 'slotvane-for-woocommerce' ),
					'slot_full'            => esc_html__( 'Full', 'slotvane-for-woocommerce' ),
					'loading'              => esc_html__( 'Loading...', 'slotvane-for-woocommerce' ),
					'date_label'           => Wpcdt_Helper::get_setting( 'date_label', esc_html__( 'Delivery Date', 'slotvane-for-woocommerce' ) ),
					'slot_label'           => Wpcdt_Helper::get_setting( 'slot_label', esc_html__( 'Delivery Time Slot', 'slotvane-for-woocommerce' ) ),
				],
				'months'          => [
					esc_html__( 'January', 'slotvane-for-woocommerce' ),
					esc_html__( 'February', 'slotvane-for-woocommerce' ),
					esc_html__( 'March', 'slotvane-for-woocommerce' ),
					esc_html__( 'April', 'slotvane-for-woocommerce' ),
					esc_html__( 'May', 'slotvane-for-woocommerce' ),
					esc_html__( 'June', 'slotvane-for-woocommerce' ),
					esc_html__( 'July', 'slotvane-for-woocommerce' ),
					esc_html__( 'August', 'slotvane-for-woocommerce' ),
					esc_html__( 'September', 'slotvane-for-woocommerce' ),
					esc_html__( 'October', 'slotvane-for-woocommerce' ),
					esc_html__( 'November', 'slotvane-for-woocommerce' ),
					esc_html__( 'December', 'slotvane-for-woocommerce' ),
				],
				'days_short'      => [
					esc_html__( 'Su', 'slotvane-for-woocommerce' ),
					esc_html__( 'Mo', 'slotvane-for-woocommerce' ),
					esc_html__( 'Tu', 'slotvane-for-woocommerce' ),
					esc_html__( 'We', 'slotvane-for-woocommerce' ),
					esc_html__( 'Th', 'slotvane-for-woocommerce' ),
					esc_html__( 'Fr', 'slotvane-for-woocommerce' ),
					esc_html__( 'Sa', 'slotvane-for-woocommerce' ),
				],
			] );

			// Countdown timer script
			$show_countdown = Wpcdt_Helper::get_setting( 'countdown_enabled', 'no' ) === 'yes';

			if ( $show_countdown ) {
				wp_enqueue_script(
					'wpcdt-countdown',
					WPCDT_URI . 'assets/js/countdown.js',
					[ 'wpcdt-frontend' ],
					WPCDT_VERSION,
					true
				);
				wp_localize_script( 'wpcdt-countdown', 'wpcdt_countdown_vars', [
					'cutoff_time' => Wpcdt_Helper::get_cutoff_time(),
					'next_date'   => Wpcdt_Calendar::get_earliest_date(),
					/* translators: [TIME] = remaining time, [DATE] = next available date */
					'text'        => Wpcdt_Helper::get_setting( 'countdown_text', esc_html__( 'Order within [TIME] for delivery on [DATE]', 'slotvane-for-woocommerce' ) ),
				] );
			}
		}

		/**
		 * Render the delivery date picker on checkout page.
		 */
		public function render_checkout_picker() {
			$date_label   = Wpcdt_Helper::get_setting( 'date_label', esc_html__( 'Delivery Date', 'slotvane-for-woocommerce' ) );
			$slot_label   = Wpcdt_Helper::get_setting( 'slot_label', esc_html__( 'Delivery Time Slot', 'slotvane-for-woocommerce' ) );
			$slots_enabled = Wpcdt_Helper::get_setting( 'slots_enabled', 'yes' ) === 'yes';

			// Get previously selected values from session
			$selected_date = WC()->session ? WC()->session->get( 'wpcdt_delivery_date' ) : '';
			$selected_slot = WC()->session ? WC()->session->get( 'wpcdt_delivery_slot' ) : '';

			include WPCDT_DIR . 'templates/checkout/delivery-date-picker.php';
		}

		/**
		 * Shortcode handler for manual/custom placement.
		 * Shortcodes: [wpcdt_picker], [wpcdt_delivery_picker], [wpcdt_delivery_date_picker]
		 *
		 * @param array $atts Shortcode attributes.
		 *
		 * @return string Output HTML.
		 */
		public function shortcode_picker( $atts = [] ) {
			if ( ! Wpcdt_Helper::is_enabled() ) {
				return '';
			}

			$this->enqueue_scripts( true );

			ob_start();
			$this->render_checkout_picker();

			return ob_get_clean();
		}

		/**
		 * AJAX handler: return available slots JSON for a given date.
		 */
		public function ajax_get_slots() {
			check_ajax_referer( 'wpcdt-security', 'nonce' );

			$date = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';

			if ( ! Wpcdt_Helper::is_valid_date( $date ) ) {
				wp_send_json_error( [ 'message' => esc_html__( 'Invalid date.', 'slotvane-for-woocommerce' ) ] );
			}

			// Validate date is available (including per-category cart lead time)
			$date_args = [
				'min_lead_time' => Wpcdt_Helper::get_cart_lead_time(),
			];

			if ( ! Wpcdt_Calendar::is_date_available( $date, $date_args ) ) {
				wp_send_json_error( [ 'message' => esc_html__( 'Date not available.', 'slotvane-for-woocommerce' ) ] );
			}

			// Collect cart category IDs for slot restriction filtering
			$cart_category_ids = [];
			if ( WC()->cart ) {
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

			$slots = Wpcdt_Slots::get_available_slots( $date, [ 'cart_category_ids' => $cart_category_ids ] );
			wp_send_json_success( [ 'slots' => $slots ] );
		}

		/**
		 * AJAX handler: persist the selected date/slot in WC session.
		 */
		public function ajax_set_selection() {
			check_ajax_referer( 'wpcdt-security', 'nonce' );

			if ( ! WC()->session || ( ! is_user_logged_in() && ! WC()->session->has_session() ) ) {
				wp_send_json_error( [
					'message' => esc_html__( 'Your session has expired. Please refresh the page.', 'slotvane-for-woocommerce' ),
				] );
			}

			$date          = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
			$slot_id       = isset( $_POST['slot_id'] ) ? sanitize_text_field( wp_unslash( $_POST['slot_id'] ) ) : '';
			$slots_enabled = Wpcdt_Helper::get_setting( 'slots_enabled', 'yes' ) === 'yes';

			if ( ( '' !== $date || '' !== $slot_id ) && ( ! WC()->cart || WC()->cart->is_empty() ) ) {
				wp_send_json_error( [
					'message' => esc_html__( 'Your cart is empty.', 'slotvane-for-woocommerce' ),
				] );
			}

			if ( '' === $date ) {
				$slot_id = '';
			} else {
				$date_args = [
					'min_lead_time' => Wpcdt_Helper::get_cart_lead_time(),
				];

				if ( ! Wpcdt_Helper::is_valid_date( $date ) || ! Wpcdt_Calendar::is_date_available( $date, $date_args ) ) {
					wp_send_json_error( [
						'message' => esc_html__( 'The selected delivery date is not available.', 'slotvane-for-woocommerce' ),
					] );
				}
			}

			if ( ! $slots_enabled ) {
				$slot_id = '';
			} elseif ( '' !== $slot_id ) {
				$available_slots = Wpcdt_Slots::get_available_slots( $date );
				$valid_slot_ids  = array_column( $available_slots, 'id' );

				if ( ! in_array( $slot_id, $valid_slot_ids, true ) ) {
					wp_send_json_error( [
						'message' => esc_html__( 'The selected time slot is not available for this date.', 'slotvane-for-woocommerce' ),
					] );
				}
			}

			// Release previous slot lock if customer is changing selection
			$prev_date = WC()->session->get( 'wpcdt_delivery_date' );
			$prev_slot = WC()->session->get( 'wpcdt_delivery_slot' );

			if ( $prev_date && $prev_slot && ( $prev_date !== $date || $prev_slot !== $slot_id ) ) {
				Wpcdt_Capacity::release_slot_lock( $prev_date, $prev_slot );
			}

			// Try to acquire lock for new selection
			$lock_acquired = true;
			if ( $date && $slot_id ) {
				$lock_acquired = Wpcdt_Capacity::acquire_slot_lock( $date, $slot_id );
			}

			if ( ! $lock_acquired ) {
				wp_send_json_error( [
					'message'   => esc_html__( 'This time slot just became full. Please choose another slot.', 'slotvane-for-woocommerce' ),
					'slot_full' => true,
				] );
			}

			WC()->session->set( 'wpcdt_delivery_date', $date );
			WC()->session->set( 'wpcdt_delivery_slot', $slot_id );

			wp_send_json_success( [ 'date' => $date, 'slot_id' => $slot_id ] );
		}

		/**
		 * Validate delivery date/slot selection at checkout.
		 */
		public function validate_checkout() {
			if ( ! Wpcdt_Helper::is_enabled() ) {
				return;
			}

			$required      = Wpcdt_Helper::get_setting( 'date_required', 'yes' ) === 'yes';
			$slots_enabled = Wpcdt_Helper::get_setting( 'slots_enabled', 'yes' ) === 'yes';
			$slot_required = Wpcdt_Helper::get_setting( 'slot_required', 'no' ) === 'yes';

			$date    = WC()->session ? (string) WC()->session->get( 'wpcdt_delivery_date' ) : '';
			$slot_id = WC()->session ? (string) WC()->session->get( 'wpcdt_delivery_slot' ) : '';

			// Drop stale slot selection when slots are disabled
			if ( ! $slots_enabled && '' !== $slot_id ) {
				if ( WC()->session ) {
					WC()->session->set( 'wpcdt_delivery_slot', '' );
				}
				$slot_id = '';
			}

			if ( ! $date ) {
				if ( '' !== $slot_id && WC()->session ) {
					WC()->session->set( 'wpcdt_delivery_slot', '' );
				}

				if ( $required ) {
					wc_add_notice( esc_html__( 'Please select a delivery date.', 'slotvane-for-woocommerce' ), 'error' );
				}

				return;
			}

			// Validate date is still available (includes per-category cart lead time and max_orders_day),
			// even when date_required is disabled and the customer chose an optional date.
			$date_args = [
				'min_lead_time' => Wpcdt_Helper::get_cart_lead_time(),
			];

			if ( ! Wpcdt_Helper::is_valid_date( $date ) || ! Wpcdt_Calendar::is_date_available( $date, $date_args ) ) {
				wc_add_notice( esc_html__( 'The selected delivery date is no longer available.', 'slotvane-for-woocommerce' ), 'error' );

				return;
			}

			// Validate time slots when slots_enabled is enabled
			if ( $slots_enabled ) {
				$active_slots   = Wpcdt_Slots::get_available_slots( $date );
				$valid_slot_ids = array_column( $active_slots, 'id' );

				if ( $slot_required && ! $slot_id ) {
					if ( ! empty( $active_slots ) ) {
						wc_add_notice( esc_html__( 'Please select a delivery time slot.', 'slotvane-for-woocommerce' ), 'error' );
					} else {
						wc_add_notice( esc_html__( 'No delivery time slots are available for the selected date. Please choose another delivery date.', 'slotvane-for-woocommerce' ), 'error' );
					}

					return;
				}

				if ( $slot_id ) {
					if ( ! in_array( $slot_id, $valid_slot_ids, true ) ) {
						wc_add_notice( esc_html__( 'The selected time slot is not available for this date. Please choose another slot or date.', 'slotvane-for-woocommerce' ), 'error' );

						return;
					}

					// Double-check slot capacity (booked orders + pending locks from OTHER sessions;
					// the customer's own lock must not count against them).
					if ( ! Wpcdt_Capacity::is_available( $date, $slot_id, true ) ) {
						wc_add_notice( esc_html__( 'The selected time slot is full. Please choose another slot.', 'slotvane-for-woocommerce' ), 'error' );

						return;
					}
				}
			}
		}

		/**
		 * AJAX handler: return updated available dates based on current cart lead time.
		 * Called from frontend JS on the updated_checkout event.
		 */
		public function ajax_get_cart_dates() {
			check_ajax_referer( 'wpcdt-security', 'nonce' );

			$dates = Wpcdt_Calendar::get_available_dates( [
				'min_lead_time' => Wpcdt_Helper::get_cart_lead_time(),
			] );

			wp_send_json_success( [ 'dates' => $dates ] );
		}

		/**
		 * Inject updated available dates into WC order-review fragment response.
		 * This is a lightweight alternative — JS reads the hidden element on updated_checkout.
		 *
		 * @param array $fragments Existing WC fragments.
		 *
		 * @return array
		 */
		public function inject_date_fragment( $fragments ) {
			$dates = Wpcdt_Calendar::get_available_dates( [
				'min_lead_time' => Wpcdt_Helper::get_cart_lead_time(),
			] );

			// Encode dates as a JSON attribute in a hidden span that the JS will read.
			// The shipping key lets JS detect shipping zone/method changes (slots may be restricted by them),
			// and the slot id reflects the session slot after server-side validation.
			$slot_id = WC()->session ? (string) WC()->session->get( 'wpcdt_delivery_slot' ) : '';

			$fragments['span.wpcdt-dates-fragment'] = '<span class="wpcdt-dates-fragment" style="display:none"'
				. ' data-dates="' . esc_attr( wp_json_encode( $dates ) ) . '"'
				. ' data-shipping-key="' . esc_attr( Wpcdt_Helper::get_cart_shipping_key() ) . '"'
				. ' data-slot-id="' . esc_attr( $slot_id ) . '"></span>';

			return $fragments;
		}

		/**
		 * Override wpced estimated date with the customer's chosen delivery date.
		 * Only fires when wpced is active (integration hook).
		 *
		 * @param mixed  $date      Original date value from wpced.
		 * @param int    $days      Lead time days from wpced.
		 * @param string $scheduled Scheduled date from wpced.
		 *
		 * @return mixed
		 */
		public function wpced_override_date( $date, $days, $scheduled ) {
			$chosen = WC()->session ? WC()->session->get( 'wpcdt_delivery_date' ) : null;

			if ( $chosen ) {
				return strtotime( $chosen );
			}

			return $date;
		}
	}

	/**
	 * Shortcut function for Wpcdt_Frontend singleton.
	 *
	 * @return Wpcdt_Frontend
	 */
	function Wpcdt_Frontend() {
		return Wpcdt_Frontend::instance();
	}
}
