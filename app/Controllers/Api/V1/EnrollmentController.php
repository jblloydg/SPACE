<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\HttpException;
use App\Models\Enrollment;
use App\Services\EnrollmentService;

/**
 * /api/v1/enrollments — class lists.
 * Normally created by confirming a join request; POST is the adviser's direct add.
 * DELETE = remove (soft): batch adviser or assigned teacher only, never the mayor.
 */
final class EnrollmentController extends Controller
{
    public function index(): void
    {
        [$scopeSql, $scopeParams] = EnrollmentService::visibilityScope($this->user());
        [$rows, $meta] = Enrollment::list($this->query(), $scopeSql, $scopeParams);
        $this->json($rows, 200, $meta);
    }

    public function show(string $id): void
    {
        [$scopeSql, $scopeParams] = EnrollmentService::visibilityScope($this->user());
        $where = 't.id = ?' . ($scopeSql !== '' ? " AND ($scopeSql)" : '');
        [$rows] = Enrollment::list([], $where, [(int) $id, ...$scopeParams]);
        $this->json($rows[0] ?? throw HttpException::notFound('Enrollment'));
    }

    public function store(): void
    {
        $data = $this->validate([
            'student_id'  => 'required|int|exists:users,id',
            'offering_id' => 'required|int|exists:offerings,id',
        ]);
        $this->created(EnrollmentService::add($this->user(), $data['student_id'], $data['offering_id']));
    }

    /** PUT {"status":"REMOVED","removal_reason":"..."} or {"status":"ACTIVE"} (reinstate). */
    public function update(string $id): void
    {
        $data = $this->validate([
            'status'         => 'required|in:ACTIVE,REMOVED',
            'removal_reason' => 'nullable|string|max:255',
        ], false);
        $user = $this->user();
        if ($data['status'] === 'REMOVED') {
            $this->json(EnrollmentService::remove($user, (int) $id, $data['removal_reason'] ?? null));
            return;
        }
        $enrollment = Enrollment::findOrFail((int) $id, 'Enrollment');
        $this->json(EnrollmentService::add($user, (int) $enrollment['student_id'], (int) $enrollment['offering_id']));
    }

    /** DELETE /enrollments/{id}?reason=... */
    public function destroy(string $id): void
    {
        $reason = $this->request->input('reason') ?? $this->request->query('reason');
        $reason = $reason === null ? null : mb_substr(trim((string) $reason), 0, 255);
        $this->json(EnrollmentService::remove($this->user(), (int) $id, $reason));
    }
}
