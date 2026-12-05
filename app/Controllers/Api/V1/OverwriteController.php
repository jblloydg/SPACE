<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Services\OverwriteService;

/**
 * /api/v1/overwrites — "Overwritten · Scheduled · (name)" (CLAUDE.md §4.9, decisions Dec 5).
 *   GET  /overwrites            the ones I am part of (Reserved or Scheduled); admin: all  ?status&date&room_id&source
 *   GET  /overwrites/{id}       with the full chain (original -> A -> B …)
 *   POST /overwrites/{id}/undo  {"note"?} only Scheduled or Reserved — never the Program Head
 *   POST /meeting-slots/{id}/overwrite  {"date","reason","type"?,"purpose"?}  take one date of someone's class
 */
final class OverwriteController extends Controller
{
    public function index(): void
    {
        $this->json(OverwriteService::listFor($this->user(), $this->query()));
    }

    public function show(string $id): void
    {
        $this->json(OverwriteService::show($this->user(), (int) $id));
    }

    public function undo(string $id): void
    {
        $data = $this->validate(['note' => 'nullable|string|max:255']);
        $this->json(OverwriteService::undo($this->user(), (int) $id, $data['note'] ?? null));
    }

    public function overwriteClass(string $id): void
    {
        $data = $this->validate([
            'date'        => 'required|date',
            'reason'      => 'required|string|max:255',
            'type'        => 'nullable|in:MAKEUP,SPECIAL,DEFENSE,REVIEW,ORG',
            'purpose'     => 'nullable|string|max:255',
            'offering_id' => 'nullable|int|exists:offerings,id',
        ]);
        $this->created(OverwriteService::overwriteClass($this->user(), (int) $id, $data));
    }
}
