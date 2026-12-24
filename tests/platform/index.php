<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

/**
 * A small LTI 1.3 platform for tests. It keeps what it receives in /state, where the tests read it.
 */

declare(strict_types=1);

// Every LimeSurvey container has its own state, so that test runs can be parallel.
$dir = '/state/' . preg_replace('/[^0-9a-f]/', '-', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '') . '_';
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = (string) file_get_contents('php://input');
$read = static fn (string $name, mixed $default = []): mixed => is_file($dir . $name) ? json_decode((string) file_get_contents($dir . $name), true) : $default;
$write = static fn (string $name, mixed $value) => file_put_contents($dir . $name, json_encode($value), LOCK_EX);
$json = static function (mixed $data, int $status = 200, string $type = 'application/json'): never {
    http_response_code($status);
    header('Content-Type: ' . $type);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
};
$config = $read('config.json');
$log = static function () use ($dir, $path, $body): void {
    $entry = ['method' => $_SERVER['REQUEST_METHOD'], 'uri' => $_SERVER['REQUEST_URI'], 'path' => $path, 'body' => $body,
        'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? '', 'type' => $_SERVER['CONTENT_TYPE'] ?? '', 'time' => microtime(true)];
    file_put_contents($dir . 'log.jsonl', json_encode($entry) . "\n", FILE_APPEND | LOCK_EX);
};
if ($path === '/control/config') {
    $write('config.json', json_decode($body, true) + $config);
    $json(['ok' => true]);
}
if ($path === '/control/reset') {
    array_map('unlink', glob($dir . '*') ?: []);
    $json(['ok' => true]);
}
if ($path === '/control/log') {
    $lines = is_file($dir . 'log.jsonl') ? file($dir . 'log.jsonl', FILE_IGNORE_NEW_LINES) : [];
    $json(array_map(static fn (string $line) => json_decode($line, true), $lines ?: []));
}
$log();
if (isset($config['down']) && $config['down'] && str_starts_with($path, '/api')) {
    $json(['error' => 'maintenance'], 503);
}
if ($path === '/jwks') {
    $json(['keys' => $config['jwks'] ?? []]);
}
if ($path === '/redirect') {
    header('Location: http://169.254.169.254/latest/meta-data/', true, 302);
    exit;
}
if ($path === '/token') {
    parse_str($body, $form);
    if (($form['grant_type'] ?? '') !== 'client_credentials' || substr_count($form['client_assertion'] ?? '', '.') !== 2) {
        $json(['error' => 'invalid_request'], 400);
    }
    $json(['access_token' => 'token-' . md5((string) $form['scope']), 'token_type' => 'Bearer', 'expires_in' => 3600, 'scope' => $form['scope']]);
}
if ($path === '/openid-configuration') {
    $json([
        'issuer' => $config['dynamic_issuer'] ?? 'https://platform.test/dynamic', 'authorization_endpoint' => 'https://platform.test/auth', 'token_endpoint' => 'https://platform.test/token',
        'jwks_uri' => 'https://platform.test/jwks', 'registration_endpoint' => 'https://platform.test/register',
        'scopes_supported' => ['openid', 'https://purl.imsglobal.org/spec/lti-ags/scope/score'],
        'https://purl.imsglobal.org/spec/lti-platform-configuration' => ['product_family_code' => 'test', 'messages_supported' => [['type' => 'LtiResourceLinkRequest'], ['type' => 'LtiDeepLinkingRequest']]],
    ]);
}
if ($path === '/register') {
    $json(json_decode($body, true) + ['client_id' => 'dynamic-client-' . random_int(1, PHP_INT_MAX)], 201);
}
if (!str_starts_with($_SERVER['HTTP_AUTHORIZATION'] ?? '', 'Bearer token-') && str_starts_with($path, '/api')) {
    $json(['error' => 'unauthorized'], 401);
}
if ($path === '/api/members') {
    if (isset($config['reject_rlid'], $_GET['rlid']) && $config['reject_rlid']) {
        $json(['error' => 'rlid'], 400);
    }
    $members = $config['members'] ?? [];
    $page = (int) ($_GET['page'] ?? 1);
    if ($page * 2 < count($members)) {
        header('Link: <https://platform.test/api/members?page=' . ($page + 1) . '>; rel="next"');
    }
    if (isset($config['evil_next'])) {
        header('Link: <' . $config['evil_next'] . '>; rel="next"');
    }
    $json(['id' => 'x', 'members' => array_slice($members, ($page - 1) * 2, 2)], 200, 'application/vnd.ims.lti-nrps.v2.membershipcontainer+json');
}
if ($path === '/api/groups') {
    $json(['groups' => [['id' => 'g1', 'name' => 'Group One']]]);
}
if ($path === '/api/lineitems') {
    $items = $read('items.json');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $item = json_decode($body, true) + ['id' => 'https://platform.test/api/lineitems/' . (count($items) + 100) . '/item?type=1'];
        $items[] = $item;
        $write('items.json', $items);
        $json($item, 201, 'application/vnd.ims.lis.v2.lineitem+json');
    }
    $json($items);
}
if (str_ends_with($path, '/scores')) {
    $json([], (int) ($config['score_status'] ?? 200));
}
if (str_ends_with($path, '/results')) {
    $json([['userId' => 'a', 'resultScore' => 1], ['userId' => 'b']]);
}
if ($path === '/api/notices') {
    $json(json_decode($body, true));
}
$json(['error' => 'not found'], 404);
