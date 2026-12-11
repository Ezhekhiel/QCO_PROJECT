<x-guest-layout>
    <div class="mb-3">
        <h5 class="fw-bold text-white mb-1">
            <i class="bi bi-whatsapp text-success me-2"></i>Lupa Password
        </h5>
        <p class="text-secondary small mb-0">
            Masukkan <strong>NIK</strong> Anda. Kode verifikasi OTP 6 digit akan dikirim ke grup WhatsApp yang dipilih pada pengaturan <strong>WhatsApp Management</strong>.
        </p>
    </div>

    @if (session('status'))
        <div class="alert alert-success small py-2 mb-3">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <div class="mb-3">
            <label for="nik" class="form-label fw-semibold">NIK <span class="text-danger">*</span></label>
            <input id="nik" type="text" name="nik" value="{{ old('nik') }}"
                class="form-control @error('nik') is-invalid @enderror"
                placeholder="Masukkan NIK Anda" required autofocus>
            @error('nik')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="d-grid gap-2 mt-4">
            <button type="submit" class="btn btn-success fw-semibold">
                <i class="bi bi-send me-1"></i> Kirim Kode OTP ke WhatsApp
            </button>
            <a href="{{ route('password.reset.otp') }}" class="btn btn-outline-info btn-sm">
                Sudah punya kode OTP? Masukkan di sini
            </a>
            <a href="{{ route('login') }}" class="text-center text-secondary small text-decoration-none mt-1">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Login
            </a>
        </div>
    </form>
</x-guest-layout>
