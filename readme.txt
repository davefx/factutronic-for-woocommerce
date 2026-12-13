=== Factutronic for WooCommerce ===
Contributors: DaveFX
Tags: verifactu, ticketbai, invoices, facturas, aeat
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Spanish invoices for WooCommerce through Factutronic: VERI*FACTU sent to the AEAT, TicketBAI in Álava and Gipuzkoa, PDF with QR and refunds.

== Description ==

Factutronic for WooCommerce connects your store with [Factutronic](https://factutronic.com/), the invoicing service that complies with VERI*FACTU (Real Decreto 1007/2023) from one request per invoice.

When an order is paid (or completed, as you choose), the plugin sends it to Factutronic, which numbers the invoice, chains its billing record, sends it to the AEAT on your behalf and returns the PDF with its QR code. Issuers in Álava and Gipuzkoa get TicketBAI instead, automatically.

* **Simplified or full invoice, automatically.** Customers without a tax ID get a simplified invoice up to 3,000 € (retail and the other activities of art. 4.2 of RD 1619/2012, the default) or 400 € (any other activity); with a tax ID (NIF), a full invoice. The checkout asks for the tax ID when the order is over the limit. Works with the classic and the block checkout.
* **Taxes from WooCommerce.** Each line goes with the VAT rate WooCommerce applied (IGIC in the Canary Islands, IPSI in Ceuta and Melilla), including the equivalence surcharge. Exports and intra-Community sales are recognised; for other untaxed lines you set the exemption once.
* **Refunds become rectificative invoices** (R5 for simplified invoices, R1 for full ones), or open a review in Factutronic if you prefer to decide there.
* **The PDF reaches your customer**: by email as soon as it is ready, and in My Account.
* **Status in the order.** Accepted, rejected, waiting for the signature: Factutronic notifies the store through a signed webhook, and the plugin also checks every 15 minutes.
* **Nothing is lost.** If Factutronic cannot be reached, the plugin retries on its own; the same order never gets two invoices.
* Compatible with HPOS (WooCommerce's order tables).

The plugin is free. Factutronic is a paid service: you need an account and an API key.

= Not supported yet =

* Sales with foreign VAT rates (OSS one-stop shop).
* Issuers in Bizkaia (TicketBAI through Batuz/LROE) and Navarra.

== External services ==

This plugin is a client of the Factutronic API (https://api.factutronic.com), operated by David Marín Carreño, which issues the invoices. It sends data only when an invoice is issued or consulted:

* When an order is invoiced: the issuer's tax ID and series, the order number, the lines (description, quantity, price, tax), the currency and, for full invoices, the customer's name, tax ID, country and billing address. For simplified invoices, only the country when it is not Spain.
* When an order is refunded: the refunded lines, to issue the rectificative invoice.
* When the PDF is downloaded or emailed, and when the plugin checks the status of an invoice: the invoice id.
* When you save the settings: your API key, to list your issuers and series and to register this store's webhook address.

Factutronic sends the billing records to the Spanish Tax Agency (AEAT) or, in Álava and Gipuzkoa, to their Hacienda, as required by law.

* Terms of service: https://factutronic.com/condiciones
* Privacy policy: https://factutronic.com/privacidad

The "More plugins" link at the bottom of this plugin's settings (WooCommerce > Settings > Factutronic) lists the author's other plugins from a list included in this plugin; nothing is downloaded. When an administrator opens it, the browser shows those plugins' icons from WordPress.org (ps.w.org), as WordPress's own plugin installer does.

== Installation ==

1. Install and activate the plugin. WooCommerce is required.
2. Go to WooCommerce > Settings > Factutronic and paste your API key.
3. Choose the issuer and the invoice series (and a rectificative series for refunds).
4. If the issuer has not authorized Factutronic at the AEAT yet (procedure IZ860), the settings page shows the steps.

== Frequently Asked Questions ==

= Do I need a Factutronic account? =

Yes. The plugin is free, but invoices are issued by Factutronic, a paid service. Write to the address on factutronic.com.

= Do I need my electronic certificate? =

No. Factutronic sends your records to the AEAT as your representative: you authorize it once at the AEAT (procedure IZ860).

= Which limit for simplified invoices should I choose? =

The general limit is 400 €; it goes up to 3,000 € for the activities listed in art. 4.2 of RD 1619/2012, such as retail sales to consumers. The plugin starts at 3,000 €, because most shops sell retail. If yours does not (for example, it sells services or to other businesses), choose 400 € in the settings. The plugin trusts your choice: Factutronic only checks that no simplified invoice exceeds 3,000 €.

= What happens with an order without tax? =

Exports outside the EU and sales to EU businesses with a VAT number are recognised. Any other untaxed line needs the exemption you set in the settings; until then, the order is flagged and not invoiced.

= Can I cancel an invoice? =

An issued invoice stays valid. To return money, make a refund in WooCommerce: it issues the rectificative invoice.

== Changelog ==

= 1.0.1 =
* Fix: "I have granted it" (IZ860 authorization) in the settings saved the settings instead of declaring the authorization.
* Fix: a refund whose rectificative invoice failed can be retried from the order, with the action "Refresh Factutronic invoice status".
* Fix: the tax ID appeared twice in the order's billing column.
* The settings show the issuer's territory by name ("Common territory"), not by its code.
* The limit for simplified invoices cites the right article (4.2 of RD 1619/2012), and the FAQ explains why 3,000 € is the default.

= 1.0.0 =
* First version.
