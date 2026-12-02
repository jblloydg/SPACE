<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Throw this anywhere in a controller/service to stop the request with an
 * HTTP error. The front controller (public/index.php) turns it into JSON:
 *
 *   throw new HttpException(403, 'Only the assigned teacher can take attendance.');
 */
class HttpException extends RuntimeException
{
    public function __construct(
        private int $status,
        string $message,
        private array $details = []
    ) {
        parent::__construct($message, $status);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function details(): array
    {
        return $this->details;
    }

    public static function notFound(string $what = 'Resource'): self
    {
        return new self(404, "$what not found.");
    }

    public static function forbidden(string $message = 'You are not allowed to do this.'): self
    {
        return new self(403, $message);
    }

    public static function conflict(string $message): self
    {
        return new self(409, $message);
    }
}
