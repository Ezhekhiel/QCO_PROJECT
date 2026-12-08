@extends('layouts.main')

@section('content')
    <style>
        .qco-row {
            cursor: pointer;
            transition: background-color 0.2s ease, opacity 0.2s ease, filter 0.2s ease;
        }

        /* Baris yang sedang difokuskan / diklik (kuning) */
        .qco-row.is-focused td {
            background-color: #ffe69c !important;
            border-top: 2px solid #e0a800;
            border-bottom: 2px solid #e0a800;
            color: #111827;
        }

        /* Baris lain yang berada dalam satu rantai parent_id / reschedule (biru muda) */
        .qco-row.is-related td {
            background-color: #cfe2ff !important;
            border-top: 1px dashed #3b82f6;
            border-bottom: 1px dashed #3b82f6;
            color: #111827;
        }

        /* Baris yang TIDAK terpilih: abu-abu sedang (tidak terlalu gelap) */
        tbody.has-selection .qco-row:not(.is-focused):not(.is-related) td {
            background-color: #f4f4f4 !important;
            /* abu-abu sedang */
            color: #cfcfcf !important;
            /* teks abu tua agar tetap terbaca */
            border-color: #c8c8c8 !important;
        }

        /* Sedikit redamkan badge & ikon di baris abu-abu agar tidak mencolok */
        tbody.has-selection .qco-row:not(.is-focused):not(.is-related) .badge,
        tbody.has-selection .qco-row:not(.is-focused):not(.is-related) span,
        tbody.has-selection .qco-row:not(.is-focused):not(.is-related) small {
            opacity: 0.65;
        }

        .chain-badge {
            font-size: 0.72rem;
            display: inline-block;
            margin-top: 3px;
        }

        /* Tampilan pilihan Validation */
        .validation-option {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            min-height: 48px;
            padding: 8px 5px;
            border: 1px solid;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
        }

        .validation-option input {
            accent-color: currentColor;
        }

        .validation-notyet {
            color: #dc3545;
            background: #fff0f0;
            border-color: #ffb3b3;
        }

        .validation-done {
            color: #198754;
            background: #effbf3;
            border-color: #a3e6b8;
        }

        .validation-notmatch {
            color: #b77900;
            background: #fff8df;
            border-color: #f5d36b;
        }

        .validation-option:has(input:checked) {
            border-width: 2px;
            box-shadow: 0 0 0 2px rgba(13, 110, 253, 0.08);
        }
    </style>
    <div class="app-content-header py-3">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <h3 class="mb-0">Change Over (QCO) Schedule</h3>
                </div>
            </div>
        </div>
    </div>
    @php
        $isProduction = false;
        $isPlanner = false;
        if (Auth::check() && Auth::user()->department && Auth::user()->department->nama == 'PRODUCTION') {
            $isProduction = true;
        }
        if (Auth::check() && Auth::user()->department && Auth::user()->department->nama == 'PLANNER') {
            $isPlanner = true;
        }
    @endphp

    <div class="app-content">
        <div class="container-fluid">
            <div class="row">
                <div class="card shadow-sm">
                    <!-- Header Card Utama & Nav Tabs (Di luar tab-content agar tetap diam di atas) -->
                    <div class="card-header bg-white d-flex align-items-center justify-content-between py-3 flex-wrap gap-2">
                        <!-- Judul di Kiri -->
                        <h3 class="card-title mb-0">Kalender Change Over</h3>

                        <!-- Month Navigation di Tengah -->
                        <div class="btn-group mx-auto">
                            <a href="{{ request()->fullUrlWithQuery(['month' => \Carbon\Carbon::parse($currentMonth ?? now())->subMonth()->format('Y-m')]) }}"
                                class="btn btn-sm btn-outline-secondary">&laquo; Prev</a>
                            <span
                                class="btn btn-sm qco-month-badge disabled fw-bold">{{ \Carbon\Carbon::parse($currentMonth ?? now())->translatedFormat('F Y') }}</span>
                            <a href="{{ request()->fullUrlWithQuery(['month' => \Carbon\Carbon::parse($currentMonth ?? now())->addMonth()->format('Y-m')]) }}"
                                class="btn btn-sm btn-outline-secondary">Next &raquo;</a>
                        </div>

                        <!-- Search Select dengan Kirim Bulan & Cell Sekaligus -->
                        <form action="" method="GET" class="d-flex align-items-center gap-2">
                            <!-- Pertahankan parameter month -->
                            <input type="hidden" name="month"
                                value="{{ \Carbon\Carbon::parse($currentMonth ?? now())->format('Y-m') }}">

                            <!-- Dropdown Container -->
                            <div class="dropdown">
                                @php
                                    $selectedCells = (array) request('cell', []);
                                    $countSelected = count($selectedCells);
                                @endphp

                                <!-- Tombol Toggle Dropdown -->
                                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button"
                                    id="cellDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                                    aria-expanded="false">
                                    <i class="fas fa-filter"></i> Pilih Cell
                                    @if ($countSelected > 0)
                                        <span class="badge bg-primary rounded-pill">{{ $countSelected }}</span>
                                    @endif
                                </button>

                                <!-- Menu Dropdown berisi Checkbox -->
                                <div class="dropdown-menu p-3 shadow" aria-labelledby="cellDropdown"
                                    style="min-width: 220px; max-height: 250px; overflow-y: auto;">
                                    <div class="fw-bold small text-muted mb-2">Daftar Cell</div>

                                    @foreach ($cell as $a)
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="cell[]"
                                                value="{{ $a->id }}" id="cell_{{ $a->id }}"
                                                {{ in_array($a->id, $selectedCells) ? 'checked' : '' }}>
                                            <label class="form-check-label small" for="cell_{{ $a->id }}">
                                                {{ $a->area }}
                                            </label>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <!-- Tombol Search untuk mengeksekusi filter -->
                            <button type="submit" class="btn btn-sm btn-primary">
                                Cari
                            </button>

                            <!-- Tombol Reset Filter jika ada yang terpilih -->
                            @if ($countSelected > 0)
                                <a href="?month={{ \Carbon\Carbon::parse($currentMonth ?? now())->format('Y-m') }}"
                                    class="btn btn-sm btn-outline-danger" title="Reset Filter">&times;</a>
                            @endif
                        </form>
                    </div>

                    <!-- Nav Tabs Header -->
                    <div class="card-header bg-light p-2">
                        <ul class="nav nav-tabs card-header-tabs" id="checklistTab" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active font-weight-bold" id="calendar-tab" data-bs-toggle="tab"
                                    data-bs-target="#calendar-content" type="button" role="tab"
                                    aria-controls="calendar-content" aria-selected="true">
                                    Calendar View
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link font-weight-bold" id="detail-tab" data-bs-toggle="tab"
                                    data-bs-target="#detail-content" type="button" role="tab"
                                    aria-controls="detail-content" aria-selected="false">
                                    Detail Content
                                </button>
                            </li>
                            @auth
                                @if (Auth::user()->department && Auth::user()->department->nama == 'LEAN')
                                    <li class="nav-item" role="presentation">
                                        <button class="nav-link font-weight-bold" id="master-tab" data-bs-toggle="tab"
                                            data-bs-target="#master-content" type="button" role="tab"
                                            aria-controls="master-content" aria-selected="false">
                                            Plan Master
                                        </button>
                                    </li>
                                @endif
                            @endauth
                            <li class="nav-item" role="presentation">
                                <button class="nav-link font-weight-bold" id="reporting-tab" data-bs-toggle="tab"
                                    data-bs-target="#reporting-content" type="button" role="tab"
                                    aria-controls="reporting-content" aria-selected="false">
                                    <i class="bi bi-bar-chart-line me-1"></i>Reporting
                                    @if (($reporting['kpi3_planner_initiation']['alert'] ?? 0) > 0)
                                        <span class="badge bg-danger rounded-pill ms-1"
                                            title="Alert Inisiasi Planner <= H-2">{{ $reporting['kpi3_planner_initiation']['alert'] }}</span>
                                    @endif
                                </button>
                            </li>
                        </ul>
                    </div>

                    <!-- CARD BODY UTAMA YANG MEMBUNGKUS TAB CONTENT -->
                    <div class="card-body">
                        <div class="tab-content" id="checklistTabContent">

                            <!-- TAB 1: CALENDAR VIEW (MASTER-DETAIL SPLIT) -->
                            <div class="tab-pane fade show active" id="calendar-content" role="tabpanel"
                                aria-labelledby="calendar-tab">
                                @php
                                    use Carbon\Carbon;
                                    $targetDate = isset($currentMonth) ? Carbon::parse($currentMonth) : Carbon::now();
                                    $startOfMonth = $targetDate->copy()->startOfMonth();
                                    $endOfMonth = $targetDate->copy()->endOfMonth();

                                    $startDate = $startOfMonth->copy()->startOfWeek(Carbon::SUNDAY);
                                    $endDate = $endOfMonth->copy()->endOfWeek(Carbon::SATURDAY);

                                    $qcoByDate = isset($qcoList)
                                        ? $qcoList->groupBy(function ($item) {
                                            return Carbon::parse($item->change_over_date)->format('Y-m-d');
                                        })
                                        : collect();

                                    $todayStr = Carbon::today()->format('Y-m-d');
                                    $defaultSelectedDate = null;

                                    if (
                                        $todayStr >= $startOfMonth->format('Y-m-d') &&
                                        $todayStr <= $endOfMonth->format('Y-m-d')
                                    ) {
                                        $defaultSelectedDate = $todayStr;
                                    } else {
                                        $firstEventInMonth = $qcoByDate
                                            ->keys()
                                            ->first(function ($d) use ($startOfMonth, $endOfMonth) {
                                                return $d >= $startOfMonth->format('Y-m-d') &&
                                                    $d <= $endOfMonth->format('Y-m-d');
                                            });
                                        $defaultSelectedDate = $firstEventInMonth ?: $startOfMonth->format('Y-m-d');
                                    }

                                    $calendarEventsPayload = [];
                                    foreach ($qcoByDate as $dKey => $eventsOnDay) {
                                        $calendarEventsPayload[$dKey] = $eventsOnDay
                                            ->map(function ($qco) {
                                                return [
                                                    'id' => $qco->id,
                                                    'cell' => $qco->cell_info->area ?? 'Cell ' . $qco->cell,
                                                    'model' => $qco->model ?? '-',
                                                    'stage' => $qco->stage ?? '-',
                                                    'status' => $qco->status ?? 'NOT YET',
                                                    'status_plan' => $qco->status_plan ?? 'plan',
                                                    'completion' => (int) round((float) ($qco->completion ?? 0)),
                                                ];
                                            })
                                            ->values()
                                            ->all();
                                    }
                                @endphp

                                <div class="row g-3 align-items-stretch">
                                    <!-- Kiri: Kalender Dominan -->
                                    <div class="col-12 col-lg-7 col-xl-8">
                                        <div class="qco-cal-shell h-100 d-flex flex-column justify-content-between">
                                            <div>
                                                <div class="qco-cal-weekdays mb-2">
                                                    <div class="qco-cal-weekday is-sunday">Min</div>
                                                    <div class="qco-cal-weekday">Sen</div>
                                                    <div class="qco-cal-weekday">Sel</div>
                                                    <div class="qco-cal-weekday">Rab</div>
                                                    <div class="qco-cal-weekday">Kam</div>
                                                    <div class="qco-cal-weekday">Jum</div>
                                                    <div class="qco-cal-weekday">Sab</div>
                                                </div>

                                                <div class="qco-cal-grid" id="qcoCalendarGrid">
                                                    @while ($startDate <= $endDate)
                                                        @php
                                                            $dateString = $startDate->format('Y-m-d');
                                                            $isToday = $startDate->isToday();
                                                            $isCurrentMonth = $startDate->month === $targetDate->month;
                                                            $isSunday = $startDate->dayOfWeek === Carbon::SUNDAY;
                                                            $isSelected = $dateString === $defaultSelectedDate;
                                                            $dayEvents = $qcoByDate->get($dateString, collect());

                                                            $barStatuses = $dayEvents
                                                                ->map(function ($qco) {
                                                                    if ($qco->status === 'CANCEL') {
                                                                        return 'is-cancel';
                                                                    }
                                                                    if ((float) $qco->completion >= 100) {
                                                                        return 'is-done';
                                                                    }
                                                                    if ((float) $qco->completion >= 50) {
                                                                        return 'is-progress';
                                                                    }
                                                                    return 'is-pending';
                                                                })
                                                                ->values();
                                                        @endphp

                                                        <button type="button"
                                                            class="qco-cal-day {{ !$isCurrentMonth ? 'is-other-month' : '' }} {{ $isToday ? 'is-today' : '' }} {{ $isSunday ? 'is-sunday' : '' }} {{ $isSelected ? 'is-selected' : '' }} {{ $dayEvents->count() > 0 ? 'has-events' : '' }}"
                                                            data-date="{{ $dateString }}"
                                                            aria-label="Tanggal {{ $startDate->format('j F Y') }}">
                                                            <span class="qco-cal-top">
                                                                <span
                                                                    class="qco-cal-num">{{ $startDate->format('j') }}</span>
                                                                @if ($dayEvents->count() > 0)
                                                                    <span
                                                                        class="qco-cal-count-pill d-none d-lg-inline-flex">{{ $dayEvents->count() }}
                                                                        QCO</span>
                                                                @endif
                                                            </span>

                                                            <span class="qco-cal-bars">
                                                                @foreach ($barStatuses->take(5) as $barClass)
                                                                    <span class="qco-cal-bar {{ $barClass }}"></span>
                                                                @endforeach
                                                                @if ($barStatuses->count() > 5)
                                                                    <span
                                                                        class="qco-cal-more">+{{ $barStatuses->count() - 5 }}</span>
                                                                @endif
                                                            </span>
                                                        </button>

                                                        @php $startDate->addDay(); @endphp
                                                    @endwhile
                                                </div>
                                            </div>

                                            <!-- Legend Indikator Status -->
                                            <div
                                                class="qco-cal-legend mt-3 pt-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                                <div class="d-flex flex-wrap align-items-center gap-3 small">
                                                    <span class="qco-legend-item"><span
                                                            class="qco-cal-bar is-done"></span> Done (100%)</span>
                                                    <span class="qco-legend-item"><span
                                                            class="qco-cal-bar is-progress"></span> &ge;50%</span>
                                                    <span class="qco-legend-item"><span
                                                            class="qco-cal-bar is-pending"></span> &lt;50%</span>
                                                    <span class="qco-legend-item"><span
                                                            class="qco-cal-bar is-cancel"></span> Cancel</span>
                                                </div>
                                                @if ($todayStr >= $startOfMonth->format('Y-m-d') && $todayStr <= $endOfMonth->format('Y-m-d'))
                                                    <button type="button" id="btnQcoJumpToday"
                                                        class="btn btn-xs btn-outline-info py-0 px-2"
                                                        style="font-size: 0.72rem;" data-today="{{ $todayStr }}">
                                                        Hari Ini
                                                    </button>
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Kanan: Detail Agenda Tanggal Terpilih -->
                                    <div class="col-12 col-lg-5 col-xl-4">
                                        <div class="qco-agenda-panel h-100 d-flex flex-column">
                                            <div
                                                class="qco-agenda-header d-flex justify-content-between align-items-center gap-2 pb-3 mb-3">
                                                <div class="d-flex align-items-baseline gap-2 flex-wrap">
                                                    <span class="qco-agenda-daynum" id="qcoAgendaDayNum">--</span>
                                                    <div>
                                                        <span class="qco-agenda-weekday fw-bold text-uppercase"
                                                            id="qcoAgendaWeekday">-</span>
                                                        <div class="small text-muted" id="qcoAgendaMonthYear">-</div>
                                                    </div>
                                                </div>
                                                <span class="badge rounded-pill qco-agenda-count" id="qcoAgendaCount">0
                                                    Jadwal QCO</span>
                                            </div>

                                            <div id="qcoAgendaList" class="qco-agenda-list flex-grow-1">
                                                <!-- Diisi dinamis oleh JS saat memilih tanggal -->
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <script>
                                    (function() {
                                        const eventsByDate = @json($calendarEventsPayload);
                                        const defaultDate = @json($defaultSelectedDate);
                                        const gridEl = document.getElementById('qcoCalendarGrid');
                                        const listEl = document.getElementById('qcoAgendaList');
                                        const dayNumEl = document.getElementById('qcoAgendaDayNum');
                                        const weekdayEl = document.getElementById('qcoAgendaWeekday');
                                        const monthYearEl = document.getElementById('qcoAgendaMonthYear');
                                        const countEl = document.getElementById('qcoAgendaCount');
                                        const jumpTodayBtn = document.getElementById('btnQcoJumpToday');

                                        const dayNames = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
                                        const monthNames = [
                                            'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                                            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
                                        ];

                                        function escapeHtml(val) {
                                            return String(val ?? '')
                                                .replace(/&/g, '&amp;')
                                                .replace(/</g, '&lt;')
                                                .replace(/>/g, '&gt;')
                                                .replace(/"/g, '&quot;')
                                                .replace(/'/g, '&#039;');
                                        }

                                        function selectDate(dateStr) {
                                            if (!dateStr || !gridEl || !listEl) return;

                                            gridEl.querySelectorAll('.qco-cal-day.is-selected').forEach(el => {
                                                el.classList.remove('is-selected');
                                            });
                                            const activeBtn = gridEl.querySelector(`.qco-cal-day[data-date="${dateStr}"]`);
                                            if (activeBtn) {
                                                activeBtn.classList.add('is-selected');
                                            }

                                            const parts = dateStr.split('-');
                                            const dt = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
                                            if (dayNumEl) dayNumEl.textContent = String(dt.getDate()).padStart(2, '0');
                                            if (weekdayEl) weekdayEl.textContent = dayNames[dt.getDay()] || '';
                                            if (monthYearEl) monthYearEl.textContent = `${monthNames[dt.getMonth()]} ${dt.getFullYear()}`;

                                            const items = eventsByDate[dateStr] || [];
                                            if (countEl) {
                                                countEl.textContent = `${items.length} Jadwal QCO`;
                                            }

                                            if (items.length === 0) {
                                                listEl.innerHTML = `
                                                    <div class="qco-agenda-empty text-center py-5 px-3">
                                                        <div class="mb-2 opacity-50">
                                                            <i class="bi bi-calendar2-x fs-1 text-info"></i>
                                                        </div>
                                                        <div class="fw-semibold mb-1">Tidak ada jadwal QCO pada tanggal ini</div>
                                                        <div class="small text-muted">
                                                            Pilih tanggal bertanda garis warna pada kalender untuk melihat detail QCO.
                                                        </div>
                                                    </div>
                                                `;
                                                return;
                                            }

                                            listEl.innerHTML = items.map(ev => {
                                                const isCancel = ev.status === 'CANCEL';
                                                const pct = Math.max(0, Math.min(100, Number(ev.completion) || 0));

                                                let tone = 'is-pending';
                                                let badgeClass = 'bg-danger';
                                                let statusText = `${pct}% · NOT YET`;

                                                if (isCancel) {
                                                    tone = 'is-cancel';
                                                    badgeClass = 'bg-secondary';
                                                    statusText = 'CANCEL / DIRESCHEDULE';
                                                } else if (pct >= 100) {
                                                    tone = 'is-done';
                                                    badgeClass = 'bg-success';
                                                    statusText = '100% · DONE';
                                                } else if (pct >= 50) {
                                                    tone = 'is-progress';
                                                    badgeClass = 'bg-warning text-dark';
                                                    statusText = `${pct}% · IN PROGRESS`;
                                                }

                                                const rescheduleTag = !isCancel && ev.status_plan === 'rescheduled' ?
                                                    `<span class="badge bg-info text-dark ms-1"><i class="bi bi-arrow-repeat me-1"></i>Rescheduled</span>` :
                                                    '';

                                                const planTag = ev.status_plan ?
                                                    `<span class="qco-meta-chip">${escapeHtml(String(ev.status_plan).toUpperCase())}</span>` :
                                                    '';

                                                return `
                                                    <div class="qco-agenda-item ${tone}" onclick="openModalQCO('${escapeHtml(ev.id)}')" role="button" tabindex="0">
                                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                                            <div class="min-w-0">
                                                                <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                                                                    <span class="badge bg-primary bg-opacity-25 text-info border border-info border-opacity-25">[${escapeHtml(ev.cell)}]</span>
                                                                    ${rescheduleTag}
                                                                </div>
                                                                <div class="fw-bold qco-agenda-model ${isCancel ? 'text-decoration-line-through text-muted' : ''}">
                                                                    ${escapeHtml(ev.model)}
                                                                </div>
                                                            </div>
                                                            <span class="badge ${badgeClass} flex-shrink-0">${statusText}</span>
                                                        </div>

                                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small text-muted mb-2">
                                                            <span><i class="bi bi-layers me-1"></i>${escapeHtml(ev.stage)}</span>
                                                            ${planTag}
                                                        </div>

                                                        <div class="d-flex align-items-center gap-2">
                                                            <div class="progress flex-grow-1" style="height: 5px;">
                                                                <div class="progress-bar ${isCancel ? 'bg-secondary' : (pct >= 100 ? 'bg-success' : (pct >= 50 ? 'bg-warning' : 'bg-danger'))}"
                                                                     style="width: ${pct}%;"></div>
                                                            </div>
                                                            <span class="small text-info fw-semibold flex-shrink-0" style="font-size: 0.75rem;">
                                                                Detail <i class="bi bi-chevron-right"></i>
                                                            </span>
                                                        </div>
                                                    </div>
                                                `;
                                            }).join('');
                                        }

                                        if (gridEl) {
                                            gridEl.addEventListener('click', function(e) {
                                                const btn = e.target.closest('.qco-cal-day');
                                                if (!btn) return;
                                                selectDate(btn.getAttribute('data-date'));
                                            });
                                        }

                                        if (jumpTodayBtn) {
                                            jumpTodayBtn.addEventListener('click', function() {
                                                selectDate(this.getAttribute('data-today'));
                                            });
                                        }

                                        selectDate(defaultDate);
                                    })();
                                </script>
                            </div>

                            <!-- TAB 2: DETAIL CONTENT -->
                            <div class="tab-pane fade" id="detail-content" role="tabpanel" aria-labelledby="detail-tab">
                                <div class="table-responsive">
                                    <table class="table table-bordered table-striped text-center align-middle">
                                        <thead>
                                            <!-- Baris Header 1: Kolom Utama & Pengelompokan Departemen -->
                                            <tr>
                                                <th rowspan="2" class="align-middle">No</th>
                                                <th rowspan="2" class="align-middle">Change Over Date</th>
                                                <th rowspan="2" class="align-middle">Actual Change Over</th>
                                                <th rowspan="2" class="align-middle">Model</th>
                                                <th rowspan="2" class="align-middle">Cell / Area</th>
                                                <th rowspan="2" class="align-middle">Stage</th>
                                                <th rowspan="2" class="align-middle">Status QCO</th>

                                                @foreach ($list->groupBy('department_id') as $deptId => $deptItems)
                                                    @php
                                                        $deptName =
                                                            $deptItems->first()->department->nama ??
                                                            'DEPT ID: ' . $deptId;
                                                    @endphp
                                                    <!-- Border kiri & kanan tebal untuk group department -->
                                                    <th colspan="{{ $deptItems->count() }}"
                                                        style="font-size: 12px; border-left: 2px solid #b8daff; border-right: 2px solid #b8daff;"
                                                        class="text-center bg-light">
                                                        {{ $deptName }}
                                                    </th>
                                                @endforeach
                                            </tr>

                                            <!-- Baris Header 2: Nama-nama List Persiapan Per Departemen -->
                                            <tr>
                                                @foreach ($list as $prepMaster)
                                                    @php
                                                        // Cek apakah item ini adalah awal atau akhir dari sebuah departemen untuk mempertebal garis pembatas antar departemen
                                                        // (Opsional agar pembatas antar departemen ke bawah ikut terlihat jelas)
                                                    @endphp
                                                    <th style="font-size: 11px;" class="text-center">
                                                        {{ $prepMaster->list }}
                                                    </th>
                                                @endforeach
                                            </tr>
                                        </thead>
                                        <div class="mb-2 d-flex justify-content-between align-items-center"
                                            id="qco-chain-toolbar" style="display: none !important;">
                                            <div id="qco-chain-info" class="small text-primary fw-semibold"></div>
                                            <button type="button" class="btn btn-sm btn-outline-secondary"
                                                id="clear-qco-selection">
                                                Reset Pilihan
                                            </button>
                                        </div>

                                        <tbody>
                                            @php
                                                // Peta cepat untuk mengecek apakah parent_id ada di $qcoList yang tampil sekarang
                                                $qcoById = $qcoList->keyBy('id');
                                                // Cari ID mana saja yang menjadi parent dari baris lain
                                                $parentIdsSet = $qcoList->pluck('parent_id')->filter()->flip();
                                            @endphp

                                            @forelse($qcoList as $index => $qco)
                                                @php
                                                    $hasParent = !is_null($qco->parent_id);
                                                    $isParentOfOthers = $parentIdsSet->has($qco->id);
                                                    $parentExistsInView = $hasParent && $qcoById->has($qco->parent_id);
                                                @endphp

                                                <tr class="qco-row" data-id="{{ $qco->id }}"
                                                    data-parent-id="{{ $qco->parent_id ?? '' }}"
                                                    data-model="{{ $qco->model }}"
                                                    data-date="{{ $qco->change_over_date }}"
                                                    data-status="{{ $qco->status }}">

                                                    <td>
                                                        <div>{{ $index + 1 }}</div>
                                                    </td>

                                                    <td>
                                                        <div>{{ $qco->change_over_date }}</div>
                                                        @if ($hasParent)
                                                            <span class="badge bg-info text-dark chain-badge"
                                                                title="{{ $parentExistsInView ? 'Terhubung ke QCO #' . $qco->parent_id . ' (' . $qcoById[$qco->parent_id]->change_over_date . ')' : 'Parent QCO #' . $qco->parent_id . ' (di luar filter/bulan ini)' }}">
                                                                ↳ Dari
                                                                @if ($parentExistsInView)
                                                                    ({{ $qcoById[$qco->parent_id]->change_over_date }})
                                                                @endif
                                                            </span>
                                                        @elseif ($isParentOfOthers)
                                                            <span class="badge bg-light text-dark border chain-badge">
                                                                Awal Jadwal
                                                            </span>
                                                        @endif
                                                    </td>

                                                    <td>{{ $qco->qco_status?->actual_change_over ?? 'NOT YET' }}</td>
                                                    <td><strong>{{ $qco->model }}</strong></td>
                                                    <td>
                                                        {{ $qco->cell_info->building ?? '-' }} <br>
                                                        <span
                                                            class="badge bg-secondary">{{ $qco->cell_info->area ?? 'Cell ' . $qco->cell }}</span>
                                                    </td>
                                                    <td>{{ $qco->stage }}</td>

                                                    @php
                                                        if ($qco->status == 'CANCEL') {
                                                            $colorBadge = 'danger';
                                                        } elseif ($qco->status == 'DONE') {
                                                            $colorBadge = 'success';
                                                        } else {
                                                            $colorBadge = 'warning';
                                                        }
                                                    @endphp
                                                    <td>
                                                        <span class="badge bg-{{ $colorBadge }}">
                                                            {{ $qco->status }}
                                                        </span>
                                                        @if (!empty($qco->status_plan) && $qco->status_plan !== 'plan')
                                                            <div><small
                                                                    class="text-muted fst-italic">{{ $qco->status_plan }}</small>
                                                            </div>
                                                        @endif
                                                    </td>

                                                    @foreach ($list as $prepMaster)
                                                        @php
                                                            $matchedPrep = $qco->preparations->firstWhere(
                                                                'id_list',
                                                                $prepMaster->id,
                                                            );
                                                        @endphp
                                                        <td>
                                                            @if ($matchedPrep)
                                                                <span class="text-success"
                                                                    title="Ada File / Selesai">✔️</span>
                                                            @else
                                                                <span class="text-muted">-</span>
                                                            @endif
                                                        </td>
                                                    @endforeach
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="{{ 7 + count($list) }}" class="text-center">
                                                        Tidak ada data Change Over pada periode ini.
                                                    </td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- TAB 2: PLAN MASTER CONTENT -->
                            @auth
                                @if (Auth::user()->department && Auth::user()->department->nama == 'LEAN')
                                    <div class="tab-pane fade" id="master-content" role="tabpanel"
                                        aria-labelledby="master-tab">
                                        <div class="table-responsive">
                                            <table class="table table-bordered text-center align-middle mb-0"
                                                id="planMasterTable" style="font-size: 12px;">
                                                <thead class="table-primary" id="planMasterHeader">
                                                    <!-- Header tanggal akan di-generate via JS -->
                                                </thead>
                                                <tbody id="planMasterBody">
                                                    <tr>
                                                        <td colspan="32" class="text-center py-4 text-muted">Memuat data...
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                @endif
                            @endauth

                            <!-- TAB 4: REPORTING DASHBOARD -->
                            @php
                                $repSummary = $reporting['summary'] ?? [];
                                $repDepts = $reporting['departments'] ?? [];
                                $repPlanner = $reporting['kpi3_planner_initiation'] ?? [];
                                $repProd = $reporting['kpi4_production_actual'] ?? [];
                            @endphp
                            <div class="tab-pane fade" id="reporting-content" role="tabpanel"
                                aria-labelledby="reporting-tab">

                                <!-- Ringkasan KPI Periode -->
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                    <div>
                                        <h5 class="fw-bold mb-0">
                                            <i class="bi bi-graph-up-arrow text-info me-2"></i>Performance Reporting —
                                            {{ $repSummary['period_label'] ?? '' }}
                                        </h5>
                                        <small class="text-muted">
                                            Menganalisis {{ $repSummary['active_qco'] ?? 0 }} jadwal QCO aktif
                                            ({{ $repSummary['cancelled_qco'] ?? 0 }} cancel dikecualikan) berdasarkan
                                            timestamp aktual
                                        </small>
                                    </div>
                                </div>

                                <div class="row g-3 mb-4">
                                    <div class="col-6 col-lg-3">
                                        <div class="iot-kpi-card d-flex align-items-center justify-content-between">
                                            <div>
                                                <div class="iot-kpi-label mb-1">Kelengkapan Preparation</div>
                                                <div class="iot-kpi-value text-info">
                                                    {{ $repSummary['overall_completion_pct'] ?? 0 }}%
                                                </div>
                                                <div class="small text-muted mt-1" style="font-size: 0.74rem;">
                                                    Rata-rata seluruh dept
                                                </div>
                                            </div>
                                            <div class="iot-kpi-icon"
                                                style="background: rgba(56, 189, 248, 0.14); color: #38bdf8;">
                                                <i class="bi bi-clipboard2-check-fill"></i>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-6 col-lg-3">
                                        <div class="iot-kpi-card d-flex align-items-center justify-content-between">
                                            <div>
                                                <div class="iot-kpi-label mb-1">On-Time Prep (&le; H-3)</div>
                                                <div
                                                    class="iot-kpi-value {{ ($repSummary['overall_ontime_pct'] ?? 0) >= 80 ? 'text-success' : 'text-warning' }}">
                                                    {{ $repSummary['overall_ontime_pct'] ?? 0 }}%
                                                </div>
                                                <div class="small text-muted mt-1" style="font-size: 0.74rem;">
                                                    Standar paling telat H-3
                                                </div>
                                            </div>
                                            <div class="iot-kpi-icon"
                                                style="background: rgba(16, 185, 129, 0.14); color: #34d399;">
                                                <i class="bi bi-alarm-fill"></i>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-6 col-lg-3">
                                        <div class="iot-kpi-card d-flex align-items-center justify-content-between">
                                            <div>
                                                <div class="iot-kpi-label mb-1">Inisiasi Planner (&ge; H-3)</div>
                                                <div
                                                    class="iot-kpi-value {{ ($repPlanner['alert'] ?? 0) > 0 ? 'text-danger' : 'text-success' }}">
                                                    {{ $repPlanner['compliant_pct'] ?? 0 }}%
                                                </div>
                                                <div class="small text-muted mt-1" style="font-size: 0.74rem;">
                                                    {{ $repPlanner['alert'] ?? 0 }} Alert (&le; H-2) &middot; Ideal H-7:
                                                    {{ $repPlanner['ideal_pct'] ?? 0 }}%
                                                </div>
                                            </div>
                                            <div class="iot-kpi-icon"
                                                style="background: rgba(244, 63, 94, 0.14); color: #fb7185;">
                                                <i class="bi bi-exclamation-octagon-fill"></i>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-6 col-lg-3">
                                        <div class="iot-kpi-card d-flex align-items-center justify-content-between">
                                            <div>
                                                <div class="iot-kpi-label mb-1">Input Aktual Produksi</div>
                                                <div
                                                    class="iot-kpi-value {{ ($repProd['missing_due'] ?? 0) > 0 ? 'text-warning' : 'text-success' }}">
                                                    {{ $repProd['compliance_pct'] ?? 0 }}%
                                                </div>
                                                <div class="small text-muted mt-1" style="font-size: 0.74rem;">
                                                    {{ $repProd['inputted'] ?? 0 }}/{{ $repProd['due_total'] ?? 0 }} jatuh
                                                    tempo ({{ $repProd['missing_due'] ?? 0 }} belum input)
                                                </div>
                                            </div>
                                            <div class="iot-kpi-icon"
                                                style="background: rgba(245, 158, 11, 0.14); color: #fbbf24;">
                                                <i class="bi bi-check2-square"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- ROW 1: KPI 1 & KPI 2 -->
                                <div class="row g-3 mb-4">
                                    <!-- KPI 1: Kelengkapan Preparation Per Department -->
                                    <div class="col-12 col-xl-6">
                                        <div class="card h-100 shadow-sm">
                                            <div
                                                class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                                                <h6 class="card-title mb-0">
                                                    <i class="bi bi-bar-chart-fill text-info me-2"></i>1. Kelengkapan
                                                    Preparation per Department
                                                </h6>
                                                <span class="badge bg-info bg-opacity-25 text-info">Progress Item %</span>
                                            </div>
                                            <div class="card-body">
                                                <div id="reportDeptCompletionChart" style="min-height: 270px;"></div>
                                                <div class="table-responsive mt-3">
                                                    <table
                                                        class="table table-sm table-bordered text-center align-middle mb-0"
                                                        style="font-size: 0.78rem;">
                                                        <thead>
                                                            <tr>
                                                                <th>Department</th>
                                                                <th>Item Selesai</th>
                                                                <th>QCO Lengkap 100%</th>
                                                                <th>Kelengkapan</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @forelse ($repDepts as $d)
                                                                <tr>
                                                                    <td class="fw-bold text-start">{{ $d['name'] }}
                                                                    </td>
                                                                    <td>{{ $d['completed_items'] }} /
                                                                        {{ $d['total_items'] }}</td>
                                                                    <td>{{ $d['completed_qcos'] }} /
                                                                        {{ $d['assigned_qcos'] }} QCO</td>
                                                                    <td>
                                                                        <span
                                                                            class="badge {{ $d['completion_pct'] >= 90 ? 'bg-success' : ($d['completion_pct'] >= 60 ? 'bg-warning text-dark' : 'bg-danger') }}">
                                                                            {{ $d['completion_pct'] }}%
                                                                        </span>
                                                                    </td>
                                                                </tr>
                                                            @empty
                                                                <tr>
                                                                    <td colspan="4" class="text-muted">Belum ada data
                                                                        pada
                                                                        periode ini.</td>
                                                                </tr>
                                                            @endforelse
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- KPI 2: Ketepatan Waktu Preparation (<= H-3) Per Department -->
                                    <div class="col-12 col-xl-6">
                                        <div class="card h-100 shadow-sm">
                                            <div
                                                class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                                                <h6 class="card-title mb-0">
                                                    <i class="bi bi-clock-history text-success me-2"></i>2. Ketepatan Waktu
                                                    Preparation (Standar &le; H-3)
                                                </h6>
                                                <span class="badge bg-success bg-opacity-25 text-success">Deadline
                                                    H-3</span>
                                            </div>
                                            <div class="card-body">
                                                <div id="reportDeptTimelinessChart" style="min-height: 270px;"></div>
                                                <div class="table-responsive mt-3">
                                                    <table
                                                        class="table table-sm table-bordered text-center align-middle mb-0"
                                                        style="font-size: 0.78rem;">
                                                        <thead>
                                                            <tr>
                                                                <th>Department</th>
                                                                <th>On Time (&le; H-3)</th>
                                                                <th>Terlambat / Overdue</th>
                                                                <th>Pending</th>
                                                                <th>Rata-rata</th>
                                                                <th>On-Time Rate</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @forelse ($repDepts as $d)
                                                                <tr>
                                                                    <td class="fw-bold text-start">{{ $d['name'] }}
                                                                    </td>
                                                                    <td class="text-success fw-bold">{{ $d['on_time'] }}
                                                                    </td>
                                                                    <td
                                                                        class="{{ $d['total_late'] > 0 ? 'text-danger fw-bold' : 'text-muted' }}">
                                                                        {{ $d['total_late'] }}
                                                                    </td>
                                                                    <td class="text-muted">{{ $d['pending'] }}</td>
                                                                    <td>
                                                                        @if ($d['avg_lead_days'] !== null)
                                                                            <span class="qco-meta-chip">
                                                                                {{ $d['avg_lead_days'] >= 0 ? 'H-' . $d['avg_lead_days'] : 'H+' . abs($d['avg_lead_days']) }}
                                                                            </span>
                                                                        @else
                                                                            <span class="text-muted">-</span>
                                                                        @endif
                                                                    </td>
                                                                    <td>
                                                                        <span
                                                                            class="badge {{ $d['ontime_pct'] >= 80 ? 'bg-success' : ($d['ontime_pct'] >= 50 ? 'bg-warning text-dark' : 'bg-danger') }}">
                                                                            {{ $d['ontime_pct'] }}%
                                                                        </span>
                                                                    </td>
                                                                </tr>
                                                            @empty
                                                                <tr>
                                                                    <td colspan="6" class="text-muted">Belum ada data
                                                                        pada
                                                                        periode ini.</td>
                                                                </tr>
                                                            @endforelse
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- ROW 2: KPI 3 & KPI 4 -->
                                <div class="row g-3">
                                    <!-- KPI 3: Performa Inisiasi Planner + Alert <= H-2 -->
                                    <div class="col-12 col-xl-6">
                                        <div class="card h-100 shadow-sm">
                                            <div
                                                class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                                                <h6 class="card-title mb-0">
                                                    <i class="bi bi-calendar-plus-fill text-warning me-2"></i>3. Performa
                                                    Inisiasi Planner (Target H-7, Maks. H-3)
                                                </h6>
                                                @if (($repPlanner['alert'] ?? 0) > 0)
                                                    <span class="badge bg-danger">
                                                        <i class="bi bi-bell-fill me-1"></i>{{ $repPlanner['alert'] }}
                                                        Alert
                                                        (&le; H-2)
                                                    </span>
                                                @else
                                                    <span class="badge bg-success">0 Alert (&le; H-2)</span>
                                                @endif
                                            </div>
                                            <div class="card-body">
                                                <div class="row g-3 align-items-center mb-3">
                                                    <div class="col-12 col-md-6">
                                                        <div id="reportPlannerInitChart" style="min-height: 230px;"></div>
                                                    </div>
                                                    <div class="col-12 col-md-6">
                                                        <div class="d-flex flex-column gap-2">
                                                            <div
                                                                class="p-2 rounded bg-light border d-flex justify-content-between align-items-center">
                                                                <span class="small"><span
                                                                        class="badge bg-success me-1">&ge; H-7</span>
                                                                    Ideal</span>
                                                                <strong>{{ $repPlanner['ideal'] ?? 0 }} QCO
                                                                    ({{ $repPlanner['ideal_pct'] ?? 0 }}%)</strong>
                                                            </div>
                                                            <div
                                                                class="p-2 rounded bg-light border d-flex justify-content-between align-items-center">
                                                                <span class="small"><span
                                                                        class="badge bg-info text-dark me-1">H-6..H-3</span>
                                                                    Batas Toleransi</span>
                                                                <strong>{{ $repPlanner['acceptable'] ?? 0 }} QCO</strong>
                                                            </div>
                                                            <div
                                                                class="p-2 rounded bg-light border d-flex justify-content-between align-items-center">
                                                                <span class="small"><span
                                                                        class="badge bg-danger me-1">&le; H-2</span> Alert
                                                                    Improvement</span>
                                                                <strong
                                                                    class="text-danger">{{ $repPlanner['alert'] ?? 0 }}
                                                                    QCO</strong>
                                                            </div>
                                                            <div
                                                                class="p-2 rounded bg-light border d-flex justify-content-between align-items-center">
                                                                <span class="small text-muted">Rata-rata Lead Time
                                                                    Inisiasi</span>
                                                                <strong>
                                                                    @if (($repPlanner['avg_lead_days'] ?? null) !== null)
                                                                        {{ $repPlanner['avg_lead_days'] >= 0 ? 'H-' . $repPlanner['avg_lead_days'] : 'H+' . abs($repPlanner['avg_lead_days']) }}
                                                                    @else
                                                                        -
                                                                    @endif
                                                                </strong>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                @if (!empty($repPlanner['alerts']))
                                                    <div
                                                        class="alert alert-danger py-2 px-3 mb-2 d-flex align-items-center gap-2">
                                                        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                                                        <div class="small">
                                                            <strong>Alert Inisiasi &le; H-2
                                                                ({{ count($repPlanner['alerts']) }} jadwal):</strong>
                                                            Perlu evaluasi &amp; improvement agar inisiasi planner minimal
                                                            H-3 (ideal H-7).
                                                        </div>
                                                    </div>
                                                    <div class="table-responsive"
                                                        style="max-height: 220px; overflow-y: auto;">
                                                        <table
                                                            class="table table-sm table-bordered table-hover text-center align-middle mb-0"
                                                            style="font-size: 0.78rem;">
                                                            <thead class="sticky-top">
                                                                <tr>
                                                                    <th>Cell / Model</th>
                                                                    <th>Tgl CO</th>
                                                                    <th>Tgl Input</th>
                                                                    <th>Lead Time</th>
                                                                    <th>Tipe</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                @foreach ($repPlanner['alerts'] as $al)
                                                                    <tr style="cursor: pointer;"
                                                                        onclick="openModalQCO('{{ $al['id'] }}')">
                                                                        <td class="text-start">
                                                                            <span
                                                                                class="badge bg-primary bg-opacity-25 text-info">[{{ $al['cell'] }}]</span>
                                                                            <span
                                                                                class="fw-semibold">{{ $al['model'] }}</span>
                                                                        </td>
                                                                        <td>{{ $al['change_over_date'] }}</td>
                                                                        <td>{{ $al['created_at'] }}</td>
                                                                        <td><span
                                                                                class="badge bg-danger">{{ $al['lead_label'] }}</span>
                                                                        </td>
                                                                        <td><span
                                                                                class="qco-meta-chip">{{ $al['status_plan'] }}</span>
                                                                        </td>
                                                                    </tr>
                                                                @endforeach
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                @else
                                                    <div class="alert alert-success py-2 px-3 mb-0 small">
                                                        <i class="bi bi-check-circle-fill me-1"></i>
                                                        Semua jadwal aktif pada periode ini sudah diinisiasi &ge; H-3
                                                        sebelum Change Over.
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    <!-- KPI 4: Performa Department Produksi Penginputan Aktual CO -->
                                    <div class="col-12 col-xl-6">
                                        <div class="card h-100 shadow-sm">
                                            <div
                                                class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                                                <h6 class="card-title mb-0">
                                                    <i class="bi bi-cpu-fill text-primary me-2"></i>4. Performa Produksi
                                                    Input Aktual Change Over
                                                </h6>
                                                <span class="badge bg-primary bg-opacity-25 text-info">
                                                    On-Time &le; H+1: {{ $repProd['ontime_pct'] ?? 0 }}%
                                                </span>
                                            </div>
                                            <div class="card-body">
                                                <div class="row g-3 align-items-center mb-3">
                                                    <div class="col-12 col-md-6">
                                                        <div id="reportProdActualChart" style="min-height: 230px;"></div>
                                                    </div>
                                                    <div class="col-12 col-md-6">
                                                        <div class="d-flex flex-column gap-2">
                                                            <div
                                                                class="p-2 rounded bg-light border d-flex justify-content-between align-items-center">
                                                                <span class="small"><span
                                                                        class="badge bg-success me-1">H+0 / H+1</span>
                                                                    Input Tepat Waktu</span>
                                                                <strong>{{ ($repProd['on_time_h0'] ?? 0) + ($repProd['within_h1'] ?? 0) }}
                                                                    QCO</strong>
                                                            </div>
                                                            <div
                                                                class="p-2 rounded bg-light border d-flex justify-content-between align-items-center">
                                                                <span class="small"><span
                                                                        class="badge bg-warning text-dark me-1">&gt;
                                                                        H+1</span> Input Terlambat</span>
                                                                <strong>{{ $repProd['late_input'] ?? 0 }} QCO</strong>
                                                            </div>
                                                            <div
                                                                class="p-2 rounded bg-light border d-flex justify-content-between align-items-center">
                                                                <span class="small"><span
                                                                        class="badge bg-danger me-1">Outstanding</span>
                                                                    Belum Input</span>
                                                                <strong
                                                                    class="text-danger">{{ $repProd['missing_due'] ?? 0 }}
                                                                    QCO</strong>
                                                            </div>
                                                            <div
                                                                class="p-2 rounded bg-light border d-flex justify-content-between align-items-center">
                                                                <span class="small text-muted">Sesuai Plan vs Geser</span>
                                                                <strong>{{ $repProd['match_plan'] ?? 0 }} Sesuai /
                                                                    {{ $repProd['shifted_plan'] ?? 0 }} Geser</strong>
                                                            </div>
                                                            <div
                                                                class="p-2 rounded bg-light border d-flex justify-content-between align-items-center">
                                                                <span class="small text-muted">Rata-rata Kecepatan
                                                                    Input</span>
                                                                <strong>
                                                                    @if (($repProd['avg_delay_days'] ?? null) !== null)
                                                                        H+{{ $repProd['avg_delay_days'] }}
                                                                    @else
                                                                        -
                                                                    @endif
                                                                </strong>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                @if (!empty($repProd['pending_list']))
                                                    <div class="small fw-semibold text-warning mb-2">
                                                        <i class="bi bi-hourglass-split me-1"></i>Daftar QCO Jatuh Tempo
                                                        Belum
                                                        Input Aktual CO ({{ count($repProd['pending_list']) }}):
                                                    </div>
                                                    <div class="table-responsive"
                                                        style="max-height: 200px; overflow-y: auto;">
                                                        <table
                                                            class="table table-sm table-bordered table-hover text-center align-middle mb-0"
                                                            style="font-size: 0.78rem;">
                                                            <thead class="sticky-top">
                                                                <tr>
                                                                    <th>Cell / Model</th>
                                                                    <th>Plan Tgl CO</th>
                                                                    <th>Status Prep</th>
                                                                    <th>Lewat</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                @foreach ($repProd['pending_list'] as $pm)
                                                                    <tr style="cursor: pointer;"
                                                                        onclick="openModalQCO('{{ $pm['id'] }}')">
                                                                        <td class="text-start">
                                                                            <span
                                                                                class="badge bg-primary bg-opacity-25 text-info">[{{ $pm['cell'] }}]</span>
                                                                            <span
                                                                                class="fw-semibold">{{ $pm['model'] }}</span>
                                                                        </td>
                                                                        <td>{{ $pm['change_over_date'] }}</td>
                                                                        <td>
                                                                            <span
                                                                                class="badge {{ $pm['status'] === 'DONE' ? 'bg-success' : 'bg-secondary' }}">{{ $pm['status'] }}</span>
                                                                        </td>
                                                                        <td>
                                                                            <span
                                                                                class="badge {{ $pm['days_overdue'] > 0 ? 'bg-danger' : 'bg-warning text-dark' }}">
                                                                                {{ $pm['days_overdue'] > 0 ? 'H+' . $pm['days_overdue'] : 'Hari Ini' }}
                                                                            </span>
                                                                        </td>
                                                                    </tr>
                                                                @endforeach
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                @else
                                                    <div class="alert alert-success py-2 px-3 mb-0 small">
                                                        <i class="bi bi-check-circle-fill me-1"></i>
                                                        Seluruh QCO yang sudah jatuh tempo telah diinput aktual Change
                                                        Over-nya oleh Produksi.
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal -->
    <div class="modal fade" id="modalQCO" tabindex="-1" role="dialog" aria-labelledby="modalCustomWidthLabel"
        aria-hidden="true">
        <div class="modal-dialog" role="document" style="max-width: 90%">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalCustomWidthLabel">Form Preparation List => <a id="cell_info"></a>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <!-- Baris Kontrol Atas (Filter & Info Model) -->
                    <div class="row mb-3 align-items-center">
                        <input type="hidden" id="id_qco">
                        <div class="col-md-12">
                            <div class="card bg-light border-0 p-3">
                                <div class="row align-items-center">
                                    <!-- Bagian Kiri: Model Name, Stage, Status (Lebar 9 Kolom) -->
                                    <div class="col-lg-8">
                                        <div class="row align-items-center">
                                            <div class="col-3 border-right">
                                                <span class="small text-muted d-block">MODEL NAME</span>
                                                <strong id="info_model" class="text-dark">U9060</strong>
                                            </div>
                                            <div class="col-3 border-right">
                                                <span class="small text-muted d-block">STAGE</span>
                                                <strong id="info_stage" class="text-dark">Production Trial</strong>
                                            </div>
                                            <div class="col-3 text-center">
                                                <span class="small text-muted d-block">STATUS</span>
                                                <!-- Elemen Badge Status Dinamis -->
                                                @auth
                                                    @if (auth()->user()->department?->nama === 'PRODUCTION')
                                                        <span id="info_status" onclick="updateStatusCancel()"
                                                            class="badge bg-success px-2 py-1 text-white"
                                                            style="cursor: pointer;">DONE</span>
                                                    @else
                                                        <span id="info_status"
                                                            class="badge bg-success px-2 py-1 text-white">DONE</span>
                                                    @endif
                                                @else
                                                    <span id="info_status"
                                                        class="badge bg-success px-2 py-1 text-white">DONE</span>
                                                @endauth
                                            </div>
                                            <div class="col-3 border-right">
                                                <span class="small text-muted d-block">Change Over Date</span>
                                                <strong id="change_over_date" class="text-dark"></strong>
                                            </div>
                                        </div>
                                    </div>


                                    <!-- Bagian Kanan / Kotak Merah: Actual Change Over (Lebar 3 Kolom) -->
                                    <div class="col-lg-2 mt-3 mt-lg-0 border-left">
                                        <label for="act_co_date" class="small text-muted d-block mb-1">ACTUAL CHANGE
                                            OVER</label>
                                        <div class="input-group input-group-sm" id="act_change_over">

                                        </div>
                                    </div>
                                    @if ($isPlanner)
                                        <div class="col-lg-2 mt-3 mt-lg-0 border-left" id="update_or_cancel">
                                            <label for="act_co_date" class="small text-muted d-block mb-1">Update
                                                QCO</label>
                                            <div class="row">
                                                <div class="col-6">
                                                    <button onclick="updateQCO()" class="btn btn-primary btn-sm w-100"
                                                        type="button">Re-Schedule</button>
                                                </div>
                                                <div class="col-6">
                                                    <button onclick="cancelQCO()" class="btn btn-danger btn-sm w-100"
                                                        type="button">BATALKAN</button>
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    <hr>

                    <!-- Dashboard Konten di Bawah Search Cell -->
                    <div class="row">
                        <!-- Kolom Kiri: Tabel Master Checklist Item (Department & Checklist) -->
                        <div class="col-md-4">
                            <div class="card shadow-sm mb-3">
                                <div class="card-header bg-primary text-white py-2 text-center font-weight-bold">
                                    CHECKLIST ITEM
                                </div>
                                <div class="card-body p-0" style="max-height: calc(100vh - 200px); overflow-y: auto;">
                                    <table class="table table-bordered table-sm mb-0 text-center"
                                        style="font-size: 0.85rem;">
                                        <thead class="thead-light" style="position: sticky; top: 0; z-index: 1;">
                                            <tr>
                                                <th>DEPARTEMENT</th>
                                                <th>CHECKLIST</th>
                                                <th>File</th>
                                                <th>Validation</th>
                                            </tr>
                                        </thead>
                                        <tbody id="master_checklist_tbody">

                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Kolom Tengah: QCO Preparation Summary & Detail Per Departemen -->
                        <div class="col-md-4">
                            <!-- Ringkasan Persentase -->
                            <div class="card shadow-sm mb-3">
                                <div class="card-header bg-secondary text-white py-2 text-center font-weight-bold">
                                    QCO Preparation Summary
                                </div>
                                <div class="card-body p-0">
                                    <table class="table table-striped table-bordered table-sm mb-0 text-center"
                                        style="font-size: 0.85rem;">
                                        <thead class="thead-light">
                                            <tr>
                                                <th>DEPARTEMENT</th>
                                                <th>PREPARE PERCENTAGE</th>
                                            </tr>
                                        </thead>
                                        <tbody id="summary_preparation_tbody">
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <!-- Quick Statistics Card -->
                            <div class="card shadow-sm mb-3">
                                <div class="card-header bg-light font-weight-bold text-secondary text-center py-2">
                                    QUICK STATISTICS
                                </div>
                                <div class="card-body p-3">
                                    <div class="row text-center">
                                        <div class="col-6 mb-3">
                                            <div class="p-2 border rounded bg-white shadow-sm">
                                                <span class="small text-muted d-block font-weight-bold">TOTAL ITEMS</span>
                                                <h4 class="font-weight-bold mb-0 text-dark" id="stat_total">0</h4>
                                            </div>
                                        </div>
                                        <div class="col-6 mb-3">
                                            <div class="p-2 border rounded bg-white shadow-sm">
                                                <span class="small text-muted d-block font-weight-bold">COMPLETED</span>
                                                <h4 class="font-weight-bold mb-0 text-success" id="stat_completed">0</h4>
                                            </div>
                                        </div>
                                        <div class="col-6">
                                            <div class="p-2 border rounded bg-white shadow-sm">
                                                <span class="small text-muted d-block font-weight-bold">REMAINING</span>
                                                <h4 class="font-weight-bold mb-0 text-danger" id="stat_remaining">0</h4>
                                            </div>
                                        </div>
                                        <div class="col-6">
                                            <div class="p-2 border rounded bg-white shadow-sm">
                                                <span class="small text-muted d-block font-weight-bold">TARGET DATE</span>
                                                <h6 class="font-weight-bold mb-0 text-primary mt-2" id="stat_date">-</h6>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Kolom Kanan: Chart Area (Placeholder untuk Grafik Donut & Bar Chart) -->
                        <div class="col-md-4">
                            <div class="card shadow-sm mb-3">
                                <div class="card-header bg-light text-center font-weight-bold text-secondary">
                                    Overall Changeover Readiness
                                </div>
                                <div class="card-body text-center py-4">
                                    <!-- Ubah <canvas> menjadi <div> -->
                                    <div id="qcoDonutChart" style="min-height: 180px;"></div>
                                </div>
                            </div>

                            <div class="card shadow-sm mb-3">
                                <div class="card-header bg-light text-center font-weight-bold text-secondary">
                                    QCO Readiness by Department
                                </div>
                                <div class="card-body">
                                    <!-- Tempat ApexCharts Bar Chart -->
                                    <div id="qcoBarChart"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
                <div class="modal-footer justify-content-between">
                    <!-- Teks panjang di pojok kiri -->
                    <div class="text-start" id="description-qco" style="font-size: 1.2 rem; max-width: 70%;">
                    </div>

                    <!-- Tombol di pojok kanan -->
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Ubah QCO -->
    <div class="modal fade" id="modalUbahQCO" tabindex="-1" aria-labelledby="modalUbahQCOLimit" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="formUbahQCO">
                    <input type="hidden" name="id_qco_update" id="id_qco_update">
                    <div class="modal-header">
                        <h5 class="modal-title" id="modalUbahQCOLimit">Re-Schedule Form</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <!-- Token CSRF -->
                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                        <!-- Hidden ID untuk menyimpan ID QCO yang sedang diedit -->
                        <div class="mb-3">
                            <label for="edit_completion" class="form-label">Change Over Date</label>
                            <input type="date" class="form-control" id="edit_date" name="edit_date" min="0"
                                max="100" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary" id="btnUpdateQCO">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>



    <!-- Modal Update Validation -->
    <div class="modal fade" id="modalUpdateValidation" tabindex="-1" aria-labelledby="modalUpdateValidationLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 550px;">
            <div class="modal-content border-0 shadow-lg">

                <div class="modal-header bg-white">
                    <h5 class="modal-title fw-bold" id="modalUpdateValidationLabel">
                        <i class="fas fa-clipboard-check text-primary me-2"></i>
                        Update Validation
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body p-3">
                    <input type="hidden" id="validation_preparation_id">

                    <!-- Informasi Department dan Checklist -->
                    <div class="p-3 rounded mb-3 bg-light border">
                        <div class="row mb-1">
                            <div class="col-4 fw-bold">Departement</div>
                            <div class="col-8">
                                : <span id="modal_validation_department"></span>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-4 fw-bold">Checklist</div>
                            <div class="col-8">
                                : <span id="modal_validation_checklist"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Pilihan Status -->
                    <label class="form-label fw-bold mb-2">
                        Pilih Status Validation <span class="text-danger">*</span>
                    </label>

                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="validation-option validation-notyet">
                                <input type="radio" name="modal_validation_status" value="0">
                                <span>Not Yet</span>
                            </label>
                        </div>

                        <div class="col-4">
                            <label class="validation-option validation-done">
                                <input type="radio" name="modal_validation_status" value="1">
                                <span>Done</span>
                            </label>
                        </div>

                        <div class="col-4">
                            <label class="validation-option validation-notmatch">
                                <input type="radio" name="modal_validation_status" value="2">
                                <span>Not Match</span>
                            </label>
                        </div>
                    </div>

                    <!-- Remarks -->
                    <div id="modal_validation_remarks_wrapper" style="display:none;">
                        <label for="modal_validation_remarks" class="form-label fw-bold">
                            Remarks <span class="text-danger">*</span>
                        </label>

                        <textarea class="form-control" id="modal_validation_remarks" rows="4" maxlength="2000"
                            placeholder="Masukkan remarks/alasan Not Match..."></textarea>

                        <small class="text-danger mt-2 d-block">
                            <i class="fas fa-exclamation-triangle me-1"></i>
                            Remarks wajib diisi untuk status Not Match.
                        </small>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>

                    <button type="button" class="btn btn-primary save-validation-modal">
                        <i class="fas fa-save me-1"></i> Simpan
                    </button>
                </div>

            </div>
        </div>
    </div>
    <!-- Modal Update / Reset Actual Change Over -->
    <div class="modal fade" id="modalUpdateActCO" tabindex="-1" aria-labelledby="modalUpdateActCOLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-sm modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalUpdateActCOLabel">Update Actual Change Over</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="update_act_co_qco_id">
                    <div class="mb-2">
                        <label for="update_act_co_input" class="form-label">Actual Change Over Date</label>
                        <input type="date" id="update_act_co_input" class="form-control">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="button" id="btn_submit_update_act_co" class="btn btn-primary btn-sm">Save</button>
                </div>
            </div>
        </div>
    </div>


    @include('script.qco.index')
@endsection
