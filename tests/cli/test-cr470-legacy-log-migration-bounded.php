<?php
/**
 * Standalone CLI test (no WordPress, no PHPUnit needed):
 *   php tests/cli/test-cr470-legacy-log-migration-bounded.php
 *
 * CR470: older versions wrote an uncapped uploads/fb-call-now.log, so a site that left debug
 * logging on can have one of hundreds of MB. The update's migration (Upgrade::maybe_upgrade on
 * plugins_loaded, every request until it finishes) read the whole file with file_get_contents,
 * which fatals past memory_limit, so the upgrade never finished and every page crashed. Even
 * when it fit, the private log grew by the whole legacy size with no cap.
 *
 * The migration must keep memory bounded, carry over only the newest MAX_BYTES of the old log
 * (whole lines), keep the private log within its cap, delete the old file and finish the upgrade.
 *
 * memory_limit is set to 32M and the legacy log is 48 MB. Exit code 0 = pass, 1 = fail
 * (a fatal on the pre-fix code also exits non-zero).
 */

namespace {
    define('ABSPATH', '/tmp/');
    define('FBCN_PRO_ACTIVE', true);
    $GLOBALS['uploads'] = sys_get_temp_dir() . '/fbcn-cr470-' . getmypid();
    @mkdir($GLOBALS['uploads'], 0777, true);
    $GLOBALS['fbcn_options'] = array(
        'fbcn_db_version'     => 1,
        'fbcn_pro_settings'   => array('debug_logging' => false, 'days_visible' => array('monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'), 'start_time' => '00:00', 'end_time' => '24:00'),
        'fbcn_basic_settings' => array('enable' => 1, 'phone_number' => '+1-555-123-4567'),
    );
    $GLOBALS['fbcn_actions'] = array();

    function __($text, $domain = 'default') { return $text; }
    function add_action($hook, $cb) { $GLOBALS['fbcn_actions'][$hook][] = $cb; }
    function add_filter() {}
    function register_activation_hook() {}
    function register_deactivation_hook() {}
    function load_plugin_textdomain() {}
    function plugin_dir_path($f) { return dirname($f) . '/'; }
    function plugin_dir_url($f) { return 'http://x/'; }
    function plugin_basename($f) { return basename(dirname($f)) . '/' . basename($f); }
    function wp_date($format) { return date($format); }
    function current_time($format) { return date($format); }
    function wp_upload_dir() { return array('basedir' => $GLOBALS['uploads'], 'baseurl' => 'http://x/wp-content/uploads'); }
    function trailingslashit($s) { return rtrim($s, '/') . '/'; }
    function wp_mkdir_p($d) { return is_dir($d) || mkdir($d, 0755, true); }
    function wp_generate_password($len = 12, $sp = true, $xsp = false) { return substr(str_repeat(bin2hex(random_bytes(32)), 2), 0, $len); }
    function get_option($name, $default = false) {
        return array_key_exists($name, $GLOBALS['fbcn_options']) ? $GLOBALS['fbcn_options'][$name] : $default;
    }
    function update_option($name, $value, $autoload = null) { $GLOBALS['fbcn_options'][$name] = $value; return true; }
    function add_menu_page() {}
    function add_submenu_page() {}
    function remove_submenu_page() {}

    require __DIR__ . '/../../fb-call-now.php';
    use FBCallNow\Core\Logger;

    $failures = 0;
    $check = function ($name, $ok, $detail = '') use (&$failures) {
        echo ($ok ? 'PASS: ' : 'FAIL: ') . $name . (!$ok && $detail !== '' ? "  [$detail]" : '') . "\n";
        $failures += $ok ? 0 : 1;
    };
    $log_dirs = function () { return glob($GLOBALS['uploads'] . '/fbcn-logs-*', GLOB_ONLYDIR) ?: array(); };
    $cleanup = function () use ($log_dirs) {
        foreach (array_merge($log_dirs(), array($GLOBALS['uploads'])) as $d) {
            foreach (glob("$d/{,.}[!.]*", GLOB_BRACE) ?: array() as $f) { if (is_file($f)) { unlink($f); } }
        }
        foreach ($log_dirs() as $d) { @rmdir($d); }
    };
    // Remove the temp files even if the migration fatals (pre-fix code).
    register_shutdown_function(function () use ($cleanup) { $cleanup(); @rmdir($GLOBALS['uploads']); });
    $guard = "<?php exit; ?>";

    // A 48 MB legacy log: numbered lines, newest last.
    $legacy = $GLOBALS['uploads'] . '/fb-call-now.log';
    $h = fopen($legacy, 'w');
    $pad = str_repeat('x', 200);
    $n = 0;
    while (ftell($h) < 48 * 1048576) {
        $chunk = '';
        for ($i = 0; $i < 1000; $i++, $n++) { $chunk .= "[2026-01-01 00:00:00] INFO: legacy line $n $pad\n"; }
        fwrite($h, $chunk);
    }
    fclose($h);
    $last = $n - 1;

    // The private log already holds most of a full log from the new version.
    $GLOBALS['fbcn_options']['fbcn_pro_settings']['debug_logging'] = true;
    for ($i = 0; $i < 3500; $i++) { Logger::info("current line $i $pad"); }
    $GLOBALS['fbcn_options']['fbcn_pro_settings']['debug_logging'] = false;

    ini_set('memory_limit', '32M');
    foreach ($GLOBALS['fbcn_actions']['plugins_loaded'] ?? array() as $cb) { call_user_func($cb); }
    $check('the upgrade finishes with a 48 MB legacy log under a 32M memory_limit', (int) get_option('fbcn_db_version') === \FBCallNow\Core\Upgrade::DB_VERSION);
    $check('the old public uploads/fb-call-now.log is deleted', !file_exists($legacy));
    $check('peak memory stayed well under the legacy size', memory_get_peak_usage() < 24 * 1048576, memory_get_peak_usage() . ' bytes');

    $dirs = $log_dirs();
    $dir = $dirs[0] ?? '/nonexistent';
    clearstatcache();
    $files = array_values(array_filter(glob("$dir/*.php") ?: array(), function ($f) { return basename($f) !== 'index.php'; }));
    $total = 0;
    foreach ($files as $f) { $total += filesize($f); }
    $check('the private log stays capped (current + one old file, under 2.1 MB total)', count($files) <= 2 && $total < 2.1 * 1048576, count($files) . ' files, ' . $total . ' bytes');
    $guards_ok = count($files) > 0;
    foreach ($files as $f) { if (strpos(file_get_contents($f), $guard) !== 0) { $guards_ok = false; } }
    $check('every private log file starts with the exit guard', $guards_ok);

    $GLOBALS['fbcn_options']['fbcn_pro_settings']['debug_logging'] = true;
    $tail = Logger::read_log(50000);
    $check('the newest legacy line was carried over', strpos($tail, "legacy line $last ") !== false);
    $check('the oldest legacy lines were dropped', strpos($tail, 'legacy line 0 ') === false);
    $bad = 0;
    foreach (explode("\n", trim($tail)) as $line) {
        if (strpos($line, 'legacy line') !== false && !preg_match('/^\[2026-01-01 00:00:00\] INFO: legacy line \d+ x{200}$/', $line)) { $bad++; }
    }
    $check('carried-over legacy lines are whole lines (no cut-off first line)', $bad === 0, "$bad partial line(s)");

    echo $failures ? "\n$failures check(s) failed\n" : "\nAll checks passed\n";
    exit($failures ? 1 : 0);
}
