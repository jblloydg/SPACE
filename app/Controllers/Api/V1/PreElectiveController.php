<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Models\PreElective;

/** /api/v1/pre-electives  (BAN, MGD, MMD, ...) */
final class PreElectiveController extends Controller
{
    public function index(): void
    {
        $this->authorize('catalog.view');
        [$rows, $meta] = PreElective::list($this->query());
        $this->json($rows, 200, $meta);
    }

    public function show(string $id): void
    {
        $this->authorize('catalog.view');
        $this->json(PreElective::findOrFail((int) $id, 'Pre-elective'));
    }

    public function store(): void
    {
        $this->authorize('pre_electives.manage');
        $data = $this->validate($this->rules());
        $data['code'] = strtoupper($data['code']);
        $id = PreElective::create($data);
        $this->created(PreElective::find($id));
    }

    public function update(string $id): void
    {
        $this->authorize('pre_electives.manage');
        PreElective::findOrFail((int) $id, 'Pre-elective');
        $data = $this->validate($this->rules((int) $id));
        if (isset($data['code'])) {
            $data['code'] = strtoupper($data['code']);
        }
        PreElective::update((int) $id, $data);
        $this->json(PreElective::find((int) $id));
    }

    public function destroy(string $id): void
    {
        $this->authorize('pre_electives.manage');
        PreElective::findOrFail((int) $id, 'Pre-elective');
        PreElective::delete((int) $id); // 409 if sections use it
        $this->noContent();
    }

    private function rules(?int $ignoreId = null): array
    {
        return [
            'code'        => ['required', 'string', 'regex:/^[A-Za-z]{2,10}$/', 'unique:pre_electives,code,' . ($ignoreId ?? '')],
            'name'        => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'is_active'   => 'nullable|bool',
        ];
    }
}
