<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcdt_Reschedule' ) ) {
	class Wpcdt_Reschedule {
		protected static $instance = null;

		/** My Account endpoint slug. */
		const ENDPOINT = 'reschedule-delivery';

		/** Meta key tracking how many times an order has been rescheduled by customer. */
		const META_RESCHEDULE_COUNT = '_wpcdt_reschedule_count';

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		protected function __construct() {
			// Only boot when feature is enabled
			if ( Wpcdt_Helper::get_setting( 'reschedule_enabled', 'no' ) !== 'yes' ) {
				return;
			}

			// Register My Account endpoint
			add_action( 'init', [ $this, 'add_endpoint' ] );
			add_filter( 'woocommerce_get_query_vars', [ $this, 'register_query_var' ] );

			// Add "Reschedule Delivery" to My Account menu
			add_filter( 'woocommerce_account_menu_items', [ $this, 'add_menu_item' ], 20 );

			// Render endpoint content
			add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', [ $this, 'render_endpoint' ] );

			// Add "Reschedule" button on order detail page in My Account
			add_action( 'woocommerce_order_details_after_order_table', [ $this, 'add_reschedule_button' ] );

			// Enqueue scripts on My Account pages
			add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );

			// AJAX handlers (logged-in users only)
			add_action( 'wp_ajax_wpcdt_customer_reschedule', [ $this, 'ajax_customer_reschedule' ] );
			add_action( 'wp_ajax_wpcdt_reschedule_get_slots', [ $this, 'ajax_get_slots' ] );
		}

		/* ──────────────────────────────────────────────────────────
		 * Endpoint registration
		 * ────────────────────────────────────────────────────────── */

		/**
		 * Register the rewrite endpoint.
		 */
		public function add_endpoint() {
			add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
		}

		/**
		 * Register query var so WC recognises the endpoint.
		 *
		 * @param array $vars Existing query vars.
		 *
		 * @return array
		 */
		public function register_query_var( $vars ) {
			$vars[ self::ENDPOINT ] = self::ENDPOINT;

			return $vars;
		}

		/**
		 * Add "Reschedule Delivery" link to My Account navigation.
		 *
		 * @param array $items Existing menu items.
		 *
		 * @return array
		 */
		public function add_menu_item( $items ) {
			// Insert before "Logout"
			$logout = $items['customer-logout'] ?? null;
			unset( $items['customer-logout'] );

			$items[ self::ENDPOINT ] = esc_html__( 'Reschedule Delivery', 'slotvane-for-woocommerce' );

			if ( $logout ) {
				$items['customer-logout'] = $logout;
			}

			return $items;
		}

		/* ──────────────────────────────────────────────────────────
		 * Enqueue scripts
		 * ────────────────────────────────────────────────────────── */

		/**
		 * Enqueue frontend assets on My Account pages.
		 */
		public function enqueue_scripts() {
			if ( ! is_account_page() ) {
				return;
			}

			// Reuse main frontend CSS (calendar styles)
			wp_enqueue_style(
				'wpcdt-frontend',
				WPCDT_URI . 'assets/css/frontend.css',
				[],
				WPCDT_VERSION
			);

			// Dedicated reschedule script
			wp_enqueue_script(
				'wpcdt-reschedule',
				WPCDT_URI . 'assets/js/reschedule.js',
				[],
				WPCDT_VERSION,
				true
			);

			// Compute order-specific per-category lead time when viewing a specific order's reschedule form
			$date_args = [];
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$order_id  = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;

			if ( $order_id && is_user_logged_in() ) {
				$order = wc_get_order( $order_id );

				if ( $order instanceof WC_Order && (int) $order->get_customer_id() === (int) get_current_user_id() ) {
					$date_args['min_lead_time'] = Wpcdt_Helper::get_order_lead_time( $order );
				}
			}

			wp_localize_script( 'wpcdt-reschedule', 'wpcdt_reschedule_vars', [
				'ajax_url'        => admin_url( 'admin-ajax.php' ),
				'nonce'           => wp_create_nonce( 'wpcdt-reschedule-security' ),
				'available_dates' => Wpcdt_Calendar::get_available_dates( $date_args ),
				'slots_enabled'  => Wpcdt_Helper::get_setting( 'slots_enabled', 'yes' ) === 'yes',
				'first_day'      => absint( Wpcdt_Helper::get_setting( 'first_day_of_week', 1 ) ),
				'months'         => [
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
				'days_short'     => [
					esc_html__( 'Su', 'slotvane-for-woocommerce' ),
					esc_html__( 'Mo', 'slotvane-for-woocommerce' ),
					esc_html__( 'Tu', 'slotvane-for-woocommerce' ),
					esc_html__( 'We', 'slotvane-for-woocommerce' ),
					esc_html__( 'Th', 'slotvane-for-woocommerce' ),
					esc_html__( 'Fr', 'slotvane-for-woocommerce' ),
					esc_html__( 'Sa', 'slotvane-for-woocommerce' ),
				],
				'i18n'           => [
					'select_date'   => esc_html__( 'Please select a delivery date.', 'slotvane-for-woocommerce' ),
					'select_slot'   => esc_html__( 'Please select a time slot.', 'slotvane-for-woocommerce' ),
					'no_slots'      => esc_html__( 'No slots available for this date.', 'slotvane-for-woocommerce' ),
					'slot_full'     => esc_html__( 'Full', 'slotvane-for-woocommerce' ),
					'loading'       => esc_html__( 'Loading...', 'slotvane-for-woocommerce' ),
					'saving'        => esc_html__( 'Saving...', 'slotvane-for-woocommerce' ),
					'success'       => esc_html__( 'Delivery date rescheduled successfully.', 'slotvane-for-woocommerce' ),
					'confirm'       => esc_html__( 'Confirm this new delivery date?', 'slotvane-for-woocommerce' ),
				],
			] );
		}

		/* ──────────────────────────────────────────────────────────
		 * Endpoint content (My Account > Reschedule Delivery list)
		 * ────────────────────────────────────────────────────────── */

		/**
		 * Render the main endpoint page — list of orders with scheduled deliveries.
		 */
		public function render_endpoint() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;

			if ( $order_id ) {
				$this->render_reschedule_form( $order_id );
			} else {
				$this->render_orders_list();
			}
		}

		/**
		 * Render list of orders that have a scheduled delivery date.
		 */
		protected function render_orders_list() {
			$customer_id = get_current_user_id();

			if ( ! $customer_id ) {
				wc_print_notice( esc_html__( 'Please log in to manage delivery dates.', 'slotvane-for-woocommerce' ), 'error' );

				return;
			}

			$orders = wc_get_orders( [
				'customer_id' => $customer_id,
				'limit'       => 20,
				'status'      => $this->get_reschedulable_statuses(),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only orders with a delivery date are listed
				'meta_key'    => Wpcdt_Order::META_DATE,
				'orderby'     => 'date',
				'order'       => 'DESC',
			] );

			include WPCDT_DIR . 'templates/myaccount/reschedule-list.php';
		}

		/**
		 * Render the rescheduling form for a specific order.
		 *
		 * @param int $order_id WooCommerce order ID.
		 */
		protected function render_reschedule_form( $order_id ) {
			$customer_id = get_current_user_id();

			if ( ! is_user_logged_in() || ! $customer_id ) {
				wc_print_notice( esc_html__( 'Please log in to manage delivery dates.', 'slotvane-for-woocommerce' ), 'error' );

				return;
			}

			$order = wc_get_order( $order_id );

			// Uniform permission error prevents enumerating valid order IDs belonging to other users
			if ( ! $order || (int) $order->get_customer_id() !== (int) $customer_id ) {
				wc_print_notice( esc_html__( 'You do not have permission to reschedule this order.', 'slotvane-for-woocommerce' ), 'error' );

				return;
			}

			// Check if rescheduling is allowed
			$error = $this->get_reschedule_error( $order );

			include WPCDT_DIR . 'templates/myaccount/reschedule-form.php';
		}

		/* ──────────────────────────────────────────────────────────
		 * "Reschedule" button on order detail page
		 * ────────────────────────────────────────────────────────── */

		/**
		 * Append a "Reschedule Delivery" button on the My Account order detail page.
		 *
		 * @param \WC_Order $order WooCommerce order.
		 */
		public function add_reschedule_button( $order ) {
			$date = $order->get_meta( Wpcdt_Order::META_DATE );

			if ( ! $date ) {
				return;
			}

			$customer_id = get_current_user_id();

			if ( ! is_user_logged_in() || ! $customer_id || (int) $order->get_customer_id() !== (int) $customer_id ) {
				return;
			}

			$error  = $this->get_reschedule_error( $order );
			$url    = $this->get_reschedule_url( $order->get_id() );
			$count  = (int) $order->get_meta( self::META_RESCHEDULE_COUNT );
			$max    = absint( Wpcdt_Helper::get_setting( 'reschedule_max_times', 2 ) );

			echo '<section class="wpcdt-reschedule-section">';
			echo '<h2>' . esc_html__( 'Delivery Date', 'slotvane-for-woocommerce' ) . '</h2>';
			echo '<p><strong>' . esc_html( Wpcdt_Helper::format_date( $date ) ) . '</strong>';

			$slot_id = $order->get_meta( Wpcdt_Order::META_SLOT );
			if ( $slot_id ) {
				echo ' &mdash; ' . esc_html( Wpcdt_Helper::get_slot_label( $slot_id ) );
			}
			echo '</p>';

			if ( $error ) {
				echo '<p class="wpcdt-reschedule-disabled">' . esc_html( $error ) . '</p>';
			} else {
				echo '<a href="' . esc_url( $url ) . '" class="button wpcdt-reschedule-btn">';
				echo esc_html__( 'Reschedule Delivery', 'slotvane-for-woocommerce' );
				echo '</a>';

				if ( $max > 0 ) {
					echo '<p class="wpcdt-reschedule-count">';
					echo esc_html(
						sprintf(
							/* translators: 1: used count, 2: max count */
							esc_html__( 'Rescheduled %1$d / %2$d times', 'slotvane-for-woocommerce' ),
							absint( $count ),
							absint( $max )
						)
					);
					echo '</p>';
				}
			}

			echo '</section>';
		}

		/* ──────────────────────────────────────────────────────────
		 * AJAX: Customer confirms new date/slot
		 * ────────────────────────────────────────────────────────── */

		/**
		 * AJAX handler for customer rescheduling.
		 */
		public function ajax_customer_reschedule() {
			check_ajax_referer( 'wpcdt-reschedule-security', 'nonce' );

			$customer_id = get_current_user_id();

			if ( ! is_user_logged_in() || ! $customer_id ) {
				wp_send_json_error( [ 'message' => esc_html__( 'Please log in.', 'slotvane-for-woocommerce' ) ] );
			}

			$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
			$new_date = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
			$new_slot = isset( $_POST['slot_id'] ) ? sanitize_text_field( wp_unslash( $_POST['slot_id'] ) ) : '';

			$order = wc_get_order( $order_id );

			// Security checks
			if ( ! $order || (int) $order->get_customer_id() !== (int) $customer_id ) {
				wp_send_json_error( [ 'message' => esc_html__( 'Permission denied.', 'slotvane-for-woocommerce' ) ] );
			}

			$error = $this->get_reschedule_error( $order );

			if ( $error ) {
				wp_send_json_error( [ 'message' => $error ] );
			}

			// Validate new date is available (enforcing per-category lead time for the order's items)
			$date_args = [
				'min_lead_time' => Wpcdt_Helper::get_order_lead_time( $order ),
			];

			if ( ! Wpcdt_Helper::is_valid_date( $new_date ) || ! Wpcdt_Calendar::is_date_available( $new_date, $date_args ) ) {
				wp_send_json_error( [ 'message' => esc_html__( 'The selected date is not available.', 'slotvane-for-woocommerce' ) ] );
			}

			$slots_enabled = Wpcdt_Helper::get_setting( 'slots_enabled', 'yes' ) === 'yes';

			if ( $slots_enabled ) {
				$slot_args       = $this->get_order_slot_args( $order );
				$available_slots = Wpcdt_Slots::get_available_slots( $new_date, $slot_args );
				$valid_slot_ids  = array_column( $available_slots, 'id' );

				if ( $new_slot ) {
					// Explicitly block upgrading to a slot with a higher surcharge fee than already paid
					$new_slot_fee = Wpcdt_Slots::calculate_slot_fee( $new_slot, (float) $order->get_subtotal() );

					if ( $new_slot_fee > ( (float) $slot_args['max_fee'] + 0.0001 ) ) {
						wp_send_json_error( [ 'message' => esc_html__( 'This time slot has a higher surcharge than your current booking and cannot be selected.', 'slotvane-for-woocommerce' ) ] );
					}

					if ( ! in_array( $new_slot, $valid_slot_ids, true ) ) {
						wp_send_json_error( [ 'message' => esc_html__( 'The selected time slot is not available for this order.', 'slotvane-for-woocommerce' ) ] );
					}

					if ( ! Wpcdt_Capacity::is_available( $new_date, $new_slot ) ) {
						wp_send_json_error( [ 'message' => esc_html__( 'The selected time slot is full. Please choose another.', 'slotvane-for-woocommerce' ) ] );
					}
				} else {
					$has_open_slots = false;

					foreach ( $available_slots as $slot_item ) {
						if ( empty( $slot_item['is_full'] ) ) {
							$has_open_slots = true;
							break;
						}
					}

					if ( $has_open_slots ) {
						wp_send_json_error( [ 'message' => esc_html__( 'Please select a delivery time slot.', 'slotvane-for-woocommerce' ) ] );
					}
				}
			} else {
				$new_slot = '';
			}

			$old_date = (string) $order->get_meta( Wpcdt_Order::META_DATE );
			$old_slot = (string) $order->get_meta( Wpcdt_Order::META_SLOT );

			if ( $old_date === $new_date && $old_slot === $new_slot ) {
				wp_send_json_error( [ 'message' => esc_html__( 'Please select a different delivery date or time slot.', 'slotvane-for-woocommerce' ) ] );
			}

			// Adjust capacity counters safely using idempotency flag
			$is_active   = ! in_array( $order->get_status(), [ 'cancelled', 'refunded' ], true );
			$was_counted = $order->meta_exists( Wpcdt_Order::META_CAPACITY_COUNTED )
				? ( 'yes' === $order->get_meta( Wpcdt_Order::META_CAPACITY_COUNTED ) )
				: $is_active;

			if ( $was_counted && $old_date && $old_slot ) {
				Wpcdt_Capacity::decrement( $old_date, $old_slot );
			}

			// Save new values
			$order->update_meta_data( Wpcdt_Order::META_DATE, $new_date );
			$order->update_meta_data( Wpcdt_Order::META_SLOT, $new_slot );

			// Append to change log
			$log   = (array) $order->get_meta( Wpcdt_Order::META_LOG );
			$log[] = [
				'date'    => $new_date,
				'slot_id' => $new_slot,
				'by'      => 'customer',
				'at'      => current_time( 'mysql' ),
			];
			$order->update_meta_data( Wpcdt_Order::META_LOG, $log );

			// Increment reschedule count
			$count = (int) $order->get_meta( self::META_RESCHEDULE_COUNT );
			$order->update_meta_data( self::META_RESCHEDULE_COUNT, $count + 1 );

			// Increment new capacity
			if ( $is_active && $new_date && $new_slot ) {
				Wpcdt_Capacity::increment( $new_date, $new_slot );
				$order->update_meta_data( Wpcdt_Order::META_CAPACITY_COUNTED, 'yes' );
			} else {
				$order->update_meta_data( Wpcdt_Order::META_CAPACITY_COUNTED, 'no' );
			}

			$order->save();

			// Fire change notification (sends email to customer if enabled)
			do_action( 'wpcdt_delivery_date_changed', $order->get_id(), $old_date, $new_date );

			// Send separate reschedule confirmation email to admin if configured
			if ( Wpcdt_Helper::get_setting( 'reschedule_notify_admin', 'yes' ) === 'yes' ) {
				$this->notify_admin( $order, $old_date, $new_date, $new_slot );
			}

			wp_send_json_success( [
				'message'      => esc_html__( 'Your delivery has been rescheduled successfully.', 'slotvane-for-woocommerce' ),
				'new_date'     => Wpcdt_Helper::format_date( $new_date ),
				'new_slot'     => $new_slot ? Wpcdt_Helper::get_slot_label( $new_slot ) : '',
				'redirect_url' => wc_get_account_endpoint_url( 'orders' ),
			] );
		}

		/**
		 * AJAX: return available slots for a date (reschedule context).
		 */
		public function ajax_get_slots() {
			check_ajax_referer( 'wpcdt-reschedule-security', 'nonce' );

			$customer_id = get_current_user_id();

			if ( ! is_user_logged_in() || ! $customer_id ) {
				wp_send_json_error( [ 'message' => esc_html__( 'Please log in.', 'slotvane-for-woocommerce' ) ] );
			}

			$date     = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
			$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
			$order    = $order_id ? wc_get_order( $order_id ) : false;

			if ( ! $order || (int) $order->get_customer_id() !== (int) $customer_id ) {
				wp_send_json_error( [ 'message' => esc_html__( 'Permission denied.', 'slotvane-for-woocommerce' ) ] );
			}

			$date_args = [
				'min_lead_time' => Wpcdt_Helper::get_order_lead_time( $order ),
			];

			if ( ! Wpcdt_Helper::is_valid_date( $date ) || ! Wpcdt_Calendar::is_date_available( $date, $date_args ) ) {
				wp_send_json_error( [ 'message' => esc_html__( 'Date not available.', 'slotvane-for-woocommerce' ) ] );
			}

			$args = $this->get_order_slot_args( $order );

			wp_send_json_success( [ 'slots' => Wpcdt_Slots::get_available_slots( $date, $args ) ] );
		}

		/**
		 * Determine the maximum slot surcharge fee allowed when rescheduling an order.
		 * Customers may only switch to slots whose surcharge is less than or equal to what was already paid/assigned.
		 *
		 * @param \WC_Order $order WooCommerce order.
		 *
		 * @return float
		 */
		protected function get_order_max_slot_fee( $order ) {
			$subtotal    = (float) $order->get_subtotal();
			$current_sid = (string) $order->get_meta( Wpcdt_Order::META_SLOT );
			$current_fee = $current_sid ? Wpcdt_Slots::calculate_slot_fee( $current_sid, $subtotal ) : 0.0;

			if ( $order->meta_exists( Wpcdt_Order::META_SLOT_FEE ) ) {
				$paid_fee = (float) $order->get_meta( Wpcdt_Order::META_SLOT_FEE );

				return max( $paid_fee, $current_fee );
			}

			// Fallback for orders placed before META_SLOT_FEE was stored
			$log         = (array) $order->get_meta( Wpcdt_Order::META_LOG );
			$first_entry = reset( $log );
			$initial_sid = is_array( $first_entry ) && ! empty( $first_entry['slot_id'] ) ? (string) $first_entry['slot_id'] : '';
			$initial_fee = $initial_sid ? Wpcdt_Slots::calculate_slot_fee( $initial_sid, $subtotal ) : 0.0;

			return max( $initial_fee, $current_fee );
		}

		/**
		 * Build slot availability filter arguments from an order's items, shipping method, and paid surcharge ceiling.
		 *
		 * @param \WC_Order $order WooCommerce order.
		 *
		 * @return array
		 */
		protected function get_order_slot_args( $order ) {
			$context      = Wpcdt_Helper::get_order_shipping_context( $order );
			$category_ids = [];

			foreach ( $order->get_items() as $item ) {
				$product_id = is_callable( [ $item, 'get_product_id' ] ) ? $item->get_product_id() : 0;

				if ( $product_id ) {
					$terms = get_the_terms( $product_id, 'product_cat' );

					if ( $terms && ! is_wp_error( $terms ) ) {
						foreach ( $terms as $term ) {
							$category_ids[] = (int) $term->term_id;
						}
					}
				}
			}

			return [
				'cart_category_ids'    => array_values( array_unique( $category_ids ) ),
				'shipping_zone_id'     => $context['zone_id'],
				'shipping_instance_id' => $context['instance_id'],
				'max_fee'              => $this->get_order_max_slot_fee( $order ),
				'order_subtotal'       => (float) $order->get_subtotal(),
			];
		}

		/* ──────────────────────────────────────────────────────────
		 * Validation helpers
		 * ────────────────────────────────────────────────────────── */

		/**
		 * Return error string if rescheduling is not allowed for this order, or null if allowed.
		 *
		 * @param \WC_Order $order WooCommerce order.
		 *
		 * @return string|null
		 */
		public function get_reschedule_error( $order ) {
			// Must have a delivery date set
			$current_date = $order->get_meta( Wpcdt_Order::META_DATE );

			if ( ! $current_date ) {
				return esc_html__( 'No delivery date scheduled for this order.', 'slotvane-for-woocommerce' );
			}

			// Must be in allowed status
			if ( ! in_array( $order->get_status(), $this->get_reschedulable_statuses(), true ) ) {
				return esc_html__( 'Rescheduling is not available for this order status.', 'slotvane-for-woocommerce' );
			}

			// Max reschedule count
			$max_times = absint( Wpcdt_Helper::get_setting( 'reschedule_max_times', 2 ) );

			if ( $max_times > 0 ) {
				$count = (int) $order->get_meta( self::META_RESCHEDULE_COUNT );

				if ( $count >= $max_times ) {
					return sprintf(
						/* translators: %d: max allowed reschedule count */
						esc_html__( 'You have reached the maximum number of rescheduling attempts (%d).', 'slotvane-for-woocommerce' ),
						$max_times
					);
				}
			}

			// Must reschedule at least X days before the current delivery date
			$min_days_before = absint( Wpcdt_Helper::get_setting( 'reschedule_min_days_before', 1 ) );

			if ( $min_days_before > 0 ) {
				$delivery_ts = strtotime( $current_date );
				$cutoff_ts   = strtotime( '-' . $min_days_before . ' days', $delivery_ts );

				if ( current_time( 'timestamp' ) >= $cutoff_ts ) {
					return sprintf(
						/* translators: %d: minimum days before delivery */
						esc_html__( 'Rescheduling must be done at least %d day(s) before the scheduled delivery date.', 'slotvane-for-woocommerce' ),
						$min_days_before
					);
				}
			}

			return null;
		}

		/**
		 * Return list of order statuses that allow rescheduling.
		 *
		 * @return array
		 */
		public function get_reschedulable_statuses() {
			$default = [ 'processing', 'on-hold' ];
			$configured = Wpcdt_Helper::get_setting( 'reschedule_allowed_statuses', $default );

			return apply_filters( 'wpcdt_reschedulable_statuses', (array) $configured );
		}

		/* ──────────────────────────────────────────────────────────
		 * Utilities
		 * ────────────────────────────────────────────────────────── */

		/**
		 * Build the URL to the reschedule form for a specific order.
		 *
		 * @param int $order_id WooCommerce order ID.
		 *
		 * @return string
		 */
		public function get_reschedule_url( $order_id ) {
			return add_query_arg(
				[ 'order_id' => $order_id ],
				wc_get_account_endpoint_url( self::ENDPOINT )
			);
		}

		/**
		 * Send admin notification email when a customer reschedules.
		 *
		 * @param \WC_Order $order    WooCommerce order.
		 * @param string    $old_date Old delivery date (Y-m-d).
		 * @param string    $new_date New delivery date (Y-m-d).
		 * @param string    $slot_id  New slot ID.
		 */
		protected function notify_admin( $order, $old_date, $new_date, $slot_id ) {
			$admin_email = get_option( 'admin_email' );
			$subject     = sprintf(
				/* translators: %s: order number */
				esc_html__( '[Reschedule] Order #%s — customer changed delivery date', 'slotvane-for-woocommerce' ),
				$order->get_order_number()
			);

			$message = sprintf(
				/* translators: 1: order number, 2: old date, 3: new date, 4: slot */
				esc_html__( 'Order #%1$s: delivery rescheduled by customer from %2$s to %3$s%4$s.', 'slotvane-for-woocommerce' ),
				$order->get_order_number(),
				$old_date ? Wpcdt_Helper::format_date( $old_date ) : '-',
				Wpcdt_Helper::format_date( $new_date ),
				$slot_id ? ' (' . Wpcdt_Helper::get_slot_label( $slot_id ) . ')' : ''
			);

			wp_mail(
				apply_filters( 'wpcdt_reschedule_admin_email', $admin_email, $order ),
				$subject,
				$message
			);
		}
	}

	/**
	 * Shortcut function for Wpcdt_Reschedule singleton.
	 *
	 * @return Wpcdt_Reschedule
	 */
	function Wpcdt_Reschedule() {
		return Wpcdt_Reschedule::instance();
	}
}
