<?php
use Factutronic\WooCommerce\Admin\OrderBox;
use Factutronic\WooCommerce\Admin\SettingsPage;
use Factutronic\WooCommerce\Settings;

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
		$this->assertStringContainsString( 'factutronic-authorization', $html );
		$this->assertStringContainsString( 'factutronic_api_key', $html );
	}

	/** The issuer box of the settings tab, unauthorized, with the IZ860 guide. */
	private function settings_html(): string {
		update_option( 'factutronic_issuer', array( 'nif' => 'B12345674', 'name' => 'Tienda', 'territory' => 'comun', 'authorization' => array( 'verifactu' => 'unknown' ) ) );
		set_transient( 'factutronic_issuers', array( 'B12345674' => 'Tienda (B12345674)' ) );
		set_transient( 'factutronic_series', array( 'ordinary' => array( 'web' => 'web (W-)' ), 'rectificative' => array() ) );
		$this->api->respond( 'GET /v1/issuers/B12345674/authorization-guide', 200, array( 'steps' => array( 'Entra en la Sede de la AEAT' ), 'url' => 'https://sede.agenciatributaria.gob.es/' ) );
		ob_start();
		SettingsPage::output();
		return ob_get_clean();
	}

	public function test_the_simplified_limit_defaults_to_retail(): void {
		// 3,000 € for retail and the other operations of art. 4.2 RD 1619/2012 (the usual shop), 400 € otherwise
		// (art. 4.1.a). The field and the code agree on the default, and the field cites the right article.
		update_option( 'factutronic_api_key', '' );
		$field = array_column( SettingsPage::fields(), null, 'id' )['factutronic_simplified_limit'];
		delete_option( 'factutronic_simplified_limit' );
		$this->assertSame( (float) $field['default'], Settings::simplified_limit() );
		$this->assertSame( '3000', $field['default'] );
		$this->assertStringContainsString( 'art. 4.2 RD 1619/2012', $field['options']['3000'] );
		$this->assertStringNotContainsString( '4.1.b', $field['options']['3000'] );
	}

	public function test_the_settings_tab_has_no_form_of_its_own(): void {
		// WooCommerce prints the tab inside its settings form: a form in there is dropped by the browser, and its
		// button saves the settings instead (1.0.0).
		$html = $this->settings_html();
		$this->assertStringNotContainsString( '<form', $html );
		$this->assertMatchesRegularExpression( '/<button[^>]*form="factutronic-authorization"[^>]*>I have granted it</', $html );
		$this->assertMatchesRegularExpression( '/<input type="date" name="valid_until" form="factutronic-authorization"/', $html );

		// The form lives after WooCommerce's, with the handler, the nonce and nothing else.
		SettingsPage::register();
		ob_start();
		do_action( 'woocommerce_after_settings_' . SettingsPage::ID );
		$after = ob_get_clean();
		$this->assertMatchesRegularExpression( '#<form id="factutronic-authorization" method="post" action="[^"]*/wp-admin/admin-post\.php">#', $after );
		$this->assertStringContainsString( '<input type="hidden" name="action" value="factutronic_authorization">', $after );
		$this->assertStringContainsString( 'name="_wpnonce"', $after );
	}

	public function test_the_settings_show_the_territory_by_name(): void {
		$html = $this->settings_html();
		$this->assertStringContainsString( 'Common territory', $html );
		$this->assertStringNotContainsString( 'comun', $html );
		$this->assertSame( 'Gipuzkoa', SettingsPage::territory_label( 'gipuzkoa' ) );
		$this->assertSame( 'Canary Islands', SettingsPage::territory_label( 'canarias' ) );
		$this->assertSame( 'marte', SettingsPage::territory_label( 'marte' ) );
	}

	/** Runs the admin-post handler; its redirect ends it here instead of with exit. */
	private function declare( array $post ): ?string {
		$_POST    = $post;
		$_REQUEST = $post;
		$target   = null;
		add_filter(
			'wp_redirect',
			function ( $location ) use ( &$target ) {
				$target = $location;
				throw new RuntimeException( 'redirected' );
			}
		);
		try {
			SettingsPage::declare_authorization();
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'redirected', $e->getMessage() );
		} finally {
			$_POST    = array();
			$_REQUEST = array();
		}
		return $target;
	}

	public function test_declaring_the_authorization(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->api->respond( 'PUT /v1/issuers/B12345674/authorization', 200, array( 'nif' => 'B12345674', 'territory' => 'comun', 'authorization' => array( 'verifactu' => 'declared' ) ) );
		update_option( 'factutronic_authorization_alert', array( 'type' => 'issuer.authorization_missing' ) );
		$to = $this->declare( array( '_wpnonce' => wp_create_nonce( 'factutronic_authorization' ), 'valid_until' => '2031-12-31' ) );
		$this->assertSame( SettingsPage::url(), $to );
		$this->assertSame( array( 'valid_until' => '2031-12-31' ), $this->api->last( 'PUT /v1/issuers/B12345674/authorization' )['body'] );
		$this->assertSame( 'declared', get_option( 'factutronic_issuer' )['authorization']['verifactu'] );
		$this->assertFalse( get_option( 'factutronic_authorization_alert' ) );
	}

	public function test_declaring_needs_the_nonce_and_a_shop_manager(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		try {
			$this->declare( array( '_wpnonce' => wp_create_nonce( 'woocommerce-settings' ) ) );
			$this->fail( 'Accepted the nonce of another action' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 0, $this->api->count( 'PUT' ) );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		try {
			$this->declare( array( '_wpnonce' => wp_create_nonce( 'factutronic_authorization' ) ) );
			$this->fail( 'A customer declared the authorization' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 0, $this->api->count( 'PUT' ) );
		}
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
