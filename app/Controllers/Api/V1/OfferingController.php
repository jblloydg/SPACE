<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\HttpException;
use App\Models\Offering;
use App\Models\Section;
use App\Services\AuditLogger;
use App\Services\ClaimService;
use App\Services\Scope;

/**
 * /api/v1/offerings — "section X takes subject Y".
 * The batch adviser creates offerings; teachers claim them.
 */
final class OfferingController extends Controller
{
    /** ?unclaimed=1  ?mine=1  ?term_id=  ?section_id=  ?teacher_id=  ?q= */
    public function index(): void
    {
        $user = $this->authorize('catalog.view');
        $q = $this->query();
        $where = [];
        $params = [];
        if (!empty($q['unclaimed'])) {
            $where[] = 't.teacher_id IS NULL';
        }
        if (!empty($q['mine'])) {
            $where[] = 't.teacher_id = ?';
            $params[] = $user->id;
        }
        [$rows, $meta] = Offering::list($q, implode(' AND ', $where), $params);
        $this->json($rows, 200, $meta);
    }

    public function show(string $id): void
    {
        $this->authorize('catalog.view');
        $this->json(Offering::findOrFail((int) $id, 'Offering'));
    }

    public function store(): void
    {
        $user = $this->authorize('offerings.assign');
        $data = $this->validate([
            'section_id' => 'required|int|exists:sections,id',
            'subject_id' => 'required|int|exists:subjects,id',
            'capacity'   => 'nullable|int|between:1,500',
        ]);
        $section = Section::findOrFail($data['section_id'], 'Section');
        if (!Scope::canManageSection($user, $section)) {
            throw HttpException::forbidden('Only the batch adviser of this section can assign its subjects.');
        }
        $data['assigned_by'] = $user->id;
        $id = Offering::create($data); // duplicate section+subject -> 409 (unique key)
        AuditLogger::log(AuditLogger::CREATE, 'offering', $id, ['section' => $section['code'], 'subject_id' => $data['subject_id']]);
        $this->created(Offering::find($id));
    }

    /** Only capacity is edited here. Teachers change via claim / reassign. */
    public function update(string $id): void
    {
        $user = $this->authorize('offerings.assign');
        $offering = Offering::findOrFail((int) $id, 'Offering');
        $this->assertManage($user, $offering);
        $data = $this->validate(['capacity' => 'nullable|int|between:1,500']);
        Offering::update((int) $id, $data);
        $this->json(Offering::find((int) $id));
    }

    public function destroy(string $id): void
    {
        $user = $this->authorize('offerings.assign');
        $offering = Offering::findOrFail((int) $id, 'Offering');
        $this->assertManage($user, $offering);
        Offering::delete((int) $id); // 409 if students are enrolled
        AuditLogger::log(AuditLogger::DELETE, 'offering', (int) $id, ['section' => $offering['section_code'], 'subject' => $offering['subject_code']]);
        $this->noContent();
    }

    /** POST /offerings/{id}/claim — first claim wins. */
    public function claim(string $id): void
    {
        $user = $this->user();
        // "[Name] is claiming this subject…" (CLAUDE.md §4.10): if someone opened the
        // claim first (POST /slot-locks {"offering_id","action":"CLAIM"}), others wait.
        \App\Services\LockService::assertNotHeldByOther(\App\Services\LockService::offeringKey((int) $id), $user);
        $result = ClaimService::claim($user, (int) $id);
        \App\Services\LockService::release(\App\Services\LockService::offeringKey((int) $id), $user);
        $this->json($result);
    }

    /** POST /offerings/{id}/unclaim — teacher gives it back. */
    public function unclaim(string $id): void
    {
        $this->json(ClaimService::unclaim($this->user(), (int) $id));
    }

    /** POST /offerings/{id}/reassign {"teacher_id": 5 | null, "reason": "..."} */
    public function reassign(string $id): void
    {
        $data = $this->validate([
            'teacher_id' => 'nullable|int|exists:users,id',
            'reason'     => 'nullable|string|max:255',
        ], partial: false);
        $this->json(ClaimService::reassign($this->user(), (int) $id, $data['teacher_id'] ?? null, $data['reason'] ?? null));
    }

    private function assertManage($user, array $offering): void
    {
        if (!Scope::canManageSection($user, ['adviser_id' => $offering['adviser_id']])) {
            throw HttpException::forbidden('Only the batch adviser of this section can change its offerings.');
        }
    }
}
