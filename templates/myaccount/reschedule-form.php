<?php
/**
 * Template: My Account — Reschedule delivery form for a specific order.
 *
 * Variables available:
 *  - $order   WC_Order
 *  - $error   string|null (null = rescheduling allowed)
 */
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template-scoped variables, not real globals
$current_date  = $order->get_meta( Wpcdt_Order::META_DATE );
$current_slot  = $order->get_meta( Wpcdt_Order::META_SLOT );
$count         = (int) $order->get_meta( Wpcdt_Reschedule::META_RESCHEDULE_COUNT );
$max           = absint( Wpcdt_Helper::get_setting( 'reschedule_max_times', 2 ) );
$slots_enabled = Wpcdt_Helper::get_setting( 'slots_enabled', 'yes' ) === 'yes';
$back_url      = wc_get_account_endpoint_url( Wpcdt_Reschedule::ENDPOINT );
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>

<div class="wpcdt-reschedule-page">

	<!-- ── Breadcrumb ── -->
	<nav class="wpcdt-reschedule-nav">
		<a href="<?php echo esc_url( $back_url ); ?>">
			&larr; <?php esc_html_e( 'Back to delivery schedule', 'slotvane-for-woocommerce' ); ?>
		</a>
	</nav>

	<!-- ── Order summary ── -->
	<div class="wpcdt-order-summary">
		<h3>
			<?php
			printf(
				/* translators: %s: order number */
				esc_html__( 'Order #%s', 'slotvane-for-woocommerce' ),
				esc_html( $order->get_order_number() )
			);
			?>
		</h3>
		<p>
			<strong><?php esc_html_e( 'Current delivery date:', 'slotvane-for-woocommerce' ); ?></strong>
			<?php echo esc_html( Wpcdt_Helper::format_date( $current_date ) ); ?>
			<?php if ( $current_slot ) : ?>
				&mdash; <?php echo esc_html( Wpcdt_Helper::get_slot_label( $current_slot ) ); ?>
			<?php endif; ?>
		</p>
		<?php if ( $max > 0 ) : ?>
			<p class="wpcdt-reschedule-count">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: used count, 2: max count */
						esc_html__( 'Rescheduled %1$d / %2$d times', 'slotvane-for-woocommerce' ),
						absint( $count ),
						absint( $max )
					)
				);
				?>
			</p>
		<?php endif; ?>
	</div>

	<!-- ── Blocked if error ── -->
	<?php if ( $error ) : ?>
		<div class="woocommerce-error">
			<?php echo esc_html( $error ); ?>
		</div>
		<p>
			<a href="<?php echo esc_url( $back_url ); ?>" class="button">
				<?php esc_html_e( 'Go Back', 'slotvane-for-woocommerce' ); ?>
			</a>
		</p>

	<?php else : ?>

		<!-- ── Reschedule picker ── -->
		<div class="wpcdt-picker-wrapper" id="wpcdt-picker" data-order-id="<?php echo esc_attr( $order->get_id() ); ?>">

			<div class="wpcdt-section-title">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
				     stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
					<line x1="16" y1="2" x2="16" y2="6"></line>
					<line x1="8" y1="2" x2="8" y2="6"></line>
					<line x1="3" y1="10" x2="21" y2="10"></line>
				</svg>
				<?php esc_html_e( 'Choose a New Delivery Date', 'slotvane-for-woocommerce' ); ?>
			</div>

			<!-- Calendar -->
			<div class="wpcdt-calendar">
				<div class="wpcdt-cal-header">
					<button type="button" class="wpcdt-cal-nav wpcdt-cal-prev" aria-label="<?php esc_attr_e( 'Previous', 'slotvane-for-woocommerce' ); ?>">&#8249;</button>
					<span class="wpcdt-cal-month-year"></span>
					<button type="button" class="wpcdt-cal-nav wpcdt-cal-next" aria-label="<?php esc_attr_e( 'Next', 'slotvane-for-woocommerce' ); ?>">&#8250;</button>
				</div>
				<div class="wpcdt-cal-weekdays"></div>
				<div class="wpcdt-cal-days"></div>
			</div>

			<!-- Slot picker (shown after date selected) -->
			<?php if ( $slots_enabled ) : ?>
				<div class="wpcdt-slots-wrapper" style="display:none">
					<p class="wpcdt-slots-label">
						<?php esc_html_e( 'Select a Time Slot', 'slotvane-for-woocommerce' ); ?>
					</p>
					<div class="wpcdt-slots-grid"></div>
				</div>
			<?php endif; ?>

			<!-- Selection summary -->
			<div class="wpcdt-selection-summary"></div>

			<!-- Confirm button -->
			<div class="wpcdt-reschedule-confirm-row" style="display:none">
				<button type="button" class="button button-primary wpcdt-confirm-reschedule"
				        data-order-id="<?php echo esc_attr( $order->get_id() ); ?>">
					<?php esc_html_e( 'Confirm New Delivery Date', 'slotvane-for-woocommerce' ); ?>
				</button>
				<span class="wpcdt-reschedule-spinner" style="display:none"></span>
			</div>

			<!-- Result message -->
			<div class="wpcdt-reschedule-result"></div>

		</div><!-- #wpcdt-picker -->

	<?php endif; ?>

</div><!-- .wpcdt-reschedule-page -->
