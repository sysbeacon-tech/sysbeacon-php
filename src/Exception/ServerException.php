<?php
declare(strict_types=1);

namespace SysBeacon\Sdk\Exception;

/**
 * The API answered 5xx. Retried automatically unless retries are turned off.
 */
final class ServerException extends ApiException
{
}
