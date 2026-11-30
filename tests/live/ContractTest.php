<?php
/**
 * The plugin against a real Factutronic (bin/live-factutronic.sh): every request shape the plugin builds must be
 * accepted, and the amounts Factutronic computes must match the order.
 *
 * @group live
 */
class ContractTest extends FFW_TestCase {

	public function set_up(): void {
		if ( ! getenv( 'FFW_LIVE_URL' ) ) {
			$this->markTestSkipped( 'No local Factutronic: eval "$(bin/live-factutronic.sh)"' );
		}
		parent::set_up();
		$this->invoice_email( false );
	}

	protected function settings(): array {
		return array_merge(
			parent::settings(),
			array(
				'factutronic_api_url' => getenv( 'FFW_LIVE_URL' ),
				'factutronic_api_key' => trim( (string) file_get_contents( getenv( 'FFW_LIVE_KEY_FILE' ) ) ),
			)
		);
	}

	private function issue( WC_Order $order ): array {
		$order->payment_complete();
		$order = wc_get_order( $order->get_id() );
		$this->assertSame( 'issued', $order->get_meta( '_factutronic_state' ), (string) $order->get_meta( '_factutronic_error' ) );
		return $order->get_meta( '_factutronic_invoice' );
	}

	private function assert_total( WC_Abstract_Order $doc, array $inv ): void {
		$this->assertSame( wc_format_decimal( $doc->get_total(), 2 ), wc_format_decimal( $inv['total'], 2 ) );
	}

	public function test_simplified_with_shipping_and_coupon(): void {
		$order = $this->order(
			array( array( 'Taza', 3, 30, 20, array( 'iva21' => 4.2 ) ) ),
			array( 'shipping' => array( array( 'Tarifa plana', 4.5, array( 'iva21' => 0.95 ) ) ) )
		);
		$inv = $this->issue( $order );
		$this->assertSame( 'F2', $inv['invoice_type'] );
		$this->assertStringStartsWith( 'W-', $inv['num_serie'] );
		$this->assert_total( $order, $inv );
	}

	public function test_full_invoice_to_a_company_and_its_refund(): void {
		$order = $this->order(
			array( array( 'Silla', 2, 100, 100, array( 'iva21' => 21 ) ) ),
			array( 'nif' => 'B87654323', 'company' => 'Cliente, S.L.' )
		);
		$inv = $this->issue( $order );
		$this->assertSame( 'F1', $inv['invoice_type'] );
		$this->assert_total( $order, $inv );

		$item   = current( wc_get_order( $order->get_id() )->get_items() );
		$refund = wc_create_refund(
			array(
				'order_id'   => $order->get_id(),
				'amount'     => 60.5,
				'line_items' => array( $item->get_id() => array( 'qty' => 1, 'refund_total' => 50, 'refund_tax' => array( $this->rates['iva21'] => 10.5 ) ) ),
			)
		);
		$rect = wc_get_order( $refund->get_id() )->get_meta( '_factutronic_invoice' );
		$this->assertIsArray( $rect, $this->notes( $order ) );
		$this->assertSame( 'R1', $rect['invoice_type'] );
		$this->assertStringStartsWith( 'WR-', $rect['num_serie'] );
		$this->assertSame( '-60.50', wc_format_decimal( $rect['total'], 2 ) );
	}

	public function test_amount_refund_of_a_simplified_invoice_is_r5(): void {
		$order = $this->simple_order();
		$this->issue( $order );
		$refund = wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => 12.10, 'reason' => 'Rota' ) );
		$rect   = wc_get_order( $refund->get_id() )->get_meta( '_factutronic_invoice' );
		$this->assertIsArray( $rect, $this->notes( $order ) );
		$this->assertSame( array( 'R5', '-12.10' ), array( $rect['invoice_type'], wc_format_decimal( $rect['total'], 2 ) ) );
	}

	public function test_refund_with_several_rates_opens_a_review(): void {
		$order = $this->order( array( array( 'Taza', 1, 100, 100, array( 'iva21' => 21 ) ), array( 'Pan', 1, 10, 10, array( 'iva10' => 1 ) ) ) );
		$this->issue( $order );
		$refund = wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => 20 ) );
		$this->assertNotEmpty( wc_get_order( $refund->get_id() )->get_meta( '_factutronic_review' ), $this->notes( $order ) );
	}

	public function test_intra_community_business_goods_and_services(): void {
		$order = $this->order(
			array( array( 'Lámpara', 1, 50, 50, array() ), array( 'Curso en línea', 1, 80, 80, array(), true ) ),
			array( 'nif' => 'FR40303265045', 'company' => 'Client SARL', 'country' => 'FR', 'postcode' => '75001', 'city' => 'Paris', 'state' => '' )
		);
		$inv = $this->issue( $order );
		$this->assert_total( $order, $inv );
	}

	public function test_export_to_a_consumer_outside_the_eu(): void {
		$order = $this->order(
			array( array( 'Lámpara', 1, 50, 50, array() ), array( 'Curso', 1, 80, 80, array(), true ) ),
			array( 'country' => 'US', 'state' => 'CA', 'city' => 'Los Angeles', 'postcode' => '90001' )
		);
		$inv = $this->issue( $order );
		$this->assertSame( 'F2', $inv['invoice_type'] );
	}

	public function test_negative_fee_and_equivalence_surcharge(): void {
		$order = $this->order(
			array( array( 'Género', 1, 100, 100, array( 'iva21' => 21, 're52' => 5.2 ) ) ),
			array(
				'nif'     => 'B87654323',
				'company' => 'Tienda, S.L.',
				'fees'    => array( array( 'Pronto pago', -10, array( 'iva21' => -2.1, 're52' => -0.52 ) ) ),
			)
		);
		$inv = $this->issue( $order );
		$this->assert_total( $order, $inv );
	}

	public function test_pdf_and_idempotent_retry(): void {
		$order = $this->simple_order();
		$inv   = $this->issue( $order );
		$pdf   = Factutronic\WooCommerce\Documents::pdf( wc_get_order( $order->get_id() ), self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->assertIsString( $pdf );
		$this->assertStringStartsWith( '%PDF', $pdf );

		// The same order sent again gets the same invoice back.
		$again = wc_get_order( $order->get_id() );
		$again->delete_meta_data( '_factutronic_state' );
		$again->save();
		Factutronic\WooCommerce\Orders::issue( $order->get_id() );
		$this->assertSame( $inv['id'], wc_get_order( $order->get_id() )->get_meta( '_factutronic_invoice' )['id'] );
	}
}
