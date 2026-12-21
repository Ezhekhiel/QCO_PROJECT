<script>
    window.globalData = {
        currentMonth: @json(\Carbon\Carbon::parse($currentMonth ?? now())->format('Y-m')),
        qcoList: @json($qcoList),
        listPreparation: @json($list),
        planMasterData: @json($planMaster),
        qcoListData: @json($qcoList)
    };
    window.hasActualChangeOver = false;
    let isTableLoaded = false;
    let rowFilesMap = {};
    const isProduction = @json($isProduction);
    const isPlanner = @json($isPlanner);

    document.addEventListener('DOMContentLoaded', function() {
        $('#formUbahQCO').on('submit', function(e) {
            e.preventDefault(); // Mencegah form reload halaman secara default

            // Ambil data form (termasuk _token, edit_model, edit_date, dan id_qco jika ada)
            var formData = $(this).serialize();

            Swal.fire({
                title: 'Simpan Perubahan?',
                text: "Pastikan data Change Over QCO sudah benar.",
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Ya, Simpan!',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) {
                    $.ajax({
                        url: "{{ route('QCO.update') }}", // Sesuaikan dengan route update di Laravel Anda
                        type: "POST",
                        data: formData,
                        dataType: "json",
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        success: function(response) {
                            if (response.status === 'success') {
                                // Tutup modal Bootstrap
                                toggleModalQCO('modalUbahQCO', 'hide');

                                if (response.whatsapp_status === 'failed') {
                                    Swal.fire({
                                        title: 'Reschedule Tersimpan, WA Gagal Terkirim',
                                        text: response.message + (response.whatsapp_error ? ' (' + response.whatsapp_error + ')' : ''),
                                        icon: 'warning',
                                        confirmButtonText: 'OK'
                                    }).then(() => {
                                        location.reload();
                                    });
                                } else {
                                    Swal.fire({
                                        title: 'Berhasil!',
                                        text: response.message,
                                        icon: 'success',
                                        timer: 1500,
                                        showConfirmButton: false
                                    }).then(() => {
                                        location.reload(); // Refresh halaman setelah sukses
                                    });
                                }
                            }
                        },
                        error: function(xhr) {
                            let errorMsg = "Terjadi kesalahan pada server.";
                            if (xhr.responseJSON && xhr.responseJSON.message) {
                                errorMsg = xhr.responseJSON.message;
                            }
                            Swal.fire('Gagal!', errorMsg, 'error');
                        }
                    });
                }
            });
        });
        $('#modalQCO').on('hidden.bs.modal', function() {
            if (window._qcoModalRequest_ && window._qcoModalRequest_.readyState !== 4) {
                try {
                    window._qcoModalRequest_.abort();
                } catch (e) {}
            }
            window.currentQcoId = null;
            destroyModalCharts();
        });
        $('#master-tab').on('shown.bs.tab', function(e) {
            // Jika tabel belum pernah dirender, baru render sekarang
            if (!isTableLoaded) {
                renderPlanMasterTable();
                isTableLoaded = true;
            }
        });
        // A. Input awal langsung di #act_change_over
        $(document).on('click', '#btn_save_act_co', function(e) {
            e.preventDefault();

            submitActualChangeOver({
                idQco: $('#id_qco').val() || window.currentQcoId,
                actCo: $('#act_co_date').val(),
                $btn: $(this)
            });
        });
        // B. Klik badge Actual CO untuk reset/update ulang (khusus Production)
        $(document).on('click', '.act-co-badge-editable', function() {
            if (!isProduction) return;

            const currentDate = $(this).data('actual-co') || '';
            const activeQcoId = $('#id_qco').val() || window.currentQcoId;

            $('#update_act_co_qco_id').val(activeQcoId);
            $('#update_act_co_input').val(currentDate);

            bootstrap.Modal.getOrCreateInstance(
                document.getElementById('modalUpdateActCO')
            ).show();
        });

        // C. Submit dari modal update/reset ulang
        $(document).on('click', '#btn_submit_update_act_co', function(e) {
            e.preventDefault();

            submitActualChangeOver({
                idQco: $('#update_act_co_qco_id').val(),
                actCo: $('#update_act_co_input').val(),
                $btn: $(this),
                onSuccess: function() {
                    bootstrap.Modal.getOrCreateInstance(
                        document.getElementById('modalUpdateActCO')
                    ).hide();
                }
            });
        });



        // Tampilkan atau sembunyikan Remarks
        $(document).on('change', 'input[name="modal_validation_status"]', function() {
            if (Number($(this).val()) === 2) {
                $('#modal_validation_remarks_wrapper').show();
            } else {
                $('#modal_validation_remarks_wrapper').hide();
                $('#modal_validation_remarks').val('');
            }
        });

        // Buka popup Update Validation
        $(document).on('click', '.open-validation-modal', function() {
            if (!isProduction) return;

            let button = $(this);

            toggleModalQCO('modalQCO', 'hide');

            $('#validation_preparation_id').val(button.data('id'));

            $('#modal_validation_department').text(
                decodeURIComponent(button.attr('data-department') || '')
            );

            $('#modal_validation_checklist').text(
                decodeURIComponent(button.attr('data-checklist') || '')
            );

            let currentStatus = Number(button.data('validation'));

            $('input[name="modal_validation_status"]').prop('checked', false);
            $('input[name="modal_validation_status"][value="' + currentStatus + '"]')
                .prop('checked', true);

            $('#modal_validation_remarks').val(
                decodeURIComponent(button.attr('data-remarks') || '')
            );

            $('input[name="modal_validation_status"]:checked').trigger('change');

            bootstrap.Modal.getOrCreateInstance(
                document.getElementById('modalUpdateValidation')
            ).show();
        });

        // Simpan Validation dari popup
        $(document).on('click', '.save-validation-modal', function() {
            let button = $(this);
            let id = $('#validation_preparation_id').val();
            let validation = Number(
                $('input[name="modal_validation_status"]:checked').val()
            );
            let remarks = $('#modal_validation_remarks').val().trim();


            if (!isProduction) {
                Swal.fire('Error!', 'Hanya department PRODUCTION yang bisa update status.', 'error');
                return;
            }

            if (validation === 2 && remarks === '') {
                Swal.fire(
                    'Remarks wajib diisi!',
                    'Silakan isi alasan sebelum menyimpan status Not Match.',
                    'warning'
                );
                $('#modal_validation_remarks').focus();
                return;
            }

            $.ajax({
                url: `/QCO-preparation/${id}/validation`,
                type: 'POST',
                dataType: 'json',
                data: {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    validation: validation,
                    validation_remarks: remarks
                },
                beforeSend: function() {
                    button.prop('disabled', true).html('Saving...');
                },
                success: function(response) {
                    if (response.success) {
                        const activeQcoId = response.id_qco || window.currentQcoId || $(
                            '#id_qco').val();
                        const validationModalEl = document.getElementById(
                            'modalUpdateValidation');
                        const validationModal = bootstrap.Modal.getOrCreateInstance(
                            validationModalEl);

                        validationModal.hide();

                        Swal.fire({
                            title: 'Berhasil!',
                            text: response.message,
                            icon: 'success',
                            timer: 1200,
                            showConfirmButton: false
                        }).then(() => {
                            if (activeQcoId) {
                                window.openModalQCO(activeQcoId, {
                                    isRefresh: true
                                });
                            }
                        });
                    }
                },
                error: function(xhr) {
                    let message = 'Terjadi kesalahan saat menyimpan validation.';

                    if (xhr.responseJSON && xhr.responseJSON.errors) {
                        message = Object.values(xhr.responseJSON.errors)[0][0];
                    } else if (xhr.responseJSON && xhr.responseJSON.message) {
                        message = xhr.responseJSON.message;
                    }

                    Swal.fire('Gagal!', message, 'error');
                },
                complete: function() {
                    button.prop('disabled', false).html(
                        '<i class="fas fa-save me-1"></i> Save Validation'
                    );
                }
            });
        });
    });

    function renderPlanMasterTable() {
        const tbody = $('#planMasterBody');
        const thead = $('#planMasterHeader');

        // 1. Generate Header Tanggal Dinamis sesuai bulan yang dipilih
        const [yearStr, monthStr] = String(window.globalData.currentMonth || '').split('-');
        const nowRef = new Date();
        const year = Number(yearStr) || nowRef.getFullYear();
        const month = Number(monthStr) || (nowRef.getMonth() + 1);
        const daysInMonth = new Date(year, month, 0).getDate();
        const monthPrefix = `${year}-${String(month).padStart(2, '0')}`;
        const monthNames = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Ags", "Sep", "Okt", "Nov", "Des"];

        let headerHtml =
            `<tr><th scope="col" style="width: 80px;">Cell</th><th scope="col" style="width: 140px;">OPTION</th>`;

        let dates = [];
        for (let i = 1; i <= daysInMonth; i++) {
            let dayStr = String(i).padStart(2, '0');
            let formattedDate = `${monthPrefix}-${dayStr}`;
            dates.push(formattedDate);

            let label = `${dayStr}-${monthNames[month - 1]}`;
            headerHtml += `<th scope="col">${label}</th>`;
        }
        headerHtml += `</tr>`;
        thead.html(headerHtml);

        // 2. Ambil Unique Cells pada bulan terpilih (dari Plan Master & QCO)
        const monthPlanData = (window.globalData.planMasterData || []).filter(item => {
            let itemDate = item.stitching_start_date ? String(item.stitching_start_date).substring(0, 10) : '';
            return itemDate.startsWith(monthPrefix);
        });
        const monthQcoData = (window.globalData.qcoListData || []).filter(item => {
            let qcoDate = item.change_over_date ? String(item.change_over_date).substring(0, 10) : '';
            let actDate = item.qco_status && item.qco_status.actual_change_over
                ? String(item.qco_status.actual_change_over).substring(0, 10)
                : '';
            return qcoDate.startsWith(monthPrefix) || actDate.startsWith(monthPrefix);
        });

        let uniqueCells = [...new Set([
            ...monthPlanData.map(item => item.cell).filter(Boolean),
            ...monthQcoData.map(item => item.cell_info ? item.cell_info.area : null).filter(Boolean)
        ])].sort();

        if (uniqueCells.length === 0) {
            tbody.html(`<tr><td colspan="${daysInMonth + 2}" class="text-center">Tidak ada data master plan pada bulan ini.</td></tr>`);
            return;
        }

        let bodyHtml = '';

        // 3. Looping setiap Cell
        uniqueCells.forEach(cellName => {
            // --- ROW 1: MASTER PLAN ---
            bodyHtml += `<tr>`;
            bodyHtml +=
                `<td rowspan="3" class="fw-bold bg-light align-middle" style="border-bottom: 3px solid #b0bec5;">${cellName}</td>`;
            bodyHtml += `<td class="fw-bold bg-light">MASTER PLAN</td>`;

            dates.forEach(dateStr => {
                let matchedPlans = monthPlanData.filter(item => {
                    let itemDate = item.stitching_start_date ? String(item.stitching_start_date).substring(0, 10) : '';
                    return item.cell === cellName && itemDate === dateStr;
                });

                let models = [...new Set(matchedPlans.map(item => item.model))];
                let cellContent = models.length > 0 ? models.join('<br>--------<br>') : '';
                bodyHtml += `<td>${cellContent}</td>`;
            });
            bodyHtml += `</tr>`;

            // --- ROW 2: PLANNER QCO ---
            bodyHtml += `<tr>`;
            bodyHtml += `<td class="fw-bold bg-light">PLAN QCO</td>`;

            dates.forEach(dateStr => {
                // Ambil master models untuk perbandingan badge merah
                let masterModels = monthPlanData.filter(item => {
                    let itemDate = item.stitching_start_date ? String(item.stitching_start_date).substring(0, 10) : '';
                    return item.cell === cellName && itemDate === dateStr;
                }).map(item => item.model);

                let matchedQcos = monthQcoData.filter(item => {
                    let qcoCell = item.cell_info ? item.cell_info.area : null;
                    let qcoDate = item.change_over_date ? String(item.change_over_date).substring(0, 10) : null;
                    return qcoCell === cellName && qcoDate === dateStr;
                });

                let qcoFormatted = matchedQcos.map(item => {
                    let model = item.model;
                    if (!masterModels.includes(model)) {
                        return `<span class="badge bg-danger fs-6 px-2 py-1">${model}</span>`;
                    } else {
                        return `<span class="badge bg-success fs-6 px-2 py-1">${model}</span>`;
                    }
                });
                // Unique-kan array
                qcoFormatted = [...new Set(qcoFormatted)];

                let cellContent = qcoFormatted.length > 0 ? qcoFormatted.join('<br>--------<br>') : '';
                bodyHtml += `<td>${cellContent}</td>`;
            });
            bodyHtml += `</tr>`;

            // --- ROW 3: ACTUAL CO ---
            bodyHtml += `<tr>`;
            bodyHtml += `<td class="fw-bold bg-light" style="border-bottom: 3px solid #b0bec5;">ACTUAL CO</td>`;

            dates.forEach(dateStr => {
                let masterModels = monthPlanData.filter(item => {
                    let itemDate = item.stitching_start_date ? String(item.stitching_start_date).substring(0, 10) : '';
                    return item.cell === cellName && itemDate === dateStr;
                }).map(item => item.model);

                let matchedActuals = monthQcoData.filter(item => {
                    let qcoCell = item.cell_info ? item.cell_info.area : null;
                    let actualDate = (item.qco_status && item.qco_status.actual_change_over) ?
                        String(item.qco_status.actual_change_over).substring(0, 10) :
                        null;
                    return qcoCell === cellName && actualDate === dateStr;
                });

                let actualFormatted = matchedActuals.map(item => {
                    let model = item.model;
                    if (!masterModels.includes(model)) {
                        return `<span class="badge bg-danger fs-6 px-2 py-1">${model}</span>`; // Tidak sama -> Merah
                    } else {
                        return `<span class="badge bg-success fs-6 px-2 py-1">${model}</span>`; // Sama -> Hijau
                    }
                });
                actualFormatted = [...new Set(actualFormatted)];

                let cellContent = actualFormatted.length > 0 ? actualFormatted.join(
                    '<br>--------<br>') : '';
                bodyHtml += `<td style="border-bottom: 3px solid #b0bec5;">${cellContent}</td>`;
            });
            bodyHtml += `</tr>`;
        });

        tbody.html(bodyHtml);
    }

    // Object penampung file per baris (Key = index baris, Value = array file)
    window.currentQcoId = null;
    window._qcoRenderQueue_ = window._qcoRenderQueue_ || Promise.resolve();
    window._qcoModalRequest_ = null;

    function destroyModalCharts() {
        if (window._qcoChartInstance_) {
            try {
                window._qcoChartInstance_.destroy();
            } catch (e) {}
            window._qcoChartInstance_ = null;
        }
        if (window._qcoBarChartInstance_) {
            try {
                window._qcoBarChartInstance_.destroy();
            } catch (e) {}
            window._qcoBarChartInstance_ = null;
        }
        const donutEl = document.querySelector('#qcoDonutChart');
        const barEl = document.querySelector('#qcoBarChart');
        if (donutEl) donutEl.innerHTML = '';
        if (barEl) barEl.innerHTML = '';
    }

    function waitForModalShown(modalId = 'modalQCO') {
        const el = document.getElementById(modalId);
        if (!el) return Promise.resolve();

        if (el.classList.contains('show') && !el.classList.contains('showing') && el.offsetWidth > 0) {
            return new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        }

        return new Promise(resolve => {
            let settled = false;
            const finish = () => {
                if (settled) return;
                settled = true;
                el.removeEventListener('shown.bs.modal', finish);
                requestAnimationFrame(() => requestAnimationFrame(resolve));
            };
            el.addEventListener('shown.bs.modal', finish, {
                once: true
            });
            setTimeout(finish, 400);
        });
    }

    window.openModalQCO = function(id, options = {}) {
        const {
            isRefresh = false
        } = options;

        window.currentQcoId = id;
        $('#id_qco').val(id);
        destroyModalCharts();

        // Opsional: tampilkan indikator loading ringan saat refresh
        if (isRefresh) {
            $('#loading-state').show().html('<p class="text-muted">Memperbarui data...</p>');
        }
        toggleModalQCO('modalQCO', 'show');

        return getDataAjaxModal(id);
    };


    function updateQCO() {
        if (window.hasActualChangeOver) {
            Swal.fire({
                title: 'Tidak Bisa Update QCO!',
                text: 'Actual Change Over Sudah Jalan!',
                icon: 'warning',
                confirmButtonText: 'OK'
            });
            return;
        }

        var id_qco = $('#id_qco').val();
        $('#id_qco_update').val(id_qco);
        toggleModalQCO('modalUbahQCO', 'show');
    }

    function updateStatusCancel() {
        var id_qco = $('#id_qco').val();
        // Validasi sederhana jika id_qco kosong
        if (!id_qco) {
            Swal.fire('Error!', 'ID QCO tidak ditemukan.', 'error');
            return;
        }

        Swal.fire({
            title: 'Apakah Anda yakin update status cancel?',
            text: "Data yang sudah di batalkan tidak bisa di ulang!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Ya, batalkan!', // Disesuaikan dari 'Ya, hapus!'
            cancelButtonText: 'Batal'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: "{{ url('/QCO/updateStatusCancel') }}",
                    type: "POST",
                    data: {
                        id_qco: id_qco,
                        _token: "{{ csrf_token() }}"
                    },
                    dataType: "json",
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    success: function(response) {
                        if (response.whatsapp_status === 'failed') {
                            Swal.fire({
                                title: 'QCO Dibatalkan, WA Gagal Terkirim',
                                text: (response.message || 'QCO dibatalkan, namun pesan WA gagal terkirim.')
                                    + (response.whatsapp_error ? ' (' + response.whatsapp_error + ')' : ''),
                                icon: 'warning',
                                confirmButtonText: 'OK'
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                title: 'Success!',
                                text: response.message || 'Data QCO sudah dibatalkan.',
                                icon: 'success',
                                timer: 1500,
                                showConfirmButton: false
                            }).then(() => {
                                // Refresh halaman atau reload DataTable setelah alert sukses tertutup
                                location.reload();
                                // Atau jika pakai DataTable: $('#myTable').DataTable().ajax.reload();
                            });
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error("AJAX Error:", error);

                        // Ambil pesan error dari Laravel jika ada (misal validasi/exception)
                        let errorMsg = "Gagal memproses permintaan ke server.";
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMsg = xhr.responseJSON.message;
                        }

                        Swal.fire('Gagal!', errorMsg, 'error');
                    }
                });
            } else if (result.dismiss === Swal.DismissReason.cancel) {
                Swal.fire(
                    'Dibatalkan',
                    'Data QCO Anda aman :)',
                    'info' // Diubah dari 'error' ke 'info' agar lebih natural saat dibatalkan
                );
            }
        });
    }

    function cancelQCO() {
        if (window.hasActualChangeOver) {
            Swal.fire({
                title: 'Tidak Bisa Cancle QCO!',
                text: 'Actual Change Over Sudah Jalan!',
                icon: 'warning',
                confirmButtonText: 'OK'
            });
            return;
        }
        var id_qco = $('#id_qco').val();

        // Validasi sederhana jika id_qco kosong
        if (!id_qco) {
            Swal.fire('Error!', 'ID QCO tidak ditemukan.', 'error');
            return;
        }

        Swal.fire({
            title: 'Apakah Anda yakin batalkan QCO ini?',
            text: "Data yang sudah di batalkan tidak bisa di ulang!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Ya, batalkan!', // Disesuaikan dari 'Ya, hapus!'
            cancelButtonText: 'Batal'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: "{{ url('/QCO/cancelQCO') }}",
                    type: "POST",
                    data: {
                        id_qco: id_qco,
                        _token: "{{ csrf_token() }}"
                    },
                    dataType: "json",
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    success: function(response) {
                        if (response.whatsapp_status === 'failed') {
                            Swal.fire({
                                title: 'QCO Dibatalkan, WA Gagal Terkirim',
                                text: (response.message || 'QCO dibatalkan, namun pesan WA gagal terkirim.')
                                    + (response.whatsapp_error ? ' (' + response.whatsapp_error + ')' : ''),
                                icon: 'warning',
                                confirmButtonText: 'OK'
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                title: 'Success!',
                                text: response.message || 'Data QCO sudah dibatalkan.',
                                icon: 'success',
                                timer: 1500,
                                showConfirmButton: false
                            }).then(() => {
                                // Refresh halaman atau reload DataTable setelah alert sukses tertutup
                                location.reload();
                                // Atau jika pakai DataTable: $('#myTable').DataTable().ajax.reload();
                            });
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error("AJAX Error:", error);

                        // Ambil pesan error dari Laravel jika ada (misal validasi/exception)
                        let errorMsg = "Gagal memproses permintaan ke server.";
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMsg = xhr.responseJSON.message;
                        }

                        Swal.fire('Gagal!', errorMsg, 'error');
                    }
                });
            } else if (result.dismiss === Swal.DismissReason.cancel) {
                Swal.fire(
                    'Dibatalkan',
                    'Data QCO Anda aman :)',
                    'info' // Diubah dari 'error' ke 'info' agar lebih natural saat dibatalkan
                );
            }
        });
    }

    function getDataAjaxModal(id_qco) {
        if (window._qcoModalRequest_ && window._qcoModalRequest_.readyState !== 4) {
            try {
                window._qcoModalRequest_.abort();
            } catch (e) {}
        }

        window._qcoModalRequest_ = $.ajax({
            url: "{{ url('/QCO/dataModal') }}",
            type: "POST",
            data: {
                id_qco: id_qco,
                _token: "{{ csrf_token() }}"
            },
            dataType: "json",
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function(response) {
                if (String(window.currentQcoId) !== String(id_qco)) {
                    return;
                }
                $('#loading-state').hide().empty();
                renderModal(response);
            },
            error: function(xhr, status, error) {
                if (status === 'abort') return;
                console.error("AJAX Error:", error);
                $('#loading-state').show().html(`
                <p class="text-danger">Gagal memuat data dari server.</p>
            `);
            }
        });

        return window._qcoModalRequest_;
    }

    window._qcoRenderQueue_ = Promise.resolve();

    function renderModal(response) {
        window._qcoRenderQueue_ = window._qcoRenderQueue_
            .then(async function() {
                let dataQCO = response.dataQCO || {};
                let prepList = response.preparation_list || [];
                let checklistData = dataQCO.preparations_checklist || {};
                window.hasActualChangeOver = Boolean(dataQCO && dataQCO.actual_change_over);
                // A. Render Header
                renderHeaderInfo(dataQCO);

                // B. Render Checklist
                let completedItemsCount = renderChecklistTables(checklistData);

                // C. Render Statistik
                renderQuickStatistics(
                    dataQCO,
                    prepList,
                    completedItemsCount
                );

                // D. Tunggu browser menyelesaikan layout
                await new Promise(resolve => {
                    requestAnimationFrame(() => {
                        requestAnimationFrame(resolve);
                    });
                });

                // E. Render Chart
                await renderCharts(dataQCO, checklistData);

                $('#description-qco').html(
                    `Description QCO : ${dataQCO.description ? dataQCO.description : '-'}`);

            })
            .catch(function(error) {
                console.error('QCO Render Error:', error);
            });

        return window._qcoRenderQueue_;
    }

    function renderHeaderInfo(dataQCO) {
        $('#info_model').text(dataQCO.model || '-');

        $('#info_stage').text(dataQCO.stage || '-');
        $("#cell_info").text(dataQCO.cell_info.area);
        $('#change_over_date').text(dataQCO.change_over_date || '-');

        let status = dataQCO.status || 'UNKNOWN';
        let statusBadge = $('#info_status');
        statusBadge.text(status);
        $("#update_or_cancel").toggle(status !== 'CANCEL');

        let view_act_co = `<span class="badge px-2 py-1 text-black">-</span>`;

        if (dataQCO.actual_change_over != null) {
            view_act_co = renderActualCoBadge(
                dataQCO.actual_change_over,
                dataQCO.change_over_date
            );
        } else if (isProduction) {
            view_act_co = renderActualCoInput();
        }

        $('#act_change_over').html(view_act_co);

        statusBadge.removeClass('bg-secondary bg-warning bg-success bg-danger text-white text-dark');
        if (status === 'COMPLETED' || status === 'DONE') {
            statusBadge.addClass('bg-success text-white');
        } else if (status === 'ON PROGRESS' || status === 'PROCESS') {
            statusBadge.addClass('bg-warning text-dark');
        } else {
            statusBadge.addClass('bg-secondary text-white');
        }
    }

    function validateActualCoDate(actCoRaw) {
        if (!actCoRaw) {
            Swal.fire({
                title: 'Peringatan!',
                text: 'Silakan pilih tanggal Actual Change Over terlebih dahulu.',
                icon: 'warning',
                confirmButtonText: 'OK'
            });
            return false;
        }

        const inputDateOnly = actCoRaw.split('T')[0].split(' ')[0];
        const today = new Date().toISOString().split('T')[0];

        if (inputDateOnly > today) {
            Swal.fire({
                title: 'Peringatan!',
                text: 'Belum bisa input ya, pastikan input actual change over hari ini atau sudah terlewat.',
                icon: 'warning',
                confirmButtonText: 'OK'
            });
            return false;
        }

        return true;
    }

    function submitActualChangeOver({
        idQco,
        actCo,
        $btn,
        onSuccess
    }) {
        if (!validateActualCoDate(actCo)) return;

        const originalHtml = $btn ? $btn.html() : '';

        $.ajax({
            url: '/QCO/update-actual-co',
            type: 'POST',
            dataType: 'json',
            data: {
                id_qco: idQco,
                act_co: actCo,
                _token: $('meta[name="csrf-token"]').attr('content')
            },
            beforeSend: function() {
                if ($btn) $btn.prop('disabled', true).text('Saving...');
            },
            success: function(response) {
                if (!response.success) {
                    Swal.fire({
                        title: 'Gagal!',
                        text: response.message || 'Terjadi kesalahan saat menyimpan data.',
                        icon: 'error',
                        confirmButtonText: 'OK'
                    });
                    return;
                }

                if (typeof onSuccess === 'function') {
                    onSuccess(response);
                }

                const activeQcoId = response.id_qco || idQco || window.currentQcoId;

                Swal.fire({
                    title: 'Berhasil!',
                    text: response.message || 'Data Actual Change Over berhasil disimpan.',
                    icon: 'success',
                    timer: 1500,
                    showConfirmButton: false
                }).then(() => {
                    if (activeQcoId) {
                        window.openModalQCO(activeQcoId, {
                            isRefresh: true
                        });
                    }
                });
            },
            error: function(xhr) {
                console.error(xhr.responseText);
                let message = 'Terjadi kesalahan pada server. Silakan coba lagi.';
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    message = xhr.responseJSON.message;
                }
                Swal.fire({
                    title: 'Error!',
                    text: message,
                    icon: 'error',
                    confirmButtonText: 'OK'
                });
            },
            complete: function() {
                if ($btn) $btn.prop('disabled', false).html(originalHtml || 'Save');
            }
        });
    }

    function renderActualCoBadge(actualDateStr, planDateStr) {
        const isLate = new Date(actualDateStr) > new Date(planDateStr);
        const badgeClass = isLate ? 'bg-danger text-white' : 'bg-success text-white';
        const editableClass = isProduction ? 'act-co-badge-editable' : '';
        const cursorStyle = isProduction ? 'cursor: pointer;' : '';

        return `
                <span class="badge px-2 py-1 ${badgeClass} ${editableClass}"
                    data-actual-co="${actualDateStr}"
                    style="${cursorStyle}"
                    title="${isProduction ? 'Klik untuk ubah/reset Actual CO' : ''}">
                    ${actualDateStr}
                </span>
            `;
    }

    function renderActualCoInput() {
        return `
        <input type="date" id="act_co_date" class="form-control" />
        <div class="input-group-append">
            <button id="btn_save_act_co" class="btn btn-primary btn-sm" type="button">Save</button>
        </div>
    `;
    }

    function renderChecklistTables(checklistData) {
        let tbody = $('#master_checklist_tbody');
        let tbodySummary = $('#summary_preparation_tbody');
        let rowsHtml = '';
        let rowsHtmlSummary = '';
        let completedItemsCount = 0;

        $.each(checklistData, function(deptName, deptInfo) {
            let items = deptInfo.items || [];
            let percentage = Number(deptInfo.percentage) || 0;
            let rowSpan = items.length > 0 ? items.length : 1;

            completedItemsCount += (deptInfo.completed !== undefined ? Number(deptInfo.completed) : items
                .length);


            if (items.length === 0) {
                rowsHtml += `
                    <tr>
                        <td class="align-middle fw-bold bg-white text-center" rowspan="1">${deptName}</td>
                        <td class="text-muted fst-italic align-middle text-center">Belum ada checklist</td>
                        <td class="text-muted fst-italic align-middle text-center">Tidak ada file</td>
                        <td class="text-muted fst-italic align-middle text-center">-</td>
                    </tr>
                `;

            } else {
                items.forEach(function(item, index) {
                    let data_files = item.preparation_file;
                    let fileHtml = '<span class="text-muted fst-italic">Tidak ada file</span>';

                    const isGuest = @json(auth()->guest());

                    if (data_files && data_files.length > 0) {
                        if (isGuest) {
                            fileHtml =
                                `<span class="text-muted fst-italic">GUEST TIDAK BISA LIAT FILE</span>`;
                        } else {
                            let links = [];
                            data_files.forEach(function(fileObj, index2) {
                                let fileUrl = `/data_qco/${fileObj.file}`;
                                links.push(`
                                    <a href="${fileUrl}" target="_blank" class="btn btn-sm btn-outline-primary py-0 px-2 me-1 mb-1" title="${fileObj.file}">
                                        <i class="fas fa-download"></i> File - ${index2 + 1}
                                    </a>
                                `);
                            });
                            fileHtml = links.join('');
                        }
                    }


                    let currentValidation = Number(item.validation ?? 0);
                    let currentRemarks = item.validation_remarks || '';

                    let validationLabels = {
                        0: 'Not Yet',
                        1: 'Done',
                        2: 'Not Match'
                    };

                    let validationColors = {
                        0: 'secondary',
                        1: 'success',
                        2: 'danger'
                    };

                    let statusLabel = validationLabels[currentValidation] || 'Not Yet';
                    let statusColor = validationColors[currentValidation] || 'secondary';

                    let tdProduksi = `
                        <td class="align-middle text-center" style="min-width: 150px;">

                            ${isProduction ? `
                                <button type="button"
                                    class="btn btn-sm btn-outline-${statusColor} open-validation-modal"
                                    data-id="${item.id}"
                                    data-validation="${currentValidation}"
                                    data-remarks="${encodeURIComponent(currentRemarks)}"
                                    data-department="${encodeURIComponent(deptName)}"
                                    data-checklist="${encodeURIComponent(item.list)}">
                                    <i class="fas fa-edit me-1"></i> ${statusLabel}
                                </button>
                            ` : `
                                <span class="badge bg-${statusColor}">
                                    ${statusLabel}
                                </span>
                            `}

                            ${currentValidation === 2 && currentRemarks ? `
                                <div class="small text-danger mt-1"
                                    style="max-width: 180px; margin: auto; overflow-wrap: anywhere;">
                                    ${$('<div>').text(currentRemarks).html()}
                                </div>
                            ` : ''}

                        </td>
                    `;


                    rowsHtml += `<tr>`;
                    if (index === 0) {
                        rowsHtml +=
                            `<td class="align-middle fw-bold bg-white text-center" rowspan="${rowSpan}">${deptName}</td>`;
                    }
                    rowsHtml += `
                    <td class="align-middle">
                        <div class="form-check d-flex align-items-center justify-content-center">
                            <input class="form-check-input me-2" type="checkbox" checked disabled>
                            <label class="form-check-label mb-0">${item.list}</label>
                        </div>
                    </td>
                    <td class="align-middle text-center">
                        <div class="d-flex flex-wrap justify-content-center">${fileHtml}</div>
                    </td>
                    ${tdProduksi}
                </tr>`;
                });
            }

            let badgeClass = percentage === 100 ? 'text-success fw-bold' : (percentage > 0 ?
                'text-primary fw-bold' : 'text-muted');
            rowsHtmlSummary += `
            <tr>
                <td class="align-middle fw-bold text-center">${deptName}</td>
                <td class="align-middle ${badgeClass} text-center">${percentage}%</td>
            </tr>
        `;
        });

        tbody.html(rowsHtml);
        tbodySummary.html(rowsHtmlSummary);

        return completedItemsCount;
    }

    function renderQuickStatistics(dataQCO, prepList, completedItemsCount) {
        let totalItemsCount = prepList && prepList.length > 0 ? prepList.length : completedItemsCount;
        let remainingItemsCount = totalItemsCount - completedItemsCount;
        if (remainingItemsCount < 0) remainingItemsCount = 0;

        $('#stat_total').text(totalItemsCount);
        $('#stat_completed').text(completedItemsCount);
        $('#stat_remaining').text(remainingItemsCount);
        $('#stat_date').text(dataQCO.change_over_date || '-');
    }

    async function renderCharts(dataQCO, checklistData) {
        await waitForModalShown('modalQCO');

        const modalEl = document.getElementById('modalQCO');
        if (!modalEl || !modalEl.classList.contains('show') || String(window.currentQcoId) !== String(dataQCO?.id)) {
            return;
        }

        // Hancurkan instance ApexCharts sebelumnya agar SVG/data tidak menumpuk saat modal dibuka-tutup
        destroyModalCharts();

        // ==========================================
        // 1. DONUT CHART
        // ==========================================
        let chartElement = document.querySelector("#qcoDonutChart");

        const isDarkTheme = document.body.getAttribute('data-bs-theme') === 'dark';

        if (chartElement) {
            let preparedVal = Number(dataQCO.completion);
            if (!Number.isFinite(preparedVal)) preparedVal = 0;
            preparedVal = Math.max(0, Math.min(100, Math.round(preparedVal)));

            let gaugeColor = preparedVal >= 100 ? '#10b981' : (preparedVal >= 50 ? '#38bdf8' : '#f59e0b');
            let gaugeGradientTo = preparedVal >= 100 ? '#34d399' : (preparedVal >= 50 ? '#2563eb' : '#ef4444');

            let chartOptions = {
                series: [preparedVal],
                chart: {
                    type: 'radialBar',
                    height: 235,
                    fontFamily: 'inherit',
                    background: 'transparent',
                    sparkline: {
                        enabled: true
                    }
                },
                colors: [gaugeColor],
                plotOptions: {
                    radialBar: {
                        startAngle: -135,
                        endAngle: 135,
                        hollow: {
                            size: '68%',
                            background: 'transparent'
                        },
                        track: {
                            background: isDarkTheme ? 'rgba(148, 163, 184, 0.16)' : '#e2e8f0',
                            strokeWidth: '100%',
                            dropShadow: {
                                enabled: true,
                                top: 2,
                                left: 0,
                                blur: 4,
                                opacity: isDarkTheme ? 0.35 : 0.08
                            }
                        },
                        dataLabels: {
                            name: {
                                show: true,
                                offsetY: 22,
                                fontSize: '12px',
                                fontWeight: '600',
                                color: isDarkTheme ? '#94a3b8' : '#64748b'
                            },
                            value: {
                                show: true,
                                offsetY: -14,
                                fontSize: '28px',
                                fontWeight: '800',
                                color: isDarkTheme ? '#f8fafc' : '#0f172a',
                                formatter: function(val) {
                                    let num = Number(val);
                                    return (Number.isFinite(num) ? Math.round(num) : 0) + '%';
                                }
                            }
                        }
                    }
                },
                fill: {
                    type: 'gradient',
                    gradient: {
                        shade: isDarkTheme ? 'dark' : 'light',
                        type: 'horizontal',
                        shadeIntensity: 0.4,
                        gradientToColors: [gaugeGradientTo],
                        inverseColors: false,
                        opacityFrom: 1,
                        opacityTo: 1,
                        stops: [0, 100]
                    }
                },
                stroke: {
                    lineCap: 'round'
                },
                labels: ['Completion'],
                tooltip: {
                    enabled: true,
                    theme: isDarkTheme ? 'dark' : 'light',
                    y: {
                        formatter: val => `${Math.round(Number(val) || 0)}% Prepared`
                    }
                },
                noData: {
                    text: 'No Data Available'
                }
            };

            let donutChart = new ApexCharts(chartElement, chartOptions);
            window._qcoChartInstance_ = donutChart;
            await donutChart.render();
        }

        // ==========================================
        // 2. BAR CHART
        // ==========================================
        let barElement = document.querySelector("#qcoBarChart");

        if (barElement) {
            let deptCategories = [];
            let deptPercentages = [];

            $.each(checklistData || {}, function(deptName, deptInfo) {
                deptCategories.push(deptName);
                let percentageVal = Number(deptInfo.percentage);
                if (!Number.isFinite(percentageVal)) percentageVal = 0;
                percentageVal = Math.max(0, Math.min(100, percentageVal));
                deptPercentages.push(percentageVal);
            });

            let barChartOptions = {
                series: [{
                    name: 'Readiness',
                    data: deptPercentages
                }],
                chart: {
                    type: 'bar',
                    height: 280,
                    fontFamily: 'inherit',
                    background: 'transparent',
                    toolbar: {
                        show: false
                    }
                },
                plotOptions: {
                    bar: {
                        borderRadius: 4,
                        columnWidth: '50%',
                        distributed: true // WAJIB true agar tiap bar bisa beda warna
                    }
                },
                colors: [
                    function({
                        value
                    }) {
                        let num = Number(value) || 0;
                        if (num >= 100) return '#198754'; // Bootstrap success (100%)
                        if (num > 50) return '#ffc107'; // Bootstrap warning (> 50%)
                        return '#dc3545'; // Bootstrap danger (<= 50%)
                    }
                ],
                legend: {
                    show: false // Karena distributed: true otomatis memunculkan legend per kategori
                },
                dataLabels: {
                    enabled: true,
                    formatter: function(val) {
                        let num = Number(val);
                        if (!Number.isFinite(num) || num === 0) return "";
                        return Math.round(num) + "%";
                    },
                    offsetY: -20,
                    style: {
                        fontSize: '10px',
                        fontWeight: '600',
                        colors: [function({
                            value
                        }) {
                            let num = Number(value) || 0;
                            // Teks gelap untuk bar kuning agar kontras, putih untuk hijau & merah
                            return (num > 50 && num < 100) ? '#212529' : '#ffffff';
                        }]
                    }
                },
                xaxis: {
                    categories: deptCategories,
                    labels: {
                        rotate: -45,
                        style: {
                            fontSize: '10px',
                            colors: isDarkTheme ? '#cbd5e1' : '#475569'
                        }
                    }
                },
                yaxis: {
                    min: 0,
                    max: 110,
                    tickAmount: 4,
                    labels: {
                        style: {
                            colors: isDarkTheme ? '#cbd5e1' : '#475569'
                        },
                        formatter: function(val) {
                            let num = Number(val);
                            return (Number.isFinite(num) ? Math.round(num) : 0) + '%';
                        }
                    }
                },
                grid: {
                    borderColor: isDarkTheme ? '#334155' : '#e9ecef',
                    strokeDashArray: 4
                },
                tooltip: {
                    theme: isDarkTheme ? 'dark' : 'light',
                    y: {
                        formatter: function(val) {
                            let num = Number(val);
                            return (Number.isFinite(num) ? Math.round(num) : 0) + "% Readiness";
                        }
                    }
                },
                noData: {
                    text: 'No Data Available'
                }
            };

            let barChart = new ApexCharts(barElement, barChartOptions);
            window._qcoBarChartInstance_ = barChart;
            await barChart.render();
        }
    }

    if (!window._qcoThemeListenerBound) {
        window._qcoThemeListenerBound = true;
        window.addEventListener('themeChanged', function(e) {
            const isDark = e?.detail?.theme === 'dark';

            if (window._qcoChartInstance_) {
                window._qcoChartInstance_.updateOptions({
                    plotOptions: {
                        radialBar: {
                            track: {
                                background: isDark ? 'rgba(148, 163, 184, 0.16)' : '#e2e8f0'
                            },
                            dataLabels: {
                                name: { color: isDark ? '#94a3b8' : '#64748b' },
                                value: { color: isDark ? '#f8fafc' : '#0f172a' }
                            }
                        }
                    },
                    tooltip: {
                        theme: isDark ? 'dark' : 'light'
                    }
                }, false, false);
            }

            if (window._qcoBarChartInstance_) {
                window._qcoBarChartInstance_.updateOptions({
                    xaxis: {
                        labels: {
                            style: { colors: isDark ? '#cbd5e1' : '#475569' }
                        }
                    },
                    yaxis: {
                        labels: {
                            style: { colors: isDark ? '#cbd5e1' : '#475569' }
                        }
                    },
                    grid: {
                        borderColor: isDark ? '#334155' : '#e9ecef'
                    },
                    tooltip: {
                        theme: isDark ? 'dark' : 'light'
                    }
                }, false, false);
            }
        });
    }
    // 1. Handle saat user memilih file (Akumulasi & Auto-Check)
    document.addEventListener('DOMContentLoaded', function() {
        $(document).on('change', '.file-input-item', function(e) {
            let index = $(this).data('index');
            let newFiles = Array.from(e.target.files);

            if (newFiles.length > 0) {
                // Tambahkan file baru ke array yang sudah ada (akumulasi dari folder berbeda)
                newFiles.forEach(file => {
                    rowFilesMap[index].push(file);
                });

                // OTOMATIS CHECKLIST JIKA USER MEMILIH FILE
                $(`#list-${window.globalData.listPreparation[index].id}`).prop('checked', true);

                // Render ulang tampilan preview file
                renderFileList(index);
            }

            // Reset value input file agar bisa memilih file dengan nama yang sama lagi jika diperlukan
            $(this).val('');
        });
    });

    // 2. Fungsi Render Daftar File & Tombol Hapus (X)
    function renderFileList(index) {
        let $previewList = $(`.preview-list-${index}`);
        $previewList.empty();

        let files = rowFilesMap[index];

        if (files.length === 0) {
            $previewList.append('<li class="list-group-item text-muted py-1 small">Belum ada file dipilih</li>');
            return;
        }

        files.forEach((file, fileIndex) => {
            let ext = file.name.split('.').pop().toLowerCase();
            let icon = '<i class="fas fa-file text-secondary mr-1"></i>';
            if (['jpg', 'jpeg', 'png'].includes(ext)) icon =
                '<i class="fas fa-file-image text-success mr-1"></i>';
            else if (ext === 'pdf') icon = '<i class="fas fa-file-pdf text-danger mr-1"></i>';
            else if (['xls', 'xlsx'].includes(ext)) icon =
                '<i class="fas fa-file-excel text-primary mr-1"></i>';

            $previewList.append(`
            <li class="list-group-item py-1 small d-flex justify-content-between align-items-center">
                <span>${icon} ${file.name}</span>
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 remove-file-item"
                        data-row="${index}" data-fileindex="${fileIndex}" title="Hapus file">
                    &times;
                </button>
            </li>
        `);
        });
    }

    function updateStatusList(id_list, id_qco) {
        Swal.fire({
            title: 'Apakah Anda yakin?',
            text: "Data Checklist ini akan di reset!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Ya, Reset!',
            cancelButtonText: 'Batal'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: '/QCO/Form/reset/' + id_qco + '/' + id_list,
                    type: 'POST',
                    data: {
                        _method: 'DELETE',
                        _token: $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function(response) {
                        if (response.success) {
                            Swal.fire(
                                'Terhapus!',
                                response.message,
                                'success'
                            ).then(() => {
                                location.reload();
                            });
                        }
                    },
                    error: function(xhr) {
                        Swal.fire(
                            'Gagal!',
                            'Terjadi kesalahan saat menghapus data.',
                            'error'
                        );
                    }
                });
            }
        });
    }

    // 3. Handle Tombol Hapus (X) per File
    document.addEventListener('DOMContentLoaded', function() {
        $(document).on('click', '.remove-file-item', function() {
            let rowIndex = $(this).data('row');
            let fileIndex = $(this).data('fileindex');

            // Hapus file dari array berdasarkan index-nya
            rowFilesMap[rowIndex].splice(fileIndex, 1);

            // Render ulang preview
            renderFileList(rowIndex);

            // (Opsional) Jika file habis dihapus, apakah checkbox mau di-uncheck otomatis?
            // Biarkan tetap tercheck atau uncheck sesuai kebutuhan.
        });
    });

    function triggerReminder() {
        // Ambil CSRF token dari meta tag
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        // Berikan feedback visual bahwa proses sedang berjalan (opsional)
        console.log("Mengirim reminder...");

        fetch('/trigger-reminder', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    alert(data.message); // Notifikasi sukses
                } else {
                    alert('Terjadi kesalahan!');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Gagal menghubungi server.');
            });
    }
