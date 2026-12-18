<?php
/**
 * Standalone CLI test (no WordPress, no PHPUnit needed):
 *   php tests/cli/test-cr665-uninstall-like-escaped.php
 *
 * CR665: uninstall deleted options with LIKE 'fbcn_%'. In LIKE '_' matches any one character,
 * so another plugin's 'fbcnx_settings' was deleted too. The prefix is now escaped with
 * $wpdb->esc_like.
 *
 * Runs the real uninstall.php against stubs: a fake $wpdb records the SQL, and a small LIKE
 * matcher (MySQL rules, backslash escape) decides which option names that SQL would delete.
 * Nothing outside a temp dir is touched.
 *
 * Exit code 0 = pass, 1 = fail.
 */

namespace {
    define('ABSPATH', '/tmp/');
    define('WP_UNINSTALL_PLUGIN', 'fb-call-now/fb-call-now.php');

    $GLOBALS['fbcn_tmp'] = sys_get_temp_dir() . '/fbcn-cr665-' . getmypid();
    @mkdir($GLOBALS['fbcn_tmp'], 0755, true);

    function get_option($name, $default = false) {
        return $name === 'fbcn_basic_settings' ? array('delete_data_on_uninstall' => true) : $default;
    }
    function plugin_dir_path($f) { return $GLOBALS['fbcn_tmp'] . '/no-plugin/'; } // no vendor: no logging
    function delete_option($n) {}
    function delete_transient($n) {}
    function delete_metadata() {}
    function delete_site_option($n) {}
    function wp_upload_dir() { return array('basedir' => $GLOBALS['fbcn_tmp']); }
    function trailingslashit($s) { return rtrim($s, '/') . '/'; }
    function wp_cache_delete() {}
    function wp_cache_flush() {}
    function wp_clear_scheduled_hook($h) {}
    function is_multisite() { return false; }

    class Fake_WPDB {
        public $options = 'wp_options';
        public $queries = array();
        public function esc_like($text) { return addcslashes($text, '_%\\'); }
        public function prepare($query, ...$args) {
            $i = 0;
            return preg_replace_callback('/%s/', function () use (&$i, $args) {
                return "'" . addslashes((string) $args[$i++]) . "'";
            }, $query);
        }
        public function query($sql) { $this->queries[] = $sql; return 0; }
        public function get_col($sql) { return array(); }
    }
    $GLOBALS['wpdb'] = new Fake_WPDB();

    /** Would MySQL's "option_name LIKE '<literal>'" match $name? (default '\' escape) */
    function like_matches($sql_literal, $name) {
        $pattern = stripslashes($sql_literal); // undo the string-literal escaping
        $re = '';
        for ($i = 0, $n = strlen($pattern); $i < $n; $i++) {
            $c = $pattern[$i];
            if ($c === '\\' && $i + 1 < $n) {
                $re .= preg_quote($pattern[++$i], '/');
            } elseif ($c === '%') {
                $re .= '.*';
            } elseif ($c === '_') {
                $re .= '.';
            } else {
                $re .= preg_quote($c, '/');
            }
        }
        return (bool) preg_match('/^' . $re . '$/s', $name);
    }

    require __DIR__ . '/../../uninstall.php';

    $failures = 0;
    $check = function ($name, $ok) use (&$failures) {
        echo ($ok ? 'PASS: ' : 'FAIL: ') . $name . "\n";
        $failures += $ok ? 0 : 1;
    };

    $like = null;
    foreach ($GLOBALS['wpdb']->queries as $sql) {
        if (preg_match("/option_name LIKE '((?:[^'\\\\]|\\\\.)*)'/", $sql, $m)) {
            $like = $m[1];
        }
    }
    $check('uninstall ran a DELETE ... LIKE on the options table', $like !== null);
    if ($like !== null) {
        foreach (array('fbcn_basic_settings', 'fbcn_pro_settings', 'fbcn_log_dir_key', 'fbcn_db_version') as $own) {
            $check("deletes this plugin's option $own", like_matches($like, $own));
        }
        foreach (array('fbcnx_settings', 'fbcn2_options', 'fbcn-other', 'fbcnZ') as $other) {
            $check("leaves another plugin's option $other alone", !like_matches($like, $other));
        }
    }

    @rmdir($GLOBALS['fbcn_tmp']);
    exit($failures ? 1 : 0);
}
