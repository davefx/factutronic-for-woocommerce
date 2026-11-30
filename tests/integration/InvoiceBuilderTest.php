<?php
use Factutronic\WooCommerce\BuildError;
use Factutronic\WooCommerce\InvoiceBuilder;

class InvoiceBuilderTest extends FFW_TestCase {

	private function build( WC_Order $order ): array {
		return InvoiceBuilder::for_order( $order );
	}

	public function test_consumer_without_tax_id_gets_a_simplified_invoice(): void {
		$order = $this->order(
			array( array( 'Camiseta', 2, 100, 100, array( 'iva21' => 21 ) ) ),
			array( 'shipping' => array( array( 'Tarifa plana', 5, array( 'iva21' => 1.05 ) ) ) )
		);
		$p = $this->build( $order );
		$this->assertSame( 'B12345674', $p['issuer_nif'] );
		$this->assertSame( 'web', $p['series'] );
		$this->assertTrue( $p['invoice']['simplified'] );
		$this->assertSame( 'EUR', $p['invoice']['currency'] );
		$this->assertSame( array( 'kind' => 'consumer' ), $p['invoice']['recipient'] );
		$this->assertSame(
			array(
				'description' => 'Camiseta',
				'quantity'    => '2',
				'unit_price'  => '50',
				'tax'         => 'iva',
				'operation'   => 'S1',
				'rate'        => '21',
				'supply'      => 'goods',
			),
			$p['invoice']['lines'][0]
		);
		$this->assertSame( 'Shipping: Tarifa plana', $p['invoice']['lines'][1]['description'] );
		$this->assertSame( '1', $p['invoice']['lines'][1]['quantity'] );
		$this->assertSame( '5', $p['invoice']['lines'][1]['unit_price'] );
		$this->assertSame( 'services', $p['invoice']['lines'][1]['supply'] );
		$this->assertStringContainsString( (string) $order->get_order_number(), $p['description'] );
	}

	public function test_coupons_are_already_in_the_unit_price(): void {
		$p = $this->build( $this->order( array( array( 'Taza', 3, 30, 20, array( 'iva21' => 4.2 ) ) ) ) );
		$this->assertSame( '3', $p['invoice']['lines'][0]['quantity'] );
		$this->assertSame( '6.66666667', $p['invoice']['lines'][0]['unit_price'] );
	}

	public function test_a_company_with_cif_gets_a_full_invoice(): void {
		$p = $this->build( $this->simple_order( array( 'nif' => 'b12345674', 'company' => 'Cliente, S.L.' ) ) );
		$this->assertFalse( $p['invoice']['simplified'] );
		$this->assertSame(
			array(
				'kind'    => 'business_es',
				'name'    => 'Cliente, S.L.',
				'tax_id'  => 'B12345674',
				'country' => 'ES',
				'address' => 'Calle Mayor 1, 28001 Madrid, Madrid',
			),
			$p['invoice']['recipient']
		);
	}

	public function test_a_person_with_dni_gets_a_full_invoice_as_consumer(): void {
		$p = $this->build( $this->simple_order( array( 'nif' => '12345678Z' ) ) );
		$this->assertFalse( $p['invoice']['simplified'] );
		$this->assertSame( 'consumer', $p['invoice']['recipient']['kind'] );
		$this->assertSame( 'Ana Pérez', $p['invoice']['recipient']['name'] );
		$this->assertSame( '12345678Z', $p['invoice']['recipient']['tax_id'] );
	}

	public function test_a_freelancer_with_dni_and_company_name_is_a_business(): void {
		$p = $this->build( $this->simple_order( array( 'nif' => '12345678Z', 'company' => 'Ana Pérez Diseño' ) ) );
		$this->assertSame( 'business_es', $p['invoice']['recipient']['kind'] );
		$this->assertSame( 'Ana Pérez Diseño', $p['invoice']['recipient']['name'] );
	}

	public function test_over_the_store_limit_without_tax_id_is_a_full_invoice_with_the_name(): void {
		update_option( 'factutronic_simplified_limit', '400' );
		$p = $this->build( $this->order( array( array( 'Bici', 1, 400, 400, array( 'iva21' => 84 ) ) ) ) );
		$this->assertFalse( $p['invoice']['simplified'] );
		$this->assertSame( array( 'kind' => 'consumer', 'name' => 'Ana Pérez', 'country' => 'ES', 'address' => 'Calle Mayor 1, 28001 Madrid, Madrid' ), $p['invoice']['recipient'] );

		update_option( 'factutronic_simplified_limit', '3000' );
		$p = $this->build( $this->order( array( array( 'Bici', 1, 400, 400, array( 'iva21' => 84 ) ) ) ) );
		$this->assertTrue( $p['invoice']['simplified'] );
	}

