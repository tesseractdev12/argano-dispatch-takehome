<?php

/**
 * tests/render_page.php — render a public/*.php page through its real entry
 * contract (superglobals + include) in a throwaway child process, so the suite
 * can assert on the HTML a recipient or staff member would actually receive.
 *
 * The page is simply require()d: its own __DIR__-relative requires resolve, and
 * any header()/http_response_code()/exit() calls affect this child only — never
 * the test runner. A shutdown hook appends the final HTTP status so callers can
 * assert on it even though pages exit() before returning.
 *
 * Usage:  php render_page.php <page-path> '<json-request>'
 *   json = {"method":"GET"|"POST","get":{...},"post":{...},"host":"..."}
 * Output: <rendered html> then a trailing line "__STATUS__:<code>".
 */

$page = (string) ($argv[1] ?? '');
$req  = json_decode((string) ($argv[2] ?? '{}'), true) ?: [];

$_GET  = is_array($req['get']  ?? null) ? $req['get']  : [];
$_POST = is_array($req['post'] ?? null) ? $req['post'] : [];
$_SERVER['REQUEST_METHOD'] = (string) ($req['method'] ?? 'GET');
$_SERVER['HTTP_HOST']      = (string) ($req['host'] ?? 'localhost:8000');

register_shutdown_function(function () {
    $code = http_response_code();
    echo "\n__STATUS__:" . ($code === false ? 200 : $code);
});

require $page;
