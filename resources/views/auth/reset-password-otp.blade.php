<x-guest-layout>
    <div class="mb-3">
        <h5 class="fw-bold text-white mb-1">
            <i class="bi bi-shield-lock-fill text-info me-2"></i>Verifikasi OTP &amp; Reset Password
        </h5>
        <p class="text-secondary small mb-0">
            Masukkan kode OTP 6 digit yang terkirim ke WhatsApp Group dan buat password baru Anda.
        </p>
    </div>

    @if (session('status'))
        <div class="alert alert-success small py-2 mb-3">
            <i class="bi bi-check-circle-fill me-1"></i>{{ session('status') }}
        </div>
    @endif

    <form method="POST" action="{{ route('password.store.otp') }}">
        @csrf

        <div class="mb-3">
            <label for="nik" class="form-label fw-semibold">NIK <span class="text-danger">*</span></label>
            <input id="nik" type="text" name="nik" value="{{ old('nik', $nik) }}"
                class="form-control @error('nik') is-invalid @enderror"
                placeholder="Masukkan NIK Anda" required>
            @error('nik')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="otp" class="form-label fw-semibold">Kode Verifikasi OTP (6 Digit) <span class="text-danger">*</span></label>
            <input id="otp" type="text" name="otp" value="{{ old('otp') }}"
                maxlength="6" inputmode="numeric" pattern="[0-9]{6}"
                class="form-control text-center fw-bold fs-5 tracking-widest @error('otp') is-invalid @enderror"
                placeholder="000000" required autofocus>
            @error('otp')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="password" class="form-label fw-semibold">Password Baru <span class="text-danger">*</span></label>
            <input id="password" type="password" name="password"
                class="form-control @error('password') is-invalid @enderror"
                placeholder="Minimal 8 karakter" required autocomplete="new-password">
            @error('password')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="password_confirmation" class="form-label fw-semibold">Konfirmasi Password Baru <span class="text-danger">*</span></label>
            <input id="password_confirmation" type="password" name="password_confirmation"
                class="form-control" placeholder="Ulangi password baru" required autocomplete="new-password">
        </div>

        <div class="d-grid gap-2 mt-4">
            <button type="submit" class="btn btn-primary fw-semibold">
                <i class="bi bi-key me-1"></i> Simpan Password Baru
            </button>
            <a href="{{ route('password.request') }}" class="btn btn-outline-secondary btn-sm">
                Minta / Kirim Ulang Kode OTP
            </a>
            <a href="{{ route('login') }}" class="text-center text-secondary small text-decoration-none mt-1">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Login
            </a>
        </div>
    </form>
</x-guest-layout>
