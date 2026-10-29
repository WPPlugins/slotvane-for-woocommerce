<?php
/**
 * Template: Delivery info block injected into WooCommerce order emails.
 *
 * Variables available:
 *  - $order    WC_Order
 *  - $date     string (Y-m-d)
 *  - $slot_id  string
 */
defined( 'ABSPATH' ) || exit;
?>
<div style="margin:20px 0;padding:16px 20px;background:#f1f5f9;border-left:4px solid #6366f1;border-radius:6px;font-family:-apple-system,Helvetica Neue,sans-serif;">
	<p style="margin:0 0 6px;font-size:14px;font-weight:700;color:#1e293b;">
		<?php esc_html_e( '📦 Delivery Information', 'slotvane-for-woocommerce' ); ?>
	</p>
	<table style="border-collapse:collapse;width:100%">
		<tr>
			<td style="padding:4px 0;font-size:13px;color:#64748b;width:140px"><?php esc_html_e( 'Delivery Date', 'slotvane-for-woocommerce' ); ?></td>
			<td style="padding:4px 0;font-size:13px;font-weight:600;color:#1e293b"><?php echo esc_html( Wpcdt_Helper::format_date( $date ) ); ?></td>
		</tr>
		<?php if ( $slot_id ) : ?>
			<tr>
				<td style="padding:4px 0;font-size:13px;color:#64748b"><?php esc_html_e( 'Time Slot', 'slotvane-for-woocommerce' ); ?></td>
				<td style="padding:4px 0;font-size:13px;font-weight:600;color:#1e293b"><?php echo esc_html( Wpcdt_Helper::get_slot_label( $slot_id ) ); ?></td>
			</tr>
		<?php endif; ?>
	</table>
</div>
