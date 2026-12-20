<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\StudentAccount;
use App\Models\Student;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\StudentPortal;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

/** Student portal: login, home (own items only) and, for staff, turning a student's login on, resetting or disabling it. */
class StudentPortalController extends Controller
{
    public function loginForm(Request $request)
    {
        return Inertia::render('Sis/Student/Login', [
            'school' => (string) $request->query('school', ''),
        ]);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'school' => ['required', 'string', 'max:80'],
            'username' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'max:100'],
        ]);

        $account = StudentPortal::attempt($data['school'], $data['username'], $data['password']);
        if (! $account) {
            return back()->withInput(['school' => $data['school'], 'username' => $data['username']])
                ->withErrors(['username' => __('sis_portal.bad_login')]);
        }

        Auth::guard('student')->login($account);
        $account->forceFill(['last_login_at' => now()])->save();
        $request->session()->regenerate();

        return redirect('/student');
    }

    public function logout(Request $request)
    {
        Auth::guard('student')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/student/login');
    }

    public function home(Request $request)
    {
        /** @var StudentAccount $account */
        $account = Auth::guard('student')->user();
        abort_unless($account && $account->enabled, 403);

        return Inertia::render('Sis/Student/Home', [
            'schoolName' => Tenant::school()?->name,
            'data' => StudentPortal::home($account),
        ]);
    }

    public function staffEnable(Request $request)
    {
        return $this->staffAction($request, fn (Student $s) => StudentPortal::enable($s, $request->user('web')), 'sis_portal.flash_enabled');
    }

    public function staffReset(Request $request)
    {
        return $this->staffAction($request, fn (Student $s) => StudentPortal::resetPassword($s, $request->user('web')), 'sis_portal.flash_reset');
    }

    public function staffDisable(Request $request)
    {
        $this->must('sis_students.edit');
        $student = $this->visibleStudent($request);
        StudentPortal::disable($student, $request->user('web'));

        return back()->with('success', __('sis_portal.flash_disabled'));
    }

    /** @param  callable(Student): string  $action  returns the new plain password */
    private function staffAction(Request $request, callable $action, string $message)
    {
        $this->must('sis_students.edit');
        $student = $this->visibleStudent($request);
        try {
            $password = $action($student);
        } catch (SisRuleException $e) {
            return back()->withErrors(['portal' => $e->getMessage()]);
        }

        // The password is shown once, in the success message. It is not stored in plain text.
        return back()->with('success', __($message, ['password' => $password]));
    }

    private function visibleStudent(Request $request): Student
    {
        $student = Student::findOrFail($request->route('student'));
        abort_unless(SisPolicy::canSeeStudent($request->user('web'), $student), 404);

        return $student;
    }

    /** Student: change the password for their own portal login. */
    public function passwordForm(Request $request)
    {
        return Inertia::render('Sis/Student/Password', [
            'schoolName' => Tenant::school()?->name,
        ]);
    }

    public function changePassword(Request $request)
    {
        /** @var StudentAccount $account */
        $account = Auth::guard('student')->user();
        abort_unless($account && $account->enabled, 403);

        $data = $request->validate([
            'current_password' => 'required|string|max:100',
            'password' => 'required|string|min:8|max:100|confirmed',
        ]);

        if (! Hash::check($data['current_password'], $account->password)) {
            return back()->withErrors(['current_password' => 'wrongCurrent']);
        }

        $account->forceFill(['password' => Hash::make($data['password'])])->save();

        return back()->with('success', 'saved');
    }
}
