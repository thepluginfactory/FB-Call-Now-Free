/**
 * CR666: the Pro Settings time window check must flag a start time equal to the end time
 * (the end is exclusive, so that window is empty and the button never shows).
 *
 * Usage: node tests/js/test-cr666-equal-start-end.js [path/to/admin.js]
 *
 * Runs admin.js in a vm with a small jQuery stand-in for the Start/End Time selects and the
 * Wrap checkbox, then fires the change handler admin.js binds and looks for the inline error.
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const root = path.join(__dirname, '..', '..');
const jsFile = process.argv[2] || path.join(root, 'assets', 'js', 'admin.js');
const src = fs.readFileSync(jsFile, 'utf8');

const state = { start: '09:00', end: '09:00', wrap: false, errors: [] };
let ready = null;
let onChange = null;

function stub(selector) {
  let p;
  const isField = selector === '#start_time' || selector === '#end_time' ||
    selector === '[name="fbcn_pro_settings[wrap_to_next_day]"]';
  const s = {
    length: isField ? 1 : 0,
    ready(fn) { ready = fn; return p; },
    on(evt, fn) { if (isField && evt === 'change') onChange = fn; return p; },
    each() { return p; }, find() { return stub(); }, add() { return p; },
    val() {
      if (selector === '#start_time') return state.start;
      if (selector === '#end_time') return state.end;
      return '';
    },
    is() { return selector === '[name="fbcn_pro_settings[wrap_to_next_day]"]' ? state.wrap : false; },
    after(html) { if (selector === '#end_time') state.errors.push(html); return p; },
    remove() { if (selector === '.fbcn-time-error') state.errors = []; return p; },
    attr() { return ''; }, data() { return undefined; }, hasClass() { return false; }, text() { return ''; },
  };
  p = new Proxy(s, { get: (t, k) => (k in t ? t[k] : () => p) });
  return p;
}
const $ = (sel) => stub(sel);
$.fn = {};

const ctx = {
  jQuery: $, console, setTimeout() {}, clearTimeout() {},
  document: { querySelector() { return null; }, getElementById() { return null; } },
  location: { search: '?page=fb-call-now-pro', href: 'http://x/wp-admin/admin.php?page=fb-call-now-pro' },
  history: { replaceState() {}, pushState() {} },
};
ctx.window = ctx;
vm.createContext(ctx);
vm.runInContext(src, ctx);
if (ready) ready();

let pass = 0, fail = 0;
function check(label, cond) { if (cond) { pass++; } else { fail++; console.log('  x ' + label); } }

check('admin.js bound a change handler to the time fields', typeof onChange === 'function');
function run(start, end, wrap) {
  state.start = start; state.end = end; state.wrap = wrap; state.errors = [];
  if (onChange) onChange();
  return state.errors.length > 0;
}
check('09:00-09:00 shows an inline error', run('09:00', '09:00', false));
check('09:00-09:00 with wrap shows an inline error', run('09:00', '09:00', true));
check('00:00-00:00 shows an inline error', run('00:00', '00:00', false));
check('the error says start and end cannot be the same', run('09:00', '09:00', false) && /same/.test(state.errors[0]));
check('09:00-17:00 shows no error', !run('09:00', '17:00', false));
check('00:00-24:00 shows no error', !run('00:00', '24:00', false));
check('18:00-02:00 with wrap shows no error', !run('18:00', '02:00', true));
check('18:00-02:00 without wrap still shows the start-after-end error', run('18:00', '02:00', false));

console.log(`time window harness: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
