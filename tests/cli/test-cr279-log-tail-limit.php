<?php
/**
 * Standalone CLI test (no WordPress, no PHPUnit needed):
 *   php tests/cli/test-cr279-log-tail-limit.php
 *
 * CR279: Logger::tail() read the file's trailing newline as an empty line, which counted
 * toward the line limit (asking for 200 lines gave 199 entries plus a blank). It must also
 * keep the very first byte of the file (the leading '[' of the first entry).
 *
 * Exit code 0 = pass, 1 = fail.
 */

namespace {
    define('ABSPATH', '/tmp/');

    require __DIR__ . '/../../vendor/autoload.php';

    $failures = 0;
    $check = function ($name, $ok, $detail = '') use (&$failures) {
        echo ($ok ? 'PASS: ' : 'FAIL: ') . $name . (!$ok && $detail !== '' ? "  [$detail]" : '') . "\n";
        $failures += $ok ? 0 : 1;
    };
    $tail = function ($file, $n) {
        $m = new \ReflectionMethod('FBCallNow\Core\Logger', 'tail');
        if (PHP_VERSION_ID < 80100) {
            $m->setAccessible(true);
        }
        return $m->invoke(null, $file, $n);
    };

    $file = tempnam(sys_get_temp_dir(), 'fbcn-cr279-');
    $entries = array();
    for ($i = 1; $i <= 5; $i++) {
        $entries[] = "[2026-11-17 10:00:0$i] INFO: entry $i";
    }
    file_put_contents($file, implode("\n", $entries) . "\n");

    $out = $tail($file, 3);
    $check('asking for 3 lines gives the last 3 entries', $out === implode("\n", array_slice($entries, 2)), json_encode($out));

    $out = $tail($file, 5);
    $check('asking for 5 lines gives all 5 entries', $out === implode("\n", $entries), json_encode($out));

    $out = $tail($file, 200);
    $check('the whole file keeps its first byte', strpos($out, '[2026-11-17 10:00:01] INFO: entry 1') === 0, json_encode($out));

    file_put_contents($file, implode("\n", $entries));
    $out = $tail($file, 2);
    $check('a file without a trailing newline still gives the last 2 entries', $out === implode("\n", array_slice($entries, 3)), json_encode($out));

    file_put_contents($file, '');
    $check('an empty file gives an empty string', $tail($file, 200) === '');

    unlink($file);
    exit($failures ? 1 : 0);
}
