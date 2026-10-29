<?php
/**
 * Delivery Reminder – plain-text email template.
 *
 * Variables: $order, $delivery_date, $delivery_slot, $email_heading, $email
 */

defined( 'ABSPATH' ) || exit;

echo "= " . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";
echo esc_html__( 'Hi there! This is a friendly reminder that your delivery is coming up soon.', 'slotvane-for-woocommerce' ) . "\n\n";

if ( $order ) {
	/* translators: %s order number */
	echo sprintf( esc_html__( 'Order: #%s', 'slotvane-for-woocommerce' ), esc_html( $order->get_order_number() ) ) . "\n";
}

/* translators: %s delivery date */
echo sprintf( esc_html__( 'Delivery Date: %s', 'slotvane-for-woocommerce' ), esc_html( $delivery_date ) ) . "\n";

if ( $delivery_slot ) {
	/* translators: %s time slot */
	echo sprintf( esc_html__( 'Time Slot: %s', 'slotvane-for-woocommerce' ), esc_html( $delivery_slot ) ) . "\n";
}

echo "\n" . esc_html__( 'Please make sure someone is available to receive the delivery at the scheduled time.', 'slotvane-for-woocommerce' ) . "\n\n";
echo esc_html__( 'Thank you for your order!', 'slotvane-for-woocommerce' ) . "\n\n";

echo wp_kses_post( wpautop( wptexturize( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WooCommerce hook
