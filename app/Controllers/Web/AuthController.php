<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Adapters\Adapters;
use App\Auth\GoogleAuthAdapter;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Env;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\LoginService;
use App\Services\RememberMeService;

/** Login / logout pages. */
final class AuthController extends Controller
{
    public function loginPage(): void
    {
        if (($user = Auth::user()) !== null) {
            Response::redirect(PageController::homeFor($user));
            return;
        }
        View::render('auth/login', [
            'flash'      => Session::getFlash(),
            'devLogin'   => self::devLoginEnabled(),
            'domain'     => Env::get('SCHOOL_EMAIL_DOMAIN'),
            'captchaKey' => Adapters::captcha()->siteKey(), // null with the fake driver: no widget
        ]);
    }

    /** GET /auth/google?remember=1 -> redirect to Google. */
    public function redirectToGoogle(): void
    {
        // reCAPTCHA (RECAPTCHA_DRIVER=google with keys set): the login form sends the widget's token.
        $captcha = Adapters::captcha();
        if ($captcha->enabled() && !$captcha->verify((string) $this->request->query('g-recaptcha-response', ''), $this->request->ip())) {
            Session::flash('error', "Please tick \"I'm not a robot\" first.");
            Response::redirect('/login');
            return;
        }
        try {
            $service = new LoginService(new GoogleAuthAdapter());
            header('Location: ' . $service->begin((bool) $this->request->query('remember')));
            http_response_code(302);
        } catch (HttpException $e) {
            // e.g. Google not configured on this machine: back to the login page with
            // the reason, like the callback does, instead of an error page.
            Session::flash('error', $e->getMessage());
            Response::redirect('/login');
        }
    }

    /** GET /auth/google/callback?code=...&state=... */
    public function googleCallback(): void
    {
        try {
            $user = (new LoginService(new GoogleAuthAdapter()))->handleCallback(
                $this->request->query('code'),
                $this->request->query('state')
            );
            $this->afterLogin($user);
        } catch (HttpException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/login');
        }
    }

    /**
     * GET /dev/login?email=student1@school.edu.ph&remember=1
     * LOCAL DEVELOPMENT ONLY — lets the team test roles without Google.
     * Still goes through the same domain rule and find-or-create logic.
     */
    public function devLogin(): void
    {
        if (!self::devLoginEnabled() || !self::isLocalRequest()) {
            throw HttpException::notFound(); // look like it doesn't exist
        }
        $email = strtolower((string) $this->request->query('email', ''));
        $user = (new LoginService())->loginWithIdentity([
            'sub'            => 'dev-' . hash('sha256', $email),
            'email'          => $email,
            'email_verified' => true,
            'hd'             => Env::get('SCHOOL_EMAIL_DOMAIN'),
            'given_name'     => null,
            'family_name'    => null,
            'picture'        => null,
        ], (bool) $this->request->query('remember'));

        if ($this->request->query('json')) {
            Response::json(['user' => $user->toArray()]);
            return;
        }
        $this->afterLogin($user);
    }

    /** POST /logout */
    public function logout(): void
    {
        RememberMeService::forget();
        Session::logout();
        Session::start();
        Session::flash('success', 'You have been logged out.');
        Response::redirect('/login');
    }

    private function afterLogin($user): void
    {
        Session::flash('success', 'Welcome, ' . ($user->row['first_name'] ?: $user->email) . '!');
        Response::redirect($user->isProfileComplete() ? PageController::homeFor($user) : '/profile');
    }

    /**
     * Dev-only login (CLAUDE.md §20-C) is on only when BOTH are true:
     * APP_ENV=local and AUTH_DRIVER=dev. config/routes.php does not even
     * register /dev/login otherwise, and bootstrap.php refuses to start in
     * production with AUTH_DRIVER=dev.
     */
    public static function devLoginEnabled(): bool
    {
        return Env::isLocal() && Env::get('AUTH_DRIVER', 'google') === 'dev';
    }

    /** True only for requests made from this computer (127.0.0.1 or ::1). */
    public static function isLocalRequest(): bool
    {
        return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    }
}
