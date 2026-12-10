@extends('layouts.main')
@section('iot_preset', 'midnight')
@section('content')
    @php
        $activeFactory = \App\Support\FactoryContext::currentFactory();
        $activeFactoryCode = $activeFactory->code;
        $startOfMonth = now()->startOfMonth()->toDateString();
        $endOfMonth = now()->endOfMonth()->toDateString();

        $qcoMonthTotal = \App\Models\qco::where('factory_code', $activeFactoryCode)
            ->whereBetween('change_over_date', [$startOfMonth, $endOfMonth])->count();
        $qcoMonthDone = \App\Models\qco::where('factory_code', $activeFactoryCode)
            ->whereBetween('change_over_date', [$startOfMonth, $endOfMonth])
            ->where('status', 'DONE')
            ->count();
        $qcoMonthPending = \App\Models\qco::where('factory_code', $activeFactoryCode)
            ->whereBetween('change_over_date', [$startOfMonth, $endOfMonth])
            ->where(function ($query) {
                $query->whereNull('status')->orWhereNotIn('status', ['DONE', 'CANCEL']);
            })
            ->count();
        $qcoMonthCancel = \App\Models\qco::where('factory_code', $activeFactoryCode)
            ->whereBetween('change_over_date', [$startOfMonth, $endOfMonth])
            ->where('status', 'CANCEL')
            ->count();

        $userDept = Auth::user()->department->nama ?? null;
        $userNik = (string) (Auth::user()->nik ?? '');
        $isMaster = Auth::check() && Auth::user()->isMaster();
    @endphp

    <div class="app-content-header py-3">
        <div class="container-fluid">
            {{-- 1. Hero Banner --}}
            <div class="card iot-hero-card text-white mb-4">
                <div class="iot-hero-grid"></div>
                <div class="iot-orb iot-orb-1"></div>
                <div class="iot-orb iot-orb-2"></div>
                <div class="iot-orb iot-orb-3"></div>

                <div class="card-body text-center py-4 py-md-5 px-4 position-relative">
                    <div class="mb-3">
                        <span class="iot-glass-pill">
                            <i class="bi bi-shield-check text-info"></i>
                            {{ $activeFactory->name }}
                        </span>
                    </div>

                    <h1 class="display-6 fw-bold iot-hero-title mb-2">
                        WELCOME TO QCO CENTER SYSTEM
                    </h1>

                    <p class="mb-4 fs-6 mx-auto" style="max-width: 660px; color: #cbd5e1;">
                        Pusat monitoring dan koordinasi kesiapan Quick Change Over produksi secara terpadu.
                        Halo, <span class="fw-bold text-info">{{ Auth::user()->name ?? 'Administrator' }}</span>!
                    </p>

                    <div class="d-flex flex-wrap justify-content-center align-items-center gap-2">
                        <span class="iot-glass-pill">
                            <span class="iot-status-dot"></span>
                            System Online
                        </span>
                        <span class="iot-glass-pill">
                            <i class="bi bi-calendar-event text-info"></i>
                            {{ date('l, d F Y') }}
                        </span>
                        <span class="iot-glass-pill">
                            <i class="bi bi-clock text-warning"></i>
                            <span id="iotLiveClock">{{ date('H:i:s') }}</span> WIB
                        </span>
                    </div>
                </div>
            </div>

            {{-- 2. Live QCO Overview KPI --}}
            <div class="iot-section-label">
                <i class="bi bi-activity text-info"></i> Ringkasan QCO Bulan Ini ({{ now()->format('F Y') }})
            </div>
            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3">
                    <div class="iot-kpi-card d-flex align-items-center justify-content-between">
                        <div>
                            <div class="iot-kpi-label mb-1">Total Jadwal QCO</div>
                            <div class="iot-kpi-value">{{ $qcoMonthTotal }}</div>
                            <div class="small mt-1" style="color: #64748b; font-size: 0.74rem;">
                                Change over bulan berjalan
                            </div>
                        </div>
                        <div class="iot-kpi-icon" style="background: rgba(59, 130, 246, 0.15); color: #60a5fa;">
                            <i class="bi bi-calendar2-week-fill"></i>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-lg-3">
                    <div class="iot-kpi-card d-flex align-items-center justify-content-between">
                        <div>
                            <div class="iot-kpi-label mb-1">QCO Selesai (Done)</div>
                            <div class="iot-kpi-value text-success">{{ $qcoMonthDone }}</div>
                            <div class="small mt-1" style="color: #64748b; font-size: 0.74rem;">
                                Kesiapan 100% terpenuhi
                            </div>
                        </div>
                        <div class="iot-kpi-icon" style="background: rgba(16, 185, 129, 0.15); color: #34d399;">
                            <i class="bi bi-check-circle-fill"></i>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-lg-3">
                    <div class="iot-kpi-card d-flex align-items-center justify-content-between">
                        <div>
                            <div class="iot-kpi-label mb-1">Belum Selesai</div>
                            <div class="iot-kpi-value {{ $qcoMonthPending > 0 ? 'text-warning' : 'text-success' }}">
                                {{ $qcoMonthPending }}
                            </div>
                            <div class="small mt-1" style="color: #64748b; font-size: 0.74rem;">
                                {{ $qcoMonthPending > 0 ? 'Perlu kelengkapan tim' : 'Semua jadwal siap' }}
                            </div>
                        </div>
                        <div class="iot-kpi-icon" style="background: rgba(245, 158, 11, 0.14); color: #fbbf24;">
                            <i class="bi bi-hourglass-split"></i>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-lg-3">
                    <div class="iot-kpi-card d-flex align-items-center justify-content-between">
                        <div>
                            <div class="iot-kpi-label mb-1">QCO Cancel</div>
                            <div class="iot-kpi-value {{ $qcoMonthCancel > 0 ? 'text-danger' : 'text-secondary' }}">
                                {{ $qcoMonthCancel }}
                            </div>
                            <div class="small mt-1" style="color: #64748b; font-size: 0.74rem;">
                                Jadwal QCO dibatalkan
                            </div>
                        </div>
                        <div class="iot-kpi-icon" style="background: rgba(244, 63, 94, 0.14); color: #fb7185;">
                            <i class="bi bi-x-octagon-fill"></i>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 3. Quick Access QCO Modules --}}
            <div class="iot-section-label">
                <i class="bi bi-grid-1x2-fill text-info"></i> Modul Utama QCO
            </div>
            <div class="row g-3 mb-4">
                <div class="col-12 col-sm-6 col-lg-4">
                    <a href="{{ url('QCO') }}" class="card iot-module-card shadow-sm">
                        <div class="iot-module-bar grad-blue"></div>
                        <div class="card-body d-flex align-items-center gap-3 p-3 p-md-4">
                            <div class="iot-module-icon grad-blue">
                                <i class="bi bi-speedometer2"></i>
                            </div>
                            <div class="flex-grow-1">
                                <h6 class="fw-bold mb-1 iot-module-title">Dashboard QCO</h6>
                                <p class="iot-module-desc small mb-0">Kalender, progress kesiapan &amp; validasi QCO</p>
                            </div>
                            <i class="bi bi-arrow-right-circle fs-5 text-info opacity-75"></i>
                        </div>
                    </a>
                </div>

                @if ($isMaster || $userDept !== 'PRODUCTION')
                    <div class="col-12 col-sm-6 col-lg-4">
                        <a href="{{ url('QCO/Form') }}" class="card iot-module-card shadow-sm">
                            <div class="iot-module-bar grad-emerald"></div>
                            <div class="card-body d-flex align-items-center gap-3 p-3 p-md-4">
                                <div class="iot-module-icon grad-emerald">
                                    <i class="bi bi-clipboard-check-fill"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <h6 class="fw-bold mb-1 iot-module-title">Form QCO</h6>
                                    <p class="iot-module-desc small mb-0">Input rencana CO, checklist &amp; lampiran</p>
                                </div>
                                <i class="bi bi-arrow-right-circle fs-5 text-success opacity-75"></i>
                            </div>
                        </a>
                    </div>
                @endif

                @if ($isMaster || $userDept === 'LEAN')
                    <div class="col-12 col-sm-6 col-lg-4">
                        <a href="{{ url('/cell-info') }}" class="card iot-module-card shadow-sm">
                            <div class="iot-module-bar grad-teal"></div>
                            <div class="card-body d-flex align-items-center gap-3 p-3 p-md-4">
                                <div class="iot-module-icon grad-teal">
                                    <i class="bi bi-building-gear"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <h6 class="fw-bold mb-1 iot-module-title">Cell Info</h6>
                                    <p class="iot-module-desc small mb-0">Kelola data building, area, EOL &amp; MP cell</p>
                                </div>
                                <i class="bi bi-arrow-right-circle fs-5 text-info opacity-75"></i>
                            </div>
                        </a>
                    </div>

                    <div class="col-12 col-sm-6 col-lg-4">
                        <a href="{{ url('/QCO/List') }}" class="card iot-module-card shadow-sm">
                            <div class="iot-module-bar grad-indigo"></div>
                            <div class="card-body d-flex align-items-center gap-3 p-3 p-md-4">
                                <div class="iot-module-icon grad-indigo">
                                    <i class="bi bi-list-check"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <h6 class="fw-bold mb-1 iot-module-title">QCO Preparation List</h6>
                                    <p class="iot-module-desc small mb-0">Atur item persiapan QCO per departemen</p>
                                </div>
                                <i class="bi bi-arrow-right-circle fs-5 text-primary opacity-75"></i>
                            </div>
                        </a>
                    </div>

                    <div class="col-12 col-sm-6 col-lg-4">
                        <a href="{{ url('/plan-master') }}" class="card iot-module-card shadow-sm">
                            <div class="iot-module-bar grad-amber"></div>
                            <div class="card-body d-flex align-items-center gap-3 p-3 p-md-4">
                                <div class="iot-module-icon grad-amber">
                                    <i class="bi bi-file-earmark-spreadsheet-fill"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <h6 class="fw-bold mb-1 iot-module-title">Upload Plan Master</h6>
                                    <p class="iot-module-desc small mb-0">Import jadwal plan master produksi</p>
                                </div>
                                <i class="bi bi-arrow-right-circle fs-5 text-warning opacity-75"></i>
                            </div>
                        </a>
                    </div>
                @endif
            </div>

            {{-- 4. Quick Management & Utilities --}}
            @if ($isMaster || $userDept === 'LEAN' || $userNik === '187225')
                <div class="iot-section-label">
                    <i class="bi bi-sliders text-info"></i> Quick Management &amp; Utilities
                </div>
                <div class="row g-2 g-md-3">
                    @if ($isMaster || $userDept === 'LEAN')
                        <div class="col-6 col-md-4 col-lg">
                            <a href="{{ url('/register') }}" class="iot-util-chip">
                                <i class="bi bi-person-plus-fill text-info"></i>
                                <span>Register User</span>
                            </a>
                        </div>
                        <div class="col-6 col-md-4 col-lg">
                            <a href="{{ url('departments') }}" class="iot-util-chip">
                                <i class="bi bi-diagram-3-fill text-primary"></i>
                                <span>Departments</span>
                            </a>
                        </div>
                        @if ($userNik === '187225')
                            <div class="col-6 col-md-4 col-lg">
                                <a href="{{ url('roles') }}" class="iot-util-chip">
                                    <i class="bi bi-shield-lock-fill text-warning"></i>
                                    <span>Roles</span>
                                </a>
                            </div>
                        @endif
                    @endif
                    @if ($userNik === '187225')
                        <div class="col-6 col-md-6 col-lg">
                            <a href="{{ route('whatsapp.index') }}" class="iot-util-chip">
                                <i class="bi bi-whatsapp text-success"></i>
                                <span>WhatsApp Groups</span>
                            </a>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <script>
        (function() {
            const clockEl = document.getElementById('iotLiveClock');
            if (!clockEl) return;

            function updateClock() {
                const now = new Date();
                const pad = (n) => String(n).padStart(2, '0');
                clockEl.textContent = `${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}`;
            }

            updateClock();
            setInterval(updateClock, 1000);
        })();
    </script>
@endsection
