<?php
/**
 * Registers the email that sends the invoice to the customer when its PDF is ready.
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Emails {

	public static function register(): void {
		add_filter( 'woocommerce_email_classes', array( self::class, 'classes' ) );
		add_filter( 'woocommerce_email_actions', array( self::class, 'actions' ) );
	}

	public static function classes( array $emails ): array {
		$emails['Factutronic_Customer_Invoice'] = new CustomerInvoiceEmail();
		return $emails;
	}

	public static function actions( array $actions ): array {
		$actions[] = 'factutronic_invoice_ready';
		return $actions;
	}
}
