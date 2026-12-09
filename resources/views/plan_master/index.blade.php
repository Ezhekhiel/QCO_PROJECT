@extends('layouts.main')

@section('content')
    <div class="app-content-header py-3">
        <div class="container-fluid">
            <!-- Alert Notification -->
            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @if (session('error'))
                <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
                    {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            <div class="row g-3">
                <!-- FORM IMPORT EXCEL & DOWNLOAD TEMPLATE -->
                <div class="col-12 col-lg-5">
                    <div class="card h-100 shadow-sm">
                        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <h5 class="card-title mb-0">
                                <i class="bi bi-file-earmark-spreadsheet-fill text-info me-2"></i>Import Plan Master
                            </h5>
                            <a href="{{ route('plan_master.template') }}" class="btn btn-sm btn-outline-info">
                                <i class="bi bi-file-earmark-arrow-down-fill me-1"></i>Download Template Excel
                            </a>
                        </div>
                        <div class="card-body">
                            <form id="import_plan_master" enctype="multipart/form-data">
                                @csrf
                                <div class="mb-3">
                                    <label for="file" class="form-label fw-semibold">
                                        Upload File Excel / CSV (.xlsx, .xls, .csv)
                                    </label>
                                    <input type="file" class="form-control @error('file') is-invalid @enderror"
                                        id="file" name="file" accept=".xlsx, .xls, .csv" required>
                                    @error('file')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                    <small class="form-text text-muted d-block mt-2">
                                        Urutan kolom template: <code>NEW CELL</code>, <code>MODEL</code>,
                                        <code>STYLE NO</code>, <code>GEN</code>, <code>PO NO.</code>, <code>QTY</code>,
                                        <code>ASSEMBLY START</code>, <code>STITCHING START</code>.
                                    </small>
                                </div>

                                <div class="d-grid gap-2 mt-4">
                                    <button type="submit" class="btn btn-primary" id="btnPreviewPlan">
                                        <i class="bi bi-search me-1"></i> Review &amp; Cek Error Data
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- TABEL DATABASE -->
                <div class="col-12 col-lg-7">
                    <div class="card h-100 shadow-sm">
                        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <h5 class="card-title mb-0">
                                <i class="bi bi-database-fill text-success me-2"></i>Plan Master Database
                            </h5>
                            <span class="badge bg-info bg-opacity-25 text-info">
                                Total: {{ method_exists($plans, 'total') ? number_format($plans->total()) : count($plans) }}
                            </span>
                        </div>
                        <div class="card-body">
                            <div class="overflow-y-auto" style="max-height: 400px">
                                <table class="table table-bordered table-small-font table-hover text-center align-middle mb-0"
                                    cellspacing="0" id="planMasterTable">
                                    <thead class="thead-dark sticky-top">
                                        <tr>
                                            <th>No</th>
                                            <th>Cell</th>
                                            <th>Model</th>
                                            <th>Style No</th>
                                            <th>Qty</th>
                                            <th>Assembly Start</th>
                                            <th>Stitching Start</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($plans as $index => $plan)
                                            <tr>
                                                <td>{{ $plans->firstItem() + $index }}</td>
                                                <td><span class="badge bg-secondary">{{ $plan->cell }}</span></td>
                                                <td>{{ $plan->model }}</td>
                                                <td class="fw-bold">{{ $plan->style_no }}</td>
                                                <td>{{ number_format($plan->qty) }}</td>
                                                <td>{{ $plan->assembly_start_date ? $plan->assembly_start_date->format('Y-m-d') : '-' }}
                                                </td>
                                                <td>{{ $plan->stitching_start_date ? $plan->stitching_start_date->format('Y-m-d') : '-' }}
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="7" class="text-center text-muted py-4">Data Plan Master belum
                                                    tersedia. Silakan lakukan import data.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                            @if (method_exists($plans, 'links'))
                                <div class="mt-3 d-flex justify-content-end">
                                    {{ $plans->links() }}
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- REVIEW & CEK ERROR SEBELUM UPLOAD -->
                <div class="col-12 d-none" id="planPreviewSection">
                    <div class="card shadow-sm">
                        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <h5 class="card-title mb-0">
                                <i class="bi bi-clipboard2-check-fill text-warning me-2"></i>Review Data &amp; Pengecekan Error
                            </h5>
                            <div class="d-flex flex-wrap align-items-center gap-2" id="previewSummaryBadges">
                                <span class="badge bg-secondary">Total: <span id="sumTotalRows">0</span></span>
                                <span class="badge bg-success">Baru: <span id="sumNewRows">0</span></span>
                                <span class="badge bg-info text-dark">Update Tanggal: <span id="sumUpdateRows">0</span></span>
                                <span class="badge bg-warning text-dark">Warning: <span id="sumWarningRows">0</span></span>
                                <span class="badge bg-danger">Error: <span id="sumErrorRows">0</span></span>
                            </div>
                        </div>

                        <div class="card-body">
                            <div id="previewHeaderErrorAlert" class="alert alert-danger d-none mb-3"></div>
                            <div id="previewStatusAlert" class="alert d-none mb-3"></div>

                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <div class="btn-group btn-group-sm" role="group" id="previewFilterGroup">
                                    <button type="button" class="btn btn-outline-info active" data-filter="all">Semua</button>
                                    <button type="button" class="btn btn-outline-success" data-filter="valid">Valid</button>
                                    <button type="button" class="btn btn-outline-warning" data-filter="warning">Warning</button>
                                    <button type="button" class="btn btn-outline-danger" data-filter="error">Error</button>
                                </div>

                                <div class="d-flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnResetPreview">
                                        <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
                                    </button>
                                    <button type="button" class="btn btn-sm btn-success" id="btnStartChunkImport" disabled>
                                        <i class="bi bi-cloud-upload-fill me-1"></i>Konfirmasi &amp; Upload Data
                                    </button>
                                </div>
                            </div>

                            <div class="table-responsive" style="max-height: 420px; overflow-y: auto;">
                                <table class="table table-sm table-bordered table-hover text-center align-middle mb-0"
                                    style="font-size: 0.82rem;">
                                    <thead class="sticky-top">
                                        <tr>
                                            <th>Baris</th>
                                            <th>Aksi</th>
                                            <th>Cell</th>
                                            <th>Model</th>
                                            <th>Style No</th>
                                            <th>GEN</th>
                                            <th>PO No.</th>
                                            <th>Qty</th>
                                            <th>Assembly Start</th>
                                            <th>Stitching Start</th>
                                            <th>Status</th>
                                            <th>Catatan Error / Warning</th>
                                        </tr>
                                    </thead>
                                    <tbody id="previewTableBody"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- LOADING OVERLAY DENGAN PERSENTASE IMPORT -->
    <div id="planImportOverlay" class="d-none"
        style="position: fixed; inset: 0; z-index: 2050; background: rgba(6, 11, 22, 0.86); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); display: flex; align-items: center; justify-content: center; padding: 1rem;">
        <div class="card shadow-lg text-center p-4"
            style="width: 100%; max-width: 460px; border: 1px solid rgba(56, 189, 248, 0.35); border-radius: 18px;">
            <div class="mb-3">
                <div class="spinner-border text-info" role="status" style="width: 3rem; height: 3rem;">
                    <span class="visually-hidden">Loading...</span>
                </div>
            </div>
            <h5 class="fw-bold mb-1">Mengimport Data Plan Master...</h5>
            <p class="small text-muted mb-3">Mohon jangan tutup halaman ini sampai proses selesai.</p>

            <div class="display-5 fw-bold text-info mb-2" id="importPercentText">0%</div>

            <div class="progress mb-2" style="height: 12px; border-radius: 999px;">
                <div id="importProgressBar"
                    class="progress-bar progress-bar-striped progress-bar-animated bg-info"
                    role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">
                </div>
            </div>

            <div class="small text-muted" id="importProgressDetail">Mempersiapkan data...</div>
        </div>
    </div>

    <script>
        (function() {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const previewUrl = @json(route('plan_master.preview'));
            const chunkUrl = @json(route('plan_master.import_chunk'));

            const formEl = document.getElementById('import_plan_master');
            const fileInput = document.getElementById('file');
            const btnPreview = document.getElementById('btnPreviewPlan');

            const previewSection = document.getElementById('planPreviewSection');
            const headerErrorBox = document.getElementById('previewHeaderErrorAlert');
            const statusAlertBox = document.getElementById('previewStatusAlert');
            const tbody = document.getElementById('previewTableBody');

            const sumTotalEl = document.getElementById('sumTotalRows');
            const sumNewEl = document.getElementById('sumNewRows');
            const sumUpdateEl = document.getElementById('sumUpdateRows');
            const sumWarnEl = document.getElementById('sumWarningRows');
            const sumErrorEl = document.getElementById('sumErrorRows');

            const btnStartImport = document.getElementById('btnStartChunkImport');
            const btnReset = document.getElementById('btnResetPreview');
            const filterGroup = document.getElementById('previewFilterGroup');

            const overlayEl = document.getElementById('planImportOverlay');
            const percentTextEl = document.getElementById('importPercentText');
            const progressBarEl = document.getElementById('importProgressBar');
            const progressDetailEl = document.getElementById('importProgressDetail');

            let currentImportToken = null;
            let currentSummary = null;
            let allPreviewRows = [];
            let activeFilter = 'all';

            function escapeHtml(val) {
                return String(val ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            function renderPreviewRows() {
                if (!tbody) return;
                const filtered = activeFilter === 'all'
                    ? allPreviewRows
                    : allPreviewRows.filter(r => r.status === activeFilter);

                if (filtered.length === 0) {
                    tbody.innerHTML = `
                        <tr>
                            <td colspan="12" class="text-muted py-4">Tidak ada baris untuk filter "${escapeHtml(activeFilter)}".</td>
                        </tr>
                    `;
                    return;
                }

                tbody.innerHTML = filtered.map(r => {
                    let statusBadge = '<span class="badge bg-success">Valid</span>';
                    let rowClass = '';
                    if (r.status === 'error') {
                        statusBadge = '<span class="badge bg-danger">Error</span>';
                        rowClass = 'table-danger';
                    } else if (r.status === 'warning') {
                        statusBadge = '<span class="badge bg-warning text-dark">Warning</span>';
                    }

                    let actionBadge = '<span class="badge bg-secondary">-</span>';
                    if (r.status !== 'error') {
                        actionBadge = r.action === 'update'
                            ? '<span class="badge bg-info text-dark">Update Tgl</span>'
                            : '<span class="badge bg-success">Baru</span>';
                    }

                    const notes = [];
                    (r.errors || []).forEach(err => {
                        notes.push(`<span class="badge bg-danger me-1 mb-1">${escapeHtml(err)}</span>`);
                    });
                    (r.warnings || []).forEach(w => {
                        notes.push(`<span class="badge bg-warning text-dark me-1 mb-1">${escapeHtml(w)}</span>`);
                    });

                    const stitLabel = r.auto_stitching
                        ? `${escapeHtml(r.stitching_start_date)} <span class="badge bg-info text-dark">auto</span>`
                        : escapeHtml(r.stitching_start_date);

                    return `
                        <tr class="${rowClass}">
                            <td class="fw-bold">#${r.row_num}</td>
                            <td>${actionBadge}</td>
                            <td><span class="badge bg-secondary">${escapeHtml(r.cell)}</span></td>
                            <td>${escapeHtml(r.model)}</td>
                            <td class="fw-semibold">${escapeHtml(r.style_no)}</td>
                            <td>${escapeHtml(r.gen)}</td>
                            <td>${escapeHtml(r.po)}</td>
                            <td>${escapeHtml(r.qty)}</td>
                            <td>${escapeHtml(r.assembly_start_date)}</td>
                            <td>${stitLabel}</td>
                            <td>${statusBadge}</td>
                            <td class="text-start">${notes.length ? notes.join('') : '<span class="text-success small">OK</span>'}</td>
                        </tr>
                    `;
                }).join('');
            }

            function resetPreview() {
                currentImportToken = null;
                currentSummary = null;
                allPreviewRows = [];
                activeFilter = 'all';
                if (fileInput) fileInput.value = '';
                if (previewSection) previewSection.classList.add('d-none');
                if (tbody) tbody.innerHTML = '';
                if (btnStartImport) btnStartImport.disabled = true;
            }

            function updateOverlayProgress(pct, detail) {
                const safePct = Math.max(0, Math.min(100, Number(pct) || 0));
                if (percentTextEl) percentTextEl.textContent = safePct + '%';
                if (progressBarEl) {
                    progressBarEl.style.width = safePct + '%';
                    progressBarEl.setAttribute('aria-valuenow', String(safePct));
                    if (safePct >= 100) {
                        progressBarEl.classList.remove('bg-info');
                        progressBarEl.classList.add('bg-success');
                    } else {
                        progressBarEl.classList.add('bg-info');
                        progressBarEl.classList.remove('bg-success');
                    }
                }
                if (progressDetailEl && detail) progressDetailEl.textContent = detail;
            }

            if (formEl) {
                formEl.addEventListener('submit', async function(e) {
                    e.preventDefault();
                    if (!fileInput || !fileInput.files.length) {
                        Swal?.fire('Peringatan', 'Silakan pilih file Excel terlebih dahulu.', 'warning');
                        return;
                    }

                    const formData = new FormData();
                    formData.append('file', fileInput.files[0]);
                    formData.append('_token', csrfToken);

                    const origBtnHtml = btnPreview.innerHTML;
                    btnPreview.disabled = true;
                    btnPreview.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Memeriksa Data...';

                    try {
                        const res = await fetch(previewUrl, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': csrfToken,
                                'Accept': 'application/json'
                            },
                            body: formData
                        });

                        const data = await res.json();
                        if (!res.ok || !data.success) {
                            throw new Error(data.message || 'Gagal memeriksa file.');
                        }

                        currentImportToken = data.import_token;
                        currentSummary = data.summary || {};
                        allPreviewRows = data.rows || [];

                        sumTotalEl.textContent = currentSummary.total_rows ?? 0;
                        sumNewEl.textContent = currentSummary.new_rows ?? 0;
                        sumUpdateEl.textContent = currentSummary.update_rows ?? 0;
                        sumWarnEl.textContent = currentSummary.warning_rows ?? 0;
                        sumErrorEl.textContent = currentSummary.error_rows ?? 0;

                        if (data.header_errors && data.header_errors.length > 0) {
                            headerErrorBox.classList.remove('d-none');
                            headerErrorBox.innerHTML = `<strong>Format Template Tidak Cocok:</strong> ${data.header_errors.map(escapeHtml).join('<br>')}`;
                        } else {
                            headerErrorBox.classList.add('d-none');
                            headerErrorBox.innerHTML = '';
                        }

                        statusAlertBox.classList.remove('d-none', 'alert-success', 'alert-warning', 'alert-danger');
                        if (!data.header_ok || (currentSummary.valid_rows ?? 0) === 0) {
                            statusAlertBox.classList.add('alert-danger');
                            statusAlertBox.innerHTML = '<i class="bi bi-x-octagon-fill me-1"></i> Tidak ada baris valid yang siap diimport. Periksa format template dan kolom error di bawah.';
                            btnStartImport.disabled = true;
                        } else if ((currentSummary.error_rows ?? 0) > 0) {
                            statusAlertBox.classList.add('alert-warning');
                            statusAlertBox.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-1"></i> Ditemukan <strong>${currentSummary.error_rows} baris error</strong>. Anda dapat memperbaiki file terlebih dahulu, atau klik tombol hijau untuk mengimport <strong>${currentSummary.valid_rows} baris valid saja</strong>.`;
                            btnStartImport.disabled = false;
                            btnStartImport.innerHTML = `<i class="bi bi-cloud-upload-fill me-1"></i>Import ${currentSummary.valid_rows} Baris Valid`;
                        } else {
                            statusAlertBox.classList.add('alert-success');
                            statusAlertBox.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i> Semua <strong>${currentSummary.valid_rows} baris</strong> valid dan sesuai template! Siap diimport.`;
                            btnStartImport.disabled = false;
                            btnStartImport.innerHTML = `<i class="bi bi-cloud-upload-fill me-1"></i>Konfirmasi & Upload (${currentSummary.valid_rows} Baris)`;
                        }

                        activeFilter = 'all';
                        filterGroup?.querySelectorAll('button').forEach(b => {
                            b.classList.toggle('active', b.getAttribute('data-filter') === 'all');
                        });
                        renderPreviewRows();
                        previewSection.classList.remove('d-none');
                        previewSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    } catch (err) {
                        Swal?.fire('Gagal', err.message || 'Gagal memproses file preview.', 'error');
                    } finally {
                        btnPreview.disabled = false;
                        btnPreview.innerHTML = origBtnHtml;
                    }
                });
            }

            if (filterGroup) {
                filterGroup.addEventListener('click', function(e) {
                    const btn = e.target.closest('button[data-filter]');
                    if (!btn) return;
                    activeFilter = btn.getAttribute('data-filter');
                    filterGroup.querySelectorAll('button').forEach(b => b.classList.remove('active'));
                    btn.classList.add('active');
                    renderPreviewRows();
                });
            }

            if (btnReset) {
                btnReset.addEventListener('click', resetPreview);
            }

            if (btnStartImport) {
                btnStartImport.addEventListener('click', async function() {
                    if (!currentImportToken || !currentSummary || (currentSummary.valid_rows ?? 0) === 0) return;

                    const totalRows = Number(currentSummary.valid_rows);
                    const batchSize = 100;
                    const totalBatches = Math.max(1, Math.ceil(totalRows / batchSize));
                    let offset = 0;
                    let batchNum = 1;
                    let totalInserted = 0;
                    let totalUpdated = 0;

                    overlayEl.classList.remove('d-none');
                    updateOverlayProgress(0, `Mempersiapkan import ${totalRows} baris (0 / ${totalBatches} batch)...`);
                    btnStartImport.disabled = true;

                    try {
                        while (true) {
                            const res = await fetch(chunkUrl, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': csrfToken,
                                    'Accept': 'application/json'
                                },
                                body: JSON.stringify({
                                    import_token: currentImportToken,
                                    offset: offset,
                                    limit: batchSize
                                })
                            });

                            const data = await res.json();
                            if (!res.ok || !data.success) {
                                throw new Error(data.message || 'Terjadi kesalahan saat mengimport batch.');
                            }

                            totalInserted += Number(data.inserted || 0);
                            totalUpdated += Number(data.updated || 0);

                            updateOverlayProgress(
                                data.percentage,
                                `Memproses ${data.processed} dari ${data.total} baris (Batch ${Math.min(batchNum, totalBatches)} / ${totalBatches})...`
                            );

                            if (data.done) {
                                break;
                            }

                            offset = data.processed;
                            batchNum++;
                        }

                        updateOverlayProgress(100, `Selesai! ${totalInserted} data baru ditambahkan, ${totalUpdated} data lama diperbarui.`);
                        setTimeout(() => {
                            overlayEl.classList.add('d-none');
                            Swal?.fire({
                                title: 'Import Berhasil!',
                                text: `${totalInserted} data baru ditambahkan & ${totalUpdated} data existing diperbarui (data lama tetap terjaga).`,
                                icon: 'success',
                                timer: 2200,
                                showConfirmButton: false
                            }).then(() => {
                                location.reload();
                            });
                        }, 450);
                    } catch (err) {
                        overlayEl.classList.add('d-none');
                        btnStartImport.disabled = false;
                        Swal?.fire('Gagal Import!', err.message || 'Proses import terhenti.', 'error');
                    }
                });
            }
        })();
    </script>
@endsection
