<?php
use Factutronic\WooCommerce\Checkout;

class CheckoutTest extends FFW_TestCase {

	public function test_tax_id_is_optional_below_the_limit(): void {
		$this->assertSame( array(), Checkout::errors( '', 'ES', 120.0 ) );
	}

	public function test_tax_id_is_required_above_the_limit(): void {
		update_option( 'factutronic_simplified_limit', '400' );
		$this->assertNotEmpty( Checkout::errors( '', 'ES', 500.0 ) );
		update_option( 'factutronic_require_nif', 'no' );
		$this->assertSame( array(), Checkout::errors( '', 'ES', 500.0 ) );
	}

	public function test_spanish_tax_ids_are_checked(): void {
		$this->assertNotEmpty( Checkout::errors( '12345678A', 'ES', 10.0 ) );
		$this->assertSame( array(), Checkout::errors( '12345678z', 'ES', 10.0 ) );
	}

	public function test_foreign_tax_ids_are_not_checked_here(): void {
		$this->assertSame( array(), Checkout::errors( 'FR40303265045', 'FR', 10.0 ) );
	}

	public function test_classic_checkout_has_the_field(): void {
		$fields = apply_filters( 'woocommerce_billing_fields', array() );
		$this->assertArrayHasKey( 'billing_nif', $fields );
		$this->assertFalse( $fields['billing_nif']['required'] );
	}

	public function test_block_checkout_has_the_field(): void {
		$fields = Automattic\WooCommerce\Blocks\Package::container()->get( Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields::class )->get_additional_fields();
		$this->assertArrayHasKey( Checkout::BLOCK_FIELD, $fields );
		$this->assertSame( 'address', $fields[ Checkout::BLOCK_FIELD ]['location'] );
	}

	public function test_block_checkout_validation(): void {
		$errors = new WP_Error();
		Checkout::block_validation( $errors, array( Checkout::BLOCK_FIELD => '12345678A', 'country' => 'ES' ), 'billing' );
		$this->assertTrue( $errors->has_errors() );
		$errors = new WP_Error();
		Checkout::block_validation( $errors, array( Checkout::BLOCK_FIELD => '12345678A', 'country' => 'ES' ), 'shipping' );
		$this->assertFalse( $errors->has_errors() );
	}

	/** The billing fields that the order screen lists under the address (WooCommerce hides those with show false). */
	private function shown_admin_fields( WC_Order $order ): array {
		$fields = apply_filters( 'woocommerce_admin_billing_fields', array( 'first_name' => array( 'label' => 'First name', 'show' => false ), 'state' => array( 'label' => 'State', 'show' => false ), 'phone' => array( 'label' => 'Phone' ) ), $order, 'view' );
		return array_keys( array_filter( $fields, fn( $f ) => ! isset( $f['show'] ) || false !== $f['show'] ) );
	}

	public function test_the_order_screen_shows_the_tax_id_once(): void {
		// Classic checkout: in the address, and editable, but not listed again under it.
		$order = $this->simple_order( array( 'nif' => '12345678Z' ) );
		$this->assertSame( 1, substr_count( $order->get_formatted_billing_address(), '12345678Z' ) );
		$fields = apply_filters( 'woocommerce_admin_billing_fields', array(), $order, 'edit' );
		$this->assertArrayHasKey( 'nif', $fields );
		$this->assertSame( array( 'phone' ), $this->shown_admin_fields( $order ) );

		// Block checkout: WooCommerce lists its own field; the address already has it.
		$order = $this->simple_order();
		$order->update_meta_data( '_wc_billing/' . Checkout::BLOCK_FIELD, 'B98765431' );
		$order->save();
		$this->assertSame( 1, substr_count( $order->get_formatted_billing_address(), 'B98765431' ) );
		// WooCommerce adds the block fields to the order screen only in the admin.
		$wc_admin = new Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFieldsAdmin( Automattic\WooCommerce\Blocks\Package::container()->get( Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields::class ) );
		$wc_admin->init();
		$this->assertSame( array( 'phone' ), $this->shown_admin_fields( $order ) );
	}
}
