<?php
declare(strict_types=1);

namespace SysBeacon\Sdk\Exception;

/**
 * Base class for every error raised by the client.
 */
class ApiException extends \RuntimeException
{
    private ?int $statusCode;
    private ?float $retryAfter;

    public function __construct(
        string $message,
        ?int $statusCode = null,
        ?float $retryAfter = null,
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);

        $this->statusCode = $statusCode;
        $this->retryAfter = $retryAfter;
    }

    /**
     * The HTTP status, or null when the request never reached the API.
     */
    public function statusCode(): ?int
    {
        return $this->statusCode;
    }

    /**
     * Seconds the API asked us to wait, when it said so.
     */
    public function retryAfter(): ?float
    {
        return $this->retryAfter;
    }
}
