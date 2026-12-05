<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Models\MeetingSlot;
use App\Models\Offering;
use App\Services\Scope;

/** /api/v1/meeting-slots — weekly day/time/room pattern of an offering. */
final class MeetingSlotController extends Controller
{
    private const RULES = [
        'offering_id' => 'required|int|exists:offerings,id',
        'day_of_week' => 'required|int|between:1,7',
        'start_time'  => 'required|time|grid', // 15-minute grid, 7:00–22:00 by default
        'end_time'    => 'required|time|grid',
        'room_id'     => 'nullable|int|exists:rooms,id',
        'slot_type'   => 'nullable|in:LEC,LAB',
    ];

    public function index(): void
    {
        $this->authorize('catalog.view');
        [$rows, $meta] = MeetingSlot::list($this->query());
        $this->json($rows, 200, $meta);
    }

    public function show(string $id): void
    {
        $this->authorize('catalog.view');
        $this->json(MeetingSlot::findOrFail((int) $id, 'Meeting slot'));
    }

    public function store(): void
    {
        $user = $this->user();
        $data = $this->validate(self::RULES);
        $offering = Offering::findOrFail($data['offering_id'], 'Offering');
        $this->assertManage($user, $offering);
        $data['slot_type'] ??= 'LEC';
        $this->checkTimesAndRoom($data, (int) $offering['term_id'], null);
        $this->created(MeetingSlot::find(MeetingSlot::create($data)));
    }

    public function update(string $id): void
    {
        $user = $this->user();
        $slot = MeetingSlot::findOrFail((int) $id, 'Meeting slot');
        $this->assertManage($user, $slot);
        $data = $this->validate(self::RULES);
        unset($data['offering_id']); // a slot cannot move to another offering
        $this->checkTimesAndRoom(array_merge($slot, $data), (int) $slot['term_id'], (int) $id);
        MeetingSlot::update((int) $id, $data);
        $this->json(MeetingSlot::find((int) $id));
    }

    public function destroy(string $id): void
    {
        $user = $this->user();
        $slot = MeetingSlot::findOrFail((int) $id, 'Meeting slot');
        $this->assertManage($user, $slot);
        MeetingSlot::delete((int) $id);
        $this->noContent();
    }

    /**
     * Who may edit a class's weekly room/day/time (leader's decision, Dec 5):
     * the claiming teacher, plus the section's batch adviser, the Program Head and admin.
     */
    private function assertManage($user, array $offeringOrSlot): void
    {
        $adviserOk = $user->can('meeting_slots.manage') && Scope::canManageSection($user, ['adviser_id' => $offeringOrSlot['adviser_id']]);
        $teacherOk = $user->can('slots.manage_own') && Scope::isTeacherOf($user, ['teacher_id' => $offeringOrSlot['teacher_id']]);
        if (!$adviserOk && !$teacherOk) {
            throw HttpException::forbidden('Only the claiming teacher or the batch adviser of this section can edit its meeting slots.');
        }
    }

    /** End after start; the room must not already be used at that time (same term). */
    private function checkTimesAndRoom(array $d, int $termId, ?int $slotId): void
    {
        $start = substr((string) $d['start_time'], 0, 8);
        $end = substr((string) $d['end_time'], 0, 8);
        if (strlen($start) === 5) { $start .= ':00'; }
        if (strlen($end) === 5) { $end .= ':00'; }
        if ($end <= $start) {
            throw new ValidationException(['end_time' => ['End time must be after the start time.']]);
        }
        if (!empty($d['room_id'])) {
            $clash = MeetingSlot::findRoomClash((int) $d['room_id'], (int) $d['day_of_week'], $start, $end, $termId, $slotId);
            if ($clash !== null) {
                throw HttpException::conflict(sprintf(
                    'Room is already used by %s %s from %s to %s.',
                    $clash['section_code'], $clash['subject_code'], substr($clash['start_time'], 0, 5), substr($clash['end_time'], 0, 5)
                ));
            }
        }
    }
}
