<?php

declare(strict_types=1);

namespace App\Core;

/** 422 Unprocessable Entity with per-field messages: {"email": ["Must be a valid email."]} */
final class ValidationException extends HttpException
{
    public function __construct(array $errors, string $message = 'The given data was invalid.')
    {
        parent::__construct(422, $message, $errors);
    }
}
