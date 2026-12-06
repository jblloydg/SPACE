<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Patterns\Strategy\ReservationType\ReservationTypes;
use App\Services\OverwriteService;
use App\Services\QueueService;
use App\Services\ReservationService;

/**
 * /api/v1/reservations — room bookings (CLAUDE.md §4.6–§4.9).
 *
 *   GET    /reservations                 ?mine=1&pending_approval=1&status&type&room_id&date&date_from&date_to
 *   GET    /reservations/types           the 5 types (for the form)
 *   POST   /reservations/check           dry run: conflicts + suggestions + can_queue / can_overwrite
 *   POST   /reservations                 {"room_id","type","date","start_time","end_time","purpose","offering_id"?,"section_id"?}
 *                                        or a request on an overwritten slot: {"on_overwrite_id","purpose","type"?}
 *   GET    /reservations/{id}            with labels (Reserved · / Scheduled ·) and the overwrite chain
 *   PUT    /reservations/{id}            {"purpose"}
 *   DELETE /reservations/{id}            = cancel
 *   POST   /reservations/{id}/approve    {"note"?}  Program Head / admin (or Scheduled, on an overwritten slot)
 *   POST   /reservations/{id}/reject     {"note"?}
 *   POST   /reservations/{id}/cancel     {"reason"?}
 *   POST   /reservations/{id}/queue      join the queue for the same slot {"purpose","type"?}
 *   POST   /reservations/{id}/overwrite  {"reason","type"?,"purpose"?}  teachers; no approval
 */
final class ReservationController extends Controller
{
    private const RULES = [
        'room_id'     => 'required|int|exists:rooms,id',
        'type'        => 'required|in:MAKEUP,SPECIAL,DEFENSE,REVIEW,ORG',
        'date'        => 'required|date',
        'start_time'  => 'required|time|grid',
        'end_time'    => 'required|time|grid',
        'purpose'     => 'required|string|max:255',
        'offering_id' => 'nullable|int|exists:offerings,id',
        'section_id'  => 'nullable|int|exists:sections,id',
    ];

    public function index(): void
    {
        [$rows, $meta] = ReservationService::list($this->user(), $this->query());
        $this->json($rows, 200, $meta);
    }

    public function types(): void
    {
        $user = $this->user();
        // needs_approval is for this user under the current admin switch.
        $types = array_map(
            static fn ($t) => $t + ['needs_approval' => ReservationTypes::for($t['code'])->needsApproval($user)],
            ReservationTypes::all()
        );
        // meta.time_grid feeds the From/To pickers (15-minute steps, decision Dec 5).
        $this->json($types, 200, ['approval_required' => \App\Services\SettingsService::approvalRequired(), 'time_grid' => [
            'step_minutes' => \App\Services\TimeGrid::STEP_MINUTES,
            'from'         => \App\Services\TimeGrid::dayStart(),
            'to'           => \App\Services\TimeGrid::dayEnd(),
            'steps'        => \App\Services\TimeGrid::steps(),
        ]]);
    }

    public function show(string $id): void
    {
        $this->json(ReservationService::show($this->user(), (int) $id));
    }

    public function check(): void
    {
        $data = $this->validate(self::RULES + []);
        $this->json(ReservationService::check($this->user(), $data));
    }

    public function store(): void
    {
        if ($this->request->input('on_overwrite_id') !== null) {
            $data = $this->validate([
                'on_overwrite_id' => 'required|int|exists:overwrites,id',
                'purpose'         => 'required|string|max:255',
                'type'            => 'nullable|in:MAKEUP,SPECIAL,DEFENSE,REVIEW,ORG',
                'offering_id'     => 'nullable|int|exists:offerings,id',
            ]);
        } else {
            $data = $this->validate(self::RULES);
        }
        $this->created(ReservationService::create($this->user(), $data));
    }

    public function update(string $id): void
    {
        $data = $this->validate(['purpose' => 'required|string|max:255']);
        $this->json(ReservationService::update($this->user(), (int) $id, $data));
    }

    public function destroy(string $id): void
    {
        ReservationService::cancel($this->user(), (int) $id, $this->request->query('reason'));
        $this->noContent();
    }

    public function approve(string $id): void
    {
        $data = $this->validate(['note' => 'nullable|string|max:255']);
        $this->json(ReservationService::approve($this->user(), (int) $id, $data['note'] ?? null));
    }

    public function reject(string $id): void
    {
        $data = $this->validate(['note' => 'nullable|string|max:255']);
        $this->json(ReservationService::reject($this->user(), (int) $id, $data['note'] ?? null));
    }

    public function cancel(string $id): void
    {
        $data = $this->validate(['reason' => 'nullable|string|max:255']);
        $this->json(ReservationService::cancel($this->user(), (int) $id, $data['reason'] ?? null));
    }

    /** Queue for the same room/time as this booking. */
    public function queue(string $id): void
    {
        $user = $this->user();
        $data = $this->validate([
            'purpose'     => 'required|string|max:255',
            'type'        => 'nullable|in:MAKEUP,SPECIAL,DEFENSE,REVIEW,ORG',
            'offering_id' => 'nullable|int|exists:offerings,id',
            'section_id'  => 'nullable|int|exists:sections,id',
        ]);
        $res = ReservationService::show($user, (int) $id);
        $this->created(QueueService::join($user, $data + [
            'room_id' => $res['room']['id'], 'date' => $res['date'],
            'start_time' => $res['start_time'], 'end_time' => $res['end_time'], 'type' => $data['type'] ?? $res['type'],
        ]));
    }

    public function overwrite(string $id): void
    {
        $data = $this->validate([
            'reason'      => 'required|string|max:255',
            'type'        => 'nullable|in:MAKEUP,SPECIAL,DEFENSE,REVIEW,ORG',
            'purpose'     => 'nullable|string|max:255',
            'offering_id' => 'nullable|int|exists:offerings,id',
        ]);
        $this->created(OverwriteService::overwriteReservation($this->user(), (int) $id, $data));
    }
}
