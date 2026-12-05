<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Room;
use App\Services\AuditLogger;
use App\Services\RoomService;

/**
 * /api/v1/rooms — rooms (admin CRUD) + Vacant Room Finder + room schedule.
 *
 *   GET    /rooms                ?q&room_type=CLASSROOM|LABORATORY&is_active&include_hidden=1 (admin)
 *   GET    /rooms/vacant         ?at=2026-12-07T08:00&duration=90&capacity=30&room_type=
 *   GET    /rooms/{id}           with photos
 *   GET    /rooms/{id}/schedule  ?date=2026-12-07&days=1|7
 *   POST   /rooms                admin {"code","name","room_type","building","floor","capacity","notes"}
 *   PUT    /rooms/{id}           admin (partial); {"restore":true} un-hides
 *   DELETE /rooms/{id}           admin — HIDES the room (never really deleted)
 *   POST   /rooms/{id}/photos    admin, multipart "photo" (jpg/png/webp, max 3 MB), "caption"
 *   DELETE /rooms/{id}/photos/{photoId}
 */
final class RoomController extends Controller
{
    private const MAX_PHOTO_BYTES = 3 * 1024 * 1024;

    public function index(): void
    {
        $user = $this->authorize('rooms.view');
        $showHidden = $this->request->query('include_hidden') === '1' && $user->can('rooms.manage');
        [$rows, $meta] = Room::list($this->query(), $showHidden ? '' : 't.deleted_at IS NULL');
        $this->json($rows, 200, $meta);
    }

    public function show(string $id): void
    {
        $this->authorize('rooms.view');
        $room = Room::findOrFail((int) $id, 'Room');
        $room['photos'] = Room::photos((int) $id);
        $this->json($room);
    }

    public function vacant(): void
    {
        $this->authorize('rooms.view');
        $q = $this->request;
        $at = $q->query('at');
        if ($at !== null && $at !== '' && strtotime((string) $at) === false) {
            throw new ValidationException(['at' => ['Use a date-time like 2026-12-07T08:00.']]);
        }
        [$rows, $meta] = RoomService::vacant(
            $at,
            max(15, min(900, (int) $q->query('duration', 60))),
            max(0, (int) $q->query('capacity', 0)),
            $q->query('room_type')
        );
        $this->json($rows, 200, $meta);
    }

    public function schedule(string $id): void
    {
        $viewer = $this->authorize('rooms.view');
        Room::findOrFail((int) $id, 'Room');
        $date = (string) $this->request->query('date', date('Y-m-d'));
        if (!Validator::isDate($date)) {
            throw new ValidationException(['date' => ['Must be a date in YYYY-MM-DD format.']]);
        }
        $days = (int) $this->request->query('days', 1) === 7 ? 7 : 1;
        $this->json(RoomService::schedule((int) $id, $date, $days, $viewer), 200, ['date' => $date, 'days' => $days]);
    }

    public function store(): void
    {
        $this->authorize('rooms.manage');
        $data = $this->validate($this->rules());
        $data['code'] = strtoupper($data['code']);
        unset($data['restore']);
        $id = Room::create($data);
        AuditLogger::log(AuditLogger::CREATE, 'room', $id, ['code' => $data['code']]);
        $this->created(Room::find($id));
    }

    public function update(string $id): void
    {
        $this->authorize('rooms.manage');
        Room::findOrFail((int) $id, 'Room');
        $data = $this->validate($this->rules((int) $id));
        if (isset($data['code'])) {
            $data['code'] = strtoupper($data['code']);
        }
        if (!empty($data['restore'])) {
            $data['deleted_at'] = null;
            $data['is_active'] = 1;
        }
        unset($data['restore']);
        Room::update((int) $id, $data);
        AuditLogger::log(AuditLogger::UPDATE, 'room', (int) $id, array_keys($data));
        $this->json(Room::find((int) $id));
    }

    /** Hide, never delete (decision Dec 5): its history stays. */
    public function destroy(string $id): void
    {
        $this->authorize('rooms.manage');
        Room::findOrFail((int) $id, 'Room');
        Room::hide((int) $id);
        AuditLogger::log(AuditLogger::DELETE, 'room', (int) $id, ['hidden' => true]);
        $this->noContent();
    }

    public function addPhoto(string $id): void
    {
        $this->authorize('rooms.manage');
        $room = Room::findOrFail((int) $id, 'Room');
        $file = $_FILES['photo'] ?? null;
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new ValidationException(['photo' => ['Attach an image file named "photo".']]);
        }
        if ($file['size'] > self::MAX_PHOTO_BYTES) {
            throw new ValidationException(['photo' => ['The photo must be 3 MB or smaller.']]);
        }
        // Check the real content, not the file name (a renamed script must fail).
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][mime_content_type($file['tmp_name']) ?: ''] ?? null;
        if ($ext === null) {
            throw new ValidationException(['photo' => ['Only JPG, PNG or WEBP images.']]);
        }
        $dir = __DIR__ . '/../../../../public/uploads/rooms';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new HttpException(500, 'Cannot create the upload folder.');
        }
        $name = strtolower($room['room_no'] ?? ('room-' . $room['id'])) . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], "$dir/$name")) {
            throw new HttpException(500, 'Could not save the photo.');
        }
        $caption = mb_substr(trim((string) $this->request->input('caption', '')), 0, 150) ?: null;
        $photoId = \App\Core\Database::getInstance()->insert(
            'INSERT INTO room_photos (room_id, file_path, caption) VALUES (?, ?, ?)',
            [$room['id'], "uploads/rooms/$name", $caption]
        );
        $this->created(['id' => $photoId, 'file_path' => "uploads/rooms/$name", 'caption' => $caption]);
    }

    public function deletePhoto(string $id, string $photoId): void
    {
        $this->authorize('rooms.manage');
        $db = \App\Core\Database::getInstance();
        $photo = $db->fetch('SELECT * FROM room_photos WHERE id = ? AND room_id = ?', [(int) $photoId, (int) $id])
            ?? throw HttpException::notFound('Photo');
        $db->execute('DELETE FROM room_photos WHERE id = ?', [$photo['id']]);
        $file = __DIR__ . '/../../../../public/' . $photo['file_path'];
        if (is_file($file)) {
            unlink($file);
        }
        $this->noContent();
    }

    private function rules(?int $ignoreId = null): array
    {
        return [
            'code'      => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9 .-]+$/', 'unique:rooms,code,' . ($ignoreId ?? '')],
            'name'      => 'required|string|max:100',
            'room_type' => 'required|in:CLASSROOM,LABORATORY',
            'building'  => 'nullable|string|max:100',
            'floor'     => 'nullable|int|between:0,20',
            'capacity'  => 'nullable|int|between:1,1000',
            'is_active' => 'nullable|bool',
            'notes'     => 'nullable|string|max:255',
            'restore'   => 'nullable|bool',
        ];
    }
}
