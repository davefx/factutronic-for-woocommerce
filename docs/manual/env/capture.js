#!/usr/bin/env node
/**
 * Takes every screenshot of the manual, in English and Spanish, from the wp-env shop that seed.php prepares and
 * the local Factutronic that factutronic-api.sh starts. See docs/manual/README.md for the whole procedure.
 *
 *   node docs/manual/env/capture.js            # every shot, both languages
 *   node docs/manual/env/capture.js order-     # only shots whose name contains "order-"
 *   FFW_MANUAL_LANG=es node docs/manual/env/capture.js   # only one language
 *
 * Each shot is one entry of SHOTS: where to go, what to do there, and what to capture. The file name is the
 * entry's name, so the manual's Markdown refers to images/<lang>/<name>.png. Entries with `pdf` download the
 * invoice PDF linked from the order's Factutronic box and render its first page instead.
 */

const fs = require('fs');
const os = require('os');
const path = require('path');
const { execSync, execFileSync } = require('child_process');
const { chromium } = require(path.join(__dirname, 'node_modules/@playwright/test'));

const BASE = process.env.WP_URL || 'http://localhost:8957/';
const ENV_DIR = __dirname;
const OUT = path.join(__dirname, '..', 'images');
const only = process.argv[2] || '';

function wp(cmd) {
  return execSync(`npx -y @wordpress/env run cli wp ${cmd}`, { cwd: ENV_DIR, stdio: ['ignore', 'pipe', 'ignore'] }).toString().trim();
}

let ids = {};
const seed = (lang) => {
  ids = JSON.parse(wp(`eval-file wp-content/plugins/factutronic-for-woocommerce/docs/manual/env/seed.php ${lang}`).split('\n').pop());
};

// The order screen, with WooCommerce's order tables (HPOS) or with orders stored as posts.
const orderUrl = (key) => () => (ids.hpos ? `wp-admin/admin.php?page=wc-orders&action=edit&id=${ids[key]}` : `wp-admin/post.php?post=${ids[key]}&action=edit`);

/** Clip from the top of one element to the top (or bottom) of another, full content width. */
async function clipBetween(page, from, to, { toBottom = false, pad = 12 } = {}) {
  const a = await page.locator(from).first().boundingBox();
  const b = await page.locator(to).first().boundingBox();
  const content = await page.locator('#wpbody-content').boundingBox();
  const top = a.y - pad;
  const bottom = (toBottom ? b.y + b.height : b.y) + pad;
  return { x: content.x, y: top, width: content.width, height: bottom - top };
}

/** A guest's cart with one product, then the given page. */
async function cartThen(page, productId, url) {
  await page.goto(BASE + `?add-to-cart=${productId}`, { waitUntil: 'networkidle' });
  await page.goto(BASE + url, { waitUntil: 'networkidle' });
}

