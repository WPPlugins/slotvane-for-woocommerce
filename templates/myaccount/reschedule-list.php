<?php
/**
 * Template: My Account — list of orders eligible for rescheduling.
 *
 * Variables available:
 *  - $orders   array of WC_Order
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="wpcdt-reschedule-page">

	<p class="wpcdt-reschedule-intro">
		<?php esc_html_e( 'Below are your orders with scheduled deliveries. You can reschedule a delivery date if needed.', 'slotvane-for-woocommerce' ); ?>
	</p>

	<?php if ( empty( $orders ) ) : ?>

		<div class="wpcdt-reschedule-empty">
			<p><?php esc_html_e( 'No orders with scheduled deliveries found.', 'slotvane-for-woocommerce' ); ?></p>
			<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'orders' ) ); ?>" class="button">
				<?php esc_html_e( 'View All Orders', 'slotvane-for-woocommerce' ); ?>
			</a>
		</div>

	<?php else : ?>

		<table class="wpcdt-reschedule-table woocommerce-orders-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Order', 'slotvane-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Status', 'slotvane-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Delivery Date', 'slotvane-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Time Slot', 'slotvane-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Rescheduled', 'slotvane-for-woocommerce' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $orders as $order ) : ?>
					<?php
					// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template-scoped variables, not real globals
					$date         = $order->get_meta( Wpcdt_Order::META_DATE );
					$slot_id      = $order->get_meta( Wpcdt_Order::META_SLOT );
					$count        = (int) $order->get_meta( Wpcdt_Reschedule::META_RESCHEDULE_COUNT );
					$max          = absint( Wpcdt_Helper::get_setting( 'reschedule_max_times', 2 ) );
					$error        = Wpcdt_Reschedule::instance()->get_reschedule_error( $order );
					$reschedule_url = Wpcdt_Reschedule::instance()->get_reschedule_url( $order->get_id() );
					// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
					?>
					<tr>
						<td>
							<a href="<?php echo esc_url( $order->get_view_order_url() ); ?>">
								#<?php echo esc_html( $order->get_order_number() ); ?>
							</a>
						</td>
						<td>
							<span class="woocommerce-order-status">
								<?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?>
							</span>
						</td>
						<td>
							<?php echo $date ? esc_html( Wpcdt_Helper::format_date( $date ) ) : '—'; ?>
						</td>
						<td>
							<?php echo $slot_id ? esc_html( Wpcdt_Helper::get_slot_label( $slot_id ) ) : '—'; ?>
						</td>
						<td>
							<?php if ( $max > 0 ) : ?>
								<span class="wpcdt-count-badge <?php echo esc_attr( $count >= $max ? 'wpcdt-count-full' : '' ); ?>">
									<?php echo esc_html( absint( $count ) . ' / ' . absint( $max ) ); ?>
								</span>
							<?php else : ?>
								<?php echo esc_html( absint( $count ) ); ?>×
							<?php endif; ?>
						</td>
						<td>
							<?php if ( $error ) : ?>
								<span class="wpcdt-reschedule-na" title="<?php echo esc_attr( $error ); ?>">
									<?php esc_html_e( 'Not available', 'slotvane-for-woocommerce' ); ?>
								</span>
							<?php else : ?>
								<a href="<?php echo esc_url( $reschedule_url ); ?>" class="button button-small wpcdt-reschedule-btn">
									<?php esc_html_e( 'Reschedule', 'slotvane-for-woocommerce' ); ?>
								</a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

	<?php endif; ?>

</div>
