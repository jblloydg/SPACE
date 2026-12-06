<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Services\ReportService;

/**
 * /api/v1/reports — dashboards (Program Head + admin; a teacher sees only their own load).
 *   GET /reports/summary                          tiles + small charts (admin/Program Head dashboard)
 *   GET /reports/daily?date=&teacher_id=&section_id=&status=
 *                                                 every class that day: holding class / online / no class …,
 *                                                 DONE/ONGOING/NEXT/UPCOMING, enrolled count, room used
 *   GET /reports/faculty-activity?month=2026-12   who teaches on which day, chart per day
 *   GET /reports/teaching-load?term_id=           faculty -> subjects -> enrolled students
 *   GET /reports/room-usage?date_from=&date_to=   scheduled vs used vs booked hours, "Others", peak hours
 *   GET /faculty/{id}/load?term_id=               one teacher's subjects + student counts (self, PH, admin)
 */
final class ReportController extends Controller
{
    public function summary(): void
    {
        $this->viewer();
        $this->json(ReportService::summary());
    }

    public function daily(): void
    {
        $this->viewer();
        $q = $this->query();
        $date = $q['date'] ?? date('Y-m-d');
        if (!Validator::isDate($date)) {
            throw new ValidationException(['date' => ['Must be a date in YYYY-MM-DD format.']]);
        }
        $this->json(ReportService::daily($date, array_filter([
            'teacher_id' => $q['teacher_id'] ?? null, 'section_id' => $q['section_id'] ?? null, 'status' => $q['status'] ?? null,
        ])));
    }

    public function facultyActivity(): void
    {
        $this->viewer();
        $this->json(ReportService::facultyActivity((string) $this->request->query('month', date('Y-m'))));
    }

    public function teachingLoad(): void
    {
        $this->viewer();
        $termId = $this->request->query('term_id');
        $this->json(ReportService::teachingLoad($termId === null || $termId === '' ? null : (int) $termId));
    }

    public function roomUsage(): void
    {
        $this->viewer();
        $from = (string) $this->request->query('date_from', date('Y-m-01'));
        $to = (string) $this->request->query('date_to', date('Y-m-d'));
        if (!Validator::isDate($from) || !Validator::isDate($to)) {
            throw new ValidationException(['date_from' => ['Use YYYY-MM-DD for date_from and date_to.']]);
        }
        $this->json(ReportService::roomUsage($from, $to));
    }

    /** One teacher's load: the teacher themself, the Program Head or admin. */
    public function facultyLoad(string $id): void
    {
        $user = $this->user();
        if ((int) $id !== $user->id && !$user->can('reports.view')) {
            throw HttpException::forbidden('You can only see your own teaching load.');
        }
        $termId = $this->request->query('term_id');
        $data = ReportService::teachingLoad($termId === null || $termId === '' ? null : (int) $termId, (int) $id);
        $this->json($data['faculty'][0] ?? ['teacher' => ['id' => (int) $id], 'subjects' => [], 'subject_count' => 0, 'student_count' => 0, 'units' => 0]);
    }

    private function viewer(): void
    {
        $this->authorize('reports.view'); // Program Head (and admin via '*')
    }
}
