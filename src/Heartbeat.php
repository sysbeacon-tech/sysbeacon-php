<?php
declare(strict_types=1);

namespace SysBeacon\Sdk;

/**
 * A heartbeat monitor: something that must call you, not something you call.
 */
final class Heartbeat
{
    public int $id;
    public int $userId;
    public int $projectId;
    public string $name;
    public string $code;
    public bool $isOk;
    public float $uptime;
    public float $downtime;
    public int $totalRuns;
    public int $totalMissedRuns;
    public ?string $lastRunDatetime;
    public bool $isEnabled;
    /** @var array<string, mixed>|null */
    public ?array $settings;
    /** @var array<string, mixed>|null */
    public ?array $notifications;

    /** @var array<string, mixed> */
    private array $raw;

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $heartbeat = new self();

        $heartbeat->id = (int) ($data['id'] ?? 0);
        $heartbeat->userId = (int) ($data['user_id'] ?? 0);
        $heartbeat->projectId = (int) ($data['project_id'] ?? 0);
        $heartbeat->name = (string) ($data['name'] ?? '');
        $heartbeat->code = (string) ($data['code'] ?? '');
        $heartbeat->isOk = (int) ($data['is_ok'] ?? 0) === 1;
        $heartbeat->uptime = (float) ($data['uptime'] ?? 0);
        $heartbeat->downtime = (float) ($data['downtime'] ?? 0);
        $heartbeat->totalRuns = (int) ($data['total_runs'] ?? 0);
        $heartbeat->totalMissedRuns = (int) ($data['total_missed_runs'] ?? 0);
        $heartbeat->lastRunDatetime = $data['last_run_datetime'] ?? null;
        $heartbeat->isEnabled = (bool) ($data['is_enabled'] ?? true);
        $heartbeat->settings = is_array($data['settings'] ?? null) ? $data['settings'] : null;
        $heartbeat->notifications = is_array($data['notifications'] ?? null) ? $data['notifications'] : null;
        $heartbeat->raw = $data;

        return $heartbeat;
    }

    public function isUp(): bool
    {
        return $this->isOk;
    }

    public function lastRunAt(): ?\DateTimeImmutable
    {
        return self::parseDate($this->lastRunDatetime);
    }

    /**
     * Minutes since the last successful ping, or null when it never ran.
     */
    public function minutesSinceLastRun(): ?int
    {
        $lastRun = $this->lastRunAt();

        if ($lastRun === null) {
            return null;
        }

        return (int) floor((time() - $lastRun->getTimestamp()) / 60);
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
