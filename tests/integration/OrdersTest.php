<?php
use Factutronic\WooCommerce\Orders;

class OrdersTest extends FFW_TestCase {

	private function invoice_meta( WC_Order $order ): array {
		return (array) wc_get_order( $order->get_id() )->get_meta( '_factutronic_invoice' );
	}

	private function state( WC_Order $order ): string {
		return (string) wc_get_order( $order->get_id() )->get_meta( '_factutronic_state' );
	}

	public function test_paid_order_is_invoiced_once(): void {
		$order = $this->simple_order();
		$this->api->respond( 'POST /v1/invoices', 201, FakeFactutronic::invoice() );
		$order->payment_complete();

		$req = $this->api->last( 'POST /v1/invoices' );
		$this->assertNotNull( $req );
		$this->assertSame( 'Bearer ft_test_abc', $req['headers']['Authorization'] );
		$this->assertSame( Orders::idempotency_key( $order ), $req['headers']['Idempotency-Key'] );
		$this->assertTrue( $req['body']['invoice']['simplified'] );

		$this->assertSame( 'issued', $this->state( $order ) );
		$meta = $this->invoice_meta( $order );
		$this->assertSame( '11111111-1111-4111-8111-111111111111', $meta['id'] );
		$this->assertSame( 'W2026-0001', $meta['num_serie'] );
		$this->assertSame( 'pending', $meta['status'] );
		$this->assertStringContainsString( 'W2026-0001', $this->notes( $order ) );

		// Completing it later does not invoice again.
		$order = wc_get_order( $order->get_id() );
		$order->update_status( 'completed' );
		$this->assertSame( 1, $this->api->count( 'POST /v1/invoices' ) );
	}

	public function test_on_completed_waits_for_completion(): void {
		update_option( 'factutronic_trigger', 'completed' );
		$order = $this->simple_order();
		$order->payment_complete();
		$this->assertSame( 0, $this->api->count( 'POST /v1/invoices' ) );
		$this->api->respond( 'POST /v1/invoices', 201, FakeFactutronic::invoice() );
		wc_get_order( $order->get_id() )->update_status( 'completed' );
		$this->assertSame( 'issued', $this->state( $order ) );
	}

	public function test_manual_trigger_never_invoices_by_itself(): void {
		update_option( 'factutronic_trigger', 'manual' );
		$order = $this->simple_order();
		$order->payment_complete();
		wc_get_order( $order->get_id() )->update_status( 'completed' );
		$this->assertSame( 0, $this->api->count( 'POST /v1/invoices' ) );
		$this->api->respond( 'POST /v1/invoices', 201, FakeFactutronic::invoice() );
		Orders::issue( $order->get_id() );
		$this->assertSame( 'issued', $this->state( $order ) );
	}

	public function test_validation_error_is_kept_on_the_order_and_not_retried(): void {
		$order = $this->simple_order();
		$this->api->respond(
			'POST /v1/invoices',
			422,
			array(
				'error' => array(
					'code'    => 'validation_failed',
					'message' => 'La factura no es válida',
					'fields'  => array( array( 'field' => 'invoice.lines[0].rate', 'code' => 'invalid_rate' ) ),
				),
			)
		);
		$order->payment_complete();
		$this->assertSame( 'error', $this->state( $order ) );
		$error = (string) wc_get_order( $order->get_id() )->get_meta( '_factutronic_error' );
		$this->assertStringContainsString( 'invoice.lines[0].rate', $error );
		$this->assertStringContainsString( 'invalid_rate', $error );
		$this->assertFalse( as_next_scheduled_action( Orders::ISSUE_ACTION, array( $order->get_id() ), 'factutronic' ) );

		// The shop fixes it and retries by hand.
		$this->api->respond( 'POST /v1/invoices', 201, FakeFactutronic::invoice() );
		Orders::issue( $order->get_id() );
		$this->assertSame( 'issued', $this->state( $order ) );
		$this->assertSame( '', (string) wc_get_order( $order->get_id() )->get_meta( '_factutronic_error' ) );
	}

