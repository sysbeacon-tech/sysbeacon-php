<?php
declare(strict_types=1);

/*
 * Dependency-free test runner: starts the mock API, exercises the client and
 * prints a pass/fail line per scenario.
 *
 *   php tests/run.php
 */

use SysBeacon\Sdk\Client;
use SysBeacon\Sdk\Exception\ApiException;
use SysBeacon\Sdk\Exception\NetworkException;
use SysBeacon\Sdk\Exception\NotFoundException;
use SysBeacon\Sdk\Exception\RateLimitException;
use SysBeacon\Sdk\Exception\ServerException;
use SysBeacon\Sdk\Exception\UnauthorizedException;

spl_autoload_register(static function (string $class): void {
    $prefix = 'SysBeacon\\Sdk\\';

    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

$passed = 0;
$failed = 0;

function test(string $name, callable $callback): void
{
    global $passed, $failed;

    try {
        $callback();
        $passed++;
        echo "✓ {$name}\n";
    } catch (Throwable $exception) {
        $failed++;
        echo "✗ {$name}\n    {$exception->getMessage()}\n";
    }
}

function assertTrue(bool $value, string $message): void
{
    if (!$value) {
        throw new RuntimeException($message);
    }
}

function assertSame($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            $message . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')'
        );
    }
}

function assertThrows(string $class, callable $callback, ?callable $inspect = null): void
{
    try {
        $callback();
    } catch (Throwable $exception) {
        if (!$exception instanceof $class) {
            throw new RuntimeException(
                'Expected ' . $class . ', got ' . get_class($exception) . ': ' . $exception->getMessage()
            );
        }

        if ($inspect !== null) {
            $inspect($exception);
        }

        return;
    }

    throw new RuntimeException('Expected ' . $class . ' but nothing was thrown.');
}

/* ---------------------------------------------------------------- server -- */

/**
 * Ask the OS for a free port, then hand it to the built-in server.
 */
function free_port(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);

    if ($socket === false) {
        throw new RuntimeException("Could not reserve a port: {$error}");
    }

    $name = stream_socket_get_name($socket, false);
    fclose($socket);

    return (int) substr((string) strrchr((string) $name, ':'), 1);
}

$state = sys_get_temp_dir() . '/sysbeacon-sdk-' . getmypid();
mkdir($state, 0777, true);

$port = free_port();
$baseUrl = 'http://127.0.0.1:' . $port;

$environment = getenv();
$environment['MOCK_STATE_DIR'] = $state;
$environment['XDEBUG_MODE'] = 'off';

$process = proc_open(
    [PHP_BINARY, '-d', 'xdebug.mode=off', '-S', '127.0.0.1:' . $port, __DIR__ . '/mock/router.php'],
    [
        0 => ['pipe', 'r'],
        1 => ['file', $state . '/server.log', 'a'],
        2 => ['file', $state . '/server.log', 'a'],
    ],
    $pipes,
    null,
    $environment
);

if (!is_resource($process)) {
    fwrite(STDERR, "Could not start the mock server.\n");
    exit(1);
}

$ready = false;

for ($attempt = 0; $attempt < 200; $attempt++) {
    $connection = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);

    if (is_resource($connection)) {
        fclose($connection);
        $ready = true;
        break;
    }

    usleep(50_000);
}

if (!$ready) {
    proc_terminate($process);
    fwrite(STDERR, "The mock server did not start. See {$state}/server.log\n");
    exit(1);
}

register_shutdown_function(static function () use ($process, $state): void {
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }

    foreach (glob($state . '/*') ?: [] as $file) {
        @unlink($file);
    }

    @rmdir($state);
});

$client = new Client('test-key', ['base_url' => $baseUrl, 'timeout' => 5, 'retries' => 2]);

/* ----------------------------------------------------------------- tests -- */

test('lists the first page of monitors', function () use ($client): void {
    $page = $client->monitors()->all();

    assertSame(2, $page->count(), 'two monitors on the page');
    assertSame(3, $page->total(), 'total results');
    assertSame(2, $page->lastPage(), 'last page');
    assertSame(1, $page->currentPage(), 'current page');
    assertTrue($page->hasMorePages(), 'page 1 has more pages');
    assertSame('API', $page->first()->name, 'first monitor name');
});

test('reads the second page', function () use ($client): void {
    $page = $client->monitors()->all(['page' => 2]);

    assertSame(1, $page->count(), 'one monitor on page 2');
    assertSame(2, $page->currentPage(), 'current page');
    assertTrue(!$page->hasMorePages(), 'page 2 is the last page');
});

test('walks every page with each()', function () use ($client): void {
    $names = [];

    foreach ($client->monitors()->each() as $monitor) {
        $names[] = $monitor->name;
    }

    assertSame(['API', 'Checkout', 'Cron target'], $names, 'all monitors, in order');
});

