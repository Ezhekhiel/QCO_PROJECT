@extends('layouts.main')

@section('content')
    <style>
        /* Default untuk Mobile */
        .modal-custom-size {
            max-width: 100% !important;
            width: 95% !important;
            margin: 10px auto;
        }

        /* Untuk Tablet ke atas / PC */
        @media (min-width: 768px) {
            .modal-custom-size {
                max-width: 700px !important;
                width: 100% !important;
            }
        }

        .hover-effect:hover {
            transform: translateY(-3px);
            box-shadow: 0 .5rem 1rem rgba(0, 0, 0, .25) !important;
            filter: brightness(95%);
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

    <div class="app-content">
        <div class="container-fluid">
            <div class="row">
                @php
                    $isMaster = Auth::check() && Auth::user()->isMaster();
                    $isPlanner = $isMaster || (Auth::check() && Auth::user()->department && Auth::user()->department->nama == 'PLANNER');
                @endphp

                {{-- Form Input Horizontal Compact (Hanya untuk PLANNER, di atas agar kalender & agenda tetap 12 kolom penuh) --}}
                @if ($isPlanner)
                    <div class="col-12 mb-4">
                        <div class="card card-primary card-outline shadow-sm">
                            <div class="card-header d-flex align-items-center justify-content-between py-2 flex-wrap gap-2">
                                <div class="d-flex align-items-center flex-wrap gap-2">
                                    <h3 class="card-title mb-0">
                                        <i class="bi bi-plus-circle text-info me-2"></i>Form Input QCO
                                    </h3>
                                    <span id="planner-wa-status-badge"
                                        class="badge bg-secondary"
                                        style="cursor: pointer;"
                                        title="Klik untuk cek ulang status Node.js WA Gateway">
                                        <i class="bi bi-hourglass-split me-1"></i>Mengecek WA Gateway...
                                    </span>
                                </div>
                                <button class="btn btn-sm btn-outline-secondary ms-auto" type="button"
                                    id="btnTogglePlannerForm" aria-expanded="true">
                                    <i class="bi bi-chevron-up me-1" id="iconTogglePlannerForm"></i>Tutup / Buka Form
                                </button>
                            </div>
                            <div id="plannerFormBody">
                                <form id="input_cso" method="POST">
                                    @csrf
                                    <div class="card-body py-3">
                                        <div class="row g-3">
                                            <div class="col-12 col-md-4 col-xl-3">
                                                <label for="nama" class="form-label">User</label>
                                                <input type="hidden" name="nik" value="{{ Auth::user()->nik }}" required>
                                                <input type="text" class="form-control @error('nik') is-invalid @enderror"
                                                    id="nama" name="nama"
                                                    value="{{ Auth::user()->name }} ({{ Auth::user()->nik }})" required
                                                    readonly>
                                                @error('nik')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>

                                            <div class="col-6 col-md-4 col-xl-2">
                                                <label for="status_plan" class="form-label">Plan CO</label>
                                                <select name="status_plan" id="status_plan"
                                                    class="form-select @error('status_plan') is-invalid @enderror" required>
                                                    <option value="plan">PLAN</option>
                                                    <option value="unplan">UNPLAN</option>
                                                </select>
                                            </div>

                                            <div class="col-6 col-md-4 col-xl-2">
                                                <label for="change_over_date" class="form-label">Change Over Date</label>
                                                <input type="date"
                                                    class="form-control @error('change_over_date') is-invalid @enderror"
                                                    id="change_over_date" name="change_over_date"
                                                    value="{{ old('change_over_date') }}" required>
                                                @error('change_over_date')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>

                                            <div class="col-12 col-md-6 col-xl-3">
                                                <label for="model" class="form-label">Model</label>
                                                <input type="text" class="form-control @error('model') is-invalid @enderror"
                                                    id="model" name="model" value="{{ old('model') }}" required
                                                    placeholder="Nama Model">
                                                @error('model')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>

                                            <div class="col-12 col-md-6 col-xl-2">
                                                <label for="cell" class="form-label">Cell</label>
                                                <select name="cell" id="cell"
                                                    class="form-select @error('cell') is-invalid @enderror">
                                                    <option value="">Select Cell</option>
                                                    @foreach ($cell as $a)
                                                        <option value="{{ $a->id }}">{{ $a->area }}</option>
                                                    @endforeach
                                                </select>
                                                @error('cell')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>

                                            <div class="col-12 col-md-4 col-xl-3">
                                                <label for="stage" class="form-label">Stage</label>
                                                <select name="stage" id="stage"
                                                    class="form-select @error('stage') is-invalid @enderror">
                                                    <option value="Mass Production">Mass Production</option>
                                                </select>
                                                @error('stage')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>

                                            <div class="col-12 col-md-8 col-xl-5">
                                                <label for="description" class="form-label">Description</label>
                                                <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description"
                                                    rows="1" placeholder="Harus input Description">{{ old('description') }}</textarea>
                                                @error('description')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>

                                            <div class="col-12 col-md-6 col-xl-2 d-flex align-items-end pb-1">
                                                <div class="form-check">
                                                    <input
                                                        class="form-check-input @error('no_preparation') is-invalid @enderror"
                                                        type="checkbox" id="no_preparation" name="no_preparation"
                                                        value="1" {{ old('no_preparation') ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="no_preparation">
                                                        Tidak perlu preparation
                                                    </label>
                                                    @error('no_preparation')
                                                        <div class="invalid-feedback">{{ $message }}</div>
                                                    @enderror
                                                </div>
                                            </div>

                                            <div class="col-12 col-md-6 col-xl-2 d-flex align-items-end">
                                                <button type="submit" class="btn btn-primary w-100">
                                                    Simpan Data QCO
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                @endif

                {{-- Kolom Tampilan Kalender Dominan + Agenda Detail --}}
                <div class="col-12">
                    <div class="card shadow-sm">
                        <div
                            class="card-header bg-white d-flex align-items-center justify-content-between py-3 flex-wrap gap-2">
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

                        <div class="card-body">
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

                                if ($todayStr >= $startOfMonth->format('Y-m-d') && $todayStr <= $endOfMonth->format('Y-m-d')) {
                                    $defaultSelectedDate = $todayStr;
                                } else {
                                    $firstEventInMonth = $qcoByDate->keys()->first(function ($d) use ($startOfMonth, $endOfMonth) {
                                        return $d >= $startOfMonth->format('Y-m-d') && $d <= $endOfMonth->format('Y-m-d');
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
                                                'completion' => (int) round((float) ($qco->percent_checklist ?? 0)),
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

                                            <div class="qco-cal-grid" id="qcoFormCalendarGrid">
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
                                                                $pct = (float) ($qco->percent_checklist ?? 0);
                                                                if ($pct >= 100) {
                                                                    return 'is-done';
                                                                }
                                                                if ($pct >= 50) {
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
                                                            <span class="qco-cal-num">{{ $startDate->format('j') }}</span>
                                                            @if ($dayEvents->count() > 0)
                                                                <span class="qco-cal-count-pill d-none d-lg-inline-flex">{{ $dayEvents->count() }} QCO</span>
                                                            @endif
                                                        </span>

                                                        <span class="qco-cal-bars">
                                                            @foreach ($barStatuses->take(5) as $barClass)
                                                                <span class="qco-cal-bar {{ $barClass }}"></span>
                                                            @endforeach
                                                            @if ($barStatuses->count() > 5)
                                                                <span class="qco-cal-more">+{{ $barStatuses->count() - 5 }}</span>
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
                                                <span class="qco-legend-item"><span class="qco-cal-bar is-done"></span> Done (100%)</span>
                                                <span class="qco-legend-item"><span class="qco-cal-bar is-progress"></span> &ge;50%</span>
                                                <span class="qco-legend-item"><span class="qco-cal-bar is-pending"></span> &lt;50%</span>
                                                <span class="qco-legend-item"><span class="qco-cal-bar is-cancel"></span> Cancel</span>
                                            </div>
                                            @if ($todayStr >= $startOfMonth->format('Y-m-d') && $todayStr <= $endOfMonth->format('Y-m-d'))
                                                <button type="button" id="btnQcoFormJumpToday"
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
                                            class="qco-agenda-header d-flex justify-content-between align-items-center gap-2 pb-3 mb-3 flex-wrap">
                                            <div class="d-flex align-items-baseline gap-2 flex-wrap">
                                                <span class="qco-agenda-daynum" id="qcoFormAgendaDayNum">--</span>
                                                <div>
                                                    <span class="qco-agenda-weekday fw-bold text-uppercase" id="qcoFormAgendaWeekday">-</span>
                                                    <div class="small text-muted" id="qcoFormAgendaMonthYear">-</div>
                                                </div>
                                            </div>
                                            <div class="d-flex align-items-center gap-2">
                                                @if ($isPlanner)
                                                    <button type="button" id="btnSetDateToForm"
                                                        class="btn btn-xs btn-outline-info py-1 px-2"
                                                        style="font-size: 0.72rem;"
                                                        title="Masukkan tanggal ini ke Form Input QCO">
                                                        <i class="bi bi-calendar-plus me-1"></i>Isi ke Form
                                                    </button>
                                                @endif
                                                <span class="badge rounded-pill qco-agenda-count" id="qcoFormAgendaCount">0 Jadwal QCO</span>
                                            </div>
                                        </div>

                                        <div id="qcoFormAgendaList" class="qco-agenda-list flex-grow-1">
                                            <!-- Diisi dinamis oleh JS saat memilih tanggal -->
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <script>
                                (function() {
                                    const eventsByDate = @json($calendarEventsPayload);
                                    const defaultDate = @json($defaultSelectedDate);
                                    const gridEl = document.getElementById('qcoFormCalendarGrid');
                                    const listEl = document.getElementById('qcoFormAgendaList');
                                    const dayNumEl = document.getElementById('qcoFormAgendaDayNum');
                                    const weekdayEl = document.getElementById('qcoFormAgendaWeekday');
                                    const monthYearEl = document.getElementById('qcoFormAgendaMonthYear');
                                    const countEl = document.getElementById('qcoFormAgendaCount');
                                    const jumpTodayBtn = document.getElementById('btnQcoFormJumpToday');
                                    const setDateBtn = document.getElementById('btnSetDateToForm');

                                    let activeSelectedDate = defaultDate;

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
                                        activeSelectedDate = dateStr;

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
                                                        Pilih tanggal bertanda garis warna pada kalender untuk mengisi atau melihat preparation QCO.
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
                                            let statusText = `${pct}% · BELUM LENGKAP`;

                                            if (isCancel) {
                                                tone = 'is-cancel';
                                                badgeClass = 'bg-secondary';
                                                statusText = 'CANCEL / DIRESCHEDULE';
                                            } else if (pct >= 100) {
                                                tone = 'is-done';
                                                badgeClass = 'bg-success';
                                                statusText = '100% · LENGKAP';
                                            } else if (pct >= 50) {
                                                tone = 'is-progress';
                                                badgeClass = 'bg-warning text-dark';
                                                statusText = `${pct}% · IN PROGRESS`;
                                            }

                                            const rescheduleTag = !isCancel && ev.status_plan === 'rescheduled'
                                                ? `<span class="badge bg-info text-dark ms-1"><i class="bi bi-arrow-repeat me-1"></i>Rescheduled</span>`
                                                : '';

                                            const planTag = ev.status_plan
                                                ? `<span class="qco-meta-chip">${escapeHtml(String(ev.status_plan).toUpperCase())}</span>`
                                                : '';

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
                                                            Isi / Cek File <i class="bi bi-chevron-right"></i>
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

                                    if (setDateBtn) {
                                        setDateBtn.addEventListener('click', function() {
                                            const dateInput = document.getElementById('change_over_date');
                                            const formBody = document.getElementById('plannerFormBody');
                                            const toggleIcon = document.getElementById('iconTogglePlannerForm');
                                            if (formBody && formBody.classList.contains('d-none')) {
                                                formBody.classList.remove('d-none');
                                                if (toggleIcon) {
                                                    toggleIcon.classList.remove('bi-chevron-down');
                                                    toggleIcon.classList.add('bi-chevron-up');
                                                }
                                            }
                                            if (dateInput && activeSelectedDate) {
                                                dateInput.value = activeSelectedDate;
                                                dateInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                                                const modelInput = document.getElementById('model');
                                                if (modelInput) modelInput.focus();
                                            }
                                        });
                                    }

                                    const toggleFormBtn = document.getElementById('btnTogglePlannerForm');
                                    if (toggleFormBtn) {
                                        toggleFormBtn.addEventListener('click', function() {
                                            const formBody = document.getElementById('plannerFormBody');
                                            const toggleIcon = document.getElementById('iconTogglePlannerForm');
                                            if (!formBody) return;
                                            const isHidden = formBody.classList.toggle('d-none');
                                            this.setAttribute('aria-expanded', String(!isHidden));
                                            if (toggleIcon) {
                                                toggleIcon.classList.toggle('bi-chevron-up', !isHidden);
                                                toggleIcon.classList.toggle('bi-chevron-down', isHidden);
                                            }
                                        });
                                    }

                                    selectDate(defaultDate);
                                })();
                            </script>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- Modal -->
    <div class="modal fade" id="modalQCO" tabindex="-1" role="dialog" aria-labelledby="modalCustomWidthLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-custom-size" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalCustomWidthLabel">Form Preparation List</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="formQCO" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="id_qco" id="id_qco" value="">
                        <div class="form-group mb-3">
                            <label class="font-weight-bold mb-2" id="label_modal_checkbox">Pilih Preparation List & Upload
                                File:</label>
                            <div id="preparation_list" class="d-flex flex-column gap-3">
                                <!-- Render via jQuery -->
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary mt-3" id="btnSubmit">Simpan Data</button>
                    </form>
                </div>
                <div class="modal-footer">
                    <!-- Ubah data-dismiss menjadi data-bs-dismiss -->
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    @include('script.qco.form')
@endsection
