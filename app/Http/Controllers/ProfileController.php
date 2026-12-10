<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        if ($request->hasFile('avatar')) {
            if ($user->avatar) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($user->avatar);
                \Illuminate\Support\Facades\Storage::disk('public')->delete($user->avatar);
            }

            $path = $request->file('avatar')->store('avatars', 'local');
            $validated['avatar'] = $path;
        } else {
            // Keep the old avatar if a new one is not uploaded
            unset($validated['avatar']);
        }

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Serve user profile avatar cleanly regardless of public/storage symlink.
     */
    public function avatar(\App\Models\User $user)
    {
        if (! $user->avatar) {
            return redirect('https://ui-avatars.com/api/?name=' . urlencode($user->name) . '&color=ffffff&background=1e3a5f');
        }

        $candidates = [
            \Illuminate\Support\Facades\Storage::disk('local')->path($user->avatar),
            \Illuminate\Support\Facades\Storage::disk('public')->path($user->avatar),
            storage_path('app/public/' . ltrim($user->avatar, '/')),
            storage_path('app/' . ltrim($user->avatar, '/')),
        ];

        foreach ($candidates as $fullPath) {
            if (is_file($fullPath) && is_readable($fullPath)) {
                return response()->file($fullPath, [
                    'Cache-Control' => 'private, max-age=3600',
                ]);
            }
        }

        return redirect('https://ui-avatars.com/api/?name=' . urlencode($user->name) . '&color=ffffff&background=1e3a5f');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
