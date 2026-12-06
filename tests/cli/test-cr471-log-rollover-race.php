<?php
/**
 * Standalone CLI test (no WordPress, no PHPUnit needed):
 *   php tests/cli/test-cr471-log-rollover-race.php
 *
 * CR471: the size check and the rollover rename ran with no lock. Two requests arriving while
 * debug.php is near the cap both see it over the cap. Request A renames debug.php to
 * debug-old.php and writes a new debug.php (guard + one entry). Request B's rename then moves
 * A's near-empty file over debug-old.php, and the full 1 MB of earlier history is lost.
 *
 * The test replays that order for real: when this process (request B) reaches its rename, it
 * forks request A and gives it up to 1 second to write. Without a lock, A finishes inside that
 * second and B's rename then clobbers debug-old.php. With the lock, A waits until B is done,
 * sees the fresh small log and just appends.
 *
 * Needs the pcntl extension. Exit code 0 = pass, 1 = fail.
 */

namespace FBCallNow\Core {
    // Unqualified rename() in Logger resolves here first: hand it to the test's hook.
    function rename($from, $to) {
        return \cr471_rename_hook($from, $to);
    }
}

namespace {
    define('ABSPATH', '/tmp/');
    define('FBCN_PRO_ACTIVE', true);
    if (!function_exists('pcntl_fork')) {
        echo "FAIL: this test needs the pcntl extension\n";
        exit(1);
    }
    $GLOBALS['uploads'] = sys_get_temp_dir() . '/fbcn-cr471-' . getmypid();
    $GLOBALS['parent_pid'] = getmypid();
    @mkdir($GLOBALS['uploads'], 0777, true);
    $GLOBALS['fbcn_options'] = array(
        'fbcn_db_version'     => 1,
        'fbcn_pro_settings'   => array('debug_logging' => true, 'days_visible' => array('monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'), 'start_time' => '00:00', 'end_time' => '24:00'),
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

    // Request B pauses at its rename; request A (a forked process) logs meanwhile.
    $GLOBALS['race'] = false;
    $GLOBALS['child'] = 0;
    function cr471_rename_hook($from, $to) {
        if ($GLOBALS['race'] && getmypid() === $GLOBALS['parent_pid'] && !$GLOBALS['child']) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                $GLOBALS['race'] = false;
                \FBCallNow\Core\Logger::info('entry from request A ' . str_repeat('y', 400));
                exit(0);
            }
            $GLOBALS['child'] = $pid;
            $until = microtime(true) + 1.0;
            while (microtime(true) < $until && pcntl_waitpid($pid, $status, WNOHANG) === 0) {
                usleep(20000);
            }
        }
        return \rename($from, $to);
    }

    require __DIR__ . '/../../fb-call-now.php';
    use FBCallNow\Core\Logger;

    $failures = 0;
    $check = function ($name, $ok, $detail = '') use (&$failures) {
        echo ($ok ? 'PASS: ' : 'FAIL: ') . $name . (!$ok && $detail !== '' ? "  [$detail]" : '') . "\n";
        $failures += $ok ? 0 : 1;
    };
    register_shutdown_function(function () {
        if (getmypid() !== $GLOBALS['parent_pid']) {
            return;
        }
        foreach (glob($GLOBALS['uploads'] . '/fbcn-logs-*', GLOB_ONLYDIR) ?: array() as $d) {
            foreach (glob("$d/{,.}[!.]*", GLOB_BRACE) ?: array() as $f) { if (is_file($f)) { unlink($f); } }
            @rmdir($d);
        }
        @rmdir($GLOBALS['uploads']);
    });

    // Fill debug.php to just under the cap.
    $pad = str_repeat('x', 200);
    $i = 0;
    $log = Logger::get_log_file_path();
    do {
        Logger::info("history line $i $pad");
        $i++;
        clearstatcache(true, $log);
    } while (filesize($log) + 300 < Logger::MAX_BYTES);
    $history_size = filesize($log);

    // Request B's entry tips it over the cap; request A arrives during B's rollover.
    $GLOBALS['race'] = true;
    Logger::info("entry from request B $pad $pad");
    $GLOBALS['race'] = false;
    if ($GLOBALS['child']) {
        pcntl_waitpid($GLOBALS['child'], $status);
    }

    $old = dirname($log) . '/debug-old.php';
    clearstatcache();
    $old_text = file_exists($old) ? file_get_contents($old) : '';
    $cur_text = file_exists($log) ? file_get_contents($log) : '';
    $check('request A really ran', $GLOBALS['child'] > 0);
    $check('debug-old.php still holds the full earlier history', strlen($old_text) >= $history_size && strpos($old_text, 'history line 0 ') !== false, strlen($old_text) . " bytes, expected >= $history_size");
    $check('both new entries are in the current log', strpos($cur_text, 'entry from request A') !== false && strpos($cur_text, 'entry from request B') !== false);
    $check('the current log starts with the exit guard', strpos($cur_text, Logger::GUARD) === 0);
    $check('the current log is small (one rollover, not two)', strlen($cur_text) < 4096, strlen($cur_text) . ' bytes');

    echo $failures ? "\n$failures check(s) failed\n" : "\nAll checks passed\n";
    exit($failures ? 1 : 0);
}
