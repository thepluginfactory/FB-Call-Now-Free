<?php
/**
 * Standalone CLI test (no WordPress, no PHPUnit needed):
 *   php tests/cli/test-pro-built-in.php
 *
 * One plugin, not Free + Pro (John 2026-12-01). The live sites ran 3.0.1, where the
 * schedule (days + hours) and device choices were built in. 4.x moved them behind
 * FBCN_PRO_ACTIVE, defined only by the separate FB Call Now Pro add-on, so the update
 * alone would have shown the button at all hours and on weekends. The plugin must:
 *   - switch the Pro features on by itself, with no add-on installed;
 *   - so a Mon-Fri 08:00-19:00 schedule hides the button on Saturday and after 19:00;
 *   - keep the 3.0.1 button look (stylesheet), so nothing changes on screen.
 *
 * Loads the real fb-call-now.php against stubs. Exit code 0 = pass, 1 = fail.
 */

namespace {
    define('ABSPATH', '/tmp/');
    // Deliberately NOT defining FBCN_PRO_ACTIVE: no Pro add-on is installed.
    $GLOBALS['uploads'] = sys_get_temp_dir() . '/fbcn-probuiltin-' . getmypid();
    @mkdir($GLOBALS['uploads'], 0777, true);
    $GLOBALS['fbcn_day'] = 'Tuesday';
    $GLOBALS['fbcn_time'] = '10:00';
    $GLOBALS['fbcn_options'] = array(
        'fbcn_db_version'     => 1,
        'fbcn_pro_settings'   => array('days_visible' => array('monday', 'tuesday', 'wednesday', 'thursday', 'friday'), 'start_time' => '08:00', 'end_time' => '19:00', 'wrap_to_next_day' => false, 'device_visibility' => array('desktop', 'tablet', 'mobile'), 'debug_logging' => 0),
        'fbcn_basic_settings' => array('enable' => true, 'button_text' => 'Call', 'phone_number' => '+1-863-397-3646'),
    );

    function __($text, $domain = 'default') { return $text; }
    function add_action() {}
    function add_filter() {}
    function register_activation_hook() {}
    function register_deactivation_hook() {}
    function load_plugin_textdomain() {}
    function plugin_dir_path($f) { return dirname($f) . '/'; }
    function plugin_dir_url($f) { return 'http://x/'; }
    function plugin_basename($f) { return basename(dirname($f)) . '/' . basename($f); }
    function wp_date($format) {
        if ($format === 'l') {
            return $GLOBALS['fbcn_day'];
        }
        if ($format === 'w') { // numeric weekday, used by the day check since CR660
            return (string) array_search($GLOBALS['fbcn_day'], array('Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'), true);
        }
        return $GLOBALS['fbcn_time'];
    }
    function current_time($format) { return date($format); }
    function wp_upload_dir() { return array('basedir' => $GLOBALS['uploads'], 'baseurl' => 'http://x/wp-content/uploads'); }
    function trailingslashit($s) { return rtrim($s, '/') . '/'; }
    function wp_mkdir_p($d) { return is_dir($d) || mkdir($d, 0755, true); }
    function get_option($name, $default = false) {
        return array_key_exists($name, $GLOBALS['fbcn_options']) ? $GLOBALS['fbcn_options'][$name] : $default;
    }
    function update_option($name, $value, $autoload = null) { $GLOBALS['fbcn_options'][$name] = $value; return true; }

    require __DIR__ . '/../../fb-call-now.php';

    $failures = 0;
    $check = function ($name, $ok) use (&$failures) {
        echo ($ok ? 'PASS: ' : 'FAIL: ') . $name . "\n";
        $failures += $ok ? 0 : 1;
    };
    $shows = function ($day, $time) {
        $GLOBALS['fbcn_day'] = $day;
        $GLOBALS['fbcn_time'] = $time;
        $r = new \FBCallNow\Frontend\ButtonRenderer();
        $m = new \ReflectionMethod($r, 'should_display_button');
        if (PHP_VERSION_ID < 80100) { $m->setAccessible(true); }
        return $m->invoke($r);
    };

    $check('Pro features are on with no add-on installed', defined('FBCN_PRO_ACTIVE') && FBCN_PRO_ACTIVE === true);
    $check('Mon-Fri 08-19 shows the button Tuesday 10:00', $shows('Tuesday', '10:00') === true);
    $check('Mon-Fri 08-19 hides the button Saturday 10:00', $shows('Saturday', '10:00') === false);
    $check('Mon-Fri 08-19 hides the button Sunday 12:00', $shows('Sunday', '12:00') === false);
    $check('Mon-Fri 08-19 hides the button Tuesday 19:30', $shows('Tuesday', '19:30') === false);
    $check('Mon-Fri 08-19 hides the button Tuesday 07:59', $shows('Tuesday', '07:59') === false);

    // The 3.0.1 look: pill shape, 20px text, the expanding/contracting transitions.
    $css = file_get_contents(__DIR__ . '/../../assets/css/frontend.css');
    preg_match('/\.fbcn-call-button\s*\{([^}]*)\}/', $css, $base);
    $base = $base[1] ?? '';
    $check('button keeps the 3.0.1 pill shape (border-radius 50px)', strpos($base, 'border-radius: 50px') !== false);
    $check('button keeps the 3.0.1 20px text', strpos($base, 'font-size: 20px') !== false);
    $check('button keeps the 3.0.1 padding 12px 20px', strpos($base, 'padding: 12px 20px') !== false);

    foreach (glob($GLOBALS['uploads'] . '/{,*/}{,.}[!.]*', GLOB_BRACE) ?: array() as $f) { if (is_file($f)) { unlink($f); } }
    exit($failures ? 1 : 0);
}
