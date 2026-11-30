<?php
declare(strict_types=1);

namespace SysBeacon\Sdk;

/**
 * A website, ping, port or other monitor.
 */
final class Monitor
{
    public int $id;
    public int $userId;
    public int $projectId;
    public string $name;
    public string $type;
    public string $target;
    public int $port;
    public bool $isOk;
    public float $uptime;
    public float $downtime;
    public ?float $averageResponseTime;
    public int $totalChecks;
    public int $totalOkChecks;
    public int $totalNotOkChecks;
    public ?string $lastCheckDatetime;
    public bool $isEnabled;
    /** @var array<string, mixed>|null */
    public ?array $settings;
    /** @var array<int, int>|null */
    public ?array $pingServersIds;
    /** @var array<string, mixed>|null */
    public ?array $notifications;

    /** @var array<string, mixed> */
    private array $raw;

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $monitor = new self();

        $monitor->id = (int) ($data['id'] ?? 0);
        $monitor->userId = (int) ($data['user_id'] ?? 0);
        $monitor->projectId = (int) ($data['project_id'] ?? 0);
        $monitor->name = (string) ($data['name'] ?? '');
        $monitor->type = (string) ($data['type'] ?? '');
        $monitor->target = (string) ($data['target'] ?? '');
        $monitor->port = (int) ($data['port'] ?? 0);
        $monitor->isOk = (int) ($data['is_ok'] ?? 0) === 1;
        $monitor->uptime = (float) ($data['uptime'] ?? 0);
        $monitor->downtime = (float) ($data['downtime'] ?? 0);
        $monitor->averageResponseTime = isset($data['average_response_time'])
            ? (float) $data['average_response_time']
            : null;
        $monitor->totalChecks = (int) ($data['total_checks'] ?? 0);
        $monitor->totalOkChecks = (int) ($data['total_ok_checks'] ?? 0);
        $monitor->totalNotOkChecks = (int) ($data['total_not_ok_checks'] ?? 0);
        $monitor->lastCheckDatetime = $data['last_check_datetime'] ?? null;
        $monitor->isEnabled = (bool) ($data['is_enabled'] ?? true);
        $monitor->settings = is_array($data['settings'] ?? null) ? $data['settings'] : null;
        $monitor->pingServersIds = is_array($data['ping_servers_ids'] ?? null) ? $data['ping_servers_ids'] : null;
        $monitor->notifications = is_array($data['notifications'] ?? null) ? $data['notifications'] : null;
        $monitor->raw = $data;

        return $monitor;
    }

    public function isUp(): bool
    {
        return $this->isOk;
    }

    public function isFresh(int $withinMinutes = 60): bool
    {
        $lastCheck = $this->lastCheckedAt();

        return $lastCheck !== null && (time() - $lastCheck->getTimestamp()) <= $withinMinutes * 60;
    }

    public function lastCheckedAt(): ?\DateTimeImmutable
    {
        return self::parseDate($this->lastCheckDatetime);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->raw;
    }

    private static function parseDate(?string $value): ?\DateTimeImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $value = trim($value);

        /* The API returns UTC without a timezone marker: 2026-11-30 21:08:00 */
        if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}$/', $value) === 1) {
            $value = str_replace(' ', 'T', $value) . 'Z';
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception $exception) {
            return null;
        }
    }
}
