<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\ValidationException;
use App\Services\LockService;

/**
 * /api/v1/slot-locks — "[Name] is claiming this room…" (CLAUDE.md §4.10).
 *   GET    /slot-locks/status ?room_id=3&date=2026-12-07   (or ?offering_id=5)   polled every ~2 s
 *   POST   /slot-locks        {"room_id","date","action":"RESERVE|OVERWRITE|QUEUE"} or {"offering_id","action":"CLAIM"}
 *   DELETE /slot-locks        same body/query: release my lock
 * 423 LOCKED (with the holder's name) when someone else holds it.
 */
final class SlotLockController extends Controller
{
    public function status(): void
    {
        $user = $this->user();
        $this->json(LockService::status($this->keyFrom($this->request->queryAll()), $user));
    }

    public function take(): void
    {
        $user = $this->user();
        $data = $this->validate(['action' => 'required|in:RESERVE,OVERWRITE,QUEUE,CLAIM']);
        $this->json(LockService::take($this->keyFrom($this->request->all()), $data['action'], $user));
    }

    public function release(): void
    {
        $user = $this->user();
        LockService::release($this->keyFrom($this->request->all() + $this->request->queryAll()), $user);
        $this->noContent();
    }

    private function keyFrom(array $in): string
    {
        if (!empty($in['offering_id']) && ctype_digit((string) $in['offering_id'])) {
            return LockService::offeringKey((int) $in['offering_id']);
        }
        if (!empty($in['room_id']) && ctype_digit((string) $in['room_id']) && !empty($in['date']) && \App\Core\Validator::isDate((string) $in['date'])) {
            return LockService::roomKey((int) $in['room_id'], (string) $in['date']);
        }
        throw new ValidationException(['room_id' => ['Send room_id + date, or offering_id.']]);
    }
}
