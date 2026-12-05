<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Services\PetitionService;

/**
 * /api/v1/petitions — petition / summer classes (CLAUDE.md §4.12). Demand only, not enrollment.
 *   GET    /petitions                      ?term_id&status&subject_id&kind&mine=1
 *   GET    /petitions/demand               ?term_id   petitioners per subject (chart)
 *   POST   /petitions                      student {"subject_id","kind":"SUMMER|REGULAR","term_id"?,
 *                                                   "availability":[{"day_of_week":2,"start_time":"13:00","end_time":"17:00"}],"note"?}
 *   GET    /petitions/{id}                 (+ demand / best slots for the Program Head)
 *   GET    /petitions/{id}/demand          ?minutes=90  best slots ("fits 22 of 27") + heat map
 *   POST   /petitions/{id}/sign            student {"availability":[…],"note"?}
 *   DELETE /petitions/{id}/sign            withdraw my signature
 *   POST   /petitions/{id}/open            Program Head
 *   POST   /petitions/{id}/claim           teacher (first claim wins)
 *   POST   /petitions/{id}/confirm-claim   Program Head {"accept":true|false}
 *   POST   /petitions/{id}/schedule        Program Head {"room_id","day_of_week","start_time","end_time","section_id"?}
 *   POST   /petitions/{id}/close           Program Head
 *   POST   /petitions/{id}/cancel          Program Head (or the creator if alone) {"note"?}
 */
final class PetitionController extends Controller
{
    public function index(): void
    {
        $this->json(PetitionService::list($this->user(), $this->query()));
    }

    public function demandBySubject(): void
    {
        $this->authorize('petitions.manage');
        $termId = $this->request->query('term_id');
        $this->json(PetitionService::demandBySubject($termId === null || $termId === '' ? null : (int) $termId));
    }

    public function show(string $id): void
    {
        $this->json(PetitionService::show($this->user(), (int) $id));
    }

    public function demand(string $id): void
    {
        $this->authorize('petitions.manage');
        $minutes = max(30, min(300, (int) $this->request->query('minutes', 90)));
        $minutes -= $minutes % 15;
        $this->json(PetitionService::demand((int) $id, $minutes));
    }

    public function store(): void
    {
        $data = $this->validate([
            'subject_id'   => 'required|int|exists:subjects,id',
            'term_id'      => 'nullable|int|exists:terms,id',
            'kind'         => 'nullable|in:SUMMER,REGULAR',
            'availability' => 'required|array',
            'note'         => 'nullable|string|max:255',
        ]);
        $this->created(PetitionService::create($this->user(), $data));
    }

    public function sign(string $id): void
    {
        $data = $this->validate(['availability' => 'required|array', 'note' => 'nullable|string|max:255']);
        $this->json(PetitionService::sign($this->user(), (int) $id, $data));
    }

    public function unsign(string $id): void
    {
        $this->json(PetitionService::unsign($this->user(), (int) $id));
    }

    public function open(string $id): void
    {
        $this->json(PetitionService::open($this->user(), (int) $id));
    }

    public function claim(string $id): void
    {
        $this->json(PetitionService::claim($this->user(), (int) $id));
    }

    public function confirmClaim(string $id): void
    {
        $data = $this->validate(['accept' => 'nullable|bool']);
        $this->json(PetitionService::confirmClaim($this->user(), (int) $id, $data['accept'] ?? true));
    }

    public function schedule(string $id): void
    {
        $data = $this->validate([
            'room_id'     => 'required|int|exists:rooms,id',
            'day_of_week' => 'required|int|between:1,7',
            'start_time'  => 'required|time|grid',
            'end_time'    => 'required|time|grid',
            'section_id'  => 'nullable|int|exists:sections,id',
        ]);
        $data['start_time'] = substr($data['start_time'], 0, 5);
        $data['end_time'] = substr($data['end_time'], 0, 5);
        $this->json(PetitionService::schedule($this->user(), (int) $id, $data));
    }

    public function close(string $id): void
    {
        $this->json(PetitionService::close($this->user(), (int) $id));
    }

    public function cancel(string $id): void
    {
        $data = $this->validate(['note' => 'nullable|string|max:255']);
        $this->json(PetitionService::cancel($this->user(), (int) $id, $data['note'] ?? null));
    }
}
