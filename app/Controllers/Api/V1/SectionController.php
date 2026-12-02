<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Domain\User;
use App\Models\Section;
use App\Models\UserModel;
use App\Services\Scope;
use App\Services\SectionCodeGenerator;

/**
 * /api/v1/sections
 * The code is generated (IT1A / ITBAN3A) unless the adviser types one.
 */
final class SectionController extends Controller
{
    private const RULES = [
        'term_id'         => 'required|int|exists:terms,id',
        'year_level'      => 'required|int|between:1,4',
        'pre_elective_id' => 'nullable|int|exists:pre_electives,id',
        'letter'          => ['required', 'string', 'regex:/^[A-Za-z]$/'],
        'code'            => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/'],
        'adviser_id'      => 'nullable|int|exists:users,id',
        'mayor_id'        => 'nullable|int|exists:users,id',
    ];

    public function index(): void
    {
        $this->authorize('catalog.view');
        [$rows, $meta] = Section::list($this->query());
        $this->json($rows, 200, $meta);
    }

    public function show(string $id): void
    {
        $this->authorize('catalog.view');
        $this->json(Section::findOrFail((int) $id, 'Section'));
    }

    /** GET /sections/preview-code?year_level=3&pre_elective_id=1&letter=A */
    public function previewCode(): void
    {
        $this->authorize('catalog.view');
        $q = $this->query();
        $year = (int) ($q['year_level'] ?? 0);
        $pe = isset($q['pre_elective_id']) && $q['pre_elective_id'] !== '' ? (int) $q['pre_elective_id'] : null;
        SectionCodeGenerator::assertValidCombination($year, $pe);
        $letter = (string) ($q['letter'] ?? 'A');
        $this->json(['code' => SectionCodeGenerator::generate($year, SectionCodeGenerator::preElectiveCode($pe), $letter)]);
    }

    public function store(): void
    {
        $user = $this->authorize('sections.manage');
        $data = $this->validate(self::RULES);
        $data['letter'] = strtoupper($data['letter']);
        $data['pre_elective_id'] ??= null;

        // A batch adviser (not admin/program head) creates sections for themself.
        if (!Scope::oversees($user)) {
            $data['adviser_id'] = $user->id;
        }
        $this->finalize($data, null, $user);
        $id = Section::create($data);
        $this->created(Section::find($id));
    }

    public function update(string $id): void
    {
        $user = $this->authorize('sections.manage');
        $section = Section::findOrFail((int) $id, 'Section');
        if (!Scope::canManageSection($user, $section)) {
            throw HttpException::forbidden('You can only edit sections you advise.');
        }
        $data = $this->validate(self::RULES);
        if (isset($data['letter'])) {
            $data['letter'] = strtoupper($data['letter']);
        }
        if (array_key_exists('adviser_id', $data) && !Scope::oversees($user)) {
            unset($data['adviser_id']); // advisers cannot hand their section to someone else
        }

        $merged = array_merge($section, $data);
        $structureChanged = (bool) array_intersect_key($data, array_flip(['year_level', 'pre_elective_id', 'letter']));
        if ($structureChanged && !isset($data['code'])) {
            $merged['code'] = null; // regenerate
        }
        $this->finalize($merged, (int) $id, $user);
        $data['code'] = $merged['code'];
        Section::update((int) $id, $data);
        $this->json(Section::find((int) $id));
    }

    public function destroy(string $id): void
    {
        $user = $this->authorize('sections.manage');
        $section = Section::findOrFail((int) $id, 'Section');
        if (!Scope::canManageSection($user, $section)) {
            throw HttpException::forbidden('You can only delete sections you advise.');
        }
        Section::delete((int) $id); // 409 while offerings exist
        $this->noContent();
    }

    /** Shared rules for create/update: year/pre-elective combo, code, unique, role checks. */
    private function finalize(array &$data, ?int $sectionId, User $user): void
    {
        $pe = $data['pre_elective_id'] === null ? null : (int) $data['pre_elective_id'];
        SectionCodeGenerator::assertValidCombination((int) $data['year_level'], $pe);

        $data['code'] = strtoupper($data['code'] ?? '') ?: SectionCodeGenerator::generate(
            (int) $data['year_level'],
            SectionCodeGenerator::preElectiveCode($pe),
            $data['letter']
        );
        SectionCodeGenerator::assertUniqueInTerm($data['code'], (int) $data['term_id'], $sectionId);

        if (!empty($data['adviser_id']) && !UserModel::hasRole((int) $data['adviser_id'], 'BATCH_ADVISER')) {
            throw new ValidationException(['adviser_id' => ['That user is not a batch adviser.']]);
        }
        if (!empty($data['mayor_id']) && !UserModel::hasRole((int) $data['mayor_id'], 'MAYOR')) {
            throw new ValidationException(['mayor_id' => ['That user does not have the Mayor role.']]);
        }
    }
}
