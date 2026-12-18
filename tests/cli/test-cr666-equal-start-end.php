<?php
/**
 * Standalone CLI test (no WordPress, no PHPUnit needed):
 *   php tests/cli/test-cr666-equal-start-end.php
 *
 * CR666: the end time is exclusive, so a start time equal to the end time (with or
 * without "Wrap to Next Day") is an empty window that hides the button all day. It used
 * to save silently. The sanitizer now refuses it with an admin notice and keeps the
 * previously saved window (or all day, if there is no usable saved window).
 *
 * Exit code 0 = pass, 1 = fail.
 */

namespace {
    define('ABSPATH', '/tmp/');
    $GLOBALS['fbcn_now'] = '12:00';
    $GLOBALS['fbcn_pro'] = null;
    $GLOBALS['fbcn_errors'] = array();

    function __($text, $domain = 'default') { return $text; }
    function _e($text, $domain = 'default') { echo $text; }
    function add_action() {}
    function add_settings_error($setting, $code, $message) { $GLOBALS['fbcn_errors'][] = $code; }
    function sanitize_text_field($s) { return trim((string) $s); }
    function selected($a, $b) { if ((string) $a === (string) $b) { echo ' selected="selected"'; } }
    function checked($v) { if ($v) { echo ' checked="checked"'; } }
    function wp_date($format) { return $format === 'w' ? '3' : $GLOBALS['fbcn_now']; }
    function get_option($name, $default = false) {
        if ($name === 'fbcn_pro_settings' && $GLOBALS['fbcn_pro'] !== null) {
            return $GLOBALS['fbcn_pro'];
        }
        return $default;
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
    $settings = new \FBCallNow\Admin\Settings();
    $renderer = new \FBCallNow\Frontend\ButtonRenderer();
    $save = function ($input, $previous = null) use ($call, $settings) {
        $GLOBALS['fbcn_pro'] = $previous;
        $GLOBALS['fbcn_errors'] = array();
        return $call($settings, 'sanitize_time_window', $input);
    };
    $shows_sometime = function ($saved) use ($call, $renderer) {
        for ($h = 0; $h < 24; $h++) {
            $GLOBALS['fbcn_now'] = sprintf('%02d:30', $h);
            if ($call($renderer, 'is_visible_now', $saved)) {
                return true;
            }
        }
        return false;
    };

    // 1. 09:00-09:00, no saved window: refused with a notice, falls back to all day
    $saved = $save(array('start_time' => '09:00', 'end_time' => '09:00'));
    $check('09:00-09:00 shows an admin notice', in_array('empty_time_window', $GLOBALS['fbcn_errors'], true));
    $check('09:00-09:00 is not saved as an empty window', $saved['start_time'] !== $saved['end_time']);
    $check('09:00-09:00 with nothing saved falls back to all day', $saved['start_time'] === '00:00' && $saved['end_time'] === '24:00');
    $check('the saved result shows the button at some hour', $shows_sometime($saved));

    // 2. 09:00-09:00 with wrap: refused too, and the previous saved window is kept
    $prev = array('start_time' => '18:00', 'end_time' => '02:00', 'wrap_to_next_day' => true, 'days_visible' => array('friday'));
    $saved = $save(array('start_time' => '09:00', 'end_time' => '09:00', 'wrap_to_next_day' => '1'), $prev);
    $check('09:00-09:00 with wrap shows an admin notice', in_array('empty_time_window', $GLOBALS['fbcn_errors'], true));
    $check('09:00-09:00 with wrap keeps the saved 18:00-02:00 wrap window',
        $saved['start_time'] === '18:00' && $saved['end_time'] === '02:00' && $saved['wrap_to_next_day'] === true);

    // 3. 00:00-00:00 is refused as well
    $saved = $save(array('start_time' => '00:00', 'end_time' => '00:00'), array('start_time' => '08:00', 'end_time' => '17:00'));
    $check('00:00-00:00 shows an admin notice', in_array('empty_time_window', $GLOBALS['fbcn_errors'], true));
    $check('00:00-00:00 keeps the saved 08:00-17:00 window', $saved['start_time'] === '08:00' && $saved['end_time'] === '17:00' && $saved['wrap_to_next_day'] === false);

    // 4. an already-saved empty window is not kept as the fallback
    $saved = $save(array('start_time' => '10:00', 'end_time' => '10:00'), array('start_time' => '09:00', 'end_time' => '09:00'));
    $check('a saved empty window is replaced by all day', $saved['start_time'] === '00:00' && $saved['end_time'] === '24:00');

    // 5. valid windows still save without a notice (same day, all day, CR661 wrap window)
    foreach (array(
        array('start_time' => '09:00', 'end_time' => '17:00'),
        array('start_time' => '00:00', 'end_time' => '24:00'),
        array('start_time' => '18:00', 'end_time' => '02:00', 'wrap_to_next_day' => '1'),
    ) as $in) {
        $saved = $save($in);
        $label = $in['start_time'] . '-' . $in['end_time'] . (isset($in['wrap_to_next_day']) ? ' wrap' : '');
        $check("$label saves without a notice", $GLOBALS['fbcn_errors'] === array()
            && $saved['start_time'] === $in['start_time'] && $saved['end_time'] === $in['end_time']);
    }

    // 6. existing settings that already hold an equal window still load: the field renders
    $GLOBALS['fbcn_pro'] = array('start_time' => '09:00', 'end_time' => '09:00', 'wrap_to_next_day' => false);
    ob_start();
    $settings->time_window_field_callback();
    $html = ob_get_clean();
    $check('saved 09:00-09:00 settings still render in the Time Window field',
        (bool) preg_match('/id="start_time".*value="09:00"\s+selected="selected"/s', $html));

    exit($failures ? 1 : 0);
}
