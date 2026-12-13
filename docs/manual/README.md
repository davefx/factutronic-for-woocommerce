# The user manual

`en.md` and `es.md` are the plugin's user manual. `images/en/` and `images/es/` hold its screenshots, which are
generated, never taken by hand.

None of this ships with the plugin: `.distignore` leaves `/docs` out of the zip that `bin/build-zip.sh` builds.

## Keeping it current

The manual describes the plugin as it is. A change that a store owner can see (a new field, a renamed label, a new
setting, a behaviour that changes) updates, in the same commit:

1. the affected section of **both** `en.md` and `es.md` (and `plugin_version` in their front matter when a release
   goes out);
2. the screenshots, regenerated with `capture.js` below, plus a new entry in its `SHOTS` list if the change
   deserves its own picture;
3. `env/seed.php`, if the screenshot needs data the demo shop doesn't have yet.

## Regenerating the screenshots

The screenshots show real invoices, issued by a real Factutronic running on this machine: the release binary of
the Factutronic repository, with `serve` only. There is no worker, so nothing is ever sent to the AEAT, and the
account it creates has a `ft_test_` key. That is also why every invoice in the screenshots is still "Waiting for
the tax agency".

Requirements: Docker, Node, ImageMagick, optipng and poppler (`pdftoppm`); the Factutronic repository in
`~/proyectos/factutronic` (or `FACTUTRONIC_REPO`) with a current release build (`cargo build --release`), and its
development PostgreSQL container, `factutronic-dev-pg` (see that repository's `CLAUDE.md`). Playwright is installed
in `env/`: `npm --prefix docs/manual/env install && npx --prefix docs/manual/env playwright install chromium`.

```sh
# 1. The local Factutronic. The first start creates its database (factutronic_ffw_manual), a test account, the
#    demo shop's issuer, its two series and a logo; later starts reuse them. It listens on the Docker bridge
#    gateway (172.17.0.1:18091), where the wp-env containers reach it, and leaves its URL and key in
#    env/.api-url and env/.api-key (ignored by git) for seed.php.
docker start factutronic-dev-pg
docs/manual/env/factutronic-api.sh start

# 2. The demo shop (http://localhost:8957, admin / password). First time only: activate the plugins and
#    install Spanish.
cd docs/manual/env
npx @wordpress/env start
npx @wordpress/env run cli wp plugin activate woocommerce factutronic-for-woocommerce
npx @wordpress/env run cli wp language core install es_ES
npx @wordpress/env run cli wp language plugin install woocommerce es_ES
cd -

# 3. Every screenshot in both languages (it seeds the shop itself, per language), resized to at most 1600 px
#    wide and shrunk losslessly.
node docs/manual/env/capture.js
#    or only some:  node docs/manual/env/capture.js order-

# 4. When done, stop everything: nothing is left running.
(cd docs/manual/env && npx @wordpress/env stop)
docs/manual/env/factutronic-api.sh stop
docker stop factutronic-dev-pg
```

`docs/manual/env/factutronic-api.sh drop` deletes the local Factutronic's database; the next `start` creates a new
account, and the next seed notices it and issues the demo orders again.

How it works:

- `env/factutronic-api.sh` starts and stops the local Factutronic. Its `reset-authorization` puts the issuer back
  to "not authorized", so the IZ860 guide can be captured in each language.
- `env/seed.php` builds the demo shop, Librería El Tintero, a bookshop and stationer in Valencia: tax rates (21 %,
  4 % for books, and VAT plus equivalence surcharge), a shipping zone, six products, a customer account
  (`lucia.navarro` / `demo-password`, for My Account), a page with the classic checkout, the plugin's settings
  pointing at the local Factutronic, and eight orders: a simplified invoice, a full invoice with a tax ID, a
  retailer under the equivalence surcharge, an intra-Community sale, an export, a refund with its rectificative
  invoice, an untaxed line without exemption (the error case) and an order paid while Factutronic could not be
  reached. It takes the language as its argument (`en` or `es`), so products, orders and invoices match the
  manual's language, and it is idempotent: each language's orders are created once. It also renders the
  customer email to a page, since wp-env sends no mail. Every person, company and tax ID in it is fictional.
- `env/capture.js` sets the site and admin language, seeds, logs in and walks through `SHOTS`. Each entry is a
  page, an optional preparation and what to capture; entries with `pdf` download the invoice PDF from the order
  and render its first page. The file name is the entry's name: `images/<lang>/<name>.png`. In 1.0.0 the form of
  "I have granted it" is nested inside WooCommerce's settings form, so clicking it saves the settings instead;
  `settings-declared` posts what the button should send to the plugin's handler. Click the button again once that
  is fixed. `email-settings` stops at the Bcc row because WooCommerce's email preview, below it, shows an error
  for this email in 1.0.0.

## Writing rules

The manual is plain CommonMark with GFM tables: no HTML and no shortcodes. Keep these rules when editing it:

- one H1, the page title; sections from H2 down, and a «Contents» / «Índice» section with links to their anchors
  (GitHub-style slugs);
- each screenshot right after the paragraph that explains it, as `images/<lang>/<name>.png`, with descriptive alt
  text in the manual's language;
- every table with a header row with clear column names;
- no text after a nested list inside a list item;
- PNG screenshots up to 1600 px wide, cropped to what matters, with no real personal data;
- no em dashes; «» quotes in Spanish.

## Publishing

factutronic.com serves the manual from a copy of this folder (`en.md`, `es.md` and `images/`).
