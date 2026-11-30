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
}
