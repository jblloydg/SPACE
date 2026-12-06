<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Services\BlockedDateService;

/**
 * /api/v1/blocked-dates — holidays, admin blocks, class suspensions (CLAUDE.md §4.6).
 *   GET    /blocked-dates          ?date_from&date_to&type   (everyone: shown on calendars)
 *   POST   /blocked-dates          admin {"blocked_date","type":"HOLIDAY|SUSPENSION|ADMIN","name","note"?,"room_id"?,"start_time"?}
 *                                  SUSPENSION cancels the covered bookings and notifies everyone affected
 *   PUT    /blocked-dates/{id}     admin {"name"?,"note"?}
 *   DELETE /blocked-dates/{id}     admin — hides it
 *   POST   /blocked-dates/sync     admin {"year"?} copy the year's public holidays (Nager.Date / fake list), source NAGER;
 *                                  502 HOLIDAY_SERVICE_DOWN when it cannot be reached (add them by hand; booking still works)
 */
final class BlockedDateController extends Controller
{
    public function sync(): void
    {
        $user = $this->authorize('blocked_dates.manage');
        $data = $this->validate(['year' => 'nullable|int|between:2020,2100'], false);
        $this->json(BlockedDateService::syncHolidays($user, (int) ($data['year'] ?? date('Y'))));
    }

    public function index(): void
    {
        $this->user();
        $q = $this->query();
        $where = ['deleted_at IS NULL'];
        $params = [];
        foreach (['date_from' => 'blocked_date >= ?', 'date_to' => 'blocked_date <= ?', 'type' => 'type = ?'] as $p => $sql) {
            if (!empty($q[$p])) {
                $where[] = $sql;
                $params[] = $q[$p];
            }
        }
        $this->json(Database::getInstance()->fetchAll('SELECT * FROM blocked_dates WHERE ' . implode(' AND ', $where) . ' ORDER BY blocked_date', $params));
    }

    public function show(string $id): void
    {
        $this->user();
        $this->json(Database::getInstance()->fetch('SELECT * FROM blocked_dates WHERE id = ?', [(int) $id]) ?? throw HttpException::notFound('Blocked date'));
    }

    public function store(): void
    {
        $user = $this->authorize('blocked_dates.manage');
        $data = $this->validate([
            'blocked_date' => 'required|date',
            'type'         => 'required|in:HOLIDAY,SUSPENSION,ADMIN',
            'name'         => 'required|string|max:150',
            'note'         => 'nullable|string|max:255',
            'room_id'      => 'nullable|int|exists:rooms,id',
            'start_time'   => 'nullable|time|grid',
        ]);
        $this->created(BlockedDateService::create($user, $data));
    }

    public function update(string $id): void
    {
        $this->authorize('blocked_dates.manage');
        // name may be left out, but if it is sent it cannot be empty (the column is NOT NULL).
        $data = $this->validate(['name' => 'required|string|max:150', 'note' => 'nullable|string|max:255']);
        $db = Database::getInstance();
        $db->fetch('SELECT id FROM blocked_dates WHERE id = ?', [(int) $id]) ?? throw HttpException::notFound('Blocked date');
        foreach ($data as $col => $value) {
            $db->execute("UPDATE blocked_dates SET `$col` = ? WHERE id = ?", [$value, (int) $id]); // $col from the rule keys above
        }
        $this->json($db->fetch('SELECT * FROM blocked_dates WHERE id = ?', [(int) $id]));
    }

    public function destroy(string $id): void
    {
        $this->authorize('blocked_dates.manage');
        BlockedDateService::hide((int) $id);
        $this->noContent();
    }
}
