<?php
/**
 * Standalone CLI test (no WordPress, no PHPUnit needed):
 *   php tests/cli/test-cr277-invalid-phone-keeps-saved.php
 *
 * CR277: saving Basic Settings with a mistyped phone number (JS off or failed) stored ''
 * over the saved number, so the call button vanished from the live site. An invalid entry
 * must keep the previously saved number (and still show the error). Clearing the field on
 * purpose still saves an empty number.
 *
 * Exit code 0 = pass, 1 = fail.
 */

namespace {
    define('ABSPATH', '/tmp/');
    $GLOBALS['fbcn_options'] = array();
    $GLOBALS['fbcn_errors'] = array();

    function __($text, $domain = 'default') { return $text; }
    function add_action() {}
    function add_settings_error($setting, $code, $msg) { $GLOBALS['fbcn_errors'][] = $code; }
    function sanitize_text_field($s) { return trim((string) $s); }
    function sanitize_hex_color($c) { return preg_match('/^#[0-9a-fA-F]{6}$/', (string) $c) ? $c : null; }
    function absint($n) { return abs((int) $n); }
    function get_option($name, $default = false) {
        return array_key_exists($name, $GLOBALS['fbcn_options']) ? $GLOBALS['fbcn_options'][$name] : $default;
    }

    require __DIR__ . '/../../vendor/autoload.php';

    $failures = 0;
    $check = function ($name, $ok, $detail = '') use (&$failures) {
        echo ($ok ? 'PASS: ' : 'FAIL: ') . $name . (!$ok && $detail !== '' ? "  [$detail]" : '') . "\n";
        $failures += $ok ? 0 : 1;
    };

    $settings = (new \ReflectionClass('FBCallNow\Admin\Settings'))->newInstanceWithoutConstructor();
    $saved = '+1-555-123-4567';
    $GLOBALS['fbcn_options']['fbcn_basic_settings'] = array('enable' => true, 'phone_number' => $saved);

    foreach (array('+1-555-123-456', '(555) 123-4567') as $typo) {
        $GLOBALS['fbcn_errors'] = array();
        $out = $settings->sanitize_basic_settings(array('enable' => '1', 'horizontal_position' => 'right', 'phone_number' => $typo));
        $check("typo '$typo' keeps the saved number", $out['phone_number'] === $saved, $out['phone_number']);
        $check("typo '$typo' still shows the invalid-phone error", in_array('invalid_phone', $GLOBALS['fbcn_errors'], true));
    }

    $out = $settings->sanitize_basic_settings(array('enable' => '1', 'horizontal_position' => 'right', 'phone_number' => '+1-555-987-6543'));
    $check('a valid new number is saved', $out['phone_number'] === '+1-555-987-6543');

    $GLOBALS['fbcn_options'] = array();
    $out = $settings->sanitize_basic_settings(array('enable' => '1', 'horizontal_position' => 'right', 'phone_number' => 'abc'));
    $check('with nothing saved yet, a typo saves an empty number', $out['phone_number'] === '');

    $GLOBALS['fbcn_options']['fbcn_basic_settings'] = array('phone_number' => $saved);
    $out = $settings->sanitize_basic_settings(array('enable' => '1', 'horizontal_position' => 'right', 'phone_number' => ''));
    $check('clearing the field on purpose saves an empty number', $out['phone_number'] === '');

    exit($failures ? 1 : 0);
}
