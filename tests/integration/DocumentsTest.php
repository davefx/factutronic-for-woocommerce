<?php
use Factutronic\WooCommerce\Documents;

class DocumentsTest extends FFW_TestCase {

	private function invoiced_for( int $customer ): WC_Order {
		$order = $this->simple_order( array( 'customer' => $customer ) );
		$this->api->respond( 'POST /v1/invoices', 201, FakeFactutronic::invoice() );
		$order->payment_complete();
		return wc_get_order( $order->get_id() );
	}

	public function test_customer_downloads_their_own_invoice(): void {
		$customer = self::factory()->user->create( array( 'role' => 'customer' ) );
		$order    = $this->invoiced_for( $customer );
		$this->api->respond( 'GET /v1/invoices/11111111-1111-4111-8111-111111111111/pdf', 200, '%PDF-1.7 fake', array( 'content-type' => 'application/pdf' ) );
		$pdf = Documents::pdf( $order, $customer );
		$this->assertSame( '%PDF-1.7 fake', $pdf );
	}

	public function test_others_cannot(): void {
		$customer = self::factory()->user->create( array( 'role' => 'customer' ) );
		$other    = self::factory()->user->create( array( 'role' => 'customer' ) );
		$order    = $this->invoiced_for( $customer );
		$this->assertWPError( Documents::pdf( $order, $other ) );
		$this->assertWPError( Documents::pdf( $order, 0 ) );
		$this->assertSame( 0, $this->api->count( 'GET' ) );
	}

	public function test_shop_managers_can(): void {
		$customer = self::factory()->user->create( array( 'role' => 'customer' ) );
		$manager  = self::factory()->user->create( array( 'role' => 'shop_manager' ) );
		$order    = $this->invoiced_for( $customer );
		$this->api->respond( 'GET /v1/invoices/11111111-1111-4111-8111-111111111111/pdf', 200, '%PDF-1.7 fake' );
		$this->assertSame( '%PDF-1.7 fake', Documents::pdf( $order, $manager ) );
	}

	public function test_language_follows_the_site(): void {
		$customer = self::factory()->user->create( array( 'role' => 'customer' ) );
		$order    = $this->invoiced_for( $customer );
		$this->api->respond( 'GET /v1/invoices/', 200, '%PDF' );
		Documents::pdf( $order, $customer );
		$this->assertStringEndsWith( '/pdf?lang=en', $this->api->last( 'GET /v1/invoices/' )['path'] );
	}

	public function test_no_invoice_no_pdf(): void {
		$customer = self::factory()->user->create( array( 'role' => 'customer' ) );
		$order    = $this->simple_order( array( 'customer' => $customer ) );
		$this->assertWPError( Documents::pdf( $order, $customer ) );
	}

	public function test_rectificative_pdf_belongs_to_the_refund(): void {
		$customer = self::factory()->user->create( array( 'role' => 'customer' ) );
		$order    = $this->invoiced_for( $customer );
		$this->api->respond( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/rectify', 201, FakeFactutronic::invoice( array( 'id' => '22222222-2222-4222-8222-222222222222', 'num_serie' => 'R2026-0001' ) ) );
		$refund = wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => 12.10 ) );
		$this->api->respond( 'GET /v1/invoices/22222222-2222-4222-8222-222222222222/pdf', 200, '%PDF rect' );
		$this->assertSame( '%PDF rect', Documents::pdf( wc_get_order( $refund->get_id() ), $customer ) );
		$this->assertCount( 2, Documents::documents( wc_get_order( $order->get_id() ) ) );
	}
}
