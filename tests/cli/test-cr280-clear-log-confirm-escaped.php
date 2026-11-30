<?php
/**
 * Standalone CLI test (no WordPress, no PHPUnit needed):
 *   php tests/cli/test-cr280-clear-log-confirm-escaped.php
 *
 * CR280: the Clear Log button printed the translated confirm text unescaped into a
 * single-quoted JS string in onclick. A translation with an apostrophe (French
 * "l'historique") broke the handler, so the log cleared with no confirm. The text must be
 * JS-escaped and attribute-escaped.
 *
 * Exit code 0 = pass, 1 = fail.
 */

namespace {
    define('ABSPATH', '/tmp/');
    $GLOBALS['uploads'] = sys_get_temp_dir() . '/fbcn-cr280-' . getmypid();

    // A French-style translation with apostrophes and a double quote
    $GLOBALS['fbcn_tr'] = array(
        'Are you sure you want to clear the debug log?' => "Voulez-vous vraiment effacer l'historique \"debug\" ?",
        'Copied!' => "Copi\u{e9} \"ok\"",
    );
    function __($text, $domain = 'default') { return $GLOBALS['fbcn_tr'][$text] ?? $text; }
    function _e($text, $domain = 'default') { echo __($text, $domain); }
    function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
    function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
    function esc_html_e($t, $d = 'default') { echo esc_html(__($t, $d)); }
    function esc_attr_e($t, $d = 'default') { echo esc_attr(__($t, $d)); }
    function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); }
    function esc_attr__($t, $d = 'default') { return esc_attr(__($t, $d)); }
    // Same as WordPress: HTML-encode quotes/&/<>, then backslash-escape single quotes
    function esc_js($s) {
        $s = htmlspecialchars((string) $s, ENT_COMPAT);
        $s = str_replace("\r", '', $s);
        $s = str_replace("\n", '\\n', $s);
        return str_replace("'", "\\'", $s);
    }
    function add_action() {}
    function get_admin_page_title() { return 'Debug Log'; }
    function admin_url($p = '') { return 'http://x/wp-admin/' . $p; }
    function wp_nonce_field() {}
    function current_time($f) { return date($f); }
    function wp_upload_dir() { return array('basedir' => $GLOBALS['uploads']); }
    function trailingslashit($s) { return rtrim($s, '/') . '/'; }
    function get_option($name, $default = false) { return $name === 'fbcn_log_dir_key' ? str_repeat('a', 32) : $default; }
    function update_option() { return true; }

    require __DIR__ . '/../../vendor/autoload.php';

    $failures = 0;
    $check = function ($name, $ok, $detail = '') use (&$failures) {
        echo ($ok ? 'PASS: ' : 'FAIL: ') . $name . (!$ok && $detail !== '' ? "  [$detail]" : '') . "\n";
        $failures += $ok ? 0 : 1;
    };

    $page = (new \ReflectionClass('FBCallNow\Admin\DebugLog'))->newInstanceWithoutConstructor();
    ob_start();
    $page->debug_log_page();
    $html = ob_get_clean();

    // Parse the page the way a browser would and read the Clear Log button's onclick
    $dom = new \DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
    $xp = new \DOMXPath($dom);
    $btn = $xp->query('//form[input[@name="action" and @value="fbcn_clear_log"]]//button')->item(0);
    $onclick = $btn ? $btn->getAttribute('onclick') : '';

    // Must be exactly: return confirm('<one well-formed single-quoted JS string>');
    $ok = (bool) preg_match("/^return confirm\\('((?:[^'\\\\\\n]|\\\\.)*)'\\);$/", $onclick, $m);
    $check('Clear Log onclick is one well-formed confirm() call with a translated apostrophe', $ok, $onclick);
    $check('the confirm text still carries the translation', $ok && strpos($m[1], 'historique') !== false, $onclick);

    $copy = $xp->query('//button[@data-copied-text]')->item(0);
    $check('Copy Log data-copied-text survives a translated double quote',
        $copy && $copy->getAttribute('data-copied-text') === __('Copied!'), $copy ? $copy->getAttribute('data-copied-text') : 'missing');

    @rmdir($GLOBALS['uploads']);
    exit($failures ? 1 : 0);
}
