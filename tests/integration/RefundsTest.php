<?php
use Factutronic\WooCommerce\Admin\OrderBox;
use Factutronic\WooCommerce\Orders;
use Factutronic\WooCommerce\Refunds;

class RefundsTest extends FFW_TestCase {

	private function invoiced( WC_Order $order, string $type = 'F2' ): WC_Order {
		$this->api->respond( 'POST /v1/invoices', 201, FakeFactutronic::invoice( array( 'invoice_type' => $type ) ) );
		$order->payment_complete();
		return wc_get_order( $order->get_id() );
	}

	private function refund_items( WC_Order $order, float $amount, array $items ): WC_Order_Refund {
		return wc_create_refund(
			array(
				'order_id'   => $order->get_id(),
				'amount'     => $amount,
				'line_items' => $items,
				'reason'     => 'Devolución',
			)
		);
	}

	public function test_refund_of_items_issues_a_rectificative_by_differences(): void {
		$order = $this->invoiced( $this->order( array( array( 'Taza', 3, 30, 30, array( 'iva21' => 6.3 ) ) ) ) );
		$item  = current( $order->get_items() );
		$this->api->respond( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/rectify', 201, FakeFactutronic::invoice( array( 'id' => '22222222-2222-4222-8222-222222222222', 'num_serie' => 'R2026-0001', 'invoice_type' => 'R5' ) ) );

		$refund = $this->refund_items(
			$order,
			12.10,
			array( $item->get_id() => array( 'qty' => 1, 'refund_total' => 10, 'refund_tax' => array( $this->rates['iva21'] => 2.1 ) ) )
		);

		$req = $this->api->last( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/rectify' );
		$this->assertNotNull( $req );
		$this->assertSame( Refunds::idempotency_key( $refund ), $req['headers']['Idempotency-Key'] );
		$this->assertSame( 'web-r', $req['body']['series'] );
		$this->assertSame( 'R5', $req['body']['cause'] );
		$this->assertSame( 'differences', $req['body']['mode'] );
		$this->assertSame(
			array( 'description' => 'Taza', 'quantity' => '-1', 'unit_price' => '10', 'tax' => 'iva', 'operation' => 'S1', 'rate' => '21', 'supply' => 'goods' ),
			$req['body']['lines'][0]
		);
		$meta = wc_get_order( $refund->get_id() )->get_meta( '_factutronic_invoice' );
		$this->assertSame( 'R2026-0001', $meta['num_serie'] );
	}

	public function test_refund_of_a_full_invoice_uses_r1(): void {
		$order = $this->invoiced( $this->simple_order( array( 'nif' => 'B12345674', 'company' => 'Cliente, S.L.' ) ), 'F1' );
		$item  = current( $order->get_items() );
		$this->api->respond( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/rectify', 201, FakeFactutronic::invoice( array( 'id' => '22222222-2222-4222-8222-222222222222' ) ) );
		$this->refund_items( $order, 121, array( $item->get_id() => array( 'qty' => 1, 'refund_total' => 100, 'refund_tax' => array( $this->rates['iva21'] => 21 ) ) ) );
		$this->assertSame( 'R1', $this->api->last( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/rectify' )['body']['cause'] );
	}

	public function test_amount_only_refund_with_a_single_rate(): void {
		$order = $this->invoiced( $this->simple_order() );
		$this->api->respond( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/rectify', 201, FakeFactutronic::invoice( array( 'id' => '22222222-2222-4222-8222-222222222222' ) ) );
		$this->refund_items( $order, 12.10, array() );
		$line = $this->api->last( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/rectify' )['body']['lines'][0];
		$this->assertSame( array( '-1', '10', '21' ), array( $line['quantity'], $line['unit_price'], $line['rate'] ) );
	}

	public function test_amount_only_refund_with_several_rates_opens_a_review(): void {
		$order = $this->invoiced(
			$this->order( array( array( 'Taza', 1, 100, 100, array( 'iva21' => 21 ) ), array( 'Pan', 1, 10, 10, array( 'iva10' => 1 ) ) ) )
		);
		$this->api->respond( 'POST /v1/reviews', 201, array( 'id' => '33333333-3333-4333-8333-333333333333', 'object' => 'review', 'status' => 'open' ) );
		$refund = $this->refund_items( $order, 20, array() );
		$this->assertSame( 0, $this->api->count( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/rectify' ) );
		$body = $this->api->last( 'POST /v1/reviews' )['body'];
		$this->assertSame( array( '11111111-1111-4111-8111-111111111111', 'refund', '20' ), array( $body['invoice_id'], $body['reason'], $body['amount'] ) );
		$this->assertSame( Refunds::idempotency_key( $refund ), $body['external_ref'] );
	}

	public function test_review_mode_never_rectifies(): void {
		update_option( 'factutronic_refunds', 'review' );
		$order = $this->invoiced( $this->simple_order() );
		$item  = current( $order->get_items() );
		$this->api->respond( 'POST /v1/reviews', 201, array( 'id' => '33333333-3333-4333-8333-333333333333', 'object' => 'review', 'status' => 'open' ) );
		$this->refund_items( $order, 121, array( $item->get_id() => array( 'qty' => 1, 'refund_total' => 100, 'refund_tax' => array( $this->rates['iva21'] => 21 ) ) ) );
		$this->assertSame( 0, $this->api->count( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/rectify' ) );
		$this->assertSame( 1, $this->api->count( 'POST /v1/reviews' ) );
	}

	public function test_refund_of_an_order_without_invoice_does_nothing(): void {
		update_option( 'factutronic_trigger', 'manual' );
		$order = $this->simple_order();
		$order->set_status( 'processing' );
		$order->save();
		$this->refund_items( $order, 10, array() );
		$this->assertSame( 0, $this->api->count( 'POST' ) );
	}

	public function test_failed_rectification_is_retried(): void {
		$order = $this->invoiced( $this->simple_order() );
		$this->api->respond( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/rectify', 0 );
		$refund = $this->refund_items( $order, 12.10, array() );
		$this->assertNotFalse( as_next_scheduled_action( Refunds::ACTION, array( $refund->get_id() ), 'factutronic' ) );
		$this->api->respond( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/rectify', 201, FakeFactutronic::invoice( array( 'id' => '22222222-2222-4222-8222-222222222222' ) ) );
		Refunds::process( $refund->get_id() );
		$this->assertSame( '22222222-2222-4222-8222-222222222222', wc_get_order( $refund->get_id() )->get_meta( '_factutronic_invoice' )['id'] );
		$this->assertFalse( Orders::pdf_ready( array() ) );
	}

	public function test_a_failed_rectification_is_retried_from_the_order(): void {
		update_option( 'factutronic_rectificative_series', '' );
		$order  = $this->invoiced( $this->simple_order() );
		$refund = $this->refund_items( $order, 12.10, array() );
		$this->assertSame( 'error', wc_get_order( $refund->get_id() )->get_meta( '_factutronic_state' ) );

		// The invoice is issued, so the order offers only the refresh; the box says it also retries the refund.
		$order = wc_get_order( $order->get_id() );
		$this->assertSame( array( 'factutronic_refresh' ), array_keys( OrderBox::actions( array(), $order ) ) );
		ob_start();
		OrderBox::render( $order );
		$this->assertStringContainsString( 'Refresh Factutronic invoice status', ob_get_clean() );

		// The shop fixes the settings and refreshes: the order's invoice is read and the rectificative issued.
		update_option( 'factutronic_rectificative_series', 'web-r' );
		$this->api->respond( 'GET /v1/invoices/11111111-1111-4111-8111-111111111111', 200, FakeFactutronic::invoice() );
		$this->api->respond( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/rectify', 201, FakeFactutronic::invoice( array( 'id' => '22222222-2222-4222-8222-222222222222', 'num_serie' => 'R2026-0001' ) ) );
		OrderBox::refresh( $order );
		$refund = wc_get_order( $refund->get_id() );
		$this->assertSame( 'issued', $refund->get_meta( '_factutronic_state' ) );
		$this->assertSame( '', (string) $refund->get_meta( '_factutronic_error' ) );
		$this->assertSame( 'R2026-0001', $refund->get_meta( '_factutronic_invoice' )['num_serie'] );
		$this->assertSame( Refunds::idempotency_key( $refund ), $this->api->last( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/rectify' )['headers']['Idempotency-Key'] );

		// Refreshing again only reads both invoices.
		$this->api->respond( 'GET /v1/invoices/11111111-1111-4111-8111-111111111111', 200, FakeFactutronic::invoice() );
		$this->api->respond( 'GET /v1/invoices/22222222-2222-4222-8222-222222222222', 200, FakeFactutronic::invoice( array( 'id' => '22222222-2222-4222-8222-222222222222', 'num_serie' => 'R2026-0001' ) ) );
		OrderBox::refresh( wc_get_order( $order->get_id() ) );
		$this->assertSame( 1, $this->api->count( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/rectify' ) );
	}

	public function test_refresh_leaves_scheduled_retries_and_reviews_alone(): void {
		$order = $this->invoiced( $this->simple_order() );
		$this->api->respond( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/rectify', 0 );
		$pending = $this->refund_items( $order, 12.10, array() );
		$this->assertSame( 'pending', wc_get_order( $pending->get_id() )->get_meta( '_factutronic_state' ) );
		update_option( 'factutronic_refunds', 'review' );
		$this->api->respond( 'POST /v1/reviews', 201, array( 'id' => '33333333-3333-4333-8333-333333333333', 'object' => 'review', 'status' => 'open' ) );
		$this->refund_items( wc_get_order( $order->get_id() ), 5, array() );

		$this->api->respond( 'GET /v1/invoices/11111111-1111-4111-8111-111111111111', 200, FakeFactutronic::invoice() );
		OrderBox::refresh( wc_get_order( $order->get_id() ) );
		$this->assertSame( 1, $this->api->count( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/rectify' ) );
		$this->assertSame( 1, $this->api->count( 'POST /v1/reviews' ) );
	}
}
