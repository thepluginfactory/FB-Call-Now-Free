<?php
/**
 * Standalone CLI test (no WordPress, no PHPUnit needed):
 *   php tests/cli/test-cr660-day-check-locale.php
 *
 * CR660: the day check compared the translated weekday name (wp_date('l'), e.g. 'Montag')
 * with the English day keys saved in days_visible, so on every non-English site the button
 * never showed. The check now uses the numeric weekday, which wp_date never translates.
 *
 * The wp_date stub formats a fixed site-local time and, like the real one, translates
 * weekday names into the site locale.
 *
 * Exit code 0 = pass, 1 = fail.
 */

namespace {
    define('ABSPATH', '/tmp/');
    $GLOBALS['fbcn_now'] = '2026-12-14 12:00'; // a Monday
    $GLOBALS['fbcn_locale'] = 'de_DE';

    function __($text, $domain = 'default') { return $text; }
    function add_action() {}
    function get_option($name, $default = false) { return $default; }
    function wp_date($format) {
        $out = (new \DateTime($GLOBALS['fbcn_now']))->format($format);
        $names = array(
            'de_DE' => array('Monday' => 'Montag', 'Tuesday' => 'Dienstag', 'Wednesday' => 'Mittwoch', 'Thursday' => 'Donnerstag', 'Friday' => 'Freitag', 'Saturday' => 'Samstag', 'Sunday' => 'Sonntag'),
            'fr_FR' => array('Monday' => 'lundi', 'Tuesday' => 'mardi', 'Wednesday' => 'mercredi', 'Thursday' => 'jeudi', 'Friday' => 'vendredi', 'Saturday' => 'samedi', 'Sunday' => 'dimanche'),
            'en_US' => array(),
        );
        return strtr($out, $names[$GLOBALS['fbcn_locale']]);
    }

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
    $all_days = \FBCallNow\Core\Defaults::get_pro_settings();
    $weekdays = array('days_visible' => array('monday', 'tuesday', 'wednesday', 'thursday', 'friday'));

    // 2026-12-14 is a Monday, 2026-12-20 a Sunday
    $dates = array('monday' => '2026-12-14 12:00', 'saturday' => '2026-12-19 12:00', 'sunday' => '2026-12-20 12:00');

    foreach (array('de_DE', 'fr_FR', 'en_US') as $locale) {
        $GLOBALS['fbcn_locale'] = $locale;

        $GLOBALS['fbcn_now'] = $dates['monday'];
        $check("$locale: all days allowed, Monday shows the button", $call($renderer, 'is_visible_today', $all_days) === true);
        $check("$locale: Mon-Fri allowed, Monday shows the button", $call($renderer, 'is_visible_today', $weekdays) === true);

        $GLOBALS['fbcn_now'] = $dates['sunday'];
        $check("$locale: all days allowed, Sunday shows the button", $call($renderer, 'is_visible_today', $all_days) === true);
        $check("$locale: Mon-Fri allowed, Sunday hides the button", $call($renderer, 'is_visible_today', $weekdays) === false);

        $GLOBALS['fbcn_now'] = $dates['saturday'];
        $check("$locale: Sunday only, Saturday hides the button",
            $call($renderer, 'is_visible_today', array('days_visible' => array('sunday'))) === false);
    }

    exit($failures ? 1 : 0);
}
