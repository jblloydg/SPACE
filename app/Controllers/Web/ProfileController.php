<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Core\View;
use App\Services\NameFormatter;
use App\Services\ProfileService;
use App\Services\SettingsService;

/**
 * Two-step profile form. Demonstrates SESSION "form progress":
 * step 1 (names) is validated and kept in the session; step 2 (student
 * details) finishes the form and saves everything at once.
 * Reload the page between steps and nothing typed is lost.
 */
final class ProfileController extends Controller
{
    private const FORM = 'profile';

    public function show(): void
    {
        $user = Auth::require();
        $progress = Session::getFormProgress(self::FORM);
        $isStudent = $user->hasRole('STUDENT') || $user->hasRole('MAYOR');
        $step = (int) ($this->request->query('step') ?? ($progress['step'] ?? 1));
        if ($step === 2 && $progress === null) {
            $step = 1;
        }
        $values = array_merge($user->row, $user->studentProfile ?? [], $progress['data'] ?? []);

        View::render('profile/form', [
            'step'        => $step,
            'isStudent'   => $isStudent,
            'values'      => $values,
            'errors'      => Session::get('_errors', []),
            'flash'       => Session::getFlash(),
            'preview'     => ['lf' => NameFormatter::lastFirst($values), 'fl' => NameFormatter::firstLast($values)],
            'suffixes'    => ProfileService::SUFFIXES,
            'example'     => SettingsService::get('student_id_example'),
            'preElectives'=> Database::getInstance()->fetchAll('SELECT id, code, name FROM pre_electives WHERE is_active = 1 ORDER BY code'),
        ]);
        Session::remove('_errors');
    }

    /** POST /profile/step1 — validate names, park them in the session. */
    public function saveStep1(): void
    {
        $user = Auth::require();
        $input = $this->request->all();
        $input['no_middle_name'] = !empty($input['no_middle_name']);
        try {
            $names = ProfileService::validateNames($input);
        } catch (ValidationException $e) {
            Session::saveFormProgress(self::FORM, 1, array_intersect_key($input, array_flip(['last_name', 'first_name', 'middle_name', 'suffix', 'no_middle_name'])));
            Session::set('_errors', $e->details());
            Response::redirect('/profile?step=1');
            return;
        }
        $isStudent = $user->hasRole('STUDENT') || $user->hasRole('MAYOR');
        Session::saveFormProgress(self::FORM, $isStudent ? 2 : 1, $names);

        if (!$isStudent) {
            $this->finish($names);
            return;
        }
        Response::redirect('/profile?step=2');
    }

    /** POST /profile — step 2: student details, then save everything. */
    public function save(): void
    {
        $progress = Session::getFormProgress(self::FORM) ?? ['data' => []];
        $input = array_merge($progress['data'], $this->request->all());
        Session::saveFormProgress(self::FORM, 2, array_intersect_key($input, array_flip(['student_id', 'year_level', 'pre_elective_id'])));
        $this->finish($input);
    }

    private function finish(array $input): void
    {
        try {
            $formatted = ProfileService::save(Auth::require(), $input);
        } catch (ValidationException $e) {
            Session::set('_errors', $e->details());
            Response::redirect('/profile');
            return;
        }
        Session::clearFormProgress(self::FORM);
        Session::flash('success', 'Profile saved: ' . $formatted['name_last_first']);
        Response::redirect(PageController::homeFor(Auth::require()));
    }
}
