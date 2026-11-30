<?php
/**
 * "Your invoice": the PDF of an invoice or rectificative, attached, as soon as it is ready.
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce;

defined( 'ABSPATH' ) || exit;

class CustomerInvoiceEmail extends \WC_Email {

	/** @var \WC_Abstract_Order|null The order or refund whose invoice is sent. */
	public $document = null;

	/** @var string Temporary file with the PDF. */
	private string $pdf_path = '';

	public function __construct() {
		$this->id             = 'factutronic_customer_invoice';
		$this->customer_email = true;
		$this->title          = __( 'Factutronic invoice', 'factutronic-for-woocommerce' );
		$this->description    = __( 'Sends the customer the PDF of the invoice (or rectificative invoice) as soon as it is ready.', 'factutronic-for-woocommerce' );
		$this->template_html  = 'emails/factutronic-customer-invoice.php';
		$this->template_plain = 'emails/plain/factutronic-customer-invoice.php';
		$this->template_base  = FACTUTRONIC_WC_DIR . '/templates/';
		$this->placeholders   = array(
			'{order_number}'   => '',
			'{invoice_number}' => '',
		);
		add_action( 'factutronic_invoice_ready_notification', array( $this, 'trigger' ) );
		parent::__construct();
	}

	public function get_default_subject() {
		return __( 'Invoice {invoice_number} for your order {order_number}', 'factutronic-for-woocommerce' );
	}

	public function get_default_heading() {
		return __( 'Your invoice', 'factutronic-for-woocommerce' );
	}

	public function trigger( $doc_id ): void {
		$this->setup_locale();
		$doc   = wc_get_order( (int) $doc_id );
		$order = $doc instanceof \WC_Order_Refund ? wc_get_order( $doc->get_parent_id() ) : $doc;
		if ( $doc && $order instanceof \WC_Order && $this->is_enabled() ) {
			$this->object    = $order;
			$this->document  = $doc;
			$this->recipient = $order->get_billing_email();
			$invoice         = (array) $doc->get_meta( '_factutronic_invoice' );
			$this->placeholders['{order_number}']   = $order->get_order_number();
			$this->placeholders['{invoice_number}'] = $invoice['num_serie'] ?? '';
			$pdf = Documents::pdf( $doc, 0, $order->get_order_key() );
			if ( $this->get_recipient() && is_string( $pdf ) ) {
				$this->pdf_path = trailingslashit( get_temp_dir() ) . wp_unique_filename( get_temp_dir(), Documents::filename( $invoice ) );
				file_put_contents( $this->pdf_path, $pdf ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), array( $this->pdf_path ) );
				wp_delete_file( $this->pdf_path );
			} elseif ( is_wp_error( $pdf ) ) {
				/* translators: %s: error message */
				$order->add_order_note( sprintf( __( 'Factutronic: the invoice email was not sent. %s', 'factutronic-for-woocommerce' ), $pdf->get_error_message() ) );
			}
		}
		$this->restore_locale();
	}

	public function get_content_html() {
		return wc_get_template_html(
			$this->template_html,
			array(
				'order'              => $this->object,
				'document'           => $this->document,
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => false,
				'plain_text'         => false,
				'email'              => $this,
			),
			'',
			$this->template_base
		);
	}

	public function get_content_plain() {
		return wc_get_template_html(
			$this->template_plain,
			array(
				'order'              => $this->object,
				'document'           => $this->document,
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => false,
				'plain_text'         => true,
				'email'              => $this,
			),
			'',
			$this->template_base
		);
	}
}
