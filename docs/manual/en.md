---
title: "Factutronic for WooCommerce: the manual"
plugin_version: 1.0.1
language: en
translation: es.md
---

# Factutronic for WooCommerce: the manual

Since VERI\*FACTU, a Spanish shop can't just print an invoice and forget about it: every invoice has to be registered, chained to the previous one, carry a QR code and, in most cases, be sent to the AEAT. In Álava and Gipuzkoa the system is called TicketBAI, and the rules are similar. This plugin takes care of all of that for your WooCommerce shop, by handing each order to Factutronic.

[Factutronic](https://factutronic.com/) is the invoicing service that does the hard part. It gets one request per invoice and, from it, numbers the invoice, calculates it, chains its billing record, sends the record to the AEAT (or to the Hacienda of Álava or Gipuzkoa) on your behalf, and gives back the PDF with its QR code. The plugin is the bridge: it turns each paid order into that request, keeps track of what happened to it, and makes sure your customer gets the PDF.

In short, once it's set up:

- when an order is paid (or completed, as you choose), its invoice is issued: simplified if the customer didn't give a tax ID, full if they did;
- the invoice's number, its status at the tax agency and a link to its PDF appear in the order;
- the customer gets the PDF by email and can download it from My Account;
- a refund issues the rectificative invoice;
- if anything goes wrong, the order tells you what, and the plugin retries on its own whatever can be retried.

The plugin is free. Factutronic is a paid service: you need an account and an API key.

I wrote this manual for version 1.0.1. The screenshots come from a demo shop, Librería El Tintero, a bookshop and stationer in Valencia that sells books, fountain pens and notebooks, and runs a calligraphy workshop. Its customers and their tax IDs are made up. The invoices in the screenshots are real, though: they were issued by a Factutronic running on a test machine, which never sends anything to the AEAT. That is why all of them are still “Waiting for the tax agency”.

## Contents

1. [Requirements and installation](#requirements-and-installation)
2. [Your Factutronic account: API key, issuer and series](#your-factutronic-account-api-key-issuer-and-series)
3. [Settings](#settings)
4. [Authorizing Factutronic at the AEAT (IZ860)](#authorizing-factutronic-at-the-aeat-iz860)
5. [The tax ID at checkout](#the-tax-id-at-checkout)
6. [When an invoice is issued](#when-an-invoice-is-issued)
7. [Simplified or full invoice](#simplified-or-full-invoice)
8. [Taxes](#taxes)
9. [The invoice in the order](#the-invoice-in-the-order)
10. [The invoice PDF](#the-invoice-pdf)
11. [Refunds and rectificative invoices](#refunds-and-rectificative-invoices)
12. [What your customer gets: email and My Account](#what-your-customer-gets-email-and-my-account)
13. [Status updates: webhooks and the 15-minute check](#status-updates-webhooks-and-the-15-minute-check)
14. [Errors and retries](#errors-and-retries)
15. [FAQ and troubleshooting](#faq-and-troubleshooting)
16. [For developers: hooks and templates](#for-developers-hooks-and-templates)

## Requirements and installation

You need WordPress 6.4 or later, PHP 8.0 or later and WooCommerce 8.9 or later. The plugin works with WooCommerce's order tables (HPOS) and with the old storage in posts, and with both the classic and the block checkout.

You also need a Factutronic account (see the next section).

The plugin comes as a zip file, `factutronic-for-woocommerce.zip`. To install it, go to **Plugins → Add New Plugin** in your WordPress admin, click **Upload Plugin** at the top, choose the zip file, click **Install Now** and then **Activate Plugin**. Don't unzip it first: WordPress wants the zip as it is. If WooCommerce isn't active, WordPress will ask you to activate it first.

The plugin will soon be in the WordPress.org plugin directory, and then you'll be able to search for it by name in **Plugins → Add New Plugin** and get its updates like any other plugin.

Until the plugin is set up, the plugins screen and the orders list remind you that no invoices are being issued yet. **Set it up** takes you to the settings.

![Warning on the plugins screen: “Factutronic is not issuing invoices yet. Set it up”](images/en/notice-not-configured.png)

Nothing is invoiced before that. Orders paid while the plugin isn't set up only get their invoice if they later reach a status that issues it (for example, when you mark them **Completed**); otherwise, issue it by hand from each order (see [The invoice in the order](#the-invoice-in-the-order)).

## Your Factutronic account: API key, issuer and series

Three things in Factutronic matter to the plugin:

- **The API key**: what the plugin uses to talk to Factutronic on your behalf. Keys that start with `ft_live_` issue real invoices; keys that start with `ft_test_` are for testing, and nothing issued with them is sent to the tax agency.
- **The issuer**: the business that issues the invoices, with its NIF, its name, its address and its territory. The territory decides the system: VERI\*FACTU in the common territory (and in the Canary Islands, Ceuta and Melilla), TicketBAI in Álava and Gipuzkoa. One Factutronic account can have several issuers; the shop invoices as one of them.
- **The series**: the numbering. Invoices need an ordinary series (for example `W-`, which gives `W-0001`, `W-0002`...) and refunds need a rectificative series (for example `WR-`). The rectificative series is optional only if you never make refunds.

You get the account, the API key, the issuer and its series from Factutronic itself, at [factutronic.com](https://factutronic.com/). Keep the API key to yourself: whoever has it can issue invoices in your name. The plugin never shows it in full again once saved, and it never sends it to the browser: even the PDFs your customers download go through your own site.

## Settings

The settings are in **WooCommerce → Settings → Factutronic**. The **Settings** link under the plugin's name in the plugins screen takes you there too.

### Connection

The first time, paste your **API key** and click **Save changes**. Until the key is saved, the plugin can't ask Factutronic for your issuers and series, so the **Issuer** and the two series are plain text boxes, where you could type the NIF and the series codes by hand.

![The Connection section before saving the API key: the issuer and the series are text boxes](images/en/settings-empty.png)

Once the key is saved, those boxes become lists with your issuers and your series. Choose the **Issuer**, the **Invoice series** (only ordinary series are listed) and the **Rectificative series** (only rectificative ones), and save again.

At the top, a box sums up the issuer the shop invoices as: its name, its NIF and its territory (for example, “Common territory”). If the issuer still has to authorize Factutronic at the AEAT, the box also shows how; that is the next section. If the shop can't get instant notices from Factutronic, the box says so too (see [Status updates](#status-updates-webhooks-and-the-15-minute-check)).

![The Connection section with the API key saved: the issuer's box with the IZ860 guide, and the issuer and series as lists](images/en/settings-connection.png)

If Factutronic didn't answer when you saved (a wrong key, a network problem), the box turns red and shows the reason: “Factutronic did not answer: ...”.

The lists of issuers and series are kept for ten minutes. If you have just created a series in Factutronic and it isn't in the list, save the settings: saving always reads them again.

### Invoices

The second section decides how each order is invoiced.

![The Invoices section: when to issue the invoice, the limit for simplified invoices, the tax ID above the limit, untaxed lines, the exemption reason and refunds](images/en/settings-invoices.png)

| Setting | Options | What it does |
| --- | --- | --- |
| Issue the invoice | When the order is paid (default); When the order is completed; Only by hand, from the order | When the plugin issues the invoice. See [When an invoice is issued](#when-an-invoice-is-issued). |
| Simplified invoices up to | 3,000 € (retail and the other activities of art. 4.2 RD 1619/2012), the default; 400 € (any other activity) | The highest total, tax included, for which a customer without a tax ID gets a simplified invoice. See [Simplified or full invoice](#simplified-or-full-invoice). |
| Tax ID above the limit | On (default) or off | Makes the tax ID field compulsory at checkout when the order is over that limit. |
| Untaxed lines in Spain | Do not invoice (the order is flagged), the default; E1: exempt by art. 20 LIVA; E6: exempt for other reasons; N1: not subject (arts. 7 and 14 LIVA) | What a line without tax means when the sale is in Spain. See [Untaxed lines in Spain](#untaxed-lines-in-spain-exemptions). |
| Exemption reason | Free text | The legal reason printed on the invoice next to those lines, for example “Exempt under art. 20.Uno.9 LIVA”. It's required when you choose E1, E6 or N1. |
| Refunds | Issue the rectificative invoice (default); Open a review in Factutronic and decide there | What a refund does. See [Refunds and rectificative invoices](#refunds-and-rectificative-invoices). |

Saving the settings also checks the issuer with Factutronic and, if your site uses HTTPS, registers the address where Factutronic notifies the shop.

At the very bottom, before **Save changes**, a discreet **More plugins** link lists the author's other plugins on the same page. The list comes with the plugin itself: nothing is downloaded to show it, apart from the plugins' icons, which your browser loads from WordPress.org.

## Authorizing Factutronic at the AEAT (IZ860)

Factutronic sends your VERI\*FACTU records to the AEAT as your representative. For that, the AEAT needs your permission: an authorization (“apoderamiento”) for procedure IZ860, which you grant once, in the AEAT's electronic office, with your electronic certificate or Cl@ve. You don't need to give your certificate to anybody: you only name Factutronic as your representative for that procedure.

Until Factutronic knows you've done it, the issuer's box in the settings explains how, step by step, with the NIF you have to name as representative. The steps come from Factutronic, in Spanish, since that is the language of the AEAT's website. In short: go to the AEAT's “Registro de apoderamientos”, choose to grant an authorization for specific procedures, name Factutronic's NIF, choose procedure IZ860 and a validity of up to five years, and confirm. **Open the AEAT website** takes you to the right page.

Then come back to the settings and tell Factutronic. **Valid until (optional)** is the last day of the authorization's validity, the date you chose at the AEAT. Write it down here and Factutronic will warn you before it expires. Then click **I have granted it**. The button only tells Factutronic: it doesn't save any other change you've made in the settings, so save those first with **Save changes**.

![The issuer's box after “I have granted it”: “Authorization IZ860 declared: it is confirmed when the AEAT accepts the first invoice”](images/en/settings-declared.png)

From then on the box only says that the authorization has been declared. It is confirmed when the AEAT accepts the first invoice, and then the box disappears from the settings.

Two things to know:

- You can start selling before granting it. Invoices are issued and numbered as usual; what waits is their delivery to the AEAT, which resumes as soon as you declare the authorization.
- If the AEAT later says Factutronic has no authorization, or yours is about to expire, a red notice appears at the top of your admin: “The AEAT says Factutronic has no authorization to send your invoices: they are held until you grant it” or “Your authorization for Factutronic at the AEAT is about to expire”. **See how to fix it** takes you to the settings, where the guide is again. These notices arrive through webhooks, so they need HTTPS (see [Status updates](#status-updates-webhooks-and-the-15-minute-check)).

Issuers in Álava and Gipuzkoa use TicketBAI, which doesn't need this authorization, so the guide never appears for them.

## The tax ID at checkout

A full invoice needs the customer's tax ID, so the plugin adds a **Tax ID (NIF)** field to the checkout. It works with both checkouts WooCommerce offers.

In the **classic checkout** (the `[woocommerce_checkout]` shortcode), the field goes among the billing details, just after the name (and after the company name, if your checkout asks for it). While the customer is in the field, it shows the hint “Only if you need a full invoice.”.

![The classic checkout's billing details with the “Tax ID (NIF)” field, selected, and its hint “Only if you need a full invoice.”](images/en/checkout-classic.png)

In the **block checkout**, the field goes in the address form. If the order is shipped, it appears in the shipping address and also in the billing one when the customer gives a different billing address; what counts for the invoice is the billing address.

![The block checkout's address form with the “Tax ID (NIF)” field](images/en/checkout-blocks.png)

The field is optional, with two exceptions that stop the order until they're fixed:

- **Orders over the limit.** If **Tax ID above the limit** is on and the order's total is over the limit for simplified invoices, the field becomes compulsory: “Orders over 3.000,00 € need your tax ID (NIF) for the invoice.”.
- **Invalid Spanish tax IDs.** When the billing country is Spain, the tax ID has to be a valid DNI, NIE or NIF (with its check digit): “The tax ID (NIF) is not valid.”. Tax IDs from other countries aren't checked.

![The classic checkout stops an order of 3.450 € without a tax ID: “Orders over 3.000,00 € need your tax ID (NIF) for the invoice.”](images/en/checkout-nif-required.png)

In the order screen, the tax ID appears in the billing address, under the name (or the company). You can change it by editing the billing address with the pencil icon: the field is there too. That's useful when a customer asks for a full invoice after paying, as long as the invoice hasn't been issued yet.

![The billing address of an order with the customer's tax ID under it](images/en/order-full-billing.png)

## When an invoice is issued

The setting **Issue the invoice** decides it:

- **When the order is paid** (default): when WooCommerce records the payment, or when the order moves to **Processing**. Orders that go straight to **Completed** are invoiced too.
- **When the order is completed**: only when the order moves to **Completed**.
- **Only by hand, from the order**: never automatically. You issue each invoice with the order action **Issue Factutronic invoice** (see [The invoice in the order](#the-invoice-in-the-order)).

Keep in mind how your payment methods behave. With cards, PayPal and the like, the order is paid and moves to Processing as soon as the customer pays. A bank transfer order waits **On hold** until you receive the money and move it to Processing yourself. Cash on delivery is special: WooCommerce moves those orders to Processing straight away, before anybody has paid, so with “When the order is paid” their invoice is issued at checkout. If you take cash on delivery and prefer to invoice once you've been paid, choose “When the order is completed”.

Some rules always apply:

- An order is invoiced automatically only once. If its invoice is issued, or if trying failed with an error you have to fix, the plugin doesn't try again by itself when the order changes status.
- The same order never gets two invoices, even if it's sent twice (for instance, after a network failure): Factutronic recognises it and answers with the invoice it already issued.
- Orders with a total of zero aren't invoiced.
- The invoice's date is the day it's issued. If the order was paid on an earlier day (for example, a bank transfer you confirm a few days later), the invoice also records the date of the operation, the day of the payment.

## Simplified or full invoice

Spanish law allows a simplified invoice (the old “ticket”) when the total isn't too high, and the customer doesn't need to be identified on it. The plugin decides for each order:

| The customer... | Total, tax included | Invoice |
| --- | --- | --- |
| gave a tax ID | any | Full (F1), with the customer's name, tax ID and address |
| didn't give a tax ID | up to the limit | Simplified (F2), without the customer's data |
| didn't give a tax ID | over the limit | Full (F1), with the customer's name and address |

The last row only happens if you turn off **Tax ID above the limit**: with it on (the default), the checkout doesn't let an order over the limit through without a tax ID.

The limit is the setting **Simplified invoices up to**. The general limit is 400 € (article 4.1 of the Invoicing Regulation, RD 1619/2012). It goes up to 3,000 € for the activities listed in its article 4.2, retail sales to consumers among them. The plugin starts at 3,000 €, since most shops sell retail; if yours sells services, or sells to other businesses, choose 400 €. The plugin goes by your choice; Factutronic only checks that no simplified invoice is over 3,000 €. If you aren't sure which one applies to your business, ask your tax advisor. The demo bookshop sells retail, so it uses 3,000 €.

Who the customer is also depends on the tax ID and the billing country:

- **Spain**: a tax ID of a company (a CIF, starting with a letter such as B), or an order with a company name, is a business; any other is a private person.
- **Another EU country**: with a tax ID (their VAT number), a business in that country.
- **Outside the EU**: a business if the order has a company name; otherwise a private person.

The name on a full invoice is the company, if the order has one, or else the customer's name. The address is the billing address.

## Taxes

The plugin doesn't decide taxes: WooCommerce does, with the tax rates you set up in **WooCommerce → Settings → Tax**. For each line of the order (products, shipping and fees), the plugin looks at the tax rates WooCommerce applied to it and tells Factutronic what they mean. Factutronic recalculates every amount from the lines, and what it calculates is what counts.

Lines go with their price after discounts and without tax. Shipping appears as “Shipping: ” followed by the shipping method's name.

### VAT, IGIC and IPSI

A line with one Spanish tax rate is a taxed line at that rate: 21 %, 10 %, 4 %, or whatever WooCommerce applied. The tax is the one of the issuer's territory: VAT in general, IGIC in the Canary Islands, IPSI in Ceuta and Melilla. The plugin reads the territory from Factutronic when you save the settings. A 0 % rate counts as no tax at all (see below), except with IGIC, where 0 % is a real rate.

Rates with no country (any country) also count as Spanish.

### Equivalence surcharge

When you sell to a retailer under the equivalence surcharge (“recargo de equivalencia”), each line carries VAT plus the surcharge. In WooCommerce, that means two rates on the same line: VAT with priority 1 and the surcharge with priority 2. The plugin recognises the pairs 21 % and 5.2 %, 10 % and 1.4 %, and 4 % and 0.5 %, and the invoice shows both.

![The invoice of a retailer under the equivalence surcharge: each line with 21 % VAT and 5.2 % surcharge](images/en/pdf-surcharge.png)

How the retailer's lines get the second rate is up to you: a tax class with both rates, and a way of applying it to those customers (for instance a plugin that changes the tax class by user role). Any other combination of two or more rates on one line is an error: “"..." has several tax rates that are not VAT plus its equivalence surcharge.”.

Mind the shipping of those orders too. By default WooCommerce taxes shipping with the tax class of the items in the cart, so it takes the surcharge class; if its rates don't have **Shipping** ticked, the shipping line goes without tax and the order is flagged with an error (“"Shipping: ..." has no tax...”). Tick **Shipping** in both rates of the class, or set **Shipping tax class** to **Standard** in **WooCommerce → Settings → Tax**.

### Sales outside Spain: exports and intra-Community sales

If you set up WooCommerce so that some sales outside Spain carry no tax, the plugin recognises them by the billing country and gives each line its exemption, with the reason printed on the invoice:

| Sale | Line | On the invoice |
| --- | --- | --- |
| To a business in another EU country, with its VAT number | Goods | E5, “Exempt intra-Community supply (art. 25 LIVA)” |
| To any customer outside the EU | Goods | E2, “Exempt export (art. 21 LIVA)” |
| To any customer outside Spain | Services (virtual or downloadable products, shipping, fees) | N2, “Not subject to Spanish VAT: place of supply rules (arts. 69 and 70 LIVA)” |

The demo shop sold fifteen copies of a novel to a bookshop in Paris that gave its VAT number. The order shows the VAT number under the company:

![The billing address of the order from Paris, with the bookshop's VAT number](images/en/order-intra-eu-billing.png)

Its invoice is a full invoice without VAT: the line's tax column says E5, and the reason for the exemption appears in the notes at the end:

![The invoice of the intra-Community sale: no VAT, and the reason “Exempt intra-Community supply (art. 25 LIVA)”](images/en/pdf-intra-eu.png)

An export can perfectly well be a simplified invoice, like this one for two books and a notebook sent to Zürich by a customer who didn't give a tax ID:

![A simplified invoice for an export to Switzerland, with the reason “Exempt export (art. 21 LIVA)”](images/en/pdf-export.png)

Sales with VAT from other EU countries (the one-stop shop, OSS) aren't supported yet. A line with a tax rate of another country is an error: “"..." carries a foreign VAT rate (OSS sales). Factutronic does not issue OSS invoices yet.”.

### Untaxed lines in Spain: exemptions

A line without tax in a sale in Spain (and any other untaxed line the cases above don't cover) needs to say why. You set that once, in **Untaxed lines in Spain** and **Exemption reason**:

- **E1: exempt by art. 20 LIVA**: exempt operations such as education, healthcare or some cultural services;
- **E6: exempt for other reasons**;
- **N1: not subject (arts. 7 and 14 LIVA)**.

The reason you write is printed on the invoice. Until you choose an option and write the reason, those orders aren't invoiced: they're flagged with the error “"..." has no tax. Set the exemption for untaxed lines in WooCommerce > Settings > Factutronic.”, which is exactly what happened to the demo shop's calligraphy workshop (see [Errors and retries](#errors-and-retries)).

The setting applies to every untaxed line of the shop. If your shop has exempt operations for different reasons, you'll need a developer to adjust the request with the hook `factutronic_invoice_request` (see [For developers](#for-developers-hooks-and-templates)).

## The invoice in the order

Every order has a **Factutronic** box at the top of its right column. Once the invoice is issued, it shows the invoice's number, its type and its status, and a link to the PDF.

![The Factutronic box of an order with a simplified invoice: W-0001 · F2, Waiting for the tax agency, PDF](images/en/order-simplified-box.png)

The type is the one used by the AEAT:

| Type | Invoice |
| --- | --- |
| F1 | Full invoice |
| F2 | Simplified invoice |
| R1 | Rectificative of a full invoice |
| R5 | Rectificative of a simplified invoice |

The status is what the tax agency has said about it:

| Status | Meaning |
| --- | --- |
| Waiting for the tax agency | Issued; its record is queued or on its way to the AEAT. |
| Accepted by the AEAT | The AEAT has accepted the record. When the AEAT returns a secure verification code, it appears as “CSV”. |
| Accepted by the AEAT with errors | Accepted, with some issue the AEAT points out. The message appears in red. |
| Rejected | The AEAT or the Hacienda rejected the record. The message says why, and the order gets a note. |
| Waiting for the signature | TicketBAI only: issued, waiting for its signature. Its PDF comes after it. |
| Received by the Hacienda | TicketBAI only: the Hacienda of Álava or Gipuzkoa has received it. The TicketBAI code appears under it. |
| Received by the Hacienda with warnings | TicketBAI only: received, with warnings. |
| Cancelled | The invoice was cancelled in Factutronic. |

Before the invoice is issued, the box says “No invoice yet.”, unless something happened: an error to fix, or Factutronic couldn't be reached (see [Errors and retries](#errors-and-retries)).

Each step also leaves a note in the order, such as “Factutronic: invoice W-0001 issued.”.

![The notes of the order: “Factutronic: invoice W-0001 issued.”](images/en/order-simplified-notes.png)

A full invoice looks the same in the box, with type F1:

![The Factutronic box of an order with a full invoice: type F1](images/en/order-full-box.png)

In the **Order actions** box, on the right, the plugin adds an action:

- **Issue Factutronic invoice**, while the order doesn't have its invoice: to issue it by hand (with “Only by hand, from the order”), or again after fixing an error. Choose it and click the arrow button next to it, or **Update**.
- **Refresh Factutronic invoice status**, once it has one: asks Factutronic for the latest status of the invoice and of the order's rectificatives, and tries again the rectificatives of the refunds that failed (see [Refunds and rectificative invoices](#refunds-and-rectificative-invoices)). For the status alone you rarely need it, since the plugin keeps it up to date on its own (see [Status updates](#status-updates-webhooks-and-the-15-minute-check)).

![The Order actions box with “Issue Factutronic invoice” selected](images/en/order-error-actions.png)

If you cancel an order that already has its invoice, the invoice stays valid: an issued invoice can't be deleted. The plugin reminds you with a note: if you return the money, make a refund, which issues the rectificative invoice.

## The invoice PDF

Factutronic makes the PDF of every invoice: your issuer's details and logo, the customer's (on full invoices), the lines, the tax breakdown and the QR code that lets anybody check the invoice with the tax agency, with the legend “VERI\*FACTU” when it applies.

![The PDF of a simplified invoice: the shop's logo and details, the lines, the VAT breakdown and the QR code](images/en/pdf-simplified.png)

A full invoice also has the customer's name, tax ID and address:

![The PDF of a full invoice for a customer with a tax ID](images/en/pdf-full.png)

The **PDF** link in the order's box opens it. The plugin asks Factutronic for it each time, through your own site, so the API key never reaches the browser. Its labels are in Spanish when the person asking uses Spanish, Catalan, Galician or Basque, and in English otherwise; the tax agency's legend is always in Spanish.

TicketBAI invoices only have a PDF once they're signed, since the TicketBAI code goes on it. Until then, the box shows no PDF link.

## Refunds and rectificative invoices

An issued invoice can't be changed or deleted. When you give money back, the law asks for a rectificative invoice, and the plugin issues it when you make the refund in WooCommerce, from the order, as usual.

With **Refunds** set to “Issue the rectificative invoice” (the default), the refund becomes a rectificative invoice by differences, in the rectificative series: R5 if the original was simplified, R1 if it was full. Its lines are the refunded ones, with negative quantities.

The demo shop refunded a fountain pen that arrived damaged. In the order, the refund looks as it always does in WooCommerce:

![The order's items with the refund of the fountain pen, “Damaged in transit”](images/en/order-refund-items.png)

And the Factutronic box shows both invoices: the original and the rectificative, each with its own status and PDF.

![The Factutronic box with the original invoice (F2) and its rectificative (R5)](images/en/order-refund-box.png)

The rectificative's PDF has the refunded pen as a negative line and says which invoice it corrects:

![The PDF of the rectificative invoice, with the refunded pen as a negative line and the reference to the original invoice](images/en/pdf-rectificative.png)

Refund the items whenever you can, by entering the quantities in the order's lines. If you only type an amount, the plugin can still issue the rectificative as long as every line of the order has the same tax (for example, all at 21 %): it becomes a single line, “Refund: ” followed by the reason you wrote. If the order mixes taxes (books at 4 % and pens at 21 %), an amount alone can't be split between them, so the plugin opens a review in Factutronic instead, and the order gets a note saying so. A review is a pending task in Factutronic, where you decide how to rectify the invoice.

With **Refunds** set to “Open a review in Factutronic and decide there”, every refund opens a review and none issues the rectificative by itself.

Each rectificative also leaves a note in the order (“Factutronic: rectificative invoice WR-0001 issued for invoice W-0006.”) and is emailed to the customer like any invoice.

Things that stop a rectificative:

- **No rectificative series.** The refund is made, but the box says “Refund without rectificative: There is no rectificative series in the settings.”, followed by “Fix it and use the order action "Refresh Factutronic invoice status": it also retries the rectificative.”. Choose a rectificative series in the settings and then do just that: the refund gets its rectificative, and the box shows it under the original invoice.
- **The order has no invoice yet.** Nothing is rectified: there's nothing to rectify. When you later issue the order's invoice with **Issue Factutronic invoice**, its refunds are processed straight after.

## What your customer gets: email and My Account

As soon as the PDF of an invoice is ready, the customer gets it by email, attached. The same happens with each rectificative invoice. For VERI\*FACTU that's right when the invoice is issued; for TicketBAI, once it's signed.

The email is a WooCommerce email like the others, called **Factutronic invoice**, in **WooCommerce → Settings → Emails**. There you can turn it off, and change its subject, its heading and the additional content. The default subject is “Invoice {invoice_number} for your order {order_number}”, and the heading, “Your invoice”.

![The settings of the “Factutronic invoice” email in WooCommerce → Settings → Emails](images/en/email-settings.png)

Below these settings, recent versions of WooCommerce show a preview of the email. In version 1.0.0 of the plugin that preview can't render this email and shows an error instead; as the error itself says, the emails your customers get are not affected.

The message itself is short: it greets the customer and says which invoice is attached. It uses your WooCommerce email design.

![The email “Your invoice”: “Attached is invoice W-0001 for your order...”](images/en/email.png)

If the PDF can't be fetched when the email is about to go out, the email isn't sent and the order gets a note: “Factutronic: the invoice email was not sent.”, followed by the reason.

Customers with an account also find their invoices in **My Account**. The orders list has a button for each invoice of the order, rectificatives included:

![My Account → Orders, with the buttons “Invoice W-0001” and “Invoice WR-0001”](images/en/my-account-orders.png)

And each order's page ends with an **Invoices** section with links to them:

![The Invoices section at the end of an order in My Account](images/en/my-account-invoices.png)

Only the customer who placed the order (or whoever has the order's link with its key, as in the order emails) and the shop's staff can open those PDFs.

## Status updates: webhooks and the 15-minute check

After issuing an invoice, Factutronic sends its record to the tax agency, and the answer comes later. The plugin learns about it in two ways:

- **Instantly, by webhook.** When you save the settings, the plugin registers your shop's address with Factutronic, which then notifies the shop of every change: an invoice accepted or rejected, signed or received (TicketBAI), cancelled, and the warnings about the IZ860 authorization. Each notification is signed, and the plugin ignores any that isn't. This only works if your site uses HTTPS. If it doesn't, the issuer's box in the settings says “Status updates arrive every 15 minutes: Factutronic can only notify this shop instantly over HTTPS.”.
- **Every 15 minutes, by asking.** A scheduled job (WooCommerce's Action Scheduler) asks Factutronic about the invoices that are still waiting for the tax agency or for their signature, 50 at a time. It works even without HTTPS, and catches any notification that didn't arrive.

You don't need to do anything for either. If you change the address of your site, save the Factutronic settings once: the plugin registers the new address and drops the old one.

## Errors and retries

There are two kinds of trouble, and the plugin treats them differently.

**Factutronic can't be reached** (a network failure, a timeout, Factutronic too busy or failing). These sort themselves out, so the plugin tries again on its own: after 1 minute, then 5 and 15 minutes, half an hour, 1, 3, 6 and 12 hours. Meanwhile the box says “Factutronic was not reachable; it is retried automatically.”, and the order has a note with the reason. If it still fails after the last attempt, the order is flagged with the error, as below.

![The Factutronic box of an order waiting for a retry: “Factutronic was not reachable; it is retried automatically.”](images/en/order-pending-box.png)

The order's notes say the same, with the reason the connection failed:

![The note of the same order: “Factutronic is not reachable; it will be retried automatically.”, with the reason](images/en/order-pending-notes.png)

**Something you have to fix**: an untaxed line without exemption, a tax rate the plugin doesn't understand, an issuer or a series that don't exist, data Factutronic rejects. Trying again wouldn't help, so the plugin stops, writes the error in red in the box and adds it to the order's notes. In the demo shop, the calligraphy workshop is set up without tax, and the shop hasn't chosen the exemption for untaxed lines yet:

![The Factutronic box with the error “"Calligraphy workshop (Saturday morning)" has no tax...” and “Fix it and use the order action "Issue Factutronic invoice".”](images/en/order-error-box.png)

Fix what the message says (here, choose E1 in **Untaxed lines in Spain** and write the reason) and then, in the order, choose **Issue Factutronic invoice** in **Order actions** and click the arrow. Errors from Factutronic come with a code in brackets, and with the fields that failed, which helps if you need to ask its support.

A refund's rectificative behaves the same way: it's retried on its own if Factutronic can't be reached, and otherwise the box says “Refund without rectificative: ” followed by the reason. Since the order already has its invoice, the action to try again is **Refresh Factutronic invoice status**: it issues the rectificatives that failed, and leaves alone the ones still waiting for an automatic retry and those with a review open.

## FAQ and troubleshooting

**Do I need a Factutronic account?**
Yes. The plugin is free, but the invoices are issued by Factutronic, which is a paid service.

**Do I need my electronic certificate?**
Not in the plugin, nor in Factutronic. You only use it once, at the AEAT, to grant the IZ860 authorization.

**Can I try it without issuing real invoices?**
Yes: use an API key that starts with `ft_test_`. Its invoices are numbered and have their PDF, but they're never sent to the tax agency. When you go live, change the key in the settings.

**Which limit for simplified invoices should I choose?**
400 € in general; 3,000 € if your activity is one of those listed in art. 4.2 of RD 1619/2012, such as retail sales to consumers. The plugin starts at 3,000 €, so change it to 400 € if your activity isn't on that list. When in doubt, ask your tax advisor.

**A customer wants a full invoice and only gave their tax ID after paying.**
If the invoice hasn't been issued yet, add the tax ID to the order's billing address and issue it. If it has, the simplified invoice stays as it is; the law allows replacing it with a full one, but the plugin doesn't do that: ask Factutronic.

**Can I cancel an invoice?**
An issued invoice stays valid. To give money back, make a refund in WooCommerce: it issues the rectificative invoice.

**An order has no invoice and the box says “No invoice yet.”.**
Check that the plugin is set up (API key, issuer and invoice series), when invoices are issued (**Issue the invoice**) and what status the order is in: a bank transfer order waiting **On hold** isn't paid yet. Orders paid before the plugin was set up aren't invoiced until they reach another status that issues the invoice: issue it with **Issue Factutronic invoice**.

**Invoices stay “Waiting for the tax agency” for a long time.**
Usually because the IZ860 authorization isn't granted yet: Factutronic holds the records until you declare it. Look at the issuer's box in the settings. Without HTTPS, keep in mind too that the status only updates every 15 minutes.

**My issuers or series don't appear in the lists.**
Check the API key and save the settings: saving reads the lists again. If the issuer's box says “Factutronic did not answer”, the reason follows.

**The customer didn't get the email with the invoice.**
Look at the order's notes: if the PDF couldn't be fetched, there's a note. Check that the “Factutronic invoice” email is on in **WooCommerce → Settings → Emails**, and that your site sends email at all (the other WooCommerce emails). The customer can always download it from My Account.

**Does it work in Bizkaia or Navarra?**
Not yet. Issuers in Bizkaia (TicketBAI through Batuz and the LROE) and Navarra aren't supported by this version of the plugin.

**Does it support OSS sales (VAT of other EU countries)?**
Not yet: an order with a foreign tax rate is flagged and not invoiced.

**Does it work with WooCommerce's order tables (HPOS) and the block checkout?**
Yes, with both, and with the classic options too.

**What happens if I deactivate or delete the plugin?**
The invoices already issued stay in Factutronic, and with the tax agency, as they are. Deactivating only stops new ones from being issued.

## For developers: hooks and templates

- `factutronic_invoice_request` (filter): the request sent to Factutronic to issue an order's invoice, and the order. Use it to change the description, the lines or their exemptions.
- `factutronic_rectification_request` (filter): the request for a rectificative invoice, with the refund and the order.
- `factutronic_invoice_ready` (action): fires with the id of the order or refund when the PDF of its invoice becomes available. The customer email hangs from it.
- The email template can be overridden in your theme, in `woocommerce/emails/factutronic-customer-invoice.php` and `woocommerce/emails/plain/factutronic-customer-invoice.php`.

The invoice of each order is kept in its meta data: `_factutronic_state` (empty, `pending`, `issued` or `error`), `_factutronic_invoice` (a summary: id, number, type, status, CSV, QR address...) and `_factutronic_error`. Refunds keep the same keys.
