<?php
/**
 * "More plugins": the author's other plugins, at the bottom of the plugin's settings tab.
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * A discreet link at the end of WooCommerce > Settings > Factutronic. Clicking it lists the author's other plugins
 * (DFX Plugin Showcase) on the same page, with a link to hide them, from the catalog bundled with the library: nothing
 * is downloaded.
 */
final class MorePlugins {

	public const QUERY_ARG = 'more-plugins';

	/** This plugin's id in the catalog, never listed here. */
	public const CATALOG_ID = 'factutronic';

	/** Whether the request asks for the list. A display switch, not an action: no nonce. */
	public static function is_open(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display switch.
		return isset( $_GET[ self::QUERY_ARG ] ) && '1' === $_GET[ self::QUERY_ARG ];
	}

	/** Prints the link, or the list with a link to hide it. */
	public static function render( bool $open, string $url ): void {
		$label = function_exists( 'dfx_plugin_showcase_label' ) ? dfx_plugin_showcase_label() : 'More plugins';
		echo '<div class="factutronic-more-plugins" style="margin-top:2em;border-top:1px solid #dcdcde;padding-top:1em;">';
		if ( ! $open || ! function_exists( 'dfx_plugin_showcase_render' ) ) {
			echo '<p><a href="' . esc_url( add_query_arg( self::QUERY_ARG, '1', $url ) ) . '#factutronic-more-plugins">' . esc_html( $label ) . ' &rsaquo;</a></p></div>';
			return;
		}
		echo '<h2 id="factutronic-more-plugins">' . esc_html( $label ) . '</h2>';
		echo '<p><a href="' . esc_url( remove_query_arg( self::QUERY_ARG, $url ) ) . '">' . esc_html__( 'Hide', 'factutronic-for-woocommerce' ) . '</a></p>';
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Not a WP_Query: catalog ids not to list.
		dfx_plugin_showcase_render( array( 'exclude' => self::CATALOG_ID ) );
		echo '</div>';
	}
}
