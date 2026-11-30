<?php
declare(strict_types=1);

/*
 * Mock SysBeacon API used by tests/run.php.
 * Started with: php -S 127.0.0.1:<port> tests/mock/router.php
 */

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$query = $_GET;

/**
 * @param array<string, mixed> $payload
 * @param array<string, string> $headers
 */
function respond(array $payload, int $status = 200, array $headers = []): void
{
    http_response_code($status);

    foreach ($headers as $name => $value) {
        header($name . ': ' . $value);
    }

    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer test-key') {
    respond(['errors' => [['title' => 'No access', 'status' => '401']]], 401);
}

if ($uri === '/api/garbage') {
    header('Content-Type: text/plain');
    echo 'this is not json';
    exit;
}

if ($uri === '/api/limited') {
    respond(['errors' => [['title' => 'Too many requests']]], 429, ['Retry-After' => '1']);
}

if ($uri === '/api/broken') {
    respond(['errors' => [['title' => 'Internal error']]], 500, ['Retry-After' => '0']);
}

if ($uri === '/api/flaky') {
    $failTimes = (int) ($query['fail_times'] ?? 0);
    $directory = getenv('MOCK_STATE_DIR') ?: sys_get_temp_dir();
    $file = $directory . '/flaky-' . $failTimes;
    $attempts = (is_file($file) ? (int) file_get_contents($file) : 0) + 1;
    file_put_contents($file, (string) $attempts);

    if ($attempts <= $failTimes) {
        respond(['errors' => [['title' => 'Server error']]], 500, ['Retry-After' => '0']);
    }

    respond(['data' => ['id' => 1, 'name' => 'API', 'is_ok' => 1]]);
}

$monitor = static function (int $id, string $name, bool $isOk, float $uptime): array {
    return [
        'id' => $id,
        'user_id' => 1,
        'project_id' => 0,
        'name' => $name,
        'type' => 'website',
        'target' => 'https://example.com',
        'port' => 0,
        'settings' => ['check_interval' => 60],
        'ping_servers_ids' => [1],
        'is_ok' => $isOk ? 1 : 0,
        'uptime' => $uptime,
        'downtime' => 100 - $uptime,
        'average_response_time' => 128.5,
        'total_checks' => 100,
        'total_ok_checks' => 99,
        'total_not_ok_checks' => 1,
        'last_check_datetime' => gmdate('Y-m-d H:i:s', time() - 120),
        'notifications' => [],
        'is_enabled' => true,
        'datetime' => gmdate('Y-m-d H:i:s'),
        'last_datetime' => gmdate('Y-m-d H:i:s'),
    ];
};

if ($uri === '/api/monitors') {
    $page = (int) ($query['page'] ?? 1);

    if ($page === 2) {
        respond([
            'data' => [$monitor(3, 'Cron target', true, 100.0)],
            'meta' => ['page' => 2, 'total_pages' => 2, 'results_per_page' => 2, 'total_results' => 3],
            'links' => [],
        ]);
    }

    respond([
        'data' => [$monitor(1, 'API', true, 99.98), $monitor(2, 'Checkout', false, 91.2)],
        'meta' => ['page' => 1, 'total_pages' => 2, 'results_per_page' => 2, 'total_results' => 3],
        'links' => ['next' => 'http://127.0.0.1/api/monitors?page=2'],
    ]);
}

if (preg_match('#^/api/monitors/(\d+)$#', $uri, $matches) === 1) {
    $id = (int) $matches[1];

    if ($id === 404) {
        respond(['errors' => [['title' => 'Not found', 'status' => '404']]], 404);
    }

    respond([
        'data' => $id === 2
            ? $monitor(2, 'Checkout', false, 91.2)
            : $monitor(1, 'API', true, 99.98),
    ]);
}

if ($uri === '/api/heartbeats') {
    respond([
        'data' => [[
            'id' => 5,
            'user_id' => 1,
            'project_id' => 0,
            'name' => 'Nightly backup',
            'code' => 'abc123',
            'settings' => ['run_interval' => 86400, 'grace_period' => 600],
            'is_ok' => 1,
            'uptime' => 100.0,
            'downtime' => 0.0,
            'total_runs' => 30,
            'total_missed_runs' => 0,
            'last_run_datetime' => gmdate('Y-m-d H:i:s', time() - 3600),
            'notifications' => [],
            'is_enabled' => true,
            'datetime' => gmdate('Y-m-d H:i:s'),
            'last_datetime' => gmdate('Y-m-d H:i:s'),
        ]],
        'meta' => ['page' => 1, 'total_pages' => 1, 'results_per_page' => 25, 'total_results' => 1],
    ]);
}

if (preg_match('#^/api/status-pages/(\d+)$#', $uri, $matches) === 1) {
    respond(['data' => [
        'id' => (int) $matches[1],
        'user_id' => 1,
        'domain_id' => null,
        'project_id' => 0,
        'monitors_ids' => [1, 2],
        'heartbeats_ids' => [],
        'url' => 'example',
        'full_url' => 'https://example.com/status',
        'name' => 'Example status',
        'description' => 'All systems',
        'language' => 'en',
        'settings' => [],
        'socials' => [],
        'logo_url' => null,
        'favicon_url' => null,
        'opengraph_url' => null,
        'password' => false,
        'timezone' => 'Europe/Istanbul',
        'pageviews' => 42,
        'is_enabled' => true,
        'is_se_visible' => true,
    ]]);
}

if ($uri === '/api/status-pages') {
    respond([
        'data' => [[
            'id' => 7,
            'user_id' => 1,
            'domain_id' => null,
            'project_id' => 0,
            'monitors_ids' => [1, 2],
            'heartbeats_ids' => [],
            'url' => 'example',
            'full_url' => 'https://example.com/status',
            'name' => 'Example status',
            'description' => 'All systems',
            'language' => 'en',
            'settings' => [],
            'socials' => [],
            'logo_url' => null,
            'favicon_url' => null,
            'opengraph_url' => null,
            'password' => false,
            'timezone' => 'Europe/Istanbul',
            'pageviews' => 42,
            'is_enabled' => true,
            'is_se_visible' => true,
        ]],
        'meta' => ['page' => 1, 'total_pages' => 1, 'results_per_page' => 25, 'total_results' => 1],
    ]);
}

if ($uri === '/api/user') {
    respond(['data' => [
        'id' => 1,
        'name' => 'Cenk',
        'email' => 'owner@example.com',
        'status' => 1,
        'plan_settings' => ['monitors_limit' => 25],
    ]]);
}

respond(['errors' => [['title' => 'Not found', 'status' => '404']]], 404);
