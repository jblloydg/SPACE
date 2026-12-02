<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Validator;
use App\Services\ScheduleDirector;

/**
 * GET /api/v1/students/{id}/schedule
 *     ?term_id=2          (default: active term)
 *     ?week_of=2026-12-07 (optional: concrete week with releases/overwrites)
 * GET /api/v1/me/schedule  same, for the logged-in student
 */
final class StudentScheduleController extends Controller
{
    public function show(string $id): void
    {
        $user = $this->user();
        $studentId = (int) $id;
        if ($studentId !== $user->id && !$user->can('schedule.view_any')) {
            throw HttpException::forbidden('You can only view your own schedule.');
        }

        $termId = $this->request->query('term_id');
        $termId = ($termId === null || $termId === '') ? null : (int) $termId;
        $weekOf = $this->request->query('week_of');

        if ($weekOf !== null && $weekOf !== '') {
            if (!Validator::isDate($weekOf)) {
                throw new HttpException(422, 'week_of must be a date in YYYY-MM-DD format.');
            }
            $schedule = ScheduleDirector::weekSchedule($studentId, $weekOf, $termId);
        } else {
            $schedule = ScheduleDirector::termSchedule($studentId, $termId);
        }
        $this->json($schedule->toArray());
    }

    public function mine(): void
    {
        $this->show((string) $this->user()->id);
    }
}
