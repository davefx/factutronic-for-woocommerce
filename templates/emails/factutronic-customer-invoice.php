<?php
/**
 * Customer invoice email (HTML). Override it in yourtheme/woocommerce/emails/factutronic-customer-invoice.php.
 *
 * @package Factutronic\WooCommerce
 * @var WC_Order $order
 * @var WC_Abstract_Order $document
 * @var string $email_heading
 * @var string $additional_content
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

$factutronic_invoice = (array) $document->get_meta( '_factutronic_invoice' );

do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p><?php /* translators: %s: customer first name */ printf( esc_html__( 'Hi %s,', 'factutronic-for-woocommerce' ), esc_html( $order->get_billing_first_name() ) ); ?></p>
<p>
<?php
if ( $document instanceof WC_Order_Refund ) {
	/* translators: 1: invoice number, 2: order number */
	printf( esc_html__( 'Attached is the rectificative invoice %1$s for the refund of your order %2$s.', 'factutronic-for-woocommerce' ), esc_html( $factutronic_invoice['num_serie'] ?? '' ), esc_html( $order->get_order_number() ) );
} else {
	/* translators: 1: invoice number, 2: order number */
	printf( esc_html__( 'Attached is invoice %1$s for your order %2$s.', 'factutronic-for-woocommerce' ), esc_html( $factutronic_invoice['num_serie'] ?? '' ), esc_html( $order->get_order_number() ) );
}
?>
</p>
<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}
do_action( 'woocommerce_email_footer', $email );
