<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Database\Seeders\ChmsuSeeder as Ref;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login', ['title' => 'Login']);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($data, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Those credentials were not recognised.'])
                         ->onlyInput('email');
        }

        $request->session()->regenerate();
        ActivityLog::record('logged in');

        /* Students have no dashboard, so sending everyone there lands them on a refusal. */
        return redirect()->intended(route($request->user()->homeRoute()));
    }

    public function logout(Request $request)
    {
        ActivityLog::record('logged out');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function showRegister()
    {
        return view('auth.register', [
            'title'    => 'Register',
            'campuses' => Ref::CAMPUSES,
            'colleges' => Ref::COLLEGES,
        ]);
    }

    /** Registration captures origin, which the deposit form later prefills. */
    public function register(Request $request)
    {
        $data = $request->validate([
            'name'     => ['required', 'string', 'max:120'],
            'email'    => ['required', 'email', 'max:160', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'campus'   => ['required', 'in:' . implode(',', Ref::CAMPUSES)],
            'college'  => ['required', 'in:' . implode(',', Ref::COLLEGES)],
        ]);

        $data['role'] = 'student';
        $user = User::create($data);
        Auth::login($user);
        ActivityLog::record('registered an account');

        return redirect()->route('home')->with('success', 'Account created. Welcome to the archive.');
    }

    public function profile()
    {
        return view('auth.profile', [
            'title'    => 'My Profile',
            'campuses' => Ref::CAMPUSES,
            'colleges' => Ref::COLLEGES,
            'deposits' => $request = auth()->user()->papers()->count(),
        ]);
    }

    public function updateProfile(Request $request)
    {
        $data = $request->validate([
            'name'    => ['required', 'string', 'max:120'],
            'campus'  => ['required', 'in:' . implode(',', Ref::CAMPUSES)],
            'college' => ['required', 'in:' . implode(',', Ref::COLLEGES)],
        ]);

        $request->user()->update($data);
        ActivityLog::record('updated their profile');

        return redirect()->route('profile')->with('success', 'Profile updated.');
    }
}
