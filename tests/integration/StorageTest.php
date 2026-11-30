<?php
use Automattic\WooCommerce\Utilities\OrderUtil;

class StorageTest extends WP_UnitTestCase {

	/** The suite runs twice: with posts (default) and with HPOS (FFW_HPOS=1). This makes sure the switch works. */
	public function test_order_storage_matches_the_run(): void {
		$this->assertSame( (bool) getenv( 'FFW_HPOS' ), OrderUtil::custom_orders_table_usage_is_enabled() );
	}
}
