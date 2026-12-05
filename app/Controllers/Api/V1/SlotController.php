<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\ValidationException;
use App\Services\SlotService;

/**
 * One-date changes to a class, by its teacher.
 *   POST   /meeting-slots/{id}/release   {"date","reason"?}  "There's no class in this hour" (anonymous, no notification)
 *   DELETE /meeting-slots/{id}/release   ?date=              take it back (if the room is still free)
 *   POST   /meeting-slots/{id}/changes   {"date","change_type":"MOVED","room_id"?,"start_time"?,"end_time"?,"reason"?}
 *                                        {"date","change_type":"ONLINE","meet_link"?:"https://meet.google.com/…","reason"?}
 *   GET    /slot-changes                 ?meeting_slot_id&date&change_type&mine=1
 *   DELETE /slot-changes/{id}            undo a move / online change
 *   GET    /slot-releases                ?date_from&date_to  Program Head/admin see who released; teachers see their own
 */
final class SlotController extends Controller
{
    public function release(string $id): void
    {
        $data = $this->validate(['date' => 'required|date', 'reason' => 'nullable|string|max:255']);
        $this->created(SlotService::release($this->user(), (int) $id, $data['date'], $data['reason'] ?? null));
    }

    public function unrelease(string $id): void
    {
        $date = (string) $this->request->query('date', '');
        if (!\App\Core\Validator::isDate($date)) {
            throw new ValidationException(['date' => ['Send ?date=YYYY-MM-DD.']]);
        }
        SlotService::unrelease($this->user(), (int) $id, $date);
        $this->noContent();
    }

    public function change(string $id): void
    {
        $data = $this->validate([
            'date'        => 'required|date',
            'change_type' => 'required|in:MOVED,ONLINE',
            'room_id'     => 'nullable|int|exists:rooms,id',
            'start_time'  => 'nullable|time|grid',
            'end_time'    => 'nullable|time|grid',
            'meet_link'   => 'nullable|url|max:255',
            'reason'      => 'nullable|string|max:255',
        ]);
        $this->created(SlotService::change($this->user(), (int) $id, $data));
    }

    public function changes(): void
    {
        $this->json(SlotService::changes($this->user(), $this->query()));
    }

    public function undoChange(string $id): void
    {
        SlotService::undoChange($this->user(), (int) $id);
        $this->noContent();
    }

    public function releases(): void
    {
        $this->json(SlotService::releases($this->user(), $this->query()));
    }
}
