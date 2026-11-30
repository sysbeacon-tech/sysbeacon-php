<?php
declare(strict_types=1);

namespace SysBeacon\Sdk;

use SysBeacon\Sdk\Exception\ApiException;
use SysBeacon\Sdk\Exception\NetworkException;
use SysBeacon\Sdk\Exception\NotFoundException;
use SysBeacon\Sdk\Exception\RateLimitException;
use SysBeacon\Sdk\Exception\ServerException;
use SysBeacon\Sdk\Exception\UnauthorizedException;
use SysBeacon\Sdk\Resource\Heartbeats;
use SysBeacon\Sdk\Resource\Monitors;
use SysBeacon\Sdk\Resource\StatusPages;

/**
 * A dependency-free client for the SysBeacon API.
 *
 *     $client = new \SysBeacon\Sdk\Client('your-api-key');
 *     $monitor = $client->monitors()->get(42);
 *     $monitor->isUp();
 *
 * cURL is used when the extension is loaded and PHP streams otherwise, so the
 * client runs on shared hosting that ships without cURL.
 */
final class Client
{
    public const VERSION = '0.1.0';

    private string $apiKey;
    private string $baseUrl;
    private float $timeout;
    private int $retries;
    private string $userAgent;

    /**
     * @param array{base_url?: string, timeout?: float|int, retries?: int, user_agent?: string} $options
     */
    public function __construct(string $apiKey, array $options = [])
    {
        if (trim($apiKey) === '') {
            throw new \InvalidArgumentException('The SysBeacon API key cannot be empty.');
        }

        $this->apiKey = $apiKey;
        $this->baseUrl = rtrim($options['base_url'] ?? 'https://sysbeacon.com', '/');
        $this->timeout = (float) ($options['timeout'] ?? 15);
        $this->retries = max(0, (int) ($options['retries'] ?? 2));
        $this->userAgent = (string) ($options['user_agent'] ?? 'sysbeacon-php/' . self::VERSION);
    }

    public function monitors(): Monitors
    {
        return new Monitors($this);
    }

    public function heartbeats(): Heartbeats
    {
        return new Heartbeats($this);
    }

    public function statusPages(): StatusPages
    {
        return new StatusPages($this);
    }

    /**
     * The account that owns the API key, including its plan limits.
     *
     * @return array<string, mixed>
     */
    public function me(): array
    {
        return $this->get('user')['data'] ?? [];
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, $query);
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, array $query = []): array
    {
        $attempt = 0;

        while (true) {
            try {
                return $this->send($method, $path, $query);
            } catch (RateLimitException | ServerException | NetworkException $exception) {
                if ($attempt >= $this->retries) {
                    throw $exception;
                }

                $delay = $exception->retryAfter() ?? min(8.0, 0.5 * (2 ** $attempt));
                $attempt++;

                if ($delay > 0) {
                    usleep((int) round($delay * 1_000_000));
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $query
     */
    public function endpoint(string $path, array $query = []): string
    {
        $url = $this->baseUrl . '/api/' . ltrim($path, '/');

        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        return $url;
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $query): array
    {
        $url = $this->endpoint($path, $query);
        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept' => 'application/json',
            'User-Agent' => $this->userAgent,
        ];

        [$status, $body, $responseHeaders] = function_exists('curl_init')
            ? $this->sendWithCurl($url, $method, $headers)
            : $this->sendWithStreams($url, $method, $headers);

        return $this->handle($status, $body, $responseHeaders);
    }

    /**
     * @param array<string, string> $headers
     * @return array{0: int, 1: string, 2: array<string, string>}
     */
    private function sendWithCurl(string $url, string $method, array $headers): array
    {
        $responseHeaders = [];
        $handle = curl_init();

        curl_setopt_array($handle, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => array_map(
                static fn (string $name, string $value): string => $name . ': ' . $value,
                array_keys($headers),
                array_values($headers)
            ),
            CURLOPT_CONNECTTIMEOUT_MS => (int) round(min($this->timeout, 10) * 1000),
            CURLOPT_TIMEOUT_MS => (int) round($this->timeout * 1000),
            CURLOPT_HEADERFUNCTION => static function ($handle, string $header) use (&$responseHeaders): int {
                $parts = explode(':', $header, 2);

                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return strlen($header);
            },
        ]);

        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        $errorNumber = curl_errno($handle);

        if ($body === false) {
            throw new NetworkException(
                $error !== '' ? $error : 'The request to the SysBeacon API failed.',
                $errorNumber
            );
        }

        return [$status, (string) $body, $responseHeaders];
    }

    /**
     * @param array<string, string> $headers
     * @return array{0: int, 1: string, 2: array<string, string>}
     */
    private function sendWithStreams(string $url, string $method, array $headers): array
    {
        $lines = [];

        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        $context = stream_context_create([
            'http' => [
                'method' => strtoupper($method),
                'header' => implode("\r\n", $lines),
                'timeout' => $this->timeout,
                'ignore_errors' => true,
                'follow_location' => 0,
                'protocol_version' => 1.1,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $body = @file_get_contents($url, false, $context);

        if ($body === false) {
            $lastError = error_get_last();

            throw new NetworkException(
                $lastError['message'] ?? 'The request to the SysBeacon API failed.'
            );
        }

        $rawHeaders = $http_response_header ?? [];
        $status = 0;
        $responseHeaders = [];

        foreach ($rawHeaders as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $matches) === 1) {
                /* A new status line starts a new header block; keep the last one. */
                $status = (int) $matches[1];
                $responseHeaders = [];
                continue;
            }

            $parts = explode(':', $line, 2);

            if (count($parts) === 2) {
                $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
        }

        return [$status, $body, $responseHeaders];
    }

    /**
     * @param array<string, string> $responseHeaders
     * @return array<string, mixed>
     */
    private function handle(int $status, string $body, array $responseHeaders): array
    {
        $payload = $this->decode($body, $status);

        if ($status >= 200 && $status < 300) {
            return $payload;
        }

        $message = $payload['errors'][0]['title'] ?? $payload['message'] ?? "The API answered HTTP {$status}.";
        $retryAfter = isset($responseHeaders['retry-after']) && is_numeric($responseHeaders['retry-after'])
            ? (float) $responseHeaders['retry-after']
            : null;

        if ($status === 401 || $status === 403) {
            throw new UnauthorizedException((string) $message, $status);
        }

        if ($status === 404) {
            throw new NotFoundException((string) $message, $status);
        }

        if ($status === 429) {
            throw new RateLimitException((string) $message, $status, $retryAfter);
        }

        if ($status >= 500) {
            throw new ServerException((string) $message, $status, $retryAfter);
        }

        throw new ApiException((string) $message, $status);
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $body, int $status): array
    {
        if (trim($body) === '') {
            return [];
        }

        $payload = json_decode($body, true);

        if (!is_array($payload)) {
            throw new ApiException(
                "The API answered HTTP {$status} with a body that is not JSON.",
                $status
            );
        }

        return $payload;
    }
}