const SHOTS = [
  {
    // Before the API key: the warning on the plugins screen.
    name: 'notice-not-configured',
    before: () => { wp('option update factutronic_api_key ""'); wp('option delete factutronic_issuer'); },
    url: 'wp-admin/plugins.php',
    keepNotices: true,
    locator: '#wpbody-content .notice-warning:has(a[href*="tab=factutronic"])',
  },
  {
    // ... and the settings without it: issuer and series are typed by hand.
    name: 'settings-empty',
    url: 'wp-admin/admin.php?page=wc-settings&tab=factutronic',
    clip: (page, t) => clipBetween(page, 'h2:has-text("' + t.connection + '")', 'h2:has-text("' + t.invoices + '")'),
    after: (lang) => seed(lang),
  },
  {
    // With the key saved: the issuer, the IZ860 guide (the issuer has not authorized Factutronic yet) and the
    // connection fields as selectors.
    name: 'settings-connection',
    url: 'wp-admin/admin.php?page=wc-settings&tab=factutronic',
    clip: (page, t) => clipBetween(page, '#mainform .notice.inline', 'h2:has-text("' + t.invoices + '")', { pad: 4 }),
  },
  {
    name: 'settings-invoices',
    url: 'wp-admin/admin.php?page=wc-settings&tab=factutronic',
    clip: (page, t) => clipBetween(page, 'h2:has-text("' + t.invoices + '")', 'p.submit', { toBottom: true }),
  },
  {
    // After "I have granted it", with an end date. In 1.0.0 that button's form is nested inside WooCommerce's
    // settings form, so a click submits the settings instead: post what the button should send to the plugin's
    // own handler (admin-post.php, action factutronic_authorization) with its nonce.
    name: 'settings-declared',
    url: 'wp-admin/admin.php?page=wc-settings&tab=factutronic',
    prepare: async (page) => {
      const nonce = await page.evaluate(() => {
        const inputs = [...document.querySelectorAll('input')];
        const at = inputs.findIndex((i) => i.name === 'action' && i.value === 'factutronic_authorization');
        return inputs.slice(at).find((i) => i.name === '_wpnonce').value;
      });
      await page.request.post(BASE + 'wp-admin/admin-post.php', {
        form: { action: 'factutronic_authorization', _wpnonce: nonce, valid_until: '2031-12-01' },
        maxRedirects: 0,
      });
      await page.goto(BASE + 'wp-admin/admin.php?page=wc-settings&tab=factutronic', { waitUntil: 'networkidle' });
      await page.addStyleTag({ content: HIDE_NOISE });
    },
    locator: '#mainform .notice.inline',
  },
  {
    name: 'checkout-blocks',
    guest: true,
    url: 'checkout/',
    prepare: async (page) => {
      await cartThen(page, ids.novel, 'checkout/');
      await page.locator('.wc-block-components-address-form').first().waitFor();
    },
    locator: '.wc-block-checkout__shipping-fields, .wc-block-checkout__billing-fields',
  },
  {
    name: 'checkout-classic',
    guest: true,
    url: 'checkout-classic/',
    prepare: async (page) => {
      await cartThen(page, ids.novel, 'checkout-classic/');
      // WooCommerce shows a field's description while the field has the focus.
      await page.focus('#billing_nif');
      await page.waitForTimeout(400);
    },
    keepFocus: true,
    locator: '.woocommerce-billing-fields',
  },
  {
    // An order over 3,000 € without a tax ID, in the classic checkout.
    name: 'checkout-nif-required',
    guest: true,
    url: 'checkout-classic/',
    prepare: async (page) => {
      await cartThen(page, ids.collector, 'checkout-classic/');
      await page.fill('#billing_first_name', 'Rosa');
      await page.fill('#billing_last_name', 'Vidal');
      await page.fill('#billing_address_1', 'Calle de la Paz 3');
      await page.fill('#billing_postcode', '46003');
      await page.fill('#billing_city', 'Valencia');
      await page.fill('#billing_phone', '600000009');
      await page.fill('#billing_email', 'rosa.vidal@example.test');
      await page.locator('#place_order').click();
      await page.locator('.woocommerce-NoticeGroup-checkout, .woocommerce-error').first().waitFor();
      await page.waitForTimeout(800);
    },
    // A locator, not a clip: WooCommerce scrolls to the notice, and a clip measured in the viewport would miss it.
    locator: '.woocommerce-NoticeGroup-checkout',
  },
  { name: 'order-simplified-box', url: orderUrl('simplified'), locator: '#factutronic-invoice' },
  { name: 'order-simplified-notes', url: orderUrl('simplified'), locator: '#woocommerce-order-notes' },
  { name: 'order-full-billing', url: orderUrl('full'), locator: '.order_data_column >> nth=1' },
  { name: 'order-full-box', url: orderUrl('full'), locator: '#factutronic-invoice' },
  { name: 'order-intra-eu-billing', url: orderUrl('intra_eu'), locator: '.order_data_column >> nth=1' },
  { name: 'order-refund-items', url: orderUrl('refund'), locator: '#woocommerce-order-items' },
  { name: 'order-refund-box', url: orderUrl('refund'), locator: '#factutronic-invoice' },
  { name: 'order-error-box', url: orderUrl('error'), locator: '#factutronic-invoice' },
  {
    name: 'order-error-actions',
    url: orderUrl('error'),
    prepare: async (page) => page.selectOption('select[name="wc_order_action"]', 'factutronic_issue'),
    locator: '#woocommerce-order-actions',
  },
  { name: 'order-pending-box', url: orderUrl('pending'), locator: '#factutronic-invoice' },
  { name: 'order-pending-notes', url: orderUrl('pending'), locator: '#woocommerce-order-notes' },
  { name: 'pdf-simplified', pdf: 'simplified' },
  { name: 'pdf-full', pdf: 'full' },
  { name: 'pdf-surcharge', pdf: 'surcharge' },
  { name: 'pdf-intra-eu', pdf: 'intra_eu' },
  { name: 'pdf-export', pdf: 'export' },
  { name: 'pdf-rectificative', pdf: 'refund', index: 1 },
  {
    name: 'my-account-orders',
    customer: true,
    url: 'my-account/orders/',
    locator: '.woocommerce-orders-table',
  },
  {
    name: 'my-account-invoices',
    customer: true,
    url: () => `my-account/view-order/${ids.refund}/`,
    locator: 'section.factutronic-invoices',
  },
  {
    name: 'email-settings',
    url: 'wp-admin/admin.php?page=wc-settings&tab=email&section=factutronic_customer_invoice',
    // Down to Bcc: WooCommerce's email preview, below, can't render this email (see README).
    clip: (page) => clipBetween(page, '#mainform h2', 'tr:has(#woocommerce_factutronic_customer_invoice_bcc)', { toBottom: true }),
  },
  {
    name: 'email',
    guest: true,
    url: (lang) => `wp-content/uploads/ffw-manual/email-${lang}.html`,
    viewport: { width: 760, height: 900 },
    full: true,
    trim: true,
  },
];

