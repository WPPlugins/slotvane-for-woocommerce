<?php
/**
 * Date Changed – plain-text email template.
 *
 * Variables: $order, $old_date, $new_date, $email_heading, $email
 */

defined( 'ABSPATH' ) || exit;

echo "= " . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";
echo esc_html__( 'We wanted to let you know that the delivery date for your order has been updated.', 'slotvane-for-woocommerce' ) . "\n\n";

if ( $order ) {
	/* translators: %s order number */
	echo sprintf( esc_html__( 'Order: #%s', 'slotvane-for-woocommerce' ), esc_html( $order->get_order_number() ) ) . "\n";
}

if ( $old_date ) {
	/* translators: %s old delivery date */
	echo sprintf( esc_html__( 'Previous Date: %s', 'slotvane-for-woocommerce' ), esc_html( $old_date ) ) . "\n";
}

/* translators: %s new delivery date */
echo sprintf( esc_html__( 'New Date: %s', 'slotvane-for-woocommerce' ), esc_html( $new_date ) ) . "\n\n";

echo esc_html__( 'If you have any questions about your delivery, please contact us.', 'slotvane-for-woocommerce' ) . "\n\n";
echo esc_html__( 'Thank you for your patience!', 'slotvane-for-woocommerce' ) . "\n\n";

echo wp_kses_post( wpautop( wptexturize( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WooCommerce hook
