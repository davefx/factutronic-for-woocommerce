<?php
/**
 * Customer invoice email (plain text).
 *
 * @package Factutronic\WooCommerce
 * @var WC_Order $order
 * @var WC_Abstract_Order $document
 * @var string $email_heading
 * @var string $additional_content
 */

defined( 'ABSPATH' ) || exit;

$factutronic_invoice = (array) $document->get_meta( '_factutronic_invoice' );

echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n\n";
/* translators: %s: customer first name */
echo esc_html( sprintf( __( 'Hi %s,', 'factutronic-for-woocommerce' ), $order->get_billing_first_name() ) ) . "\n\n";
if ( $document instanceof WC_Order_Refund ) {
	/* translators: 1: invoice number, 2: order number */
	echo esc_html( sprintf( __( 'Attached is the rectificative invoice %1$s for the refund of your order %2$s.', 'factutronic-for-woocommerce' ), $factutronic_invoice['num_serie'] ?? '', $order->get_order_number() ) ) . "\n\n";
} else {
	/* translators: 1: invoice number, 2: order number */
	echo esc_html( sprintf( __( 'Attached is invoice %1$s for your order %2$s.', 'factutronic-for-woocommerce' ), $factutronic_invoice['num_serie'] ?? '', $order->get_order_number() ) ) . "\n\n";
}
if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