	public function test_build_error_is_kept_without_calling_the_api(): void {
		$order = $this->order( array( array( 'Libro de texto', 1, 20, 20, array() ) ) );
		$order->payment_complete();
		$this->assertSame( 0, $this->api->count( 'POST /v1/invoices' ) );
		$this->assertSame( 'error', $this->state( $order ) );
		// Kept as plain text: the order screen escapes it when it shows it.
		$this->assertStringContainsString( '"Libro de texto"', (string) wc_get_order( $order->get_id() )->get_meta( '_factutronic_error' ) );
	}

	public function test_network_failure_is_retried_later_with_the_same_key(): void {
		$order = $this->simple_order();
		$this->api->respond( 'POST /v1/invoices', 0 );
		$order->payment_complete();
		$this->assertSame( 'pending', $this->state( $order ) );
		$this->assertNotFalse( as_next_scheduled_action( Orders::ISSUE_ACTION, array( $order->get_id() ), 'factutronic' ) );

		$this->api->respond( 'POST /v1/invoices', 503, array( 'error' => array( 'code' => 'unavailable', 'message' => 'x' ) ) );
		Orders::issue( $order->get_id() );
		$this->assertSame( 'pending', $this->state( $order ) );

		$this->api->respond( 'POST /v1/invoices', 200, FakeFactutronic::invoice() );
		Orders::issue( $order->get_id() );
		$this->assertSame( 'issued', $this->state( $order ) );
		$keys = array_map( fn( $r ) => $r['headers']['Idempotency-Key'], $this->api->requests );
		$this->assertCount( 1, array_unique( $keys ) );
	}

	public function test_free_orders_are_not_invoiced(): void {
		$order = $this->order( array( array( 'Muestra', 1, 0, 0, array() ) ) );
		$order->payment_complete();
		$this->assertSame( 0, $this->api->count( 'POST /v1/invoices' ) );
		$this->assertSame( '', $this->state( $order ) );
	}

	public function test_without_configuration_nothing_is_sent(): void {
		update_option( 'factutronic_api_key', '' );
		$order = $this->simple_order();
		$order->payment_complete();
		$this->assertSame( 0, $this->api->count( 'POST' ) );
	}

	public function test_refresh_updates_the_fiscal_status(): void {
		$order = $this->simple_order();
		$this->api->respond( 'POST /v1/invoices', 201, FakeFactutronic::invoice() );
		$order->payment_complete();
		$this->api->respond(
			'GET /v1/invoices/11111111-1111-4111-8111-111111111111',
			200,
			FakeFactutronic::invoice( array( 'status' => array( 'verifactu' => 'accepted' ), 'verifactu' => array( 'csv' => 'CSV123' ) ) )
		);
		Orders::refresh( $order->get_id() );
		$meta = $this->invoice_meta( $order );
		$this->assertSame( array( 'accepted', 'CSV123' ), array( $meta['status'], $meta['csv'] ) );
	}

	public function test_ticketbai_invoice_keeps_its_code(): void {
		$order = $this->simple_order();
		$this->api->respond(
			'POST /v1/invoices',
			201,
			FakeFactutronic::invoice(
				array(
					'status'    => array( 'verifactu' => null, 'ticketbai' => 'pending_signature' ),
					'verifactu' => null,
					'ticketbai' => array( 'hacienda' => 'araba', 'tbai_id' => null, 'qr_url' => null, 'csv' => null, 'error' => null ),
				)
			)
		);
		$order->payment_complete();
		$meta = $this->invoice_meta( $order );
		$this->assertSame( array( 'ticketbai', 'pending_signature' ), array( $meta['system'], $meta['status'] ) );
		$this->assertFalse( Orders::pdf_ready( $meta ) );
	}

	public function test_cancelling_an_invoiced_order_leaves_a_note(): void {
		$order = $this->simple_order();
		$this->api->respond( 'POST /v1/invoices', 201, FakeFactutronic::invoice() );
		$order->payment_complete();
		wc_get_order( $order->get_id() )->update_status( 'cancelled' );
		$this->assertSame( 0, $this->api->count( 'POST /v1/invoices/11111111-1111-4111-8111-111111111111/cancel' ) );
		$this->assertStringContainsString( 'make a refund', $this->notes( $order ) );
	}
}
