<?php
use Factutronic\WooCommerce\Nif;

class NifTest extends WP_UnitTestCase {

	public function test_valid_spanish_ids(): void {
		foreach ( array( '12345678Z', 'B12345674', 'X1234567L', 'Q2826000H', 'b-12345674', ' 12345678z ' ) as $id ) {
			$this->assertTrue( Nif::is_valid_spanish( $id ), $id );
		}
	}

	public function test_invalid_spanish_ids(): void {
		foreach ( array( '12345678A', 'B12345670', 'X1234567A', '', 'ABC', '1234' ) as $id ) {
			$this->assertFalse( Nif::is_valid_spanish( $id ), $id );
		}
	}

	public function test_normalizes(): void {
		$this->assertSame( 'B12345674', Nif::normalize( ' b-1234.5674 ' ) );
	}

	public function test_legal_entities_are_told_apart_from_people(): void {
		$this->assertTrue( Nif::is_legal_entity( 'B12345674' ) );
		$this->assertFalse( Nif::is_legal_entity( '12345678Z' ) );
		$this->assertFalse( Nif::is_legal_entity( 'X1234567L' ) );
	}
}