	public function test_eu_business_without_vat_goods_and_services(): void {
		$p = $this->build(
			$this->order(
				array(
					array( 'Lámpara', 1, 50, 50, array() ),
					array( 'Curso en línea', 1, 80, 80, array(), true ),
				),
				array( 'nif' => 'FR40303265045', 'company' => 'Client SARL', 'country' => 'FR', 'postcode' => '75001', 'city' => 'Paris', 'state' => '' )
			)
		);
		$r = $p['invoice']['recipient'];
		$this->assertSame( array( 'business_eu', 'FR40303265045', 'FR' ), array( $r['kind'], $r['tax_id'], $r['country'] ) );
		[ $goods, $services ] = $p['invoice']['lines'];
		$this->assertSame( 'E5', $goods['operation'] );
		$this->assertArrayNotHasKey( 'rate', $goods );
		$this->assertStringContainsString( '25', $goods['exemption_reason'] );
		$this->assertSame( 'N2', $services['operation'] );
		$this->assertSame( 'services', $services['supply'] );
	}

	public function test_export_outside_the_eu(): void {
		$p = $this->build(
			$this->order(
				array( array( 'Lámpara', 1, 50, 50, array() ), array( 'Curso', 1, 80, 80, array(), true ) ),
				array( 'country' => 'US', 'state' => 'CA', 'city' => 'Los Angeles', 'postcode' => '90001' )
			)
		);
		$this->assertSame( 'E2', $p['invoice']['lines'][0]['operation'] );
		$this->assertStringContainsString( '21', $p['invoice']['lines'][0]['exemption_reason'] );
		$this->assertSame( 'N2', $p['invoice']['lines'][1]['operation'] );
		$this->assertSame( 'consumer', $p['invoice']['recipient']['kind'] );
		$this->assertSame( 'US', $p['invoice']['recipient']['country'] );
	}

	public function test_untaxed_domestic_line_needs_the_configured_exemption(): void {
		$order = $this->order( array( array( 'Libro de texto', 1, 20, 20, array() ) ) );
		try {
			$this->build( $order );
			$this->fail( 'BuildError expected' );
		} catch ( BuildError $e ) {
			$this->assertStringContainsString( 'Libro de texto', $e->getMessage() );
		}
		update_option( 'factutronic_exempt_operation', 'E1' );
		update_option( 'factutronic_exempt_reason', 'Exenta por el art. 20 LIVA' );
		$line = $this->build( $order )['invoice']['lines'][0];
		$this->assertSame( array( 'E1', 'Exenta por el art. 20 LIVA' ), array( $line['operation'], $line['exemption_reason'] ) );
	}

	public function test_foreign_vat_rates_cannot_be_invoiced(): void {
		$this->expectException( BuildError::class );
		$this->build( $this->order( array( array( 'Lámpara', 1, 50, 50, array( 'fr20' => 10 ) ) ), array( 'country' => 'FR' ) ) );
	}

	public function test_equivalence_surcharge_for_a_business(): void {
		$p = $this->build(
			$this->order(
				array( array( 'Género', 1, 100, 100, array( 'iva21' => 21, 're52' => 5.2 ) ) ),
				array( 'nif' => 'B12345674', 'company' => 'Tienda, S.L.' )
			)
		);
		$this->assertSame( array( '21', '5.2' ), array( $p['invoice']['lines'][0]['rate'], $p['invoice']['lines'][0]['surcharge_rate'] ) );
	}

	public function test_negative_fee_goes_as_negative_quantity(): void {
		$p = $this->build( $this->simple_order( array( 'fees' => array( array( 'Descuento por pronto pago', -10, array( 'iva21' => -2.1 ) ) ) ) ) );
		$fee = $p['invoice']['lines'][1];
		$this->assertSame( array( 'Descuento por pronto pago', '-1', '10' ), array( $fee['description'], $fee['quantity'], $fee['unit_price'] ) );
	}

	public function test_other_currency_and_canary_igic(): void {
		update_option( 'factutronic_issuer_tax', 'igic' );
		$p = $this->build( $this->order( array( array( 'Camiseta', 1, 100, 100, array( 'iva10' => 10 ) ) ), array( 'currency' => 'USD' ) ) );
		$this->assertSame( 'USD', $p['invoice']['currency'] );
		$this->assertSame( array( 'igic', '10' ), array( $p['invoice']['lines'][0]['tax'], $p['invoice']['lines'][0]['rate'] ) );
	}

	public function test_operation_date_when_paid_before_today(): void {
		$p = $this->build( $this->simple_order( array( 'paid' => strtotime( '-3 days' ) ) ) );
		$this->assertSame( wp_date( 'Y-m-d', strtotime( '-3 days' ) ), $p['operation_date'] );
		$p = $this->build( $this->simple_order( array( 'paid' => time() ) ) );
		$this->assertArrayNotHasKey( 'operation_date', $p );
	}

	public function test_tax_id_from_the_block_checkout_field(): void {
		$order = $this->simple_order();
		$order->update_meta_data( '_wc_billing/factutronic/nif', 'B12345674' );
		$order->save();
		$this->assertSame( 'B12345674', $this->build( $order )['invoice']['recipient']['tax_id'] );
	}
}
