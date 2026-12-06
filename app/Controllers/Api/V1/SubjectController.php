<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Models\Subject;

/**
 * /api/v1/subjects — the course catalog (full CRUD: admin and Program Head).
 * Each subject has a system tracing number (SUBJ-0001), a description and a
 * type: LECTURE, LABORATORY or LEC_LAB. DELETE only hides it.
 * ?include_hidden=1 (managers) also lists hidden subjects.
 */
final class SubjectController extends Controller
{
    public function index(): void
    {
        $user = $this->authorize('catalog.view');
        $showHidden = $this->request->query('include_hidden') === '1' && $user->can('subjects.manage');
        [$rows, $meta] = Subject::list($this->query(), $showHidden ? '' : 't.deleted_at IS NULL');
        $this->json($rows, 200, $meta);
    }

    public function show(string $id): void
    {
        $this->authorize('catalog.view');
        $this->json(Subject::findOrFail((int) $id, 'Subject'));
    }

    public function store(): void
    {
        $this->authorize('subjects.manage');
        $data = $this->validate($this->rules());
        $data['code'] = strtoupper(preg_replace('/\s+/', ' ', $data['code']));
        unset($data['restore']);
        $this->created(Subject::find(Subject::create($data)));
    }

    public function update(string $id): void
    {
        $this->authorize('subjects.manage');
        Subject::findOrFail((int) $id, 'Subject');
        $data = $this->validate($this->rules((int) $id));
        if (isset($data['code'])) {
            $data['code'] = strtoupper(preg_replace('/\s+/', ' ', $data['code']));
        }
        if (!empty($data['restore'])) {
            $data['deleted_at'] = null;
        }
        unset($data['restore']);
        Subject::update((int) $id, $data);
        $this->json(Subject::find((int) $id));
    }

    public function destroy(string $id): void
    {
        $this->authorize('subjects.manage');
        Subject::findOrFail((int) $id, 'Subject');
        Subject::hide((int) $id); // hidden, never really deleted: offerings and reports keep it
        $this->noContent();
    }

    private function rules(?int $ignoreId = null): array
    {
        return [
            'code'            => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9 .-]+$/', 'unique:subjects,code,' . ($ignoreId ?? '')],
            'title'           => 'required|string|max:150',
            'description'     => 'nullable|string|max:2000',
            'subject_type'    => 'nullable|in:LECTURE,LABORATORY,LEC_LAB',
            'units'           => 'required|numeric|between:0,10',
            'lecture_hours'   => 'nullable|numeric|between:0,20',
            'lab_hours'       => 'nullable|numeric|between:0,20',
            'year_level'      => 'nullable|int|between:1,4',
            'semester'        => 'nullable|in:FIRST,SECOND,SUMMER',
            'pre_elective_id' => 'nullable|int|exists:pre_electives,id',
            'is_active'       => 'nullable|bool',
            'restore'         => 'nullable|bool', // un-hide a hidden subject
        ];
    }
}
