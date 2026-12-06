<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Cookie;
use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Session;
use App\Services\ProfileService;
use App\Services\QrService;
use App\Services\SettingsService;

/**
 * /api/v1/me — the logged-in user, profile, active role and cookie preferences.
 * A front-end calls GET /me first: it returns the CSRF token to send as the
 * X-CSRF-Token header on every POST/PUT/DELETE.
 */
final class MeController extends Controller
{
    public function show(): void
    {
        $user = $this->user();
        $this->json($user->toArray() + [
            'csrf_token'  => Csrf::token(),
            'preferences' => $this->preferences(),
            'student_id_format' => [
                'pattern' => SettingsService::get('student_id_pattern'),
                'example' => SettingsService::get('student_id_example'),
            ],
        ]);
    }

    /** PUT /me/profile — names (+ student fields for students). */
    public function updateProfile(): void
    {
        $user = $this->user();
        $formatted = ProfileService::save($user, $this->request->all());
        Session::clearFormProgress('profile');
        Auth::refresh();
        $this->json($this->user()->toArray() + ['formatted' => $formatted]);
    }

    /** POST /me/active-role {"role":"FACULTY"} — switch dashboard / role context. */
    public function switchRole(): void
    {
        $user = $this->user();
        $role = strtoupper((string) $this->request->input('role', ''));
        if (!in_array($role, $user->roleCodes(), true)) {
            throw HttpException::forbidden('You do not have that role.');
        }
        Session::setActiveRole($role);
        Auth::refresh();
        $this->json(['active_role' => $role, 'dashboard' => $this->user()->activeRole()->dashboard()]);
    }

    // ---------------- Cookie-backed preferences ----------------

    /** GET /me/preferences — RETRIEVING cookie values. */
    public function getPreferences(): void
    {
        $this->user();
        $this->json($this->preferences());
    }

    /** PUT /me/preferences {"theme":"dark","view":"list"} — SETTING cookie values. */
    public function setPreferences(): void
    {
        $this->user();
        if (($theme = $this->request->input('theme')) !== null) {
            Cookie::setTheme((string) $theme);
        }
        if (($view = $this->request->input('view')) !== null) {
            Cookie::setPreferredView((string) $view);
        }
        $this->json($this->preferences());
    }

    /** POST /me/recent-rooms {"room_id": 3} — call when a room page is opened. */
    public function pushRecentRoom(): void
    {
        $this->user();
        $roomId = filter_var($this->request->input('room_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($roomId === false) {
            throw new HttpException(422, 'room_id must be a positive integer.');
        }
        $this->json(['last_viewed_rooms' => Cookie::pushLastViewedRoom($roomId)]);
    }

    private function preferences(): array
    {
        return [
            'theme'             => Cookie::getTheme(),
            'view'              => Cookie::getPreferredView(),
            'last_viewed_rooms' => Cookie::getLastViewedRooms(),
        ];
    }

    /** GET /me/qr — my account QR for attendance (payload + SVG when the QR library is installed). */
    public function qr(): void
    {
        $this->json(QrService::present($this->user()->id));
    }

    /** POST /me/qr/reset — new token; the old QR stops working. */
    public function resetQr(): void
    {
        $user = $this->user();
        QrService::reset($user->id);
        $this->json(QrService::present($user->id));
    }
}
