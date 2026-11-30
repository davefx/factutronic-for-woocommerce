<?php
use Factutronic\WooCommerce\Admin\OrderBox;
use Factutronic\WooCommerce\Admin\SettingsPage;

class AdminTest extends FFW_TestCase {

	public function test_settings_page_lists_issuers_and_series(): void {
		$this->api->respond( 'GET /v1/issuers/B12345674/series', 200, array( 'data' => array( array( 'code' => 'web', 'prefix' => 'W-', 'kind' => 'ordinary' ), array( 'code' => 'web-r', 'prefix' => 'WR-', 'kind' => 'rectificative' ) ) ) );
		$this->api->respond( 'GET /v1/issuers', 200, array( 'data' => array( array( 'nif' => 'B12345674', 'name' => 'Tienda' ) ) ) );
		$fields = array_column( SettingsPage::fields(), null, 'id' );
		$this->assertSame( array( 'B12345674' => 'Tienda (B12345674)' ), $fields['factutronic_issuer_nif']['options'] );
		$this->assertSame( array( 'web' => 'web (W-)' ), $fields['factutronic_series']['options'] );
		$this->assertSame( array( '' => '—', 'web-r' => 'web-r (WR-)' ), $fields['factutronic_rectificative_series']['options'] );
	}

	public function test_settings_page_renders_with_the_authorization_guide(): void {
		update_option( 'factutronic_issuer', array( 'nif' => 'B12345674', 'name' => 'Tienda', 'territory' => 'comun', 'authorization' => array( 'verifactu' => 'unknown' ) ) );
		set_transient( 'factutronic_issuers', array( 'B12345674' => 'Tienda (B12345674)' ) );
		set_transient( 'factutronic_series', array( 'ordinary' => array( 'web' => 'web (W-)' ), 'rectificative' => array() ) );
		$this->api->respond( 'GET /v1/issuers/B12345674/authorization-guide', 200, array( 'steps' => array( 'Entra en la Sede de la AEAT' ), 'url' => 'https://sede.agenciatributaria.gob.es/' ) );
		ob_start();
		SettingsPage::output();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Entra en la Sede de la AEAT', $html );
		$this->assertStringContainsString( 'factutronic_authorization', $html );
		$this->assertStringContainsString( 'factutronic_api_key', $html );
	}

	public function test_order_box_shows_the_invoice_and_its_error(): void {
		$order = $this->simple_order();
		$this->api->respond( 'POST /v1/invoices', 201, FakeFactutronic::invoice() );
		$order->payment_complete();
		ob_start();
		OrderBox::render( wc_get_order( $order->get_id() ) );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'W2026-0001', $html );
		$this->assertStringContainsString( 'factutronic_invoice=', $html );

		$bad = $this->order( array( array( 'Libro de texto', 1, 20, 20, array() ) ) );
		$bad->payment_complete();
		ob_start();
		OrderBox::render( wc_get_order( $bad->get_id() ) );
		$this->assertStringContainsString( 'Libro de texto', ob_get_clean() );
		$this->assertArrayHasKey( 'factutronic_issue', OrderBox::actions( array(), wc_get_order( $bad->get_id() ) ) );
	}
}
