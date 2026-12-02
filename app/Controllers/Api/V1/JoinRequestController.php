<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Models\JoinRequest;
use App\Services\JoinRequestService;

/**
 * /api/v1/join-requests
 *   POST {"request_type":"REGULAR","section_id":1}     join a whole section
 *   POST {"request_type":"IRREGULAR","offering_id":4}  join one offering
 *   POST /{id}/confirm  {"note": "..."}   adviser, assigned teacher or mayor
 *   POST /{id}/reject   {"note": "..."}
 *   DELETE /{id}                          student cancels own pending request
 */
final class JoinRequestController extends Controller
{
    public function index(): void
    {
        $user = $this->user();
        [$scopeSql, $scopeParams] = JoinRequestService::visibilityScope($user);
        [$rows, $meta] = JoinRequest::list($this->query(), $scopeSql, $scopeParams);
        foreach ($rows as &$row) {
            $row['can_decide'] = $row['status'] === 'PENDING' && JoinRequestService::canDecide($user, $row);
        }
        $this->json($rows, 200, $meta);
    }

    public function show(string $id): void
    {
        $user = $this->user();
        [$scopeSql, $scopeParams] = JoinRequestService::visibilityScope($user);
        $where = 't.id = ?' . ($scopeSql !== '' ? " AND ($scopeSql)" : '');
        [$rows] = JoinRequest::list([], $where, [(int) $id, ...$scopeParams]);
        $row = $rows[0] ?? throw HttpException::notFound('Join request');
        $row['can_decide'] = $row['status'] === 'PENDING' && JoinRequestService::canDecide($user, $row);
        $this->json($row);
    }

    public function store(): void
    {
        $data = $this->validate([
            'request_type' => 'required|in:REGULAR,IRREGULAR',
            'section_id'   => 'nullable|int',
            'offering_id'  => 'nullable|int',
            'message'      => 'nullable|string|max:255',
        ]);
        if ($data['request_type'] === 'REGULAR' && empty($data['section_id'])) {
            throw new ValidationException(['section_id' => ['Choose the section to join.']]);
        }
        if ($data['request_type'] === 'IRREGULAR' && empty($data['offering_id'])) {
            throw new ValidationException(['offering_id' => ['Choose the subject offering to join.']]);
        }
        $this->created(JoinRequestService::create($this->user(), $data));
    }

    /** Student edits the message of their own pending request. */
    public function update(string $id): void
    {
        $user = $this->user();
        $request = JoinRequest::findOrFail((int) $id, 'Join request');
        if ((int) $request['student_id'] !== $user->id || $request['status'] !== 'PENDING') {
            throw HttpException::forbidden('You can only edit your own pending request.');
        }
        $data = $this->validate(['message' => 'nullable|string|max:255']);
        JoinRequest::update((int) $id, $data);
        $this->json(JoinRequest::find((int) $id));
    }

    public function destroy(string $id): void
    {
        $this->json(JoinRequestService::cancel($this->user(), (int) $id));
    }

    public function confirm(string $id): void
    {
        $note = $this->validate(['note' => 'nullable|string|max:255'], false)['note'] ?? null;
        $this->json(JoinRequestService::confirm($this->user(), (int) $id, $note));
    }

    public function reject(string $id): void
    {
        $note = $this->validate(['note' => 'nullable|string|max:255'], false)['note'] ?? null;
        $this->json(JoinRequestService::reject($this->user(), (int) $id, $note));
    }
}
