<x-guest-layout>
    <div class="mb-3">
        <h5 class="fw-bold text-white mb-1">
            <i class="bi bi-box-arrow-in-right text-info me-2"></i>Login Akun QCO
        </h5>
        <p class="text-secondary small mb-0">
            Masuk menggunakan <strong>NIK</strong> atau <strong>Email</strong> yang terdaftar.
        </p>
    </div>

    @if (session('status'))
        <div class="alert alert-success small py-2 mb-3">
            <i class="bi bi-check-circle-fill me-1"></i>{{ session('status') }}
        </div>
    @endif

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- NIK atau Email -->
        <div class="mb-3">
            <label for="nik" class="form-label fw-semibold">NIK atau Email <span class="text-danger">*</span></label>
            <input id="nik" type="text" name="nik" value="{{ old('nik') }}"
                class="form-control @error('nik') is-invalid @enderror"
                placeholder="Masukkan NIK atau Email" required autofocus autocomplete="username">
            @error('nik')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <!-- Password -->
        <div class="mb-3">
            <label for="password" class="form-label fw-semibold">Password <span class="text-danger">*</span></label>
            <input id="password" type="password" name="password"
                class="form-control @error('password') is-invalid @enderror"
                placeholder="Masukkan Password" required autocomplete="current-password">
            @error('password')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <!-- Remember Me -->
        <div class="form-check mb-3">
            <input id="remember_me" type="checkbox" class="form-check-input" name="remember">
            <label for="remember_me" class="form-check-label small text-secondary">
                {{ __('Remember me') }}
            </label>
        </div>

        <div class="d-grid gap-2 mt-3">
            <button type="submit" class="btn btn-primary fw-semibold">
                <i class="bi bi-box-arrow-in-right me-1"></i> {{ __('Log in') }}
            </button>
            @if (Route::has('password.request'))
                <a class="text-center text-info small text-decoration-none mt-1" href="{{ route('password.request') }}">
                    <i class="bi bi-whatsapp me-1"></i> Lupa Password? (Via WhatsApp)
                </a>
            @endif
        </div>
    </form>
</x-guest-layout>