</script>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const tbody = document.querySelector('#detail-content tbody');
        if (!tbody) return;

        const rows = Array.from(tbody.querySelectorAll('tr.qco-row'));
        const toolbar = document.getElementById('qco-chain-toolbar');
        const chainInfo = document.getElementById('qco-chain-info');
        const clearBtn = document.getElementById('clear-qco-selection');

        const rowById = new Map();
        const childrenByParentId = new Map();

        rows.forEach(row => {
            const id = String(row.dataset.id);
            const parentId = row.dataset.parentId ? String(row.dataset.parentId) : null;

            rowById.set(id, row);

            if (parentId) {
                if (!childrenByParentId.has(parentId)) {
                    childrenByParentId.set(parentId, []);
                }
                childrenByParentId.get(parentId).push(row);
            }
        });

        let selectedId = null;

        function getConnectedIds(startId) {
            const visited = new Set();
            const queue = [String(startId)];

            while (queue.length > 0) {
                const currentId = queue.shift();
                if (visited.has(currentId)) continue;
                visited.add(currentId);

                const currentRow = rowById.get(currentId);
                if (currentRow && currentRow.dataset.parentId) {
                    const pId = String(currentRow.dataset.parentId);
                    if (!visited.has(pId)) queue.push(pId);
                }

                const kids = childrenByParentId.get(currentId) || [];
                kids.forEach(kidRow => {
                    const kId = String(kidRow.dataset.id);
                    if (!visited.has(kId)) queue.push(kId);
                });
            }

            return visited;
        }

        function clearSelection() {
            selectedId = null;
            tbody.classList.remove('has-selection');
            rows.forEach(r => r.classList.remove('is-focused', 'is-related'));
            toolbar.style.setProperty('display', 'none', 'important');
        }

        function applySelection(targetId) {
            if (!targetId || !rowById.has(String(targetId))) return;

            const connected = getConnectedIds(targetId);
            if (connected.size <= 1) {
                clearSelection();
                return;
            }

            selectedId = String(targetId);
            tbody.classList.remove('has-selection');
            rows.forEach(r => r.classList.remove('is-focused', 'is-related'));
            tbody.classList.add('has-selection');

            const chainItems = Array.from(connected)
                .map(id => rowById.get(id))
                .filter(Boolean)
                .sort((a, b) => Number(a.dataset.id) - Number(b.dataset.id));

            chainItems.forEach(r => {
                if (String(r.dataset.id) === selectedId) {
                    r.classList.add('is-focused');
                } else {
                    r.classList.add('is-related');
                }
            });

            const chainText = chainItems
                .map(r => `#${r.dataset.id} (${r.dataset.date} - ${r.dataset.status})`)
                .join('  →  ');

            chainInfo.innerHTML = `Rantai Jadwal Terhubung: ${chainText}`;
            toolbar.style.setProperty('display', 'flex', 'important');
        }

        rows.forEach(row => {
            const id = String(row.dataset.id);

            row.addEventListener('click', () => {
                if (selectedId === id) {
                    clearSelection();
                } else {
                    applySelection(id);
                }
            });
        });

        clearBtn?.addEventListener('click', clearSelection);
    });