const LANGS = {
  en: { locale: 'en_US', connection: 'Connection', invoices: 'Invoices' },
  es: { locale: 'es_ES', connection: 'Conexión', invoices: 'Facturas' },
};

// Admin notices from other plugins are not part of what the manual explains.
const HIDE_NOISE = `
  #wpbody-content > .notice, #wpbody-content > .update-nag, #wpbody-content > .error,
  #woocommerce-embedded-root .woocommerce-layout__notice-list, .woocommerce-layout__activity-panel,
  #screen-meta-links, .woocommerce-store-alerts { display: none !important; }
`;
const HIDE_OTHER_NOTICES = `
  .woocommerce-layout__activity-panel, #screen-meta-links, .update-nag { display: none !important; }
  #wpbody-content > .notice:not(:has(a[href*="tab=factutronic"])) { display: none !important; }
`;

async function login(page, user, pass, target) {
  await page.goto(BASE + 'wp-login.php');
  await page.fill('#user_login', user);
  await page.fill('#user_pass', pass);
  await page.click('#wp-submit');
  await page.waitForURL(target);
}

/** The first page of an invoice PDF, from the link in the order's Factutronic box, as a trimmed PNG. */
async function pdfShot(page, shot, file) {
  await page.goto(BASE + orderUrl(shot.pdf)(), { waitUntil: 'networkidle' });
  const href = await page.locator('#factutronic-invoice a').nth(shot.index || 0).getAttribute('href');
  const res = await page.request.get(href);
  if (!res.ok() || !(res.headers()['content-type'] || '').includes('pdf')) throw new Error(`${shot.name}: no PDF at ${href}`);
  const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'ffw-manual-'));
  fs.writeFileSync(path.join(tmp, 'invoice.pdf'), await res.body());
  execFileSync('pdftoppm', ['-r', '150', '-f', '1', '-l', '1', '-singlefile', '-png', path.join(tmp, 'invoice.pdf'), path.join(tmp, 'page')]);
  // Without the footer (the record's hash and the page number), so the trim keeps only the invoice.
  execFileSync('convert', [path.join(tmp, 'page.png'), '-gravity', 'South', '-chop', '0x130', '+repage', '-trim', '+repage', '-bordercolor', 'white', '-border', '40', '-bordercolor', '#dcdcde', '-border', '1', file]);
  fs.rmSync(tmp, { recursive: true, force: true });
}

