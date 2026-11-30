<?php
declare(strict_types=1);

namespace SysBeacon\Sdk\Exception;

/**
 * Too many requests. Retried automatically unless retries are turned off.
 */
final class RateLimitException extends ApiException
{
}
