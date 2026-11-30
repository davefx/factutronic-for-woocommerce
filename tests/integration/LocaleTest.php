<?php
use Factutronic\WooCommerce\Documents;
use Factutronic\WooCommerce\InvoiceBuilder;

class LocaleTest extends FFW_TestCase {

	public function tear_down(): void {
		restore_previous_locale();
		parent::tear_down();
	}

	public function test_spanish_shop_gets_spanish_invoices(): void {
		switch_to_locale( 'es_ES' );
		$p = InvoiceBuilder::for_order( $this->simple_order( array( 'shipping' => array( array( 'Tarifa plana', 5, array( 'iva21' => 1.05 ) ) ) ) ) );
		$this->assertSame( 'Envío: Tarifa plana', $p['invoice']['lines'][1]['description'] );
		$this->assertStringStartsWith( 'Pedido ', $p['description'] );
		$this->assertSame( 'es', Documents::lang() );
	}
}
