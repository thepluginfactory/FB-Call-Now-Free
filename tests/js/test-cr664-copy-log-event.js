/**
 * CR664: the Debug Log page's Copy Log button must show its "Copied!" feedback without a TypeError.
 *
 * Usage: node tests/js/test-cr664-copy-log-event.js [path/to/admin.js] [path/to/DebugLog.php]
 *
 * Runs admin.js in a vm with a chaining jQuery stand-in and a small DOM stand-in, then runs the
 * Copy Log button's real onclick attribute from DebugLog.php the way a browser runs an inline
 * handler (as a function of `event`, with `this` = the button). Before the fix the onclick called
 * fbcnCopyLog() with no event, so `event.target` threw after the copy and the feedback never showed.
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const root = path.join(__dirname, '..', '..');
const jsFile = process.argv[2] || path.join(root, 'assets', 'js', 'admin.js');
const phpFile = process.argv[3] || path.join(root, 'includes', 'Admin', 'DebugLog.php');
const src = fs.readFileSync(jsFile, 'utf8');
const php = fs.readFileSync(phpFile, 'utf8');

let ready = null;
function stub(selector) {
  let p;
  const s = {
    length: 0,
    ready(fn) { ready = fn; return p; },
    on() { return p; }, each() { return p; }, find() { return stub(); },
    val() { return ''; }, attr() { return ''; }, data() { return undefined; },
    is() { return false; }, hasClass() { return false; }, text() { return ''; },
  };
  p = new Proxy(s, { get: (t, k) => (k in t ? t[k] : () => p) });
  return p;
}
const $ = (sel) => stub(sel);
$.fn = {};

// The Copy Log button and the log <pre>
const button = {
  textContent: 'Copy Log',
  className: 'button button-secondary fbcn-copy-log',
  getAttribute(name) { return name === 'data-copied-text' ? 'Kopiert!' : null; },
};
let copied = null;
const document = {
  body: { appendChild() {}, removeChild() {} },
  getElementById(id) { return id === 'fbcn-log-content' ? { textContent: '[log line]' } : null; },
  createElement() { const el = { value: '', select() { el.selected = true; } }; return el; },
  execCommand(cmd) { if (cmd === 'copy') copied = '[log line]'; return true; },
  querySelector(sel) { return sel === '.fbcn-copy-log' ? button : null; },
};

const ctx = {
  jQuery: $, document, console, setTimeout() {}, clearTimeout() {},
  location: { search: '?page=fb-call-now-debug-log', href: 'http://x/wp-admin/admin.php?page=fb-call-now-debug-log' },
  history: { replaceState() {}, pushState() {} },
};
ctx.window = ctx; // window.fbcnCopyLog becomes a global, as in a browser
vm.createContext(ctx);
vm.runInContext(src, ctx);
if (ready) ready();

let pass = 0, fail = 0;
function check(label, cond) { if (cond) { pass++; } else { fail++; console.log('  x ' + label); } }

check('admin.js defined fbcnCopyLog', typeof ctx.fbcnCopyLog === 'function');

const m = php.match(/onclick="([^"]*fbcnCopyLog[^"]*)"/);
check('DebugLog.php has a Copy Log onclick', !!m);
if (m && typeof ctx.fbcnCopyLog === 'function') {
  // A browser runs an inline handler as function (event) { <attribute> } with this = the element
  const handler = vm.runInContext('(function (event) { ' + m[1] + ' })', ctx);
  let err = null;
  try {
    handler.call(button, { target: button, currentTarget: button, type: 'click' });
  } catch (e) {
    err = e;
  }
  check('the Copy Log onclick runs without an error (got: ' + (err && err.message) + ')', err === null);
  check('the log was copied', copied === '[log line]');
  check('the button shows the "Copied!" feedback', button.textContent === 'Kopiert!');

  // Called with no event at all (e.g. from older cached markup), it still works
  button.textContent = 'Copy Log';
  err = null;
  try { ctx.fbcnCopyLog(); } catch (e) { err = e; }
  check('fbcnCopyLog() with no event does not throw (got: ' + (err && err.message) + ')', err === null);
  check('fbcnCopyLog() with no event still shows the feedback', button.textContent === 'Kopiert!');
}

console.log(`copy log harness: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
