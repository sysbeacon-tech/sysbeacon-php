<?php
declare(strict_types=1);

namespace SysBeacon\Sdk;

/**
 * A public status page, with the monitors and heartbeats it shows.
 */
final class StatusPage
{
    public int $id;
    public int $userId;
    public ?int $domainId;
    public ?int $projectId;
    public string $url;
    public string $fullUrl;
    public string $name;
    public string $description;
    public string $language;
    public bool $isEnabled;
    public bool $isSeVisible;
    public bool $isPasswordProtected;
    public string $timezone;
    public int $pageviews;
    /** @var array<int, int> */
    public array $monitorsIds;
    /** @var array<int, int> */
    public array $heartbeatsIds;
    /** @var array<string, mixed>|null */
    public ?array $settings;
    /** @var array<string, mixed>|null */
    public ?array $socials;
    public ?string $logoUrl;
    public ?string $faviconUrl;
    public ?string $opengraphUrl;

    /** @var array<string, mixed> */
    private array $raw;

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $statusPage = new self();

        $statusPage->id = (int) ($data['id'] ?? 0);
        $statusPage->userId = (int) ($data['user_id'] ?? 0);
        $statusPage->domainId = isset($data['domain_id']) ? (int) $data['domain_id'] : null;
        $statusPage->projectId = isset($data['project_id']) ? (int) $data['project_id'] : null;
        $statusPage->url = (string) ($data['url'] ?? '');
        $statusPage->fullUrl = (string) ($data['full_url'] ?? '');
        $statusPage->name = (string) ($data['name'] ?? '');
        $statusPage->description = (string) ($data['description'] ?? '');
        $statusPage->language = (string) ($data['language'] ?? 'en');
        $statusPage->isEnabled = (bool) ($data['is_enabled'] ?? true);
        $statusPage->isSeVisible = (bool) ($data['is_se_visible'] ?? false);
        $statusPage->isPasswordProtected = (bool) ($data['password'] ?? false);
        $statusPage->timezone = (string) ($data['timezone'] ?? 'UTC');
        $statusPage->pageviews = (int) ($data['pageviews'] ?? 0);
        $statusPage->monitorsIds = self::intList($data['monitors_ids'] ?? []);
        $statusPage->heartbeatsIds = self::intList($data['heartbeats_ids'] ?? []);
        $statusPage->settings = is_array($data['settings'] ?? null) ? $data['settings'] : null;
        $statusPage->socials = is_array($data['socials'] ?? null) ? $data['socials'] : null;
        $statusPage->logoUrl = $data['logo_url'] ?? null;
        $statusPage->faviconUrl = $data['favicon_url'] ?? null;
        $statusPage->opengraphUrl = $data['opengraph_url'] ?? null;
        $statusPage->raw = $data;

        return $statusPage;
    }

    public function publicUrl(): string
    {
        return $this->fullUrl !== '' ? $this->fullUrl : $this->url;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->raw;
    }

    /**
     * @param mixed $value
     * @return array<int, int>
     */
    private static function intList($value): array
    {
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map('intval', $value)));
    }
}
