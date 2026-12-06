<?php

declare(strict_types=1);

namespace App\Core;

use App\Domain\User;

/** Base class for every controller: small shortcuts, nothing magic. */
abstract class Controller
{
    public function __construct(protected Request $request)
    {
    }

    /** Logged-in user (401 if none). */
    protected function user(): User
    {
        return Auth::require();
    }

    /** Logged-in user with a role permission (403 if not). */
    protected function authorize(string $permission): User
    {
        return Auth::authorize($permission);
    }

    /** Validates the request body. PUT/PATCH validate only the fields sent. */
    protected function validate(array $rules, ?bool $partial = null): array
    {
        $partial ??= in_array($this->request->method(), ['PUT', 'PATCH'], true);
        return Validator::validate($this->request->all(), $rules, $partial);
    }

    protected function json(mixed $data, int $status = 200, array $meta = []): void
    {
        Response::json($data, $status, $meta);
    }

    protected function created(mixed $data): void
    {
        Response::created($data);
    }

    protected function noContent(): void
    {
        Response::noContent();
    }

    /** ?query values, with booleans like ?unclaimed=1 */
    protected function query(): array
    {
        return $this->request->queryAll();
    }
}
