<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\ValidationException;
use App\Models\Term;

/** /api/v1/terms */
final class TermController extends Controller
{
    private const RULES = [
        'school_year' => ['required', 'string', 'regex:/^\d{4}-\d{4}$/'],
        'semester'    => 'required|in:FIRST,SECOND,SUMMER',
        'label'       => 'nullable|string|max:60',
        'start_date'  => 'required|date',
        'end_date'    => 'required|date',
        'is_active'   => 'nullable|bool',
    ];

    public function index(): void
    {
        $this->authorize('catalog.view');
        [$rows, $meta] = Term::list($this->query());
        $this->json($rows, 200, $meta);
    }

    public function show(string $id): void
    {
        $this->authorize('catalog.view');
        $this->json(Term::findOrFail((int) $id, 'Term'));
    }

    public function store(): void
    {
        $this->authorize('terms.manage');
        $data = $this->validate(self::RULES);
        $this->checkDates($data);
        $data['label'] ??= self::defaultLabel($data);

        $makeActive = !empty($data['is_active']);
        $data['is_active'] = 0; // activate() below keeps the "only one active" rule
        $id = Term::create($data);
        if ($makeActive) {
            Term::activate($id);
        }
        $this->created(Term::find($id));
    }

    public function update(string $id): void
    {
        $this->authorize('terms.manage');
        $term = Term::findOrFail((int) $id, 'Term');
        $data = $this->validate(self::RULES);
        $this->checkDates(array_merge($term, $data));

        if (array_key_exists('is_active', $data)) {
            if ($data['is_active']) {
                Term::activate((int) $id);
            }
            $data['is_active'] = $data['is_active'] ? 1 : 0;
        }
        Term::update((int) $id, $data);
        $this->json(Term::find((int) $id));
    }

    public function destroy(string $id): void
    {
        $this->authorize('terms.manage');
        Term::findOrFail((int) $id, 'Term');
        Term::delete((int) $id); // 409 if sections still use it
        $this->noContent();
    }

    /** POST /terms/{id}/activate */
    public function activate(string $id): void
    {
        $this->authorize('terms.manage');
        Term::findOrFail((int) $id, 'Term');
        Term::activate((int) $id);
        $this->json(Term::find((int) $id));
    }

    private function checkDates(array $data): void
    {
        if (isset($data['start_date'], $data['end_date']) && $data['end_date'] <= $data['start_date']) {
            throw new ValidationException(['end_date' => ['End date must be after the start date.']]);
        }
        if (isset($data['school_year'])) {
            [$a, $b] = array_map('intval', explode('-', $data['school_year']));
            if ($b !== $a + 1) {
                throw new ValidationException(['school_year' => ['Second year must be the first year + 1 (e.g. 2026-2027).']]);
            }
        }
    }

    private static function defaultLabel(array $d): string
    {
        $sem = ['FIRST' => '1st Sem', 'SECOND' => '2nd Sem', 'SUMMER' => 'Summer'][$d['semester']];
        return "$sem {$d['school_year']}";
    }
}
