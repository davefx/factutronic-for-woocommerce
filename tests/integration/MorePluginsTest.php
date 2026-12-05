<?php
use Factutronic\WooCommerce\Admin\MorePlugins;
use Factutronic\WooCommerce\Admin\SettingsPage;

/**
 * The author's other plugins (DFX Plugin Showcase): a discreet link at the end of the settings tab. The list comes
 * from the bundled catalog.json: nothing is ever downloaded, not even when an administrator opens it.
 */
class MorePluginsTest extends FFW_TestCase {

	private int $requests = 0;

	public function set_up(): void {
		parent::set_up();
		$this->requests = 0;
		// The fake Factutronic answers its own host; any other request is counted and fails.
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				if ( ! str_contains( (string) $url, 'factutronic' ) ) {
					++$this->requests;
					return new WP_Error( 'offline', 'No network in tests.' );
				}
				return $pre;
			},
			5,
			3
		);
		delete_transient( 'dfx_plugin_showcase_catalog' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function test_the_library_is_loaded(): void {
		$this->assertTrue( function_exists( 'dfx_plugin_showcase_render' ) );
		$this->assertTrue( function_exists( 'dfx_plugin_showcase_label' ) );
	}

	public function test_closed_is_a_link_and_downloads_nothing(): void {
		ob_start();
		MorePlugins::render( false, SettingsPage::url() );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'more-plugins=1', $html );
		$this->assertStringNotContainsString( 'dfx-showcase-grid', $html );
		$this->assertSame( 0, $this->requests );
	}

	public function test_open_lists_the_catalog_without_this_plugin(): void {
		ob_start();
		MorePlugins::render( true, add_query_arg( MorePlugins::QUERY_ARG, '1', SettingsPage::url() ) );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'dfx-showcase', $html );
		$this->assertStringNotContainsString( 'Factutronic for WooCommerce', $html );
		$this->assertStringNotContainsString( 'more-plugins=1', $html, 'The hide link drops the switch.' );
		$this->assertStringContainsString( 'LeanRoles', $html, 'Listed from the bundled catalog.' );
		$this->assertSame( 0, $this->requests, 'Open, nothing is downloaded either.' );
	}

	public function test_the_bundled_catalog_is_shipped(): void {
		$this->assertFileExists( dirname( __DIR__, 2 ) . '/libraries/dfx-plugin-showcase/catalog.json' );
	}

	public function test_the_settings_tab_ends_with_the_link(): void {
		update_option( 'factutronic_issuer', array( 'nif' => 'B12345674', 'name' => 'Tienda', 'territory' => 'comun', 'authorization' => array( 'verifactu' => 'authorized' ) ) );
		set_transient( 'factutronic_issuers', array( 'B12345674' => 'Tienda (B12345674)' ) );
		set_transient( 'factutronic_series', array( 'ordinary' => array( 'web' => 'web (W-)' ), 'rectificative' => array() ) );
		ob_start();
		SettingsPage::output();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'more-plugins=1', $html );
		$this->assertSame( 0, $this->requests );
	}
}
