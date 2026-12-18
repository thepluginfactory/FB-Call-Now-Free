<?php
/**
 * Standalone CLI test (no WordPress, no PHPUnit needed):
 *   php tests/cli/test-cr661-wrap-window-day.php
 *
 * CR661: with a window that runs past midnight (e.g. Mon-Fri 18:00-02:00, Wrap to Next Day),
 * the hours after midnight were checked against today's day. Friday night's window was cut off
 * at midnight (Saturday not allowed) and Sunday night's window appeared at 00:00-02:00 Monday.
 * The hours after midnight now belong to the day the window started.
 *
 * Exit code 0 = pass, 1 = fail.
 */

namespace {
    define('ABSPATH', '/tmp/');
    $GLOBALS['fbcn_now'] = '2026-12-14 12:00';

    function __($text, $domain = 'default') { return $text; }
    function add_action() {}
    function get_option($name, $default = false) { return $default; }
    function wp_date($format) { return (new \DateTime($GLOBALS['fbcn_now']))->format($format); }

    require __DIR__ . '/../../vendor/autoload.php';

    $failures = 0;
    $check = function ($name, $ok) use (&$failures) {
        echo ($ok ? 'PASS: ' : 'FAIL: ') . $name . "\n";
        $failures += $ok ? 0 : 1;
    };
    $call = function ($obj, $method, ...$args) {
        $m = new \ReflectionMethod($obj, $method);
        if (PHP_VERSION_ID < 80100) {
            $m->setAccessible(true);
        }
        return $m->invoke($obj, ...$args);
    };
    $renderer = new \FBCallNow\Frontend\ButtonRenderer();
    $shows = function ($settings, $when) use ($renderer, $call) {
        $GLOBALS['fbcn_now'] = $when;
        return $call($renderer, 'is_visible_today', $settings) && $call($renderer, 'is_visible_now', $settings);
    };

    $weekdays = array('monday', 'tuesday', 'wednesday', 'thursday', 'friday');
    $late = array('days_visible' => $weekdays, 'start_time' => '18:00', 'end_time' => '02:00', 'wrap_to_next_day' => true);

    // 2026-12-14 Mon, 12-18 Fri, 12-19 Sat, 12-20 Sun, 12-21 Mon
    $check('Mon-Fri 18-02: Friday 23:00 shows', $shows($late, '2026-12-18 23:00') === true);
    $check('Mon-Fri 18-02: Saturday 01:00 (end of Friday night) shows', $shows($late, '2026-12-19 01:00') === true);
    $check('Mon-Fri 18-02: Saturday 02:00 hides', $shows($late, '2026-12-19 02:00') === false);
    $check('Mon-Fri 18-02: Saturday 20:00 hides', $shows($late, '2026-12-19 20:00') === false);
    $check('Mon-Fri 18-02: Monday 01:00 (end of Sunday night) hides', $shows($late, '2026-12-21 01:00') === false);
    $check('Mon-Fri 18-02: Monday 20:00 shows', $shows($late, '2026-12-21 20:00') === true);
    $check('Mon-Fri 18-02: Tuesday 01:00 (end of Monday night) shows', $shows($late, '2026-12-15 01:00') === true);

    // Sunday only, 22:00-03:00: Monday 01:00 is Sunday night; Sunday 01:00 is Saturday night
    $sun = array('days_visible' => array('sunday'), 'start_time' => '22:00', 'end_time' => '03:00', 'wrap_to_next_day' => true);
    $check('Sun 22-03: Monday 01:00 shows', $shows($sun, '2026-12-21 01:00') === true);
    $check('Sun 22-03: Sunday 01:00 hides', $shows($sun, '2026-12-20 01:00') === false);
    $check('Sun 22-03: Sunday 23:00 shows', $shows($sun, '2026-12-20 23:00') === true);

    // Windows that don't cross midnight still use today's day
    $day = array('days_visible' => array('monday'), 'start_time' => '00:00', 'end_time' => '24:00');
    $check('Mon 00-24: Monday 01:00 shows', $shows($day, '2026-12-14 01:00') === true);
    $check('Mon 00-24: Tuesday 01:00 hides', $shows($day, '2026-12-15 01:00') === false);
    $check('Mon all day, no times saved: Monday 00:30 shows',
        $shows(array('days_visible' => array('monday')), '2026-12-14 00:30') === true);

    exit($failures ? 1 : 0);
}
