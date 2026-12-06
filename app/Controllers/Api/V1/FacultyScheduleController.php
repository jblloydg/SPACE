<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Validator;
use App\Services\ScheduleDirector;

/**
 * GET /api/v1/faculty/{id}/schedule   a teacher's timetable (CLAUDE.md §4.5, §13)
 *     ?term_id=2           (default: active term)
 *     ?week_of=2026-12-07  (concrete week: releases, moved/online, overwrites,
 *                           holidays and DONE/ONGOING/NEXT/UPCOMING applied)
 * GET /api/v1/me/timetable  same, for the logged-in teacher
 */
final class FacultyScheduleController extends Controller
{
    public function show(string $id): void
    {
        $user = $this->user();
        $teacherId = (int) $id;
        if ($teacherId !== $user->id && !$user->can('schedule.view_any')) {
            throw HttpException::forbidden('You can only view your own timetable.');
        }
        $termId = $this->request->query('term_id');
        $termId = ($termId === null || $termId === '') ? null : (int) $termId;
        $weekOf = $this->request->query('week_of');
        if ($weekOf !== null && $weekOf !== '') {
            if (!Validator::isDate($weekOf)) {
                throw new HttpException(422, 'week_of must be a date in YYYY-MM-DD format.');
            }
            $schedule = ScheduleDirector::teacherWeekSchedule($teacherId, $weekOf, $termId);
        } else {
            $schedule = ScheduleDirector::teacherTermSchedule($teacherId, $termId);
        }
        $this->json($schedule->toArray());
    }

    public function mine(): void
    {
        $this->show((string) $this->user()->id);
    }
}