(async () => {
  const browser = await chromium.launch();

  for (const [lang, t] of Object.entries(LANGS).filter(([l]) => !process.env.FFW_MANUAL_LANG || l === process.env.FFW_MANUAL_LANG)) {
    // The site language first: the seed writes order notes, which are stored in the language active when they
    // are added. The issuer goes back to "not authorized" so the IZ860 guide shows in each language.
    execFileSync(path.join(ENV_DIR, 'factutronic-api.sh'), ['reset-authorization']);
    wp(`option update WPLANG ${lang === 'en' ? '""' : t.locale}`);
    wp(`user meta update admin locale ${t.locale}`);
    seed(lang);

    // Tall enough that no element needs stitching.
    const context = await browser.newContext({ viewport: { width: 1280, height: 2000 }, deviceScaleFactor: 2, locale: t.locale });
    const page = await context.newPage();
    await login(page, 'admin', 'password', /wp-admin/);

    for (const shot of SHOTS.filter((s) => s.name.includes(only))) {
      const file = path.join(OUT, lang, `${shot.name}.png`);
      if (shot.before) shot.before(lang);

      if (shot.pdf) {
        await pdfShot(page, shot, file);
        console.log(`${lang}/${shot.name}.png`);
        continue;
      }

      let target = page;
      if (shot.guest || shot.customer) {
        const ctx = await browser.newContext({ viewport: shot.viewport || { width: 1280, height: 1400 }, deviceScaleFactor: 2, locale: t.locale });
        target = await ctx.newPage();
        if (shot.customer) await login(target, 'lucia.navarro', 'demo-password', /my-account|wp-admin/);
      }

      const url = typeof shot.url === 'function' ? shot.url(lang) : shot.url;
      if (shot.prepare && (shot.guest || shot.customer)) {
        await shot.prepare(target, t);
      } else {
        await target.goto(BASE + url, { waitUntil: 'networkidle' });
        await target.addStyleTag({ content: shot.keepNotices ? HIDE_OTHER_NOTICES : HIDE_NOISE });
        if (shot.prepare) await shot.prepare(target, t);
      }

      // No focus rings or hover states.
      if (!shot.keepFocus) await target.evaluate(() => document.activeElement && document.activeElement.blur && document.activeElement.blur());
      await target.mouse.move(0, 0);

      if (shot.locator) {
        await target.locator(shot.locator).first().evaluate((el) => { el.style.padding = el.style.padding || '12px'; });
        await target.locator(shot.locator).first().screenshot({ path: file });
      } else if (shot.clip) {
        await target.screenshot({ path: file, clip: await shot.clip(target, t), fullPage: true });
      } else {
        await target.screenshot({ path: file, fullPage: !!shot.full });
      }

      if (shot.trim) execFileSync('convert', [file, '-trim', '-bordercolor', 'white', '-border', '48', file]);
      if (target !== page) await target.context().close();
      if (shot.after) shot.after(lang);
      console.log(`${lang}/${shot.name}.png`);
    }

    await context.close();
  }

  // Leave the site as the next run expects it.
  wp('user meta update admin locale en_US');
  wp('option update WPLANG ""');

  await browser.close();

  // At most 1600 px wide, then shrunk losslessly.
  const images = path.join(OUT, '*', '*.png');
  execSync(`mogrify -resize '1600x>' ${images}`);
  execSync(`optipng -quiet -o2 ${images}`);
})().catch((err) => {
  console.error(err);
  process.exit(1);
});
