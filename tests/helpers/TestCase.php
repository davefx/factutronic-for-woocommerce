<?php
/**
 * Base for the integration tests: plugin settings, the fake API and order builders with explicit taxes.
 */
abstract class FFW_TestCase extends WP_UnitTestCase {

	protected FakeFactutronic $api;

	/** @var array<string, int> Tax rate ids by name. */
	protected array $rates = array();

	public function set_up(): void {
		parent::set_up();
		$this->api = new FakeFactutronic();
		$this->api->install();
		foreach ( $this->settings() as $k => $v ) {
			update_option( $k, $v );
		}
		$this->invoice_email( false );
		$this->rates = array(
			'iva21' => $this->rate( '21.0000', 'IVA' ),
			'iva10' => $this->rate( '10.0000', 'IVA' ),
			're52'  => $this->rate( '5.2000', 'Recargo de equivalencia', 2 ),
			'fr20'  => $this->rate( '20.0000', 'TVA', 1, 'FR' ),
		);
	}

	public function tear_down(): void {
		$this->api->uninstall();
		parent::tear_down();
	}

	/** Turns the invoice email on or off (WooCommerce keeps the email objects, with their settings, between tests). */
	protected function invoice_email( bool $on ): void {
		update_option( 'woocommerce_factutronic_customer_invoice_settings', array( 'enabled' => $on ? 'yes' : 'no' ) );
		$email = WC()->mailer()->get_emails()['Factutronic_Customer_Invoice'] ?? null;
		if ( $email ) {
			$email->init_settings();
			$email->enabled = $email->get_option( 'enabled' );
		}
	}

	protected function settings(): array {
		return array(
			'factutronic_api_url'             => 'https://api.factutronic.test',
			'factutronic_api_key'             => 'ft_test_abc',
			'factutronic_issuer_nif'          => 'B12345674',
			'factutronic_issuer_tax'          => 'iva',
			'factutronic_series'              => 'web',
			'factutronic_rectificative_series' => 'web-r',
			'factutronic_trigger'             => 'paid',
			'factutronic_simplified_limit'    => '3000',
			'factutronic_require_nif'         => 'yes',
			'factutronic_exempt_operation'    => '',
			'factutronic_exempt_reason'       => '',
			'factutronic_refunds'             => 'rectify',
		);
	}

	protected function rate( string $percent, string $name, int $priority = 1, string $country = 'ES' ): int {
		return WC_Tax::_insert_tax_rate(
			array(
				'tax_rate_country'  => $country,
				'tax_rate_state'    => '',
				'tax_rate'          => $percent,
				'tax_rate_name'     => $name,
				'tax_rate_priority' => $priority,
				'tax_rate_compound' => 0,
				'tax_rate_shipping' => 1,
				'tax_rate_order'    => 0,
				'tax_rate_class'    => '',
			)
		);
	}

	/**
	 * An order with explicit lines. Each line: [name, qty, subtotal (before coupons, without tax), total (without
	 * tax), [rate key => tax amount], virtual?]. Shipping: [label, total, [rate key => tax]]. Fees: [name, total,
	 * [rate key => tax]].
	 */
	protected function order( array $lines, array $opts = array() ): WC_Order {
		$order = wc_create_order();
		$order->set_currency( $opts['currency'] ?? 'EUR' );
		$order->set_billing_first_name( $opts['first_name'] ?? 'Ana' );
		$order->set_billing_last_name( $opts['last_name'] ?? 'Pérez' );
		$order->set_billing_company( $opts['company'] ?? '' );
		$order->set_billing_address_1( $opts['address'] ?? 'Calle Mayor 1' );
		$order->set_billing_postcode( $opts['postcode'] ?? '28001' );
		$order->set_billing_city( $opts['city'] ?? 'Madrid' );
		$order->set_billing_state( $opts['state'] ?? 'M' );
		$order->set_billing_country( $opts['country'] ?? 'ES' );
		$order->set_billing_email( 'ana@example.org' );
		if ( isset( $opts['customer'] ) ) {
			$order->set_customer_id( $opts['customer'] );
		}
		$total = 0.0;
		foreach ( $lines as $l ) {
			[ $name, $qty, $subtotal, $line_total, $taxes ] = $l;
			$virtual = $l[5] ?? false;
			$product = new WC_Product_Simple();
			$product->set_name( $name );
			$product->set_regular_price( (string) ( $subtotal / max( 1, $qty ) ) );
			$product->set_virtual( $virtual );
			$product->save();
			$item = new WC_Order_Item_Product();
			$item->set_product( $product );
			$item->set_name( $name );
			$item->set_quantity( $qty );
			$item->set_subtotal( (string) $subtotal );
			$item->set_total( (string) $line_total );
			$t = $this->tax_map( $taxes );
			$item->set_taxes( array( 'total' => $t, 'subtotal' => $t ) );
			$order->add_item( $item );
			$total += $line_total + array_sum( $t );
		}
		foreach ( $opts['shipping'] ?? array() as [ $label, $amount, $taxes ] ) {
			$item = new WC_Order_Item_Shipping();
			$item->set_method_title( $label );
			$item->set_total( (string) $amount );
			$t = $this->tax_map( $taxes );
			$item->set_taxes( array( 'total' => $t ) );
			$order->add_item( $item );
			$total += $amount + array_sum( $t );
		}
		foreach ( $opts['fees'] ?? array() as [ $label, $amount, $taxes ] ) {
			$item = new WC_Order_Item_Fee();
			$item->set_name( $label );
			$item->set_total( (string) $amount );
			$t = $this->tax_map( $taxes );
			$item->set_taxes( array( 'total' => $t ) );
			$order->add_item( $item );
			$total += $amount + array_sum( $t );
		}
		$order->update_taxes();
		$order->set_total( (string) round( $total, 2 ) );
		if ( isset( $opts['nif'] ) ) {
			$order->update_meta_data( '_billing_nif', $opts['nif'] );
		}
		if ( isset( $opts['paid'] ) ) {
			$order->set_date_paid( $opts['paid'] );
		}
		$order->save();
		return $order;
	}

	private function tax_map( array $taxes ): array {
		$out = array();
		foreach ( $taxes as $key => $amount ) {
			$out[ $this->rates[ $key ] ] = (string) $amount;
		}
		return $out;
	}

	/** Every note of an order, newest first, in one string. */
	protected function notes( WC_Abstract_Order $order ): string {
		return implode( "\n", wp_list_pluck( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), 'content' ) );
	}

	/** The common case: one product at 100 € + 21 % IVA. */
	protected function simple_order( array $opts = array() ): WC_Order {
		return $this->order( array( array( 'Camiseta', 1, 100, 100, array( 'iva21' => 21 ) ) ), $opts );
	}
}