</script>

<script>
    (function() {
        const reportingData = @json($reporting ?? []);
        let reportChartsRendered = false;
        window._qcoReportCharts_ = [];

        function getThemeColors() {
            const isDark = document.body.getAttribute('data-bs-theme') === 'dark';
            return {
                isDark,
                mode: isDark ? 'dark' : 'light',
                labelColor: isDark ? '#cbd5e1' : '#475569',
                strongColor: isDark ? '#f8fafc' : '#0f172a',
                gridColor: isDark ? '#334155' : '#e2e8f0',
                strokeColor: isDark ? '#0d1526' : '#ffffff',
            };
        }

        function destroyReportCharts() {
            (window._qcoReportCharts_ || []).forEach(c => {
                try {
                    c.destroy();
                } catch (e) {}
            });
            window._qcoReportCharts_ = [];
        }

        function renderReportingCharts() {
            if (typeof window.ApexCharts === 'undefined') return;
            destroyReportCharts();

            const t = getThemeColors();
            const depts = reportingData.departments || [];
            const deptNames = depts.map(d => d.name);

            // 1. Kelengkapan Preparation per Department
            const el1 = document.querySelector('#reportDeptCompletionChart');
            if (el1) {
                const chart1 = new ApexCharts(el1, {
                    series: [{
                        name: 'Kelengkapan',
                        data: depts.map(d => Number(d.completion_pct) || 0)
                    }],
                    chart: {
                        type: 'bar',
                        height: 270,
                        background: 'transparent',
                        fontFamily: 'inherit',
                        toolbar: { show: false }
                    },
                    plotOptions: {
                        bar: {
                            borderRadius: 8,
                            borderRadiusApplication: 'end',
                            columnWidth: '46%',
                            distributed: true
                        }
                    },
                    colors: [function({ value }) {
                        const num = Number(value) || 0;
                        if (num >= 90) return '#10b981';
                        if (num >= 60) return '#f59e0b';
                        return '#ef4444';
                    }],
                    fill: {
                        type: 'gradient',
                        gradient: {
                            shade: t.isDark ? 'dark' : 'light',
                            type: 'vertical',
                            shadeIntensity: 0.3,
                            opacityFrom: 0.98,
                            opacityTo: 0.72,
                            stops: [0, 100]
                        }
                    },
                    legend: { show: false },
                    dataLabels: {
                        enabled: true,
                        formatter: val => Math.round(Number(val) || 0) + '%',
                        style: { fontSize: '11px', fontWeight: 700, colors: ['#ffffff'] }
                    },
                    xaxis: {
                        categories: deptNames,
                        axisBorder: { show: false },
                        axisTicks: { show: false },
                        labels: { style: { colors: t.labelColor, fontSize: '11px', fontWeight: 600 } }
                    },
                    yaxis: {
                        min: 0,
                        max: 100,
                        labels: {
                            style: { colors: t.labelColor },
                            formatter: val => Math.round(Number(val) || 0) + '%'
                        }
                    },
                    grid: { borderColor: t.gridColor, strokeDashArray: 4 },
                    tooltip: {
                        theme: t.mode,
                        y: {
                            formatter: function(val, { dataPointIndex }) {
                                const row = depts[dataPointIndex];
                                if (!row) return val + '%';
                                return `${val}% (${row.completed_items}/${row.total_items} item)`;
                            }
                        }
                    },
                    noData: { text: 'Belum ada data' }
                });
                chart1.render();
                window._qcoReportCharts_.push(chart1);
            }

            // 2. Ketepatan Waktu Preparation (<= H-3) per Department
            const el2 = document.querySelector('#reportDeptTimelinessChart');
            if (el2) {
                const chart2 = new ApexCharts(el2, {
                    series: [
                        { name: 'On Time (<= H-3)', data: depts.map(d => Number(d.on_time) || 0) },
                        { name: 'Terlambat / Overdue', data: depts.map(d => Number(d.total_late) || 0) },
                        { name: 'Pending (Belum H-3)', data: depts.map(d => Number(d.pending) || 0) }
                    ],
                    chart: {
                        type: 'bar',
                        height: 270,
                        stacked: true,
                        background: 'transparent',
                        fontFamily: 'inherit',
                        toolbar: { show: false }
                    },
                    colors: ['#10b981', '#ef4444', '#64748b'],
                    plotOptions: {
                        bar: { borderRadius: 6, columnWidth: '48%' }
                    },
                    dataLabels: {
                        enabled: true,
                        formatter: val => (Number(val) > 0 ? val : '')
                    },
                    xaxis: {
                        categories: deptNames,
                        axisBorder: { show: false },
                        axisTicks: { show: false },
                        labels: { style: { colors: t.labelColor, fontSize: '11px', fontWeight: 600 } }
                    },
                    yaxis: {
                        labels: {
                            style: { colors: t.labelColor },
                            formatter: val => Math.round(Number(val) || 0)
                        }
                    },
                    legend: {
                        position: 'bottom',
                        labels: { colors: t.labelColor },
                        markers: { radius: 12 }
                    },
                    grid: { borderColor: t.gridColor, strokeDashArray: 4 },
                    tooltip: { theme: t.mode },
                    noData: { text: 'Belum ada data' }
                });
                chart2.render();
                window._qcoReportCharts_.push(chart2);
            }

            // 3. Performa Inisiasi Planner (H-7 / H-3 / Alert <= H-2) - Ring Donut + Glow
            const planner = reportingData.kpi3_planner_initiation || {};
            const el3 = document.querySelector('#reportPlannerInitChart');
            if (el3) {
                const pSeries = [
                    Number(planner.ideal) || 0,
                    Number(planner.acceptable) || 0,
                    Number(planner.alert) || 0
                ];
                const hasPlannerData = pSeries.some(v => v > 0);
                const chart3 = new ApexCharts(el3, {
                    series: hasPlannerData ? pSeries : [1],
                    labels: hasPlannerData
                        ? ['Ideal (>= H-7)', 'Batas (H-6..H-3)', 'Alert (<= H-2)']
                        : ['Belum ada data'],
                    chart: {
                        type: 'donut',
                        height: 245,
                        background: 'transparent',
                        fontFamily: 'inherit',
                        dropShadow: {
                            enabled: true,
                            top: 2,
                            left: 0,
                            blur: 8,
                            opacity: t.isDark ? 0.35 : 0.12
                        }
                    },
                    colors: hasPlannerData
                        ? ['#10b981', '#38bdf8', '#ef4444']
                        : [t.isDark ? '#1e293b' : '#e2e8f0'],
                    fill: {
                        type: 'gradient',
                        gradient: {
                            shade: t.isDark ? 'dark' : 'light',
                            shadeIntensity: 0.25,
                            opacityFrom: 1,
                            opacityTo: 0.88
                        }
                    },
                    stroke: { colors: [t.strokeColor], width: 2 },
                    dataLabels: { enabled: false },
                    plotOptions: {
                        pie: {
                            expandOnClick: false,
                            donut: {
                                size: '76%',
                                labels: {
                                    show: true,
                                    name: {
                                        show: true,
                                        offsetY: 18,
                                        color: t.labelColor,
                                        fontSize: '11px',
                                        fontWeight: 600
                                    },
                                    value: {
                                        show: true,
                                        offsetY: -14,
                                        color: t.strongColor,
                                        fontSize: '24px',
                                        fontWeight: 800,
                                        formatter: val => (hasPlannerData ? `${val} QCO` : '0')
                                    },
                                    total: {
                                        show: true,
                                        showAlways: true,
                                        label: 'Standar >= H-3',
                                        color: t.labelColor,
                                        fontSize: '11px',
                                        formatter: () => `${planner.compliant_pct ?? 0}%`
                                    }
                                }
                            }
                        }
                    },
                    legend: { show: false },
                    tooltip: {
                        enabled: hasPlannerData,
                        theme: t.mode,
                        y: { formatter: val => `${val} QCO` }
                    }
                });
                chart3.render();
                window._qcoReportCharts_.push(chart3);
            }

            // 4. Performa Department Produksi Input Aktual Change Over - Ring Donut + Glow
            const prod = reportingData.kpi4_production_actual || {};
            const el4 = document.querySelector('#reportProdActualChart');
            if (el4) {
                const prodSeries = [
                    Number(prod.on_time_h0) || 0,
                    Number(prod.within_h1) || 0,
                    Number(prod.late_input) || 0,
                    Number(prod.missing_due) || 0,
                    Number(prod.upcoming) || 0
                ];
                const hasProdData = prodSeries.some(v => v > 0);
                const chart4 = new ApexCharts(el4, {
                    series: hasProdData ? prodSeries : [1],
                    labels: hasProdData
                        ? ['Hari H (H+0)', 'H+1', 'Terlambat (>H+1)', 'Belum Input', 'Belum Jadwal']
                        : ['Belum ada data'],
                    chart: {
                        type: 'donut',
                        height: 245,
                        background: 'transparent',
                        fontFamily: 'inherit',
                        dropShadow: {
                            enabled: true,
                            top: 2,
                            left: 0,
                            blur: 8,
                            opacity: t.isDark ? 0.35 : 0.12
                        }
                    },
                    colors: hasProdData
                        ? ['#10b981', '#38bdf8', '#f59e0b', '#ef4444', '#64748b']
                        : [t.isDark ? '#1e293b' : '#e2e8f0'],
                    fill: {
                        type: 'gradient',
                        gradient: {
                            shade: t.isDark ? 'dark' : 'light',
                            shadeIntensity: 0.25,
                            opacityFrom: 1,
                            opacityTo: 0.88
                        }
                    },
                    stroke: { colors: [t.strokeColor], width: 2 },
                    dataLabels: { enabled: false },
                    plotOptions: {
                        pie: {
                            expandOnClick: false,
                            donut: {
                                size: '76%',
                                labels: {
                                    show: true,
                                    name: {
                                        show: true,
                                        offsetY: 18,
                                        color: t.labelColor,
                                        fontSize: '11px',
                                        fontWeight: 600
                                    },
                                    value: {
                                        show: true,
                                        offsetY: -14,
                                        color: t.strongColor,
                                        fontSize: '24px',
                                        fontWeight: 800,
                                        formatter: val => (hasProdData ? `${val} QCO` : '0')
                                    },
                                    total: {
                                        show: true,
                                        showAlways: true,
                                        label: 'Sudah Diinput',
                                        color: t.labelColor,
                                        fontSize: '11px',
                                        formatter: () => `${prod.compliance_pct ?? 0}%`
                                    }
                                }
                            }
                        }
                    },
                    legend: { show: false },
                    tooltip: {
                        enabled: hasProdData,
                        theme: t.mode,
                        y: { formatter: val => `${val} QCO` }
                    }
                });
                chart4.render();
                window._qcoReportCharts_.push(chart4);
            }

            reportChartsRendered = true;
        }

        document.addEventListener('DOMContentLoaded', function() {
            const reportTabBtn = document.getElementById('reporting-tab');
            if (reportTabBtn) {
                reportTabBtn.addEventListener('shown.bs.tab', function() {
                    if (!reportChartsRendered) {
                        renderReportingCharts();
                    } else {
                        (window._qcoReportCharts_ || []).forEach(c => {
                            try { c.resize(); } catch (e) {}
                        });
                    }
                });
            }

            window.addEventListener('themeChanged', function() {
                if (reportChartsRendered) {
                    renderReportingCharts();
                }
            });
        });
    })();
</script>
