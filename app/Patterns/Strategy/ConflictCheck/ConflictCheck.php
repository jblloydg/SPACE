<?php

declare(strict_types=1);

namespace App\Patterns\Strategy\ConflictCheck;

/**
 * STRATEGY PATTERN — one class per conflict rule (CLAUDE.md §4.6):
 * RoomIsFree, TeacherIsFree, SectionIsFree. A reservation type lists which
 * ones apply; ReservationService runs them all and collects the problems.
 *
 * $req keys: room_id, date, start_time, end_time, teacher_id?, section_id?,
 *            offering_id?, ignore_reservation_ids (array)
 * Returns a list of conflicts: [{check, kind, id, label, start_time, end_time, holder?}]
 */
interface ConflictCheck
{
    public function name(): string;

    public function check(array $req): array;
}
