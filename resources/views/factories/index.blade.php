@extends('layouts.main')
@section('iot_preset', 'midnight')
@section('content')
    <div class="app-content-header py-3">
        <div class="container-fluid">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h4 class="mb-1 fw-bold text-white">
                        <i class="bi bi-buildings-fill text-info me-2"></i>Manage Factories
                    </h4>
                    <div class="text-secondary small">
                        Hanya akun <span class="badge bg-info text-dark">Master</span> yang dapat menambahkan, mengubah, atau mengaktifkan factory baru.
                    </div>
                </div>
                <div class="small text-secondary">
                    Factory Aktif Saat Ini:
                    <span class="badge bg-info text-dark">{{ \App\Support\FactoryContext::currentFactory()->short_name }}</span>
                </div>
            </div>

            <div class="row g-3">
                {{-- Form Tambah Factory --}}
                <div class="col-12 col-lg-4">
                    <div class="card border border-secondary border-opacity-25 shadow-sm h-100">
                        <div class="card-header border-secondary border-opacity-25">
                            <h5 class="mb-0 fw-semibold">
                                <i class="bi bi-plus-circle text-info me-1"></i> Tambah Factory Baru
                            </h5>
                        </div>
                        <div class="card-body">
                            <form id="formAddFactory">
                                @csrf
                                <div class="mb-3">
                                    <label for="factory_code_input" class="form-label fw-semibold">
                                        Kode Factory <span class="text-danger">*</span>
                                    </label>
                                    <input type="text" class="form-control text-uppercase" id="factory_code_input"
                                        name="code" maxlength="20" placeholder="Contoh: PWI6" required>
                                    <div class="form-text text-secondary">
                                        Huruf kapital/angka tanpa spasi (mis. <code>PWI6</code>). Tidak dapat diubah setelah dibuat.
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="factory_short_name_input" class="form-label fw-semibold">
                                        Nama Singkat <span class="text-danger">*</span>
                                    </label>
                                    <input type="text" class="form-control" id="factory_short_name_input"
                                        name="short_name" maxlength="50" placeholder="Contoh: PT. PWI 6" required>
                                    <div class="form-text text-secondary">Ditampilkan di navbar & sidebar.</div>
                                </div>

                                <div class="mb-3">
                                    <label for="factory_name_input" class="form-label fw-semibold">
                                        Nama Lengkap <span class="text-danger">*</span>
                                    </label>
                                    <input type="text" class="form-control" id="factory_name_input"
                                        name="name" maxlength="120" placeholder="Contoh: PT. Parkland World Indonesia 6" required>
                                </div>

                                <div class="form-check form-switch mb-4">
                                    <input class="form-check-input" type="checkbox" id="factory_active_input" name="is_active" value="1" checked>
                                    <label class="form-check-label" for="factory_active_input">
                                        Aktifkan factory di Switcher Navbar
                                    </label>
                                </div>

                                <button type="submit" class="btn btn-primary w-100 fw-semibold" id="btnSaveFactory">
                                    <i class="bi bi-save me-1"></i> Simpan Factory
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                {{-- Daftar Factory --}}
                <div class="col-12 col-lg-8">
                    <div class="card border border-secondary border-opacity-25 shadow-sm h-100">
                        <div class="card-header border-secondary border-opacity-25 d-flex align-items-center justify-content-between">
                            <h5 class="mb-0 fw-semibold">
                                <i class="bi bi-list-ul text-info me-1"></i> Daftar Factory Terdaftar
                            </h5>
                            <span class="badge bg-secondary bg-opacity-50" id="factoryTotalBadge">0 Factory</span>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover align-middle mb-0" id="factoryTable">
                                    <thead>
                                        <tr class="text-center">
                                            <th style="width: 50px;">No</th>
                                            <th>Kode</th>
                                            <th>Nama Singkat</th>
                                            <th>Nama Lengkap</th>
                                            <th>Ringkasan Data</th>
                                            <th>Status</th>
                                            <th style="width: 220px;">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td colspan="7" class="text-center text-secondary py-4">Memuat data factory...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal Edit Factory --}}
    <div class="modal fade" id="editFactoryModal" tabindex="-1" aria-labelledby="editFactoryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="formEditFactory">
                    @csrf
                    @method('PUT')
                    <input type="hidden" id="edit_factory_id">

                    <div class="modal-header">
                        <h5 class="modal-title" id="editFactoryModalLabel">Edit Factory</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Kode Factory</label>
                            <input type="text" class="form-control" id="edit_factory_code" readonly disabled>
                        </div>

                        <div class="mb-3">
                            <label for="edit_factory_short_name" class="form-label fw-semibold">Nama Singkat</label>
                            <input type="text" class="form-control" id="edit_factory_short_name" name="short_name" maxlength="50" required>
                        </div>

                        <div class="mb-3">
                            <label for="edit_factory_name" class="form-label fw-semibold">Nama Lengkap</label>
                            <input type="text" class="form-control" id="edit_factory_name" name="name" maxlength="120" required>
                        </div>

                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="edit_factory_active" name="is_active" value="1">
                            <label class="form-check-label" for="edit_factory_active">Factory Aktif</label>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary" id="btnUpdateFactory">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const activeCode = @json(\App\Support\FactoryContext::current());
            const tableBody = document.querySelector('#factoryTable tbody');
            const totalBadge = document.getElementById('factoryTotalBadge');

            function escapeHtml(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            function extractErrorMessage(data, fallback) {
                if (data?.errors) {
                    const firstField = Object.values(data.errors)[0];
                    if (Array.isArray(firstField) && firstField[0]) {
                        return firstField[0];
                    }
                }
                return data?.message || fallback;
            }

            async function loadFactories() {
                try {
                    const res = await fetch(@json(route('factories.main')), {
                        headers: { 'Accept': 'application/json' }
                    });
                    const json = await res.json();
                    if (!res.ok || !json.success) {
                        throw new Error(extractErrorMessage(json, 'Gagal memuat daftar factory.'));
                    }

                    const rows = json.data || [];
                    totalBadge.textContent = rows.length + ' Factory';

                    if (rows.length === 0) {
                        tableBody.innerHTML = '<tr><td colspan="7" class="text-center text-secondary py-4">Belum ada data factory.</td></tr>';
                        return;
                    }

                    tableBody.innerHTML = rows.map((item, idx) => {
                        const isCurrent = item.code === activeCode;
                        const statusBadge = item.is_active
                            ? '<span class="badge bg-success">Aktif</span>'
                            : '<span class="badge bg-secondary">Nonaktif</span>';
                        const currentBadge = isCurrent
                            ? ' <span class="badge bg-info text-dark">Dipilih</span>'
                            : '';

                        const toggleBtnClass = item.is_active ? 'btn-outline-danger' : 'btn-outline-success';
                        const toggleBtnText = item.is_active ? 'Nonaktifkan' : 'Aktifkan';

                        const switchButton = (item.is_active && !isCurrent)
                            ? `<button type="button" class="btn btn-sm btn-outline-info btn-switch-factory" data-code="${escapeHtml(item.code)}" title="Buka factory ini">Buka</button>`
                            : '';

                        return `
                            <tr>
                                <td class="text-center">${idx + 1}</td>
                                <td class="text-center fw-bold">
                                    <code>${escapeHtml(item.code)}</code>${currentBadge}
                                </td>
                                <td>${escapeHtml(item.short_name)}</td>
                                <td>${escapeHtml(item.name)}</td>
                                <td class="small text-secondary">
                                    Dept: <strong>${item.departments_count}</strong> |
                                    User: <strong>${item.users_count}</strong> |
                                    Cell: <strong>${item.cells_count}</strong> |
                                    QCO: <strong>${item.qcos_count}</strong>
                                </td>
                                <td class="text-center">${statusBadge}</td>
                                <td class="text-center">
                                    <div class="d-flex flex-wrap justify-content-center gap-1">
                                        ${switchButton}
                                        <button type="button" class="btn btn-sm btn-warning btn-edit-factory"
                                            data-id="${item.id}"
                                            data-code="${escapeHtml(item.code)}"
                                            data-short="${escapeHtml(item.short_name)}"
                                            data-name="${escapeHtml(item.name)}"
                                            data-active="${item.is_active ? '1' : '0'}">
                                            Edit
                                        </button>
                                        <button type="button" class="btn btn-sm ${toggleBtnClass} btn-toggle-factory"
                                            data-id="${item.id}"
                                            data-code="${escapeHtml(item.code)}"
                                            data-active="${item.is_active ? '1' : '0'}">
                                            ${toggleBtnText}
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        `;
                    }).join('');
                } catch (err) {
                    tableBody.innerHTML = `<tr><td colspan="7" class="text-center text-danger py-4">${escapeHtml(err.message)}</td></tr>`;
                }
            }

            // Auto uppercase code input
            document.getElementById('factory_code_input').addEventListener('input', function () {
                this.value = this.value.toUpperCase().replace(/[^A-Z0-9_-]/g, '');
            });

            // Create Factory
            document.getElementById('formAddFactory').addEventListener('submit', async function (e) {
                e.preventDefault();
                const btn = document.getElementById('btnSaveFactory');
                btn.disabled = true;

                try {
                    const res = await fetch(@json(route('factories.store')), {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({
                            code: document.getElementById('factory_code_input').value,
                            short_name: document.getElementById('factory_short_name_input').value,
                            name: document.getElementById('factory_name_input').value,
                            is_active: document.getElementById('factory_active_input').checked ? 1 : 0
                        })
                    });

                    const json = await res.json();
                    if (!res.ok || !json.success) {
                        throw new Error(extractErrorMessage(json, 'Gagal menambahkan factory.'));
                    }

                    await Swal.fire({
                        icon: 'success',
                        title: 'Berhasil!',
                        text: json.message,
                        timer: 1400,
                        showConfirmButton: false
                    });
                    location.reload();
                } catch (err) {
                    Swal.fire('Gagal!', err.message, 'error');
                } finally {
                    btn.disabled = false;
                }
            });

            // Table Actions
            tableBody.addEventListener('click', async function (e) {
                const editBtn = e.target.closest('.btn-edit-factory');
                if (editBtn) {
                    document.getElementById('edit_factory_id').value = editBtn.dataset.id;
                    document.getElementById('edit_factory_code').value = editBtn.dataset.code;
                    document.getElementById('edit_factory_short_name').value = editBtn.dataset.short;
                    document.getElementById('edit_factory_name').value = editBtn.dataset.name;
                    document.getElementById('edit_factory_active').checked = editBtn.dataset.active === '1';

                    bootstrap.Modal.getOrCreateInstance(document.getElementById('editFactoryModal')).show();
                    return;
                }

                const toggleBtn = e.target.closest('.btn-toggle-factory');
                if (toggleBtn) {
                    const id = toggleBtn.dataset.id;
                    const code = toggleBtn.dataset.code;
                    const isActive = toggleBtn.dataset.active === '1';
                    const actionWord = isActive ? 'nonaktifkan' : 'aktifkan';

                    const confirmRes = await Swal.fire({
                        icon: 'question',
                        title: `${isActive ? 'Nonaktifkan' : 'Aktifkan'} ${code}?`,
                        text: `Yakin ingin me-${actionWord} factory ${code}?`,
                        showCancelButton: true,
                        confirmButtonText: 'Ya, Lanjutkan',
                        cancelButtonText: 'Batal'
                    });

                    if (!confirmRes.isConfirmed) return;

                    try {
                        const res = await fetch(`{{ url('/factories') }}/${id}/toggle-active`, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken
                            }
                        });
                        const json = await res.json();
                        if (!res.ok || !json.success) {
                            throw new Error(extractErrorMessage(json, 'Gagal mengubah status factory.'));
                        }
                        await Swal.fire({
                            icon: 'success',
                            title: 'Berhasil!',
                            text: json.message,
                            timer: 1200,
                            showConfirmButton: false
                        });
                        location.reload();
                    } catch (err) {
                        Swal.fire('Gagal!', err.message, 'error');
                    }
                    return;
                }

                const switchBtn = e.target.closest('.btn-switch-factory');
                if (switchBtn) {
                    const code = switchBtn.dataset.code;
                    try {
                        const res = await fetch(@json(route('factory.switch')), {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': csrfToken
                            },
                            body: JSON.stringify({ factory_code: code })
                        });
                        const json = await res.json();
                        if (!res.ok || !json.success) {
                            throw new Error(extractErrorMessage(json, 'Gagal berpindah factory.'));
                        }
                        location.reload();
                    } catch (err) {
                        Swal.fire('Gagal!', err.message, 'error');
                    }
                }
            });

            // Update Factory
            document.getElementById('formEditFactory').addEventListener('submit', async function (e) {
                e.preventDefault();
                const id = document.getElementById('edit_factory_id').value;
                const btn = document.getElementById('btnUpdateFactory');
                btn.disabled = true;

                try {
                    const res = await fetch(`{{ url('/factories') }}/${id}`, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({
                            _method: 'PUT',
                            short_name: document.getElementById('edit_factory_short_name').value,
                            name: document.getElementById('edit_factory_name').value,
                            is_active: document.getElementById('edit_factory_active').checked ? 1 : 0
                        })
                    });

                    const json = await res.json();
                    if (!res.ok || !json.success) {
                        throw new Error(extractErrorMessage(json, 'Gagal memperbarui data factory.'));
                    }

                    bootstrap.Modal.getOrCreateInstance(document.getElementById('editFactoryModal')).hide();
                    await Swal.fire({
                        icon: 'success',
                        title: 'Berhasil!',
                        text: json.message,
                        timer: 1200,
                        showConfirmButton: false
                    });
                    location.reload();
                } catch (err) {
                    Swal.fire('Gagal!', err.message, 'error');
                } finally {
                    btn.disabled = false;
                }
            });

            loadFactories();
        });
    </script>
@endsection
