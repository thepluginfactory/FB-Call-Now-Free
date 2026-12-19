/**
 * CR662: with full-page caching, a page cached inside the day/time window kept the button
 * after hours and on disabled days, because the schedule was only checked in PHP.
 * frontend.js now re-checks fbcnSettings.schedule on page load (site timezone) and removes
 * the button outside the window, with the same rules as the PHP check (CR660, CR661, CR278).
 *
 * Usage: node tests/js/test-cr662-cached-schedule.js [path/to/frontend.js]
 *
 * Runs frontend.js in a vm with a small jQuery stand-in and a fixed clock, fires the ready
 * handler and records whether the button was removed.
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const file = process.argv[2] || path.join(__dirname, '..', '..', 'assets', 'js', 'frontend.js');
const src = fs.readFileSync(file, 'utf8');

function load(schedule, isoUtc) {
  const state = { removed: false, ready: null };
  function stub(selector) {
    let p;
    const s = {
      length: selector === '.fbcn-call-button' && !state.removed ? 1 : 0,
      ready(fn) { state.ready = fn; return p; },
      remove() { if (selector === '.fbcn-call-button') state.removed = true; return p; },
      find(sel) { return stub(sel); },
      attr() { return ''; }, hasClass() { return false; }, is() { return true; }, data() { return undefined; },
      text() { return ''; }, scrollTop() { return 0; }, width() { return 1280; }, outerWidth() { return 100; },
    };
    p = new Proxy(s, { get: (t, k) => (k in t ? t[k] : () => p) });
    return p;
  }
  const $ = (sel) => stub(typeof sel === 'string' ? sel : 'document');
  const fixed = Date.parse(isoUtc);
  class FixedDate extends Date {
    constructor(...a) { if (a.length) super(...a); else super(fixed); }
    static now() { return fixed; }
  }
  const settings = { buttonColor: '#007cba', textColor: '#ffffff', horizontalPosition: 'right', deviceVisibility: ['desktop'] };
  if (schedule) settings.schedule = schedule;
  const ctx = {
    jQuery: $, Date: FixedDate, Intl, console, setTimeout() {}, clearTimeout() {},
    navigator: { userAgent: 'Mozilla/5.0 (Macintosh)' }, document: {},
    fbcnSettings: settings,
  };
  ctx.window = Object.assign({ getComputedStyle: () => ({ getPropertyValue: () => '' }) }, {});
  vm.createContext(ctx);
  vm.runInContext(src, ctx);
  if (state.ready) state.ready();
  return state.ready ? !state.removed : null; // true = button kept
}

let pass = 0, fail = 0;
function check(label, cond) { if (cond) pass++; else { fail++; console.log('  x ' + label); } }

const NY = 'America/New_York'; // December: UTC-5
const weekdays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'];
const office = { days: weekdays, start: 540, end: 1020, timezone: NY, offset: -300 };
// 2026-12-16 is a Wednesday, 12-19 Saturday, 12-21 Monday

check('no schedule (Free settings / older cache): button kept', load(null, '2026-12-16T23:00:00Z') === true);
check('Mon-Fri 9-17: Wednesday 12:00 site time keeps the button', load(office, '2026-12-16T17:00:00Z') === true);
check('Mon-Fri 9-17: Wednesday 18:00 site time removes the button', load(office, '2026-12-16T23:00:00Z') === false);
check('Mon-Fri 9-17: Wednesday 17:00 site time removes it (end exclusive)', load(office, '2026-12-16T22:00:00Z') === false);
check('Mon-Fri 9-17: Wednesday 08:59 site time removes it', load(office, '2026-12-16T13:59:00Z') === false);
check('Mon-Fri 9-17: Saturday 12:00 site time removes it', load(office, '2026-12-19T17:00:00Z') === false);

// The site timezone decides, not the visitor's or UTC: 03:00Z Wed is 12:00 Wed in Tokyo, 22:00 Tue in New York
check('site timezone Tokyo: Wednesday 12:00 JST keeps the button',
  load(Object.assign({}, office, { timezone: 'Asia/Tokyo', offset: 540 }), '2026-12-16T03:00:00Z') === true);
check('site timezone New York: the same instant (Tue 22:00) removes it', load(office, '2026-12-16T03:00:00Z') === false);

// Unknown timezone name in the browser: fall back to the offset
const badTz = Object.assign({}, office, { timezone: 'Nowhere/Zone' });
check('unknown timezone name, offset fallback: Wednesday 12:00 keeps it', load(badTz, '2026-12-16T17:00:00Z') === true);
check('unknown timezone name, offset fallback: Wednesday 18:00 removes it', load(badTz, '2026-12-16T23:00:00Z') === false);

// CR661: hours after midnight belong to the day a wrapping window started
const late = { days: weekdays, start: 1080, end: 120, timezone: NY, offset: -300 };
check('Mon-Fri 18-02: Saturday 01:00 (Friday night) keeps it', load(late, '2026-12-19T06:00:00Z') === true);
check('Mon-Fri 18-02: Monday 01:00 (Sunday night) removes it', load(late, '2026-12-21T06:00:00Z') === false);
check('Mon-Fri 18-02: Saturday 02:00 removes it', load(late, '2026-12-19T07:00:00Z') === false);

// CR278: 24:00 is end of day; all days, all day keeps the button at 23:59 Sunday
const always = { days: ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'], start: 0, end: 1440, timezone: NY, offset: -300 };
check('all days 00:00-24:00: Sunday 23:59 keeps it', load(always, '2026-12-21T04:59:00Z') === true);

// days sent as an object (non-sequential PHP keys) still work
check('days as an object: Wednesday 12:00 keeps it',
  load(Object.assign({}, office, { days: { 0: 'monday', 2: 'wednesday' } }), '2026-12-16T17:00:00Z') === true);

console.log(`cached schedule harness: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
