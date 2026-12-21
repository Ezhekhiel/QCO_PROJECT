@extends('layouts.main')

@section('content')
    <div class="app-content-header py-3">
        <div class="container-fluid d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h3 class="mb-0">WhatsApp Management, Routing &amp; Tracking Log</h3>
                <small class="text-muted">IP Terdaftar: <code>{{ $registeredHost }}</code> &middot; Webhook API:
                    <code>{{ url('/api/wa/save-group') }}</code></small>
            </div>
            <div>
                @if ($setting->mode === 'testing')
                    <span class="badge bg-warning text-dark fs-6 px-3 py-2">
                        <i class="bi bi-cone-striped me-1"></i> MODE TESTING AKTIF
                    </span>
                @else
                    <span class="badge bg-success fs-6 px-3 py-2">
                        <i class="bi bi-broadcast me-1"></i> MODE RUNNING (PRODUKSI)
                    </span>
                @endif
            </div>
        </div>
    </div>

    <div class="app-content">
        <div class="container-fluid">

            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @if ($setting->mode === 'testing')
                <div class="alert alert-warning d-flex align-items-center mb-4" role="alert">
                    <i class="bi bi-exclamation-triangle-fill fs-4 me-3"></i>
                    <div>
                        <strong>Mode Testing (Sandbox) sedang aktif!</strong> Semua pengiriman WhatsApp dari sistem QCO
                        (termasuk reminder otomatis jam 07:00) sementara dialihkan ke grup:
                        <strong>{{ $setting->testGroup->name ?? 'Belum dipilih!' }}</strong>
                        @if ($setting->testGroup)
                            (<code>{{ $setting->testGroup->code_group }}</code>)
                        @endif.
                    </div>
                </div>
            @endif

            <!-- Row 1: Koneksi server.js & Mode Pengiriman -->
            <div class="row mb-4">
                <div class="col-lg-7 mb-3 mb-lg-0">
                    <div class="card shadow-sm h-100">
                        <div class="card-header bg-white">
                            <h5 class="mb-0"><i class="bi bi-hdd-network me-2 text-primary"></i>Koneksi Server WA Gateway (<code>server.js</code>)</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-3 align-items-end">
                                <div class="col-md-7">
                                    <label for="gateway_url" class="form-label fw-semibold">URL Server Terdaftar</label>
                                    <select id="gateway_url" class="form-select">
                                        @foreach ($gatewayPresets as $presetUrl)
                                            <option value="{{ $presetUrl }}" @selected($presetUrl === $defaultGatewayUrl)>
                                                {{ $presetUrl }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-5 d-flex flex-wrap gap-2">
                                    <button type="button" id="btn-check-gateway" class="btn btn-outline-primary btn-sm">
                                        <i class="bi bi-plug me-1"></i> Cek Koneksi
                                    </button>
                                    <a id="btn-sync-gateway"
                                        href="{{ route('whatsapp.sync', ['gateway_url' => $defaultGatewayUrl]) }}"
                                        class="btn btn-primary btn-sm">
                                        <i class="bi bi-arrow-repeat me-1"></i> Sync Semua
                                    </a>
                                </div>
                                <div class="col-12">
                                    <span id="gateway-status-badge" class="badge bg-secondary px-3 py-2">
                                        <i class="bi bi-hourglass-split me-1"></i> Belum dicek
                                    </span>
                                    <span id="gateway-status-text" class="small text-muted ms-2"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Card Mode Running vs Testing -->
                <div class="col-lg-5">
                    <div class="card shadow-sm h-100">
                        <div class="card-header bg-white">
                            <h5 class="mb-0"><i class="bi bi-toggles me-2 text-warning"></i>Mode Pengiriman WhatsApp</h5>
                        </div>
                        <div class="card-body">
                            <form id="formWhatsappSettings">
                                @csrf
                                <div class="mb-3">
                                    <label class="form-label fw-semibold d-block">Pilih Mode</label>
                                    <div class="btn-group w-100" role="group">
                                        <input type="radio" class="btn-check" name="mode" id="mode_running" value="running"
                                            @checked($setting->mode === 'running')>
                                        <label class="btn btn-outline-success" for="mode_running">
                                            <i class="bi bi-broadcast me-1"></i> Running (Produksi)
                                        </label>

                                        <input type="radio" class="btn-check" name="mode" id="mode_testing" value="testing"
                                            @checked($setting->mode === 'testing')>
                                        <label class="btn btn-outline-warning" for="mode_testing">
                                            <i class="bi bi-cone-striped me-1"></i> Testing (Sandbox)
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="test_group_id" class="form-label fw-semibold">Grup Khusus Testing</label>
                                    <select id="test_group_id" name="test_group_id" class="form-select">
                                        <option value="">-- Pilih Grup Testing --</option>
                                        @foreach ($groups as $g)
                                            <option value="{{ $g->id }}" @selected($setting->test_group_id == $g->id)>
                                                {{ $g->name }} ({{ $g->code_group }})
                                            </option>
                                        @endforeach
                                    </select>
                                    <div class="form-text">Saat Mode Testing aktif, semua pesan dialihkan ke grup ini.</div>
                                </div>

                                <div class="d-grid">
                                    <button type="submit" class="btn btn-dark btn-sm" id="btn-save-settings">
                                        <i class="bi bi-save me-1"></i> Simpan Pengaturan Mode
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Row 2: Pengaturan Routing per Event QCO -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="mb-0"><i class="bi bi-diagram-3 me-2 text-info"></i>Mapping Pengiriman QCO ke Grup (<code>whatsapp_routes</code>)</h5>
                        <small class="text-muted">Atur grup tujuan untuk setiap event pengiriman. Jika tidak ada grup dipilih, sistem memakai grup <strong>Default</strong>.</small>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 28%;">Event Sistem QCO</th>
                                    <th style="width: 42%;">Grup Tujuan (Bisa Pilih &gt; 1)</th>
                                    <th style="width: 12%;" class="text-center">Status</th>
                                    <th style="width: 18%;" class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($routes as $route)
                                    @php
                                        $selectedGroupIds = $route->groups->pluck('id')->all();
                                    @endphp
                                    <tr data-route-id="{{ $route->id }}">
                                        <td>
                                            <div class="fw-semibold">{{ $route->label }}</div>
                                            <div><code class="small">{{ $route->event_key }}</code></div>
                                            @if ($route->description)
                                                <small class="text-muted d-block mt-1">{{ $route->description }}</small>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="d-flex flex-wrap gap-2">
                                                @forelse ($groups as $g)
                                                    <label class="d-inline-flex align-items-center gap-2 border rounded px-3 py-1 bg-light mb-0"
                                                        for="route_{{ $route->id }}_group_{{ $g->id }}"
                                                        style="cursor: pointer;">
                                                        <input class="form-check-input m-0 flex-shrink-0 route-group-checkbox"
                                                            type="checkbox"
                                                            id="route_{{ $route->id }}_group_{{ $g->id }}"
                                                            value="{{ $g->id }}"
                                                            @checked(in_array($g->id, $selectedGroupIds, true))>
                                                        <span class="small d-inline-flex align-items-center gap-1">
                                                            {{ $g->name }}
                                                            @if ($g->is_default)
                                                                <span class="badge bg-secondary">Default</span>
                                                            @endif
                                                        </span>
                                                    </label>
                                                @empty
                                                    <span class="text-muted small">Belum ada grup terdaftar.</span>
                                                @endforelse
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            <div class="form-check form-switch d-inline-flex align-items-center justify-content-center gap-2 m-0 ps-0">
                                                <input class="form-check-input m-0 route-active-switch" type="checkbox"
                                                    role="switch" id="route_active_{{ $route->id }}"
                                                    @checked($route->is_active)>
                                                <label class="form-check-label small m-0" for="route_active_{{ $route->id }}">
                                                    {{ $route->is_active ? 'Aktif' : 'Nonaktif' }}
                                                </label>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            <div class="btn-group btn-group-sm">
                                                <button type="button" class="btn btn-primary btn-save-route"
                                                    data-id="{{ $route->id }}">
                                                    <i class="bi bi-save me-1"></i> Simpan
                                                </button>
                                                <button type="button" class="btn btn-outline-success btn-test-route"
                                                    data-id="{{ $route->id }}" title="Test kirim event sesuai mode aktif">
                                                    <i class="bi bi-send"></i> Test
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Row 3: Form Tambah Group & Daftar Grup WhatsApp -->
            <div class="row">
                <div class="col-lg-5 mb-4">
                    <div class="card shadow-sm h-100">
                        <div class="card-header bg-white">
                            <h5 class="mb-0"><i class="bi bi-whatsapp text-success me-2"></i>Tambah WhatsApp Group</h5>
                        </div>
                        <div class="card-body">
                            <div class="p-3 bg-light border rounded mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <label for="gateway-group-picker" class="form-label fw-semibold mb-0">
                                        Ambil dari <code>server.js</code> (<code>/groups</code>)
                                    </label>
                                    <button type="button" id="btn-fetch-groups" class="btn btn-sm btn-outline-success">
                                        <i class="bi bi-cloud-download me-1"></i> Muat Grup WA
                                    </button>
                                </div>
                                <select id="gateway-group-picker" class="form-select form-select-sm" disabled>
                                    <option value="">-- Klik "Muat Grup WA" untuk ambil dari server.js --</option>
                                </select>
                                <small class="text-muted d-block mt-1">
                                    Pilih grup dari daftar untuk mengisi otomatis Nama Grup &amp; Group ID di bawah.
                                </small>
                            </div>

                            <form id="formAddWhatsappGroup">
                                @csrf
                                <div class="mb-3">
                                    <label for="group_name" class="form-label fw-semibold">Nama Grup</label>
                                    <input type="text" class="form-control" id="group_name" name="name"
                                        placeholder="Contoh: QCO PWI2" required>
                                </div>
                                <div class="mb-3">
                                    <label for="group_code" class="form-label fw-semibold">Group ID (JID)</label>
                                    <input type="text" class="form-control" id="group_code" name="code_group"
                                        placeholder="Contoh: 120363431380455863@g.us" required>
                                    <div class="form-text">Harus berakhiran <code>@g.us</code>, atau ketik
                                        <code>daftar group | Nama Grup</code> di grup WA.</div>
                                </div>
                                <div class="d-grid">
                                    <button type="submit" id="btn-save-group" class="btn btn-success">
                                        <i class="bi bi-plus-circle me-1"></i> Simpan ke WhatsApp Groups
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7 mb-4">
                    <div class="card shadow-sm h-100">
                        <div class="card-header bg-white d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">Daftar Grup WhatsApp ({{ $groups->count() }})</h5>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-striped table-hover align-middle mb-0" id="whatsappGroupsTable">
                                    <thead class="table-light text-center">
                                        <tr>
                                            <th style="width: 45px;">No</th>
                                            <th>Nama Grup</th>
                                            <th>Group ID (JID)</th>
                                            <th style="width: 260px;">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($groups as $i => $group)
                                            <tr>
                                                <td class="text-center">{{ $i + 1 }}</td>
                                                <td>
                                                    <span class="fw-semibold">{{ $group->name }}</span>
                                                    @if ($group->is_default)
                                                        <span class="badge bg-primary ms-1">Default</span>
                                                    @endif
                                                </td>
                                                <td><code class="text-muted small">{{ $group->code_group }}</code></td>
                                                <td class="text-center">
                                                    <div class="btn-group btn-group-sm" role="group">
                                                        @if (!$group->is_default)
                                                            <button type="button"
                                                                class="btn btn-outline-secondary btn-default-group"
                                                                data-id="{{ $group->id }}" data-name="{{ $group->name }}"
                                                                title="Jadikan grup fallback default">
                                                                Set Default
                                                            </button>
                                                        @endif
                                                        <button type="button" class="btn btn-outline-primary btn-test-group"
                                                            data-id="{{ $group->id }}" data-name="{{ $group->name }}"
                                                            title="Test kirim langsung ke grup ini">
                                                            <i class="bi bi-send"></i> Test
                                                        </button>
                                                        <button type="button" class="btn btn-outline-warning btn-edit-group"
                                                            data-id="{{ $group->id }}" data-name="{{ $group->name }}"
                                                            data-code="{{ $group->code_group }}" title="Edit grup">
                                                            <i class="bi bi-pencil"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-outline-danger btn-delete-group"
                                                            data-id="{{ $group->id }}" data-name="{{ $group->name }}"
                                                            title="Hapus grup">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="4" class="text-center text-muted py-4">
                                                    Belum ada grup tersimpan. Tambah lewat form di sebelah kiri, klik
                                                    <strong>Sync Semua</strong>, atau ketik
                                                    <code>daftar group | Nama Grup</code> di WhatsApp.
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Row 4: Tracking Log Pengiriman & Error WhatsApp -->
            <div class="card shadow-sm mb-4" id="whatsapp-log-section">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="mb-0">
                            <i class="bi bi-journal-text me-2 text-info"></i>WhatsApp Log &amp; Error Tracking
                        </h5>
                        <small class="text-secondary">Menampilkan riwayat pesan terkirim dan kegagalan pengiriman WhatsApp untuk factory aktif.</small>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        @if ($logStats['failed'] > 0)
                            <button type="button" id="btn-retry-all-wa-logs" class="btn btn-sm btn-danger">
                                <i class="bi bi-arrow-clockwise me-1"></i>Kirim Ulang Semua Failed ({{ $logStats['failed'] }})
                            </button>
                        @endif

                        <div class="btn-group btn-group-sm" role="group" aria-label="Filter Status Log">
                            <a href="{{ route('whatsapp.index', array_filter(['search' => $logSearch ?: null])) }}#whatsapp-log-section"
                                class="btn {{ !$logStatus ? 'btn-primary' : 'btn-outline-secondary' }}">
                                Semua ({{ $logStats['total'] }})
                            </a>
                            <a href="{{ route('whatsapp.index', array_filter(['status' => 'sent', 'search' => $logSearch ?: null])) }}#whatsapp-log-section"
                                class="btn {{ $logStatus === 'sent' ? 'btn-success' : 'btn-outline-success' }}">
                                Sent ({{ $logStats['sent'] }})
                            </a>
                            <a href="{{ route('whatsapp.index', array_filter(['status' => 'failed', 'search' => $logSearch ?: null])) }}#whatsapp-log-section"
                                class="btn {{ $logStatus === 'failed' ? 'btn-danger' : 'btn-outline-danger' }}">
                                Error / Failed ({{ $logStats['failed'] }})
                            </a>
                            <a href="{{ route('whatsapp.index', array_filter(['status' => 'skipped', 'search' => $logSearch ?: null])) }}#whatsapp-log-section"
                                class="btn {{ $logStatus === 'skipped' ? 'btn-secondary' : 'btn-outline-secondary' }}">
                                Skipped ({{ $logStats['skipped'] }})
                            </a>
                        </div>

                        <form method="GET" action="{{ route('whatsapp.index') }}#whatsapp-log-section" class="d-flex gap-1">
                            @if ($logStatus)
                                <input type="hidden" name="status" value="{{ $logStatus }}">
                            @endif
                            <input type="text" name="search" value="{{ $logSearch }}" class="form-control form-control-sm"
                                placeholder="Cari pesan / error / grup..." style="min-width: 190px;">
                            <button type="submit" class="btn btn-sm btn-outline-info">
                                <i class="bi bi-search"></i>
                            </button>
                            @if ($logStatus || $logSearch)
                                <a href="{{ route('whatsapp.index') }}#whatsapp-log-section" class="btn btn-sm btn-outline-secondary" title="Reset Filter">
                                    <i class="bi bi-x-lg"></i>
                                </a>
                            @endif
                        </form>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle mb-0" style="font-size: 0.88rem;">
                            <thead class="text-center">
                                <tr>
                                    <th>Waktu</th>
                                    <th>Event</th>
                                    <th>Mode</th>
                                    <th>Target Grup</th>
                                    <th>Isi Pesan</th>
                                    <th>Status</th>
                                    <th>Keterangan / Error</th>
                                    <th style="width: 130px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($logs as $log)
                                    <tr class="{{ $log->status === 'failed' ? 'table-danger' : '' }}">
                                        <td class="text-center text-nowrap">
                                            <small>{{ $log->created_at?->format('d/m/Y H:i:s') ?? '-' }}</small>
                                        </td>
                                        <td class="text-center">
                                            <code>{{ $log->event_key ?? '-' }}</code>
                                        </td>
                                        <td class="text-center">
                                            @if ($log->mode === 'testing')
                                                <span class="badge bg-warning text-dark">testing</span>
                                            @elseif ($log->mode === 'direct')
                                                <span class="badge bg-info text-dark">direct</span>
                                            @else
                                                <span class="badge bg-primary">running</span>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="fw-semibold small">{{ $log->group_name ?? '-' }}</div>
                                            <code class="text-secondary small">{{ $log->target_group }}</code>
                                        </td>
                                        <td style="max-width: 300px; word-break: break-word;">
                                            {{ Str::limit($log->message, 100) }}
                                        </td>
                                        <td class="text-center">
                                            @if ($log->status === 'sent')
                                                <span class="badge bg-success">sent</span>
                                            @elseif ($log->status === 'skipped')
                                                <span class="badge bg-secondary">skipped</span>
                                            @else
                                                <span class="badge bg-danger">{{ $log->status }}</span>
                                            @endif
                                        </td>
                                        <td style="max-width: 280px; word-break: break-word;">
                                            @if (!empty($log->error_message))
                                                <span class="{{ $log->status === 'failed' ? 'text-danger fw-semibold' : 'text-secondary' }} small">
                                                    <i class="bi bi-exclamation-circle me-1"></i>{{ Str::limit($log->error_message, 110) }}
                                                </span>
                                            @elseif (!empty($log->message_id))
                                                <span class="text-success small">
                                                    <i class="bi bi-check2-all me-1"></i>ID: <code>{{ Str::limit($log->message_id, 28) }}</code>
                                                </span>
                                            @else
                                                <span class="text-secondary small">-</span>
                                            @endif
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <div class="d-inline-flex gap-1">
                                                @if ($log->status === 'failed')
                                                    <button type="button"
                                                        class="btn btn-sm btn-warning text-dark btn-retry-wa-log"
                                                        data-id="{{ $log->id }}"
                                                        data-event="{{ $log->event_key ?? '-' }}"
                                                        title="Kirim Ulang Pesan">
                                                        <i class="bi bi-arrow-clockwise"></i>
                                                    </button>
                                                @endif
                                                <button type="button" class="btn btn-sm btn-outline-info btn-view-wa-log"
                                                    data-id="{{ $log->id }}"
                                                    data-time="{{ $log->created_at?->format('d/m/Y H:i:s') ?? '-' }}"
                                                    data-factory="{{ $log->factory_code ?? '-' }}"
                                                    data-event="{{ $log->event_key ?? '-' }}"
                                                    data-mode="{{ $log->mode ?? '-' }}"
                                                    data-group="{{ ($log->group_name ?? '-') . ' (' . ($log->target_group ?? '-') . ')' }}"
                                                    data-status="{{ $log->status ?? '-' }}"
                                                    data-message-id="{{ $log->message_id ?? '-' }}"
                                                    data-error="{{ $log->error_message ?? '' }}"
                                                    data-message="{{ $log->message ?? '' }}"
                                                    title="Lihat Detail">
                                                    <i class="bi bi-eye"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="text-center text-secondary py-4">Belum ada riwayat log WhatsApp yang sesuai filter.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer">
                    {{ $logs->links() }}
                </div>
            </div>

        </div>
    </div>

    <!-- Modal Edit WhatsApp Group -->
    <div class="modal fade" id="editWhatsappGroupModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="formEditWhatsappGroup">
                    @csrf
                    <input type="hidden" id="edit_group_id">
                    <div class="modal-header">
                        <h5 class="modal-title">Edit WhatsApp Group</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="edit_group_name" class="form-label fw-semibold">Nama Grup</label>
                            <input type="text" class="form-control" id="edit_group_name" name="name" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_group_code" class="form-label fw-semibold">Group ID (JID)</label>
                            <input type="text" class="form-control" id="edit_group_code" name="code_group" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Detail WhatsApp Log -->
    <div class="modal fade" id="whatsappLogDetailModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-journal-text me-2 text-info"></i>Detail WhatsApp Log</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-3 small">
                        <div class="col-md-4">
                            <span class="text-secondary d-block">Waktu</span>
                            <strong id="wa_log_detail_time">-</strong>
                        </div>
                        <div class="col-md-4">
                            <span class="text-secondary d-block">Factory / Event</span>
                            <strong id="wa_log_detail_event">-</strong>
                        </div>
                        <div class="col-md-4">
                            <span class="text-secondary d-block">Status / Mode</span>
                            <strong id="wa_log_detail_status">-</strong>
                        </div>
                        <div class="col-md-6">
                            <span class="text-secondary d-block">Target Grup</span>
                            <strong id="wa_log_detail_group">-</strong>
                        </div>
                        <div class="col-md-6">
                            <span class="text-secondary d-block">Message ID</span>
                            <code id="wa_log_detail_message_id">-</code>
                        </div>
                    </div>

                    <div id="wa_log_detail_error_wrap" class="alert alert-danger d-none mb-3">
                        <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Detail Error:</div>
                        <div id="wa_log_detail_error" style="white-space: pre-wrap; word-break: break-word;"></div>
                    </div>

                    <div>
                        <label class="form-label fw-semibold small text-secondary">Isi Pesan Lengkap</label>
                        <pre id="wa_log_detail_message" class="p-3 border rounded mb-0 small"
                            style="white-space: pre-wrap; word-break: break-word; max-height: 280px; overflow-y: auto;"></pre>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" id="btn-modal-retry-wa-log" class="btn btn-warning text-dark d-none">
                        <i class="bi bi-arrow-clockwise me-1"></i>Kirim Ulang Pesan Ini
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const syncBaseUrl = @json(route('whatsapp.sync'));
            const statusUrl = @json(route('whatsapp.gateway.status'));
            const gatewayGroupsUrl = @json(route('whatsapp.gateway.groups'));
            const storeUrl = @json(route('whatsapp.groups.store'));
            const settingsUrl = @json(route('whatsapp.settings.update'));

            const $gatewaySelect = $('#gateway_url');
            const $statusBadge = $('#gateway-status-badge');
            const $statusText = $('#gateway-status-text');
            const $syncBtn = $('#btn-sync-gateway');
            const $groupPicker = $('#gateway-group-picker');

            function getSelectedGateway() {
                return $gatewaySelect.val();
            }

            function updateSyncHref() {
                const url = new URL(syncBaseUrl, window.location.origin);
                url.searchParams.set('gateway_url', getSelectedGateway());
                $syncBtn.attr('href', url.toString());
            }

            function checkGatewayStatus() {
                $statusBadge.removeClass('bg-success bg-warning bg-danger bg-secondary text-dark')
                    .addClass('bg-secondary')
                    .html('<i class="bi bi-hourglass-split me-1"></i> Mengecek...');
                $statusText.text('');

                $.ajax({
                    url: statusUrl,
                    method: 'GET',
                    data: {
                        gateway_url: getSelectedGateway()
                    },
                    success: function(res) {
                        if (res.ready) {
                            $statusBadge.removeClass('bg-secondary bg-warning bg-danger text-dark')
                                .addClass('bg-success')
                                .html('<i class="bi bi-check-circle me-1"></i> Terhubung &amp; WA Ready');
                        } else {
                            $statusBadge.removeClass('bg-secondary bg-success bg-danger')
                                .addClass('bg-warning text-dark')
                                .html('<i class="bi bi-exclamation-triangle me-1"></i> WA Belum Ready');
                        }
                        $statusText.text(res.message || '');
                    },
                    error: function(xhr) {
                        const msg = xhr.responseJSON?.message || 'Tidak dapat terhubung ke server.js';
                        $statusBadge.removeClass('bg-secondary bg-success bg-warning text-dark')
                            .addClass('bg-danger')
                            .html('<i class="bi bi-x-circle me-1"></i> Offline / Error');
                        $statusText.text(msg);
                    }
                });
            }

            $gatewaySelect.on('change', function() {
                updateSyncHref();
                checkGatewayStatus();
            });

            $('#btn-check-gateway').on('click', checkGatewayStatus);
            updateSyncHref();
            checkGatewayStatus();

            // Simpan Mode Running / Testing
            $('#formWhatsappSettings').on('submit', function(e) {
                e.preventDefault();
                const $btn = $('#btn-save-settings');
                $btn.prop('disabled', true);

                $.ajax({
                    url: settingsUrl,
                    method: 'POST',
                    data: $(this).serialize(),
                    success: function(res) {
                        Swal.fire({
                            title: 'Berhasil!',
                            text: res.message,
                            icon: 'success',
                            timer: 1400,
                            showConfirmButton: false
                        }).then(() => location.reload());
                    },
                    error: function(xhr) {
                        let msg = 'Gagal menyimpan pengaturan mode.';
                        if (xhr.responseJSON?.errors) {
                            msg = Object.values(xhr.responseJSON.errors)[0][0];
                        } else if (xhr.responseJSON?.message) {
                            msg = xhr.responseJSON.message;
                        }
                        Swal.fire('Gagal!', msg, 'error');
                    },
                    complete: function() {
                        $btn.prop('disabled', false);
                    }
                });
            });

            // Simpan Mapping Event -> Grup
            $(document).on('click', '.btn-save-route', function() {
                const routeId = $(this).data('id');
                const $row = $(this).closest('tr');
                const isActive = $row.find('.route-active-switch').is(':checked') ? 1 : 0;
                const groupIds = $row.find('.route-group-checkbox:checked').map(function() {
                    return $(this).val();
                }).get();

                const $btn = $(this);
                $btn.prop('disabled', true);

                $.ajax({
                    url: `/whatsapp/routes/${routeId}`,
                    method: 'POST',
                    data: {
                        _method: 'PUT',
                        _token: csrfToken,
                        is_active: isActive,
                        group_ids: groupIds
                    },
                    success: function(res) {
                        Swal.fire({
                            title: 'Tersimpan!',
                            text: res.message,
                            icon: 'success',
                            timer: 1300,
                            showConfirmButton: false
                        });
                    },
                    error: function(xhr) {
                        Swal.fire('Gagal!', xhr.responseJSON?.message || 'Gagal menyimpan aturan event.', 'error');
                    },
                    complete: function() {
                        $btn.prop('disabled', false);
                    }
                });
            });

            // Update label switch Aktif/Nonaktif
            $(document).on('change', '.route-active-switch', function() {
                $(this).siblings('label').text(this.checked ? 'Aktif' : 'Nonaktif');
            });

            // Test Event Routing (mengikuti Mode Running / Testing)
            $(document).on('click', '.btn-test-route', function() {
                const routeId = $(this).data('id');
                const $btn = $(this);
                $btn.prop('disabled', true);

                $.ajax({
                    url: `/whatsapp/routes/${routeId}/test`,
                    method: 'POST',
                    data: {
                        _token: csrfToken
                    },
                    success: function(res) {
                        Swal.fire('Terkirim!', res.message, 'success').then(() => location.reload());
                    },
                    error: function(xhr) {
                        Swal.fire('Gagal!', xhr.responseJSON?.message || 'Gagal mengirim test event.', 'error')
                            .then(() => location.reload());
                    },
                    complete: function() {
                        $btn.prop('disabled', false);
                    }
                });
            });

            // Ambil daftar grup langsung dari server.js (/groups)
            $('#btn-fetch-groups').on('click', function() {
                const $btn = $(this);
                $btn.prop('disabled', true).html('<i class="bi bi-hourglass-split me-1"></i> Memuat...');

                $.ajax({
                    url: gatewayGroupsUrl,
                    method: 'GET',
                    data: {
                        gateway_url: getSelectedGateway()
                    },
                    success: function(res) {
                        $groupPicker.empty();
                        const items = Array.isArray(res.data) ? res.data : [];

                        if (items.length === 0) {
                            $groupPicker.append(
                                $('<option>', {
                                    value: '',
                                    text: '-- Tidak ada grup ditemukan di server.js --'
                                })
                            ).prop('disabled', true);
                            Swal.fire('Info', 'Tidak ada grup yang ditemukan dari server.js.', 'info');
                            return;
                        }

                        $groupPicker.append(
                            $('<option>', {
                                value: '',
                                text: `-- Pilih grup (${items.length} tersedia) --`
                            })
                        );

                        items.forEach(function(item) {
                            const id = item.id || '';
                            const name = item.name || 'Grup WhatsApp';
                            $groupPicker.append(
                                $('<option>', {
                                    value: id,
                                    'data-name': name,
                                    text: `${name} (${id})`
                                })
                            );
                        });

                        $groupPicker.prop('disabled', false);
                    },
                    error: function(xhr) {
                        const msg = xhr.responseJSON?.message || 'Gagal mengambil daftar grup dari server.js.';
                        Swal.fire('Gagal!', msg, 'error');
                    },
                    complete: function() {
                        $btn.prop('disabled', false).html('<i class="bi bi-cloud-download me-1"></i> Muat Grup WA');
                    }
                });
            });

            $groupPicker.on('change', function() {
                const selectedOption = $(this).find('option:selected');
                const code = $(this).val();
                const name = selectedOption.data('name') || '';
                if (code) {
                    $('#group_code').val(code);
                    if (name) {
                        $('#group_name').val(name);
                    }
                }
            });

            // Submit form tambah grup
            $('#formAddWhatsappGroup').on('submit', function(e) {
                e.preventDefault();
                const $btn = $('#btn-save-group');
                $btn.prop('disabled', true);

                $.ajax({
                    url: storeUrl,
                    method: 'POST',
                    data: $(this).serialize(),
                    success: function(res) {
                        if (res.success) {
                            Swal.fire({
                                title: 'Berhasil!',
                                text: res.message,
                                icon: 'success',
                                timer: 1400,
                                showConfirmButton: false
                            }).then(() => location.reload());
                        }
                    },
                    error: function(xhr) {
                        let msg = 'Terjadi kesalahan saat menyimpan grup.';
                        if (xhr.responseJSON?.errors) {
                            msg = Object.values(xhr.responseJSON.errors)[0][0];
                        } else if (xhr.responseJSON?.message) {
                            msg = xhr.responseJSON.message;
                        }
                        Swal.fire('Gagal!', msg, 'error');
                    },
                    complete: function() {
                        $btn.prop('disabled', false);
                    }
                });
            });

            // Set Default Group
            $(document).on('click', '.btn-default-group', function() {
                const id = $(this).data('id');
                const name = $(this).data('name');

                $.ajax({
                    url: `/whatsapp/groups/${id}/default`,
                    method: 'POST',
                    data: {
                        _token: csrfToken
                    },
                    success: function(res) {
                        Swal.fire({
                            title: 'Default Diperbarui!',
                            text: res.message || `Grup ${name} menjadi default.`,
                            icon: 'success',
                            timer: 1300,
                            showConfirmButton: false
                        }).then(() => location.reload());
                    },
                    error: function(xhr) {
                        Swal.fire('Gagal!', xhr.responseJSON?.message || 'Gagal mengatur default group.', 'error');
                    }
                });
            });

            // Buka modal edit grup
            $(document).on('click', '.btn-edit-group', function() {
                $('#edit_group_id').val($(this).data('id'));
                $('#edit_group_name').val($(this).data('name'));
                $('#edit_group_code').val($(this).data('code'));
                bootstrap.Modal.getOrCreateInstance(document.getElementById('editWhatsappGroupModal')).show();
            });

            // Submit edit grup
            $('#formEditWhatsappGroup').on('submit', function(e) {
                e.preventDefault();
                const id = $('#edit_group_id').val();

                $.ajax({
                    url: `/whatsapp/groups/${id}`,
                    method: 'POST',
                    data: $(this).serialize() + '&_method=PUT',
                    success: function(res) {
                        if (res.success) {
                            bootstrap.Modal.getOrCreateInstance(
                                document.getElementById('editWhatsappGroupModal')
                            ).hide();
                            Swal.fire({
                                title: 'Berhasil!',
                                text: res.message,
                                icon: 'success',
                                timer: 1400,
                                showConfirmButton: false
                            }).then(() => location.reload());
                        }
                    },
                    error: function(xhr) {
                        let msg = 'Gagal memperbarui grup.';
                        if (xhr.responseJSON?.errors) {
                            msg = Object.values(xhr.responseJSON.errors)[0][0];
                        } else if (xhr.responseJSON?.message) {
                            msg = xhr.responseJSON.message;
                        }
                        Swal.fire('Gagal!', msg, 'error');
                    }
                });
            });

            // Hapus grup
            $(document).on('click', '.btn-delete-group', function() {
                const id = $(this).data('id');
                const name = $(this).data('name');

                Swal.fire({
                    title: 'Hapus Grup?',
                    text: `Grup "${name}" akan dihapus dari database.`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Ya, Hapus!',
                    cancelButtonText: 'Batal'
                }).then((result) => {
                    if (!result.isConfirmed) return;

                    $.ajax({
                        url: `/whatsapp/groups/${id}`,
                        method: 'POST',
                        data: {
                            _method: 'DELETE',
                            _token: csrfToken
                        },
                        success: function(res) {
                            if (res.success) {
                                Swal.fire({
                                    title: 'Terhapus!',
                                    text: res.message,
                                    icon: 'success',
                                    timer: 1400,
                                    showConfirmButton: false
                                }).then(() => location.reload());
                            }
                        },
                        error: function(xhr) {
                            Swal.fire('Gagal!', xhr.responseJSON?.message || 'Gagal menghapus grup.', 'error');
                        }
                    });
                });
            });

            // Test kirim pesan langsung ke grup tertentu
            $(document).on('click', '.btn-test-group', function() {
                const id = $(this).data('id');
                const name = $(this).data('name');
                const $btn = $(this);
                $btn.prop('disabled', true);

                $.ajax({
                    url: `/whatsapp/groups/${id}/test`,
                    method: 'POST',
                    data: {
                        _token: csrfToken,
                        gateway_url: getSelectedGateway()
                    },
                    success: function(res) {
                        Swal.fire('Terkirim!', res.message || `Pesan test terkirim ke ${name}.`, 'success')
                            .then(() => location.reload());
                    },
                    error: function(xhr) {
                        Swal.fire('Gagal!', xhr.responseJSON?.message || 'Gagal mengirim pesan test.', 'error')
                            .then(() => location.reload());
                    },
                    complete: function() {
                        $btn.prop('disabled', false);
                    }
                });
            });

            // Buka modal detail WhatsApp log
            $(document).on('click', '.btn-view-wa-log', function() {
                const $btn = $(this);
                $('#wa_log_detail_time').text($btn.data('time') || '-');
                $('#wa_log_detail_event').text(($btn.data('factory') || '-') + ' / ' + ($btn.data('event') || '-'));
                $('#wa_log_detail_status').text(($btn.data('status') || '-') + ' (' + ($btn.data('mode') || '-') + ')');
                $('#wa_log_detail_group').text($btn.data('group') || '-');
                $('#wa_log_detail_message_id').text($btn.data('message-id') || '-');
                $('#wa_log_detail_message').text($btn.data('message') || '-');

                const errText = $btn.data('error') || '';
                if (errText) {
                    $('#wa_log_detail_error').text(errText);
                    $('#wa_log_detail_error_wrap').removeClass('d-none');
                } else {
                    $('#wa_log_detail_error').text('');
                    $('#wa_log_detail_error_wrap').addClass('d-none');
                }

                const logStatus = $btn.data('status') || '';
                const logId = $btn.data('id');
                const $modalRetryBtn = $('#btn-modal-retry-wa-log');
                if (logStatus === 'failed' && logId) {
                    $modalRetryBtn.data('id', logId).data('event', $btn.data('event') || '-').removeClass('d-none');
                } else {
                    $modalRetryBtn.removeData('id').addClass('d-none');
                }

                bootstrap.Modal.getOrCreateInstance(document.getElementById('whatsappLogDetailModal')).show();
            });

            function executeRetrySingleLog(logId, eventKey, $triggerBtn) {
                $triggerBtn.prop('disabled', true);
                $.ajax({
                    url: `/whatsapp/logs/${logId}/retry`,
                    method: 'POST',
                    data: {
                        _token: csrfToken,
                        gateway_url: getSelectedGateway()
                    },
                    success: function(res) {
                        Swal.fire('Terkirim!', res.message || `Pesan [${eventKey}] berhasil dikirim ulang.`, 'success')
                            .then(() => location.reload());
                    },
                    error: function(xhr) {
                        Swal.fire('Gagal!', xhr.responseJSON?.message || 'Gagal mengirim ulang pesan WhatsApp.', 'error')
                            .then(() => location.reload());
                    },
                    complete: function() {
                        $triggerBtn.prop('disabled', false);
                    }
                });
            }

            // Kirim ulang 1 log WhatsApp yang failed
            $(document).on('click', '.btn-retry-wa-log', function() {
                const $btn = $(this);
                const logId = $btn.data('id');
                const eventKey = $btn.data('event') || '-';

                Swal.fire({
                    title: 'Kirim Ulang Pesan WhatsApp?',
                    text: `Pesan event [${eventKey}] akan dikirim ulang melalui gateway terpilih.`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Kirim Ulang',
                    cancelButtonText: 'Batal'
                }).then((result) => {
                    if (result.isConfirmed) {
                        executeRetrySingleLog(logId, eventKey, $btn);
                    }
                });
            });

            // Kirim ulang dari modal detail log
            $('#btn-modal-retry-wa-log').on('click', function() {
                const $btn = $(this);
                const logId = $btn.data('id');
                const eventKey = $btn.data('event') || '-';
                if (!logId) return;

                executeRetrySingleLog(logId, eventKey, $btn);
            });

            // Kirim ulang semua pesan failed pada factory aktif
            $('#btn-retry-all-wa-logs').on('click', function() {
                const $btn = $(this);
                Swal.fire({
                    title: 'Kirim Ulang Semua Pesan Failed?',
                    text: 'Sistem akan mengecek WA Gateway dan mengirim ulang semua pesan yang berstatus failed pada factory aktif.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    confirmButtonText: 'Ya, Kirim Ulang Semua',
                    cancelButtonText: 'Batal'
                }).then((result) => {
                    if (!result.isConfirmed) return;

                    $btn.prop('disabled', true);
                    $.ajax({
                        url: @json(route('whatsapp.logs.retry_all')),
                        method: 'POST',
                        data: {
                            _token: csrfToken,
                            gateway_url: getSelectedGateway()
                        },
                        success: function(res) {
                            const icon = (res.failed_count || 0) > 0 ? 'warning' : 'success';
                            Swal.fire((res.failed_count || 0) > 0 ? 'Sebagian Berhasil' : 'Berhasil!', res.message, icon)
                                .then(() => location.reload());
                        },
                        error: function(xhr) {
                            Swal.fire('Gagal!', xhr.responseJSON?.message || 'WA Gateway belum siap untuk mengirim ulang.', 'error')
                                .then(() => location.reload());
                        },
                        complete: function() {
                            $btn.prop('disabled', false);
                        }
                    });
                });
            });
        });
    </script>
@endsection
