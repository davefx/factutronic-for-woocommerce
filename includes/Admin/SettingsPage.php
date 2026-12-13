<?php
/**
 * WooCommerce > Settings > Factutronic.
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce\Admin;

use Factutronic\WooCommerce\ApiException;
use Factutronic\WooCommerce\Client;
use Factutronic\WooCommerce\Settings;
use Factutronic\WooCommerce\Webhooks;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {

	public const ID = 'factutronic';

	/** Tax of each territory: IGIC in the Canary Islands, IPSI in Ceuta and Melilla, VAT elsewhere. */
	public const TERRITORY_TAX = array(
		'canarias' => 'igic',
		'ceuta'    => 'ipsi',
		'melilla'  => 'ipsi',
	);

	public static function register(): void {
		add_filter( 'woocommerce_settings_tabs_array', array( self::class, 'tab' ), 60 );
		add_action( 'woocommerce_settings_' . self::ID, array( self::class, 'output' ) );
		add_action( 'woocommerce_settings_save_' . self::ID, array( self::class, 'save' ) );
		add_action( 'woocommerce_after_settings_' . self::ID, array( self::class, 'authorization_form' ) );
		add_action( 'admin_post_factutronic_authorization', array( self::class, 'declare_authorization' ) );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FACTUTRONIC_WC_FILE ), array( self::class, 'action_links' ) );
	}

	/** Id of the IZ860 form, printed after WooCommerce's settings form (forms cannot nest). */
	public const AUTHORIZATION_FORM = 'factutronic-authorization';

	public static function url(): string {
		return admin_url( 'admin.php?page=wc-settings&tab=' . self::ID );
	}

	public static function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'factutronic-for-woocommerce' ) . '</a>' );
		return $links;
	}

	/** The name of a Factutronic territory, for people. */
	public static function territory_label( string $territory ): string {
		$labels = array(
			'comun'    => __( 'Common territory', 'factutronic-for-woocommerce' ),
			'canarias' => __( 'Canary Islands', 'factutronic-for-woocommerce' ),
			'ceuta'    => __( 'Ceuta', 'factutronic-for-woocommerce' ),
			'melilla'  => __( 'Melilla', 'factutronic-for-woocommerce' ),
			'alava'    => __( 'Álava', 'factutronic-for-woocommerce' ),
			'bizkaia'  => __( 'Bizkaia', 'factutronic-for-woocommerce' ),
			'gipuzkoa' => __( 'Gipuzkoa', 'factutronic-for-woocommerce' ),
			'navarra'  => __( 'Navarre', 'factutronic-for-woocommerce' ),
		);
		return $labels[ $territory ] ?? $territory;
	}

	public static function tab( array $tabs ): array {
		$tabs[ self::ID ] = 'Factutronic';
		return $tabs;
	}

	public static function fields(): array {
		$issuers = self::issuer_options();
		$series  = self::series_options();
		return array(
			array(
				'title' => __( 'Connection', 'factutronic-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => sprintf(
					/* translators: %s: link to factutronic.com */
					__( 'You need a Factutronic account and an API key. %s', 'factutronic-for-woocommerce' ),
					'<a href="https://factutronic.com/" target="_blank" rel="noopener">factutronic.com</a>'
				),
				'id'    => 'factutronic_connection',
			),
			array(
				'title'    => __( 'API key', 'factutronic-for-woocommerce' ),
				'id'       => 'factutronic_api_key',
				'type'     => 'password',
				'desc_tip' => __( 'Starts with ft_live_ (real invoices) or ft_test_ (tests).', 'factutronic-for-woocommerce' ),
			),
			array(
				'title'   => __( 'Issuer', 'factutronic-for-woocommerce' ),
				'id'      => 'factutronic_issuer_nif',
				'type'    => $issuers ? 'select' : 'text',
				'options' => $issuers,
				'desc'    => $issuers ? '' : __( 'Save the API key to choose among your issuers, or type the NIF.', 'factutronic-for-woocommerce' ),
			),
			array(
				'title'   => __( 'Invoice series', 'factutronic-for-woocommerce' ),
				'id'      => 'factutronic_series',
				'type'    => $series['ordinary'] ? 'select' : 'text',
				'options' => $series['ordinary'],
				'desc'    => $series['ordinary'] ? '' : __( 'Code of an ordinary series of the issuer.', 'factutronic-for-woocommerce' ),
			),
			array(
				'title'   => __( 'Rectificative series', 'factutronic-for-woocommerce' ),
				'id'      => 'factutronic_rectificative_series',
				'type'    => $series['rectificative'] ? 'select' : 'text',
				'options' => array( '' => '—' ) + $series['rectificative'],
				'desc'    => __( 'For refunds.', 'factutronic-for-woocommerce' ),
			),
			array( 'type' => 'sectionend', 'id' => 'factutronic_connection' ),

			array(
				'title' => __( 'Invoices', 'factutronic-for-woocommerce' ),
				'type'  => 'title',
				'id'    => 'factutronic_invoices',
			),
			array(
				'title'   => __( 'Issue the invoice', 'factutronic-for-woocommerce' ),
				'id'      => 'factutronic_trigger',
				'type'    => 'select',
				'default' => 'paid',
				'options' => array(
					'paid'      => __( 'When the order is paid', 'factutronic-for-woocommerce' ),
					'completed' => __( 'When the order is completed', 'factutronic-for-woocommerce' ),
					'manual'    => __( 'Only by hand, from the order', 'factutronic-for-woocommerce' ),
				),
			),
			array(
				'title'   => __( 'Simplified invoices up to', 'factutronic-for-woocommerce' ),
				'id'      => 'factutronic_simplified_limit',
				'type'    => 'select',
				'default' => '3000',
				'options' => array(
					'3000' => __( '3,000 € (retail and the other activities of art. 4.1.b RD 1619/2012)', 'factutronic-for-woocommerce' ),
					'400'  => __( '400 € (any other activity)', 'factutronic-for-woocommerce' ),
				),
				'desc'    => __( 'Customers without tax ID get a simplified invoice up to this total, tax included. Above it, the invoice needs their data.', 'factutronic-for-woocommerce' ),
			),
			array(
				'title'   => __( 'Tax ID above the limit', 'factutronic-for-woocommerce' ),
				'id'      => 'factutronic_require_nif',
				'type'    => 'checkbox',
				'default' => 'yes',
				'desc'    => __( 'Ask for the tax ID at checkout when the order is over the limit.', 'factutronic-for-woocommerce' ),
			),
			array(
				'title'   => __( 'Untaxed lines in Spain', 'factutronic-for-woocommerce' ),
				'id'      => 'factutronic_exempt_operation',
				'type'    => 'select',
				'default' => '',
				'options' => array(
					''   => __( 'Do not invoice (the order is flagged)', 'factutronic-for-woocommerce' ),
					'E1' => __( 'E1: exempt by art. 20 LIVA', 'factutronic-for-woocommerce' ),
					'E6' => __( 'E6: exempt for other reasons', 'factutronic-for-woocommerce' ),
					'N1' => __( 'N1: not subject (arts. 7 and 14 LIVA)', 'factutronic-for-woocommerce' ),
				),
				'desc'    => __( 'Exports and intra-Community sales are recognised automatically.', 'factutronic-for-woocommerce' ),
			),
			array(
				'title' => __( 'Exemption reason', 'factutronic-for-woocommerce' ),
				'id'    => 'factutronic_exempt_reason',
				'type'  => 'text',
				'desc'  => __( 'It is printed on the invoice. For example: "Exempt under art. 20.Uno.9 LIVA".', 'factutronic-for-woocommerce' ),
			),
			array(
				'title'   => __( 'Refunds', 'factutronic-for-woocommerce' ),
				'id'      => 'factutronic_refunds',
				'type'    => 'select',
				'default' => 'rectify',
				'options' => array(
					'rectify' => __( 'Issue the rectificative invoice', 'factutronic-for-woocommerce' ),
					'review'  => __( 'Open a review in Factutronic and decide there', 'factutronic-for-woocommerce' ),
				),
			),
			array( 'type' => 'sectionend', 'id' => 'factutronic_invoices' ),
		);
	}

	public static function output(): void {
		self::status_box();
		\WC_Admin_Settings::output_fields( self::fields() );
		MorePlugins::render( MorePlugins::is_open(), self::url() );
	}

	public static function save(): void {
		\WC_Admin_Settings::save_fields( self::fields() );
		delete_transient( 'factutronic_issuers' );
		delete_transient( 'factutronic_series' );
		self::after_save();
	}

	/** Reads the issuer (its tax, from its territory) and registers the webhook if needed. */
	public static function after_save(): void {
		if ( '' === Settings::api_key() || '' === Settings::issuer_nif() ) {
			return;
		}
		try {
			$issuer = Client::get( '/v1/issuers/' . rawurlencode( Settings::issuer_nif() ) );
			update_option( 'factutronic_issuer_tax', self::TERRITORY_TAX[ $issuer['territory'] ?? '' ] ?? 'iva' );
			update_option( 'factutronic_issuer', $issuer, false );
		} catch ( ApiException $e ) {
			update_option( 'factutronic_issuer', array( 'error' => $e->describe() ), false );
			return;
		}
		$url = Webhooks::url();
		if ( get_option( 'factutronic_webhook_url' ) !== $url || ! get_option( 'factutronic_webhook_secret' ) ) {
			Webhooks::register( $url );
		}
	}

	private static function issuer_options(): array {
		if ( '' === Settings::api_key() ) {
			return array();
		}
		$cached = get_transient( 'factutronic_issuers' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		try {
			$list = Client::get( '/v1/issuers' );
		} catch ( ApiException $e ) {
			return array();
		}
		$out = array();
		foreach ( $list['data'] ?? array() as $i ) {
			$out[ $i['nif'] ] = $i['name'] . ' (' . $i['nif'] . ')';
		}
		set_transient( 'factutronic_issuers', $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	private static function series_options(): array {
		$empty = array( 'ordinary' => array(), 'rectificative' => array() );
		if ( '' === Settings::api_key() || '' === Settings::issuer_nif() ) {
			return $empty;
		}
		$cached = get_transient( 'factutronic_series' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		try {
			$list = Client::get( '/v1/issuers/' . rawurlencode( Settings::issuer_nif() ) . '/series' );
		} catch ( ApiException $e ) {
			return $empty;
		}
		$out = $empty;
		foreach ( $list['data'] ?? array() as $s ) {
			$kind = 'rectificative' === ( $s['kind'] ?? '' ) ? 'rectificative' : 'ordinary';
			$out[ $kind ][ $s['code'] ] = $s['code'] . ' (' . $s['prefix'] . ')';
		}
		set_transient( 'factutronic_series', $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/** The issuer's state and, until the AEAT has accepted its records, how to grant the IZ860 authorization. */
	private static function status_box(): void {
		$issuer = get_option( 'factutronic_issuer' );
		if ( ! is_array( $issuer ) || ! $issuer ) {
			return;
		}
		echo '<div class="notice inline ' . ( isset( $issuer['error'] ) ? 'notice-error' : 'notice-info' ) . '"><p>';
		if ( isset( $issuer['error'] ) ) {
			/* translators: %s: error message */
			printf( esc_html__( 'Factutronic did not answer: %s', 'factutronic-for-woocommerce' ), esc_html( $issuer['error'] ) );
			echo '</p></div>';
			return;
		}
		printf( '<strong>%s</strong> (%s) · %s', esc_html( $issuer['name'] ?? '' ), esc_html( $issuer['nif'] ?? '' ), esc_html( self::territory_label( (string) ( $issuer['territory'] ?? '' ) ) ) );
		$auth = $issuer['authorization']['verifactu'] ?? 'unknown';
		echo '</p>';
		if ( ! in_array( $issuer['territory'] ?? '', array( 'alava', 'gipuzkoa', 'bizkaia' ), true ) && 'authorized' !== $auth ) {
			self::authorization_help( $auth );
		}
		if ( ! get_option( 'factutronic_webhook_secret' ) ) {
			echo '<p>' . esc_html__( 'Status updates arrive every 15 minutes: Factutronic can only notify this shop instantly over HTTPS.', 'factutronic-for-woocommerce' ) . '</p>';
		}
		echo '</div>';
	}

	private static function authorization_help( string $state ): void {
		try {
			$guide = Client::get( '/v1/issuers/' . rawurlencode( Settings::issuer_nif() ) . '/authorization-guide' );
		} catch ( ApiException $e ) {
			return;
		}
		if ( 'declared' === $state ) {
			echo '<p>' . esc_html__( 'Authorization IZ860 declared: it is confirmed when the AEAT accepts the first invoice.', 'factutronic-for-woocommerce' ) . '</p>';
			return;
		}
		echo '<p><strong>' . esc_html__( 'Factutronic needs your authorization to send your invoices to the AEAT (procedure IZ860):', 'factutronic-for-woocommerce' ) . '</strong></p><ol>';
		foreach ( (array) ( $guide['steps'] ?? array() ) as $step ) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}
		echo '</ol>';
		if ( ! empty( $guide['url'] ) ) {
			echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url( $guide['url'] ) . '">' . esc_html__( 'Open the AEAT website', 'factutronic-for-woocommerce' ) . '</a></p>';
		}
		// The date and the button belong to the form printed after WooCommerce's (see authorization_form()): they
		// do not go with a normal save, and Enter in a settings field still saves the settings.
		$form = 'form="' . esc_attr( self::AUTHORIZATION_FORM ) . '"';
		echo '<p><label>' . esc_html__( 'Valid until (optional)', 'factutronic-for-woocommerce' ) . ' <input type="date" name="valid_until" ' . $form . '></label> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		echo '<button type="submit" class="button button-primary" ' . $form . '>' . esc_html__( 'I have granted it', 'factutronic-for-woocommerce' ) . '</button></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	/** The IZ860 form, empty: its fields are in the issuer box, inside WooCommerce's form, and point here. */
	public static function authorization_form(): void {
		echo '<form id="' . esc_attr( self::AUTHORIZATION_FORM ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="factutronic_authorization">';
		wp_nonce_field( 'factutronic_authorization', '_wpnonce', false );
		echo '</form>';
	}

	public static function declare_authorization(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'factutronic_authorization' );
		$until = isset( $_POST['valid_until'] ) ? sanitize_text_field( wp_unslash( $_POST['valid_until'] ) ) : '';
		$body  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $until ) ? array( 'valid_until' => $until ) : array();
		try {
			$issuer = Client::call( 'PUT', '/v1/issuers/' . rawurlencode( Settings::issuer_nif() ) . '/authorization', $body ?: (object) array() );
			update_option( 'factutronic_issuer', $issuer, false );
			delete_option( 'factutronic_authorization_alert' );
		} catch ( ApiException $e ) {
			update_option( 'factutronic_issuer', array( 'error' => $e->describe() ), false );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function notices(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( ! Settings::configured() ) {
			$screen = get_current_screen();
			if ( $screen && in_array( $screen->id, array( 'plugins', 'woocommerce_page_wc-orders', 'edit-shop_order' ), true ) ) {
				printf(
					'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
					esc_html__( 'Factutronic is not issuing invoices yet.', 'factutronic-for-woocommerce' ),
					esc_url( self::url() ),
					esc_html__( 'Set it up', 'factutronic-for-woocommerce' )
				);
			}
			return;
		}
		$alert = get_option( 'factutronic_authorization_alert' );
		if ( is_array( $alert ) ) {
			$msg = 'issuer.authorization_missing' === $alert['type']
				? __( 'The AEAT says Factutronic has no authorization to send your invoices: they are held until you grant it.', 'factutronic-for-woocommerce' )
				: __( 'Your authorization for Factutronic at the AEAT is about to expire.', 'factutronic-for-woocommerce' );
			printf( '<div class="notice notice-error"><p>%s <a href="%s">%s</a></p></div>', esc_html( $msg ), esc_url( self::url() ), esc_html__( 'See how to fix it', 'factutronic-for-woocommerce' ) );
		}
	}
}
