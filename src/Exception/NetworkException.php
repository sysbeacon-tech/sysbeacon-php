<?php
declare(strict_types=1);

namespace SysBeacon\Sdk\Exception;

/**
 * The request never got an answer: DNS, TLS, timeout or a refused connection.
 */
final class NetworkException extends ApiException
{
    public function __construct(string $message, int $transportError = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, null, null, $transportError, $previous);
    }

    /**
     * The cURL error number when cURL is available, 0 otherwise.
     */
    public function transportError(): int
    {
        return $this->getCode();
    }
}
