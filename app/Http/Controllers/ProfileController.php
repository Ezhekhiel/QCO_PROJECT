<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Tampilkan halaman edit profil & foto profil user.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user()->load(['department', 'role']),
        ]);
    }

    /**
     * Update informasi dasar akun (dan foto profil jika disertakan).
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        if ($request->hasFile('photo')) {
            $user->profile_photo = $this->saveUploadedPhoto($user, $request->file('photo'));
        }

        $user->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Upload / ganti foto profil user.
     */
    public function updatePhoto(Request $request): RedirectResponse
    {
        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'photo.required' => 'Silakan pilih file foto terlebih dahulu.',
            'photo.image' => 'File harus berupa gambar.',
            'photo.mimes' => 'Format foto harus JPG, JPEG, PNG, atau WEBP.',
            'photo.max' => 'Ukuran foto maksimal 2MB.',
        ]);

        $user = $request->user();
        $user->profile_photo = $this->saveUploadedPhoto($user, $request->file('photo'));
        $user->save();

        return Redirect::route('profile.edit')->with('status', 'photo-updated');
    }

    /**
     * Hapus foto profil custom dan kembalikan ke avatar default.
     */
    public function destroyPhoto(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->deleteStoredPhoto($user->profile_photo);

        $user->profile_photo = null;
        $user->save();

        return Redirect::route('profile.edit')->with('status', 'photo-deleted');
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

        $this->deleteStoredPhoto($user->profile_photo);
        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    private function saveUploadedPhoto(User $user, UploadedFile $file): string
    {
        $dir = public_path('assets/img/profiles');
        File::ensureDirectoryExists($dir);

        $safeNik = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $user->nik) ?: (string) $user->id;
        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $filename = $safeNik . '_' . Str::random(10) . '.' . $ext;

        $file->move($dir, $filename);
        $this->deleteStoredPhoto($user->profile_photo);

        return 'assets/img/profiles/' . $filename;
    }

    private function deleteStoredPhoto(?string $relativePath): void
    {
        if (empty($relativePath)) {
            return;
        }

        $normalized = ltrim($relativePath, '/');
        if (! str_starts_with($normalized, 'assets/img/profiles/')) {
            return;
        }

        $fullPath = public_path($normalized);
        if (is_file($fullPath)) {
            File::delete($fullPath);
        }
    }
}
