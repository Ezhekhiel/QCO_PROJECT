@extends('layouts.main')
@section('iot_preset', 'midnight')
@section('content')
    <div class="min-h-screen d-flex flex-column justify-content-center align-items-center py-5 px-3">
        <div class="text-center mb-3">
            <a href="/" class="d-inline-flex flex-column align-items-center text-decoration-none gap-2">
                <img src="{{ asset('assets/img/Logo PWI.png') }}" alt="PWI Logo"
                    class="rounded-circle bg-white p-2 shadow" style="width: 72px; height: 72px; object-fit: contain;" />
                <span class="fw-bold fs-5 text-info">QCO CENTER SYSTEM</span>
            </a>
        </div>

        <!-- Card Form / Slot -->
        <div class="card w-full sm:max-w-md mt-2 p-4 shadow-lg" style="max-width: 440px; border-radius: 16px;">
            {{ $slot }}
        </div>
    </div>
@endsection
