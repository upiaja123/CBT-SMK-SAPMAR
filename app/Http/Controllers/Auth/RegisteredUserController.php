<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View
    {
        $classes = \App\Models\SchoolClass::where('is_active', true)->get();
        return view('auth.login', ['forceRegister' => true, 'classes' => $classes]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        if (app()->isDownForMaintenance()) {
            return redirect()->route('login')
                ->with('error', 'Sistem sedang dalam mode perbaikan. Pendaftaran akun baru ditutup sementara.');
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'unique:'.User::class],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'role' => ['nullable', 'in:siswa'],
            'school_class_id' => ['nullable', 'exists:school_classes,id'],
            'nisn' => ['nullable', 'string', 'max:20', 'unique:students,nisn'],
        ]);

        $user = \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
            $user = User::create([
                'name' => $request->name,
                'username' => $request->username,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'status' => 'inactive',
            ]);

            $user->assignRole('siswa');

            \App\Models\Student::create([
                'user_id' => $user->id,
                'school_class_id' => $request->school_class_id,
                'nisn' => $request->nisn,
                'status' => 'inactive',
            ]);

            return $user;
        });

        event(new Registered($user));

        return redirect()->route('login')->with('status',
            'Akun Anda berhasil didaftarkan! Silakan tunggu verifikasi dan aktivasi dari administrator.'
        );
    }
}
