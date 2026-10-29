<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcdt_Emails' ) ) {
	class Wpcdt_Emails {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		protected function __construct() {
			// Register WC Email classes so they appear in WooCommerce >> Emails
			add_filter( 'woocommerce_email_classes', [ $this, 'register_wc_email_classes' ] );

			// Inject delivery info into standard WooCommerce order emails
			add_action( 'woocommerce_email_order_meta', [ $this, 'inject_into_email' ], 10, 3 );

			// Schedule delivery reminder via WP Cron after order placed
			add_action( 'woocommerce_checkout_order_created', [ $this, 'schedule_reminder' ] );

			// Handle the scheduled reminder cron action
			add_action( 'wpcdt_send_reminder', [ $this, 'send_reminder_email' ] );

			// Send date-changed notification when admin updates delivery date
			add_action( 'wpcdt_delivery_date_changed', [ $this, 'send_date_changed_email' ], 10, 3 );
		}

		/**
		 * Register custom WC_Email classes.
		 *
		 * @param array $email_classes Existing WooCommerce email class map.
		 *
		 * @return array
		 */
		public function register_wc_email_classes( $email_classes ) {
			require_once WPCDT_DIR . 'includes/class-wpcdt-email-reminder.php';
			require_once WPCDT_DIR . 'includes/class-wpcdt-email-date-changed.php';

			$email_classes['wpcdt_delivery_reminder'] = new WPCDT_Email_Reminder();
			$email_classes['wpcdt_date_changed']      = new WPCDT_Email_Date_Changed();

			return $email_classes;
		}

		/**
		 * Inject delivery date and slot info into WooCommerce order emails.
		 * NOTE: Uses woocommerce_email_order_meta (order-level) instead of
		 * woocommerce_order_item_meta_start (item-level) to avoid conflict with wpced.
		 *
		 * @param WC_Order $order         WooCommerce order.
		 * @param bool     $sent_to_admin Whether email is for admin.
		 * @param WC_Email $email         Email object.
		 */
		public function inject_into_email( $order, $sent_to_admin, $email ) {
			// Skip emails where delivery date info is irrelevant
			$skip_emails = apply_filters( 'wpcdt_skip_email_ids', [
				'failed_order',
				'cancelled_order',
				'customer_failed_order',
				'customer_refunded_order',
				// Skip our own dedicated emails to avoid duplication
				'wpcdt_delivery_reminder',
				'wpcdt_date_changed',
			] );

			if ( in_array( $email->id, $skip_emails, true ) ) {
				return;
			}

			$date    = $order->get_meta( Wpcdt_Order::META_DATE );
			$slot_id = $order->get_meta( Wpcdt_Order::META_SLOT );

			if ( ! $date ) {
				return;
			}

			include WPCDT_DIR . 'templates/emails/delivery-info.php';
		}

		/**
		 * Schedule a delivery reminder email via WP Cron.
		 *
		 * @param WC_Order $order WooCommerce order.
		 */
		public function schedule_reminder( $order ) {
			$reminder_enabled = Wpcdt_Helper::get_setting( 'reminder_enabled', 'yes' ) === 'yes';

			if ( ! $reminder_enabled ) {
				return;
			}

			// Check whether the WC Email itself is enabled before scheduling
			$emails        = WC()->mailer()->get_emails();
			$reminder_mail = $emails['wpcdt_delivery_reminder'] ?? null;

			if ( $reminder_mail && ! $reminder_mail->is_enabled() ) {
				return;
			}

			$date = $order->get_meta( Wpcdt_Order::META_DATE );

			if ( ! $date ) {
				return;
			}

			$reminder_days = absint( Wpcdt_Helper::get_setting( 'reminder_days', 1 ) );
			$send_at       = strtotime( $date ) - ( $reminder_days * DAY_IN_SECONDS );

			// Only schedule if the send time is in the future
			if ( $send_at > time() ) {
				wp_schedule_single_event(
					$send_at,
					'wpcdt_send_reminder',
					[ $order->get_id() ]
				);
			}
		}

		/**
		 * Send delivery reminder email via WC Email class (triggered by cron).
		 *
		 * @param int $order_id WooCommerce order ID.
		 */
		public function send_reminder_email( $order_id ) {
			$emails = WC()->mailer()->get_emails();

			if ( isset( $emails['wpcdt_delivery_reminder'] ) ) {
				$emails['wpcdt_delivery_reminder']->trigger( $order_id );
			}
		}

		/**
		 * Send date-changed notification via WC Email class.
		 *
		 * @param int    $order_id WooCommerce order ID.
		 * @param string $old_date Old delivery date (Y-m-d).
		 * @param string $new_date New delivery date (Y-m-d).
		 */
		public function send_date_changed_email( $order_id, $old_date, $new_date ) {
			$send_notification = Wpcdt_Helper::get_setting( 'notify_date_change', 'yes' ) === 'yes';

			if ( ! $send_notification || ! $new_date ) {
				return;
			}

			$emails = WC()->mailer()->get_emails();

			if ( isset( $emails['wpcdt_date_changed'] ) ) {
				$emails['wpcdt_date_changed']->trigger( $order_id, $old_date, $new_date );
			}
		}
	}

	/**
	 * Shortcut function for Wpcdt_Emails singleton.
	 *
	 * @return Wpcdt_Emails
	 */
	function Wpcdt_Emails() {
		return Wpcdt_Emails::instance();
	}
}
