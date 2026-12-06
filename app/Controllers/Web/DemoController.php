<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Cookie;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Core\View;

/**
 * /demo/state — a page for the defense: shows exactly what is in the
 * SESSION (server) and in COOKIES (browser), and lets you change the
 * cookie preferences to watch SET -> STORE -> RETRIEVE happen.
 */
final class DemoController extends Controller
{
    public function state(): void
    {
        $user = Auth::require();
        $flash = Session::getFlash(); // read (and clear) first so it isn't listed twice
        $session = $_SESSION;
        unset($session['_csrf_token']); // don't print secrets on screen
        $cookies = array_map(
            static fn ($v) => strlen((string) $v) > 40 ? substr((string) $v, 0, 12) . '… (hidden)' : $v,
            $_COOKIE
        );

        View::render('demo/state', [
            'user'      => $user,
            'flash'     => $flash,
            'session'   => $session,
            'sessionId' => substr(session_id(), 0, 8) . '…',
            'cookies'   => $cookies,
            'theme'     => Cookie::getTheme(),
            'view'      => Cookie::getPreferredView(),
            'rooms'     => Cookie::getLastViewedRooms(),
        ]);
    }

    /** POST /demo/preferences */
    public function savePreferences(): void
    {
        Auth::require();
        try {
            Cookie::setTheme((string) $this->request->input('theme', 'system'));
            Cookie::setPreferredView((string) $this->request->input('view', 'week'));
            $room = (int) $this->request->input('room_id', 0);
            if ($room > 0) {
                Cookie::pushLastViewedRoom($room);
            }
            Session::flash('success', 'Preferences saved in cookies.');
        } catch (ValidationException $e) {
            Session::flash('error', 'Invalid preference value.');
        }
        Response::redirect('/demo/state');
    }

    /** POST /demo/active-role */
    public function switchRole(): void
    {
        $user = Auth::require();
        $role = (string) $this->request->input('role');
        if (in_array($role, $user->roleCodes(), true)) {
            Session::setActiveRole($role);
            Session::flash('success', "Active role switched to $role.");
        }
        Response::redirect('/demo/state');
    }
}
