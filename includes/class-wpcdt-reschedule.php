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

			wp_localize_script( 'wpcdt-reschedule', 'wpcdt_reschedule_vars', [
				'ajax_url'       => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'wpcdt-reschedule-security' ),
				'available_dates' => Wpcdt_Calendar::get_available_dates(),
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
			$order = wc_get_order( $order_id );

			if ( ! $order ) {
				wc_print_notice( esc_html__( 'Order not found.', 'slotvane-for-woocommerce' ), 'error' );

				return;
			}

			// Security: must be the order's customer
			if ( $order->get_customer_id() !== get_current_user_id() ) {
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

			if ( $order->get_customer_id() !== get_current_user_id() ) {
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

			if ( ! is_user_logged_in() ) {
				wp_send_json_error( [ 'message' => esc_html__( 'Please log in.', 'slotvane-for-woocommerce' ) ] );
			}

			$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
			$new_date = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
			$new_slot = isset( $_POST['slot_id'] ) ? sanitize_text_field( wp_unslash( $_POST['slot_id'] ) ) : '';

			$order = wc_get_order( $order_id );

			// Security checks
			if ( ! $order || $order->get_customer_id() !== get_current_user_id() ) {
				wp_send_json_error( [ 'message' => esc_html__( 'Permission denied.', 'slotvane-for-woocommerce' ) ] );
			}

			$error = $this->get_reschedule_error( $order );

			if ( $error ) {
				wp_send_json_error( [ 'message' => $error ] );
			}

			// Validate new date is available
			if ( ! Wpcdt_Calendar::is_date_available( $new_date ) ) {
				wp_send_json_error( [ 'message' => esc_html__( 'The selected date is not available.', 'slotvane-for-woocommerce' ) ] );
			}

			// Validate slot capacity
			if ( $new_slot && ! Wpcdt_Capacity::is_available( $new_date, $new_slot ) ) {
				wp_send_json_error( [ 'message' => esc_html__( 'The selected time slot is full. Please choose another.', 'slotvane-for-woocommerce' ) ] );
			}

			// Validate slot is allowed for the order's shipping zone / method
			if ( $new_slot ) {
				$slot_data = Wpcdt_Slots::get_slot( $new_slot );

				if ( ! $slot_data || ! Wpcdt_Slots::matches_shipping( $slot_data, Wpcdt_Helper::get_order_shipping_context( $order ) ) ) {
					wp_send_json_error( [ 'message' => esc_html__( 'The selected time slot is not available for this order\'s shipping method.', 'slotvane-for-woocommerce' ) ] );
				}
			}

			// Adjust capacity counters
			$old_date = $order->get_meta( Wpcdt_Order::META_DATE );
			$old_slot = $order->get_meta( Wpcdt_Order::META_SLOT );

			if ( $old_date && $old_slot ) {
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

			$order->save();

			// Increment new capacity
			if ( $new_date && $new_slot ) {
				Wpcdt_Capacity::increment( $new_date, $new_slot );
			}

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

			$date     = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
			$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;

			if ( ! $date || ! Wpcdt_Calendar::is_date_available( $date ) ) {
				wp_send_json_error( [ 'message' => 'Date not available.' ] );
			}

			// Filter slots by the order's shipping zone / method (no cart exists in My Account)
			$args  = [];
			$order = $order_id ? wc_get_order( $order_id ) : false;

			if ( $order && $order->get_customer_id() === get_current_user_id() ) {
				$context                      = Wpcdt_Helper::get_order_shipping_context( $order );
				$args['shipping_zone_id']     = $context['zone_id'];
				$args['shipping_instance_id'] = $context['instance_id'];
			}

			wp_send_json_success( [ 'slots' => Wpcdt_Slots::get_available_slots( $date, $args ) ] );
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
