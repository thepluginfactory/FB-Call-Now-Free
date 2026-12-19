/**
 * CR663: the Basic Settings live preview must not turn the button text into markup.
 *
 * Usage: node tests/js/test-cr663-preview-text-xss.js [path/to/admin.js]
 *
 * sanitize_text_field keeps entity text such as '&lt;img src=x onerror=alert(1)&gt;', esc_attr
 * does not double-encode it, so the Button Text input's .val() returns real markup. The
 * preview used to concatenate that into $preview.html(). Runs admin.js in a vm with a small
 * jQuery stand-in that records every .html() string and every .text() value, then calls
 * FBCallNowAdmin.updatePreview().
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const file = process.argv[2] || path.join(__dirname, '..', '..', 'assets', 'js', 'admin.js');
const src = fs.readFileSync(file, 'utf8');

const EVIL_TEXT = '<img src=x onerror=alert(1)>';
const htmls = [];
const texts = [];

function stub(selector) {
  let p;
  const s = {
    length: 1,
    ready() { return p; }, // initAdminSettings is not needed: updatePreview is called directly
    find(sel) { return stub(sel); },
    val() {
      if (selector === '#button_text') return EVIL_TEXT;
      if (selector === '#button_color') return '#007cba';
      if (selector === '#text_color') return '#ffffff';
      return '';
    },
    html(v) { if (v === undefined) return ''; htmls.push({ selector, v: String(v) }); return p; },
    text(v) { if (v === undefined) return ''; texts.push({ selector, v: String(v) }); return p; },
    hasClass() { return false; }, is() { return false; }, attr() { return ''; }, data() { return undefined; },
  };
  p = new Proxy(s, { get: (t, k) => (k in t ? t[k] : () => p) });
  return p;
}
const $ = (sel) => stub(typeof sel === 'string' ? sel : 'document');
$.fn = {};

const ctx = {
  jQuery: $, console, setTimeout() {}, clearTimeout() {},
  document: { querySelector() { return null; }, getElementById() { return null; } },
  location: { search: '', href: 'http://x/wp-admin/admin.php?page=fb-call-now' },
  history: { replaceState() {}, pushState() {} },
};
ctx.window = ctx;
vm.createContext(ctx);
vm.runInContext(src, ctx);

let pass = 0, fail = 0;
function check(label, cond) { if (cond) pass++; else { fail++; console.log('  x ' + label); } }

check('admin.js exposes FBCallNowAdmin.updatePreview', ctx.FBCallNowAdmin && typeof ctx.FBCallNowAdmin.updatePreview === 'function');
if (ctx.FBCallNowAdmin) ctx.FBCallNowAdmin.updatePreview();

const preview = htmls.filter((h) => h.selector === '#fbcn-live-button');
check('the preview button content was rebuilt', preview.length > 0);
check('CR663 the button text is not in the HTML given to the preview',
  htmls.every((h) => h.v.indexOf('<img') === -1 && h.v.indexOf('onerror') === -1));
check('CR663 the preview still has its icon and text spans',
  preview.some((h) => h.v.indexOf('fbcn-button-icon') !== -1 && h.v.indexOf('fbcn-button-text') !== -1));
check('CR663 the button text is set as text on the text span',
  texts.some((t) => t.selector === '.fbcn-button-text' && t.v === EVIL_TEXT));

console.log(`preview harness: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
