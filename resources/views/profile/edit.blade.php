@extends('layouts.main')
@section('iot_preset', 'midnight')
@section('content')
    <div class="app-content-header py-3">
        <div class="container-fluid">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h4 class="mb-1 fw-bold text-white">
                        <i class="bi bi-person-circle text-info me-2"></i>Profil &amp; Foto Akun
                    </h4>
                    <div class="text-secondary small">
                        Kelola foto profil, informasi akun, dan keamanan password Anda.
                    </div>
                </div>
            </div>

            @if (session('status') === 'photo-updated')
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill me-1"></i> Foto profil berhasil diperbarui!
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @elseif (session('status') === 'photo-deleted')
                <div class="alert alert-info alert-dismissible fade show" role="alert">
                    <i class="bi bi-info-circle-fill me-1"></i> Foto profil dikembalikan ke avatar default.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @elseif (session('status') === 'profile-updated')
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill me-1"></i> Informasi profil berhasil disimpan!
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @elseif (session('status') === 'password-updated')
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill me-1"></i> Password berhasil diperbarui!
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            <div class="row g-3">
                {{-- Card Foto Profil --}}
                <div class="col-12 col-lg-4">
                    <div class="card border border-secondary border-opacity-25 shadow-sm h-100">
                        <div class="card-header border-secondary border-opacity-25">
                            <h5 class="mb-0 fw-semibold">
                                <i class="bi bi-camera-fill text-info me-2"></i>Foto Profil
                            </h5>
                        </div>
                        <div class="card-body text-center d-flex flex-column justify-content-between">
                            <div>
                                <div class="mb-3">
                                    <img id="profilePhotoPreview" src="{{ $user->profilePhotoUrl() }}"
                                        alt="Foto Profil {{ $user->name }}"
                                        class="rounded-circle shadow border border-info border-opacity-50"
                                        style="width: 150px; height: 150px; object-fit: cover;">
                                </div>
                                <h5 class="fw-bold text-white mb-0">{{ $user->name }}</h5>
                                <div class="text-secondary small mb-3">
                                    NIK: <code>{{ $user->nik }}</code> &middot; {{ $user->department?->nama ?? '-' }}
                                    @if ($user->role?->name)
                                        ({{ $user->role->name }})
                                    @endif
                                </div>
                            </div>

                            <div>
                                <form method="POST" action="{{ route('profile.photo.update') }}" enctype="multipart/form-data">
                                    @csrf
                                    <div class="mb-3 text-start">
                                        <label for="profile_photo_input" class="form-label fw-semibold small">Pilih Foto Baru</label>
                                        <input type="file" name="photo" id="profile_photo_input"
                                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                            class="form-control form-control-sm @error('photo') is-invalid @enderror" required>
                                        @error('photo')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                        <div class="form-text text-secondary">Format: JPG, PNG, WEBP (Maks. 2MB).</div>
                                    </div>

                                    <button type="submit" class="btn btn-info text-dark fw-semibold w-100 mb-2">
                                        <i class="bi bi-upload me-1"></i> Simpan Foto Profil
                                    </button>
                                </form>

                                @if (!empty($user->profile_photo))
                                    <form method="POST" action="{{ route('profile.photo.destroy') }}" class="m-0">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm w-100"
                                            onclick="return confirm('Hapus foto profil saat ini dan gunakan avatar default?')">
                                            <i class="bi bi-trash me-1"></i> Hapus Foto Profil
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Kolom Kanan: Info Akun & Ubah Password --}}
                <div class="col-12 col-lg-8 d-flex flex-column gap-3">
                    <div class="card border border-secondary border-opacity-25 shadow-sm">
                        <div class="card-header border-secondary border-opacity-25">
                            <h5 class="mb-0 fw-semibold">
                                <i class="bi bi-person-vcard text-info me-2"></i>Informasi Akun
                            </h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('profile.update') }}">
                                @csrf
                                @method('PATCH')
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">NIK</label>
                                        <input type="text" class="form-control" value="{{ $user->nik }}" readonly disabled>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Factory</label>
                                        <input type="text" class="form-control" value="{{ \App\Support\FactoryContext::labelFor($user->factory_code) }}" readonly disabled>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="profile_name" class="form-label fw-semibold">Nama Lengkap</label>
                                        <input type="text" id="profile_name" name="name"
                                            value="{{ old('name', $user->name) }}"
                                            class="form-control @error('name') is-invalid @enderror" required>
                                        @error('name')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label for="profile_email" class="form-label fw-semibold">Email</label>
                                        <input type="email" id="profile_email" name="email"
                                            value="{{ old('email', $user->email) }}"
                                            class="form-control @error('email') is-invalid @enderror" required>
                                        @error('email')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                                <div class="mt-3 text-end">
                                    <button type="submit" class="btn btn-primary fw-semibold">
                                        <i class="bi bi-save me-1"></i> Simpan Informasi Akun
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="card border border-secondary border-opacity-25 shadow-sm">
                        <div class="card-header border-secondary border-opacity-25">
                            <h5 class="mb-0 fw-semibold">
                                <i class="bi bi-key-fill text-warning me-2"></i>Ubah Password
                            </h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('password.update') }}">
                                @csrf
                                @method('PUT')
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label for="current_password" class="form-label fw-semibold">Password Saat Ini</label>
                                        <input type="password" id="current_password" name="current_password"
                                            class="form-control @if($errors->updatePassword->has('current_password')) is-invalid @endif"
                                            required autocomplete="current-password">
                                        @if ($errors->updatePassword->has('current_password'))
                                            <div class="invalid-feedback">{{ $errors->updatePassword->first('current_password') }}</div>
                                        @endif
                                    </div>
                                    <div class="col-md-4">
                                        <label for="new_password" class="form-label fw-semibold">Password Baru</label>
                                        <input type="password" id="new_password" name="password"
                                            class="form-control @if($errors->updatePassword->has('password')) is-invalid @endif"
                                            required autocomplete="new-password">
                                        @if ($errors->updatePassword->has('password'))
                                            <div class="invalid-feedback">{{ $errors->updatePassword->first('password') }}</div>
                                        @endif
                                    </div>
                                    <div class="col-md-4">
                                        <label for="new_password_confirmation" class="form-label fw-semibold">Konfirmasi Password</label>
                                        <input type="password" id="new_password_confirmation" name="password_confirmation"
                                            class="form-control" required autocomplete="new-password">
                                    </div>
                                </div>
                                <div class="mt-3 text-end">
                                    <button type="submit" class="btn btn-warning text-dark fw-semibold">
                                        <i class="bi bi-shield-check me-1"></i> Update Password
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const input = document.getElementById('profile_photo_input');
            const preview = document.getElementById('profilePhotoPreview');

            if (input && preview) {
                input.addEventListener('change', function () {
                    const file = this.files && this.files[0];
                    if (file && file.type.startsWith('image/')) {
                        preview.src = URL.createObjectURL(file);
                    }
                });
            }
        });
    </script>
@endsection
