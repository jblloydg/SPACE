<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Services\QueueService;

/**
 * /api/v1/queue — waiting for a taken slot (CLAUDE.md §4.8).
 *   GET    /queue            my entries with my position ?status=WAITING
 *   POST   /queue            {"room_id","type","date","start_time","end_time","purpose","offering_id"?,"section_id"?}
 *   GET    /queue/{id}
 *   DELETE /queue/{id}       leave the queue
 * The first waiting person is promoted automatically ("Scheduled · name") when the slot frees up.
 */
final class QueueController extends Controller
{
    public function index(): void
    {
        $this->json(QueueService::mine($this->user(), $this->query()));
    }

    public function show(string $id): void
    {
        $this->json(QueueService::show($this->user(), (int) $id));
    }

    public function store(): void
    {
        $data = $this->validate([
            'room_id'     => 'required|int|exists:rooms,id',
            'type'        => 'required|in:MAKEUP,SPECIAL,DEFENSE,REVIEW,ORG',
            'date'        => 'required|date',
            'start_time'  => 'required|time|grid',
            'end_time'    => 'required|time|grid',
            'purpose'     => 'required|string|max:255',
            'offering_id' => 'nullable|int|exists:offerings,id',
            'section_id'  => 'nullable|int|exists:sections,id',
        ]);
        $this->created(QueueService::join($this->user(), $data));
    }

    public function destroy(string $id): void
    {
        QueueService::leave($this->user(), (int) $id);
        $this->noContent();
    }
}
