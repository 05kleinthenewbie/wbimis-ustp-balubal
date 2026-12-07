<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StudentLoginController extends Controller
{
    /**
     * Display the dedicated student sign-in form.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/student-login', [
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Authenticate a student with their email address and password.
     */
    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', Str::lower(trim($credentials['email'])))->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'The email address and password do not match our records.',
            ]);
        }

        if ($user->role?->role_name !== 'student') {
            throw ValidationException::withMessages([
                'email' => 'This sign-in form is for students only. Faculty & Non-Teaching should use the Faculty & Non-Teaching sign-in page.',
            ]);
        }

        if ($user->status === 'inactive') {
            throw ValidationException::withMessages([
                'email' => 'Your account has been deactivated. Please contact the ICT office.',
            ]);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        if ($user->approval_status !== 'approved' || $user->email_verified_at === null) {
            $statusMessage = match (true) {
                $user->approval_status === 'rejected' => 'Your registration requires updated documents or information. Review the administrator feedback below and resubmit.',
                $user->email_verified_at === null => 'Please verify your email address and review your verification documents below.',
                default => 'Your account is awaiting ICT Administrator approval. You can check your verification status or update your documents below.',
            };

            return redirect()
                ->route('student.verification.show')
                ->with('status', $statusMessage);
        }

        return redirect()
            ->intended(route('dashboard'))
            ->with('status', 'Welcome back, '.$user->name.'!');
    }
}