test('reads one monitor', function () use ($client): void {
    $monitor = $client->monitors()->get(1);

    assertSame(1, $monitor->id, 'monitor id');
    assertTrue($monitor->isUp(), 'monitor is up');
    assertTrue(!$monitor->isEnabled === false, 'monitor is enabled');
    assertSame(99.98, $monitor->uptime, 'uptime');
    assertSame('website', $monitor->type, 'type');
    assertSame(60, $monitor->settings['check_interval'], 'settings are decoded');
});

test('reports a down monitor', function () use ($client): void {
    $monitor = $client->monitors()->get(2);

    assertTrue(!$monitor->isUp(), 'monitor is down');
    assertSame(false, $client->monitors()->isUp(2), 'isUp() shorthand');
    assertSame(true, $client->monitors()->isUp(1), 'isUp() shorthand for an up monitor');
});

test('parses the last check time as UTC', function () use ($client): void {
    $monitor = $client->monitors()->get(1);

    $lastCheck = $monitor->lastCheckedAt();
    assertTrue($lastCheck !== null, 'a date is parsed');
    assertSame(0, $lastCheck->getOffset(), 'the date is read with a zero offset');
    assertTrue(abs(time() - $lastCheck->getTimestamp() - 120) < 5, 'the timestamp matches the fixture');
    assertTrue($monitor->isFresh(10), 'the check is fresh');
    assertTrue(!$monitor->isFresh(0), 'the check is not fresh within zero minutes');
});

test('throws NotFoundException for a missing monitor', function () use ($client): void {
    assertThrows(NotFoundException::class, static function () use ($client): void {
        $client->monitors()->get(404);
    }, static function (NotFoundException $exception): void {
        assertSame(404, $exception->statusCode(), 'status code');
    });
});

test('throws UnauthorizedException for a bad key', function () use ($baseUrl): void {
    $client = new Client('wrong-key', ['base_url' => $baseUrl, 'retries' => 0]);

    assertThrows(UnauthorizedException::class, static function () use ($client): void {
        $client->monitors()->all();
    });
});

test('retries a 5xx and succeeds', function () use ($client): void {
    $payload = $client->get('flaky', ['fail_times' => 2]);

    assertSame('API', $payload['data']['name'], 'the retry returned data');
});

test('gives up after the configured retries', function () use ($baseUrl): void {
    $client = new Client('test-key', ['base_url' => $baseUrl, 'retries' => 0]);

    assertThrows(ServerException::class, static function () use ($client): void {
        $client->get('flaky', ['fail_times' => 1]);
    }, static function (ServerException $exception): void {
        assertSame(500, $exception->statusCode(), 'status code');
    });
});

test('reports rate limits with Retry-After', function () use ($baseUrl): void {
    $client = new Client('test-key', ['base_url' => $baseUrl, 'retries' => 0]);

    assertThrows(RateLimitException::class, static function () use ($client): void {
        $client->get('limited');
    }, static function (RateLimitException $exception): void {
        assertSame(429, $exception->statusCode(), 'status code');
        assertSame(1.0, $exception->retryAfter(), 'retry after');
    });
});

test('rejects a body that is not JSON', function () use ($client): void {
    assertThrows(ApiException::class, static function () use ($client): void {
        $client->get('garbage');
    });
});

test('lists heartbeats', function () use ($client): void {
    $page = $client->heartbeats()->all();
    $heartbeat = $page->first();

    assertSame(1, $page->count(), 'one heartbeat');
    assertSame('Nightly backup', $heartbeat->name, 'name');
    assertTrue($heartbeat->isUp(), 'heartbeat is ok');
    assertSame(30, $heartbeat->totalRuns, 'runs');
    assertTrue($heartbeat->lastRunAt() !== null, 'last run is parsed');
    assertTrue($heartbeat->minutesSinceLastRun() >= 59, 'minutes since the last run');
});

test('reads a status page', function () use ($client): void {
    $statusPage = $client->statusPages()->get(7);

    assertSame(7, $statusPage->id, 'id');
    assertSame('https://example.com/status', $statusPage->publicUrl(), 'public url');
    assertSame([1, 2], $statusPage->monitorsIds, 'monitor ids');
    assertSame('Europe/Istanbul', $statusPage->timezone, 'timezone');
    assertTrue(!$statusPage->isPasswordProtected, 'no password');
});

test('reads the account', function () use ($client): void {
    $user = $client->me();

    assertSame(1, $user['id'], 'user id');
    assertSame(25, $user['plan_settings']['monitors_limit'], 'plan limit');
});

test('rejects an empty API key', function (): void {
    assertThrows(InvalidArgumentException::class, static function (): void {
        new Client('  ');
    });
});

test('wraps a connection failure', function (): void {
    $client = new Client('test-key', ['base_url' => 'http://127.0.0.1:1', 'timeout' => 1, 'retries' => 0]);

    assertThrows(NetworkException::class, static function () use ($client): void {
        $client->monitors()->all();
    });
});

/* --------------------------------------------------------------- summary -- */

echo "\n{$passed} passed, {$failed} failed\n";

if ($failed > 0) {
    exit(1);
}
