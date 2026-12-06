<?php

declare(strict_types=1);

namespace App\Models;

/**
 * rooms — managed by the admin (full CRUD). "Delete" only hides a room
 * (deleted_at), so schedules, bookings and attendance that used it stay valid.
 * room_no is the system tracing number RM-0001, made from the id on create.
 */
final class Room extends Model
{
    protected static string $table = 'rooms';
    protected static array $columns = ['code', 'name', 'building', 'floor', 'capacity', 'room_type', 'is_active', 'notes', 'deleted_at', 'room_no'];
    protected static array $filters = [
        'room_type' => 't.room_type',
        'is_active' => 't.is_active',
        'building'  => 't.building',
        'floor'     => 't.floor',
    ];
    protected static array $searchable = ['t.code', 't.name', 't.room_no', 't.building', 't.notes'];
    protected static string $orderBy = 't.code';

    protected static function baseSelect(): string
    {
        return 'SELECT t.*, (SELECT COUNT(*) FROM room_photos p WHERE p.room_id = t.id) AS photo_count FROM rooms t';
    }

    /** Creates the room and gives it its tracing number (RM-0001). */
    public static function create(array $data): int
    {
        $id = parent::create($data);
        self::db()->execute("UPDATE rooms SET room_no = CONCAT('RM-', LPAD(id, 4, '0')) WHERE id = ?", [$id]);
        return $id;
    }

    /** Hide instead of delete (leader's decision, Dec 5 2026). */
    public static function hide(int $id): void
    {
        self::db()->execute('UPDATE rooms SET deleted_at = NOW(), is_active = 0 WHERE id = ?', [$id]);
    }

    public static function photos(int $roomId): array
    {
        return self::db()->fetchAll('SELECT id, file_path, caption, sort_order FROM room_photos WHERE room_id = ? ORDER BY sort_order, id', [$roomId]);
    }
}
