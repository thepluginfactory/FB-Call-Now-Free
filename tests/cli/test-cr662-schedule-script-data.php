<?php
/**
 * Standalone CLI test (no WordPress, no PHPUnit needed):
 *   php tests/cli/test-cr662-schedule-script-data.php
 *
 * CR662: the day/time schedule was decided only in PHP, so full-page caching froze it.
 * The schedule (days, start/end minutes, site timezone and offset) is now passed to
 * frontend.js in fbcnSettings.schedule so the browser can re-check it on page load
 * (tests/js/test-cr662-cached-schedule.js covers the browser side).
 *
 * Exit code 0 = pass, 1 = fail.
 */

namespace {
    define('ABSPATH', '/tmp/');
    define('FBCN_VERSION', 'test');
    define('FBCN_PLUGIN_URL', 'http://example.com/wp-content/plugins/fb-call-now/');
    define('FBCN_PRO_ACTIVE', true);

    $GLOBALS['fbcn_now'] = '2026-12-18 23:00'; // a Friday, inside the window below
    $GLOBALS['fbcn_localized'] = array();
    $GLOBALS['fbcn_pro'] = array(
        'days_visible' => array(0 => 'monday', 2 => 'wednesday', 4 => 'friday'),
        'start_time' => '18:00',
        'end_time' => '02:00',
        'wrap_to_next_day' => true,
        'device_visibility' => array('desktop', 'mobile'),
    );

    function __($text, $domain = 'default') { return $text; }
    function add_action() {}
    function apply_filters($tag, $value) { return $value; }
    function wp_enqueue_style() {}
    function wp_enqueue_script() {}
    function wp_localize_script($handle, $name, $data) { $GLOBALS['fbcn_localized'][$handle][$name] = $data; }
    function wp_date($format) { return (new \DateTime($GLOBALS['fbcn_now']))->format($format); }
    function wp_timezone() { return new \DateTimeZone('America/New_York'); }
    function get_option($name, $default = false) {
        if ($name === 'fbcn_basic_settings') {
            return array_merge((array) $default, array('enable' => true, 'phone_number' => '+1-555-123-4567'));
        }
        if ($name === 'fbcn_pro_settings') {
            return array_merge((array) $default, $GLOBALS['fbcn_pro']);
        }
        return $default;
    }

    require __DIR__ . '/../../vendor/autoload.php';

    $failures = 0;
    $check = function ($name, $ok) use (&$failures) {
        echo ($ok ? 'PASS: ' : 'FAIL: ') . $name . "\n";
        $failures += $ok ? 0 : 1;
    };

    $renderer = new \FBCallNow\Frontend\ButtonRenderer();
    $renderer->enqueue_frontend_assets();

    $settings = $GLOBALS['fbcn_localized']['fbcn-frontend-script']['fbcnSettings'] ?? null;
    $check('fbcnSettings was localized', is_array($settings));
    $schedule = $settings['schedule'] ?? null;
    $check('fbcnSettings has a schedule', is_array($schedule));
    $schedule = (array) $schedule;

    $check('schedule days are the saved day keys, as a JSON list',
        ($schedule['days'] ?? null) === array('monday', 'wednesday', 'friday')
        && json_encode($schedule['days']) === '["monday","wednesday","friday"]');
    $check('schedule start is 18:00 in minutes', ($schedule['start'] ?? null) === 1080);
    $check('schedule end is 02:00 in minutes', ($schedule['end'] ?? null) === 120);
    $check('schedule timezone is the site timezone name', ($schedule['timezone'] ?? null) === 'America/New_York');
    $now_offset = (int) ((new \DateTimeZone('America/New_York'))->getOffset(new \DateTime('now')) / 60);
    $check('schedule offset is the site UTC offset in minutes', ($schedule['offset'] ?? null) === $now_offset);

    // Defaults: all days, 00:00-24:00 (CR278 end of day)
    $GLOBALS['fbcn_pro'] = array('days_visible' => 'corrupt', 'start_time' => '00:00', 'end_time' => '24:00');
    $GLOBALS['fbcn_localized'] = array();
    $renderer->enqueue_frontend_assets();
    $schedule = (array) ($GLOBALS['fbcn_localized']['fbcn-frontend-script']['fbcnSettings']['schedule'] ?? array());
    $check('a corrupt days setting is sent as all seven days',
        count($schedule['days'] ?? array()) === 7 && in_array('sunday', $schedule['days'] ?? array(), true));
    $check('24:00 is sent as 1440 minutes', ($schedule['end'] ?? null) === 1440);

    exit($failures ? 1 : 0);
}
