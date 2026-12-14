<script>
    const canManageUserRole = @json((string) Auth::user()?->nik === '187225');

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    document.addEventListener('DOMContentLoaded', function() {
        $('#name').focus();
        // 1. Load Data User saat halaman pertama dibuka
        loadUsers();
        document.getElementById('department_id').addEventListener('change', function() {
            let departmentId = this.value;
            let roleSelect = document.getElementById('role_id');

            // Reset dan disable dropdown role sementara loading
            roleSelect.innerHTML = '<option value="" disabled selected>Loading...</option>';
            roleSelect.disabled = true;

            if (departmentId) {
                fetch(`/get-roles-by-department?department_id=${departmentId}`)
                    .then(response => response.json())
                    .then(data => {
                        roleSelect.innerHTML =
                            '<option value="" disabled selected>-- Pilih Role --</option>';

                        if (data.data.length > 0) {
                            data.data.forEach(role => {
                                let option = document.createElement('option');
                                option.value = role.id;
                                option.textContent = role.name;
                                roleSelect.appendChild(option);
                            });
                            roleSelect.disabled = false; // Aktifkan kembali dropdown role
                        } else {
                            roleSelect.innerHTML =
                                '<option value="" disabled selected>Tidak ada role di departemen ini</option>';
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        roleSelect.innerHTML =
                            '<option value="" disabled selected>Gagal memuat data</option>';
                    });
            } else {
                roleSelect.innerHTML =
                    '<option value="" disabled selected>-- Pilih Departemen Terlebih Dahulu --</option>';
                roleSelect.disabled = true;
            }
        });

        function loadUsers() {
            $.ajax({
                url: "{{ route('register.main') }}",
                type: "GET",
                success: function(response) {
                    if (response.success) {
                        let rows = '';
                        let no = 1;
                        response.data.forEach(function(item) {
                            const isMasterRow = Boolean(item.is_master) || Boolean(item.role && item.role.is_master) || String(item.nik) === '187225';
                            const roleName = item.role ? escapeHtml(item.role.name) : '-';
                            const roleBadge = item.role
                                ? (isMasterRow ? `<span class="badge bg-warning text-dark">${roleName}</span>` : roleName)
                                : '-';
                            const userLabel = `${item.name ?? ''} (${item.nik ?? ''})`;
                            const editRoleBtn = canManageUserRole
                                ? `<button type="button" class="btn btn-sm btn-warning me-1 btn-edit-user-role" data-user-id="${item.id}" data-user-label="${escapeHtml(userLabel)}" data-dept-id="${item.department_id ?? ''}" data-role-id="${item.role_id ?? ''}">Ubah Role</button>`
                                : '';
                            const deleteBtn = (String(item.nik) === '187225' || (isMasterRow && !canManageUserRole))
                                ? ''
                                : `<button type="button" class="btn btn-sm btn-danger" onclick="deleteUser(${item.id})">Hapus</button>`;

                            rows += `
                                <tr>
                                    <td>${no++}</td>
                                    <td>${escapeHtml(item.name)}</td>
                                    <td>${escapeHtml(item.nik)}</td>
                                    <td>${escapeHtml(item.email)}</td>
                                    <td>${item.department ? escapeHtml(item.department.nama) : '-'}</td>
                                    <td>${roleBadge}</td>
                                    <td class="text-nowrap">
                                        ${editRoleBtn}${deleteBtn}
                                    </td>
                                </tr>
                            `;
                        });
                        $('#tableUsers tbody').html(rows);
                    }
                }
            });
        }

        // 2. Submit Form Tambah User via AJAX
        $('#formAddUser').on('submit', function(e) {
            e.preventDefault();
            let formData = $(this).serialize();

            $.ajax({
                url: "{{ route('register') }}",
                type: "POST",
                data: formData,
                success: function(response) {
                    if (response.success) {
                        Swal.fire({
                            title: 'Berhasil!',
                            text: response.message,
                            icon: 'success',
                            timer: 1500,
                            showConfirmButton: false
                        });

                        // Reset Form & Select Option ke Index 0
                        $('#formAddUser')[0].reset();
                        $('#formAddUser select').prop('selectedIndex', 0);
                        $('#role_id').html('<option value="" disabled selected>-- Pilih Departemen Terlebih Dahulu --</option>').prop('disabled', true);

                        // Reload data list user di sebelah kanan
                        loadUsers();
                    }
                },
                error: function(xhr) {
                    let errorMsg = 'Terjadi kesalahan pada server.';
                    if (xhr.responseJSON && xhr.responseJSON.errors) {
                        // Ambil pesan error validasi pertama
                        let errors = xhr.responseJSON.errors;
                        errorMsg = Object.values(errors)[0][0];
                    } else if (xhr.responseJSON && xhr.responseJSON.message) {
                        errorMsg = xhr.responseJSON.message;
                    }
                    Swal.fire('Gagal!', errorMsg, 'error');
                }
            });
        });
    });

    // 3. Fungsi Delete User
    function deleteUser(id) {
        Swal.fire({
            title: 'Apakah Anda yakin?',
            text: "Data user yang dihapus tidak dapat dikembalikan!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Ya, Hapus!',
            cancelButtonText: 'Batal'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: '/users/' + id,
                    type: 'POST',
                    data: {
                        _method: 'DELETE',
                        _token: $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function(response) {
                        if (response.success) {
                            Swal.fire('Terhapus!', response.message, 'success');
                            location.reload(); // atau panggil ulang fungsi loadUsers()
                        }
                    },
                    error: function(xhr) {
                        let errMsg = xhr.responseJSON?.message || 'Terjadi kesalahan saat menghapus user.';
                        Swal.fire('Gagal!', errMsg, 'error');
                    }
                });
            }
        });
    }

    function loadEditRoles(deptId, selectedRoleId = null) {
        const select = document.getElementById('edit_user_role_id');
        if (!select) return;
        if (!deptId) {
            select.innerHTML = '<option value="" disabled selected>-- Pilih Departemen Terlebih Dahulu --</option>';
            return;
        }
        select.innerHTML = '<option value="" disabled selected>Loading...</option>';
        fetch(`/get-roles-by-department?department_id=${deptId}`)
            .then(r => r.json())
            .then(data => {
                select.innerHTML = '<option value="" disabled>-- Pilih Role --</option>';
                (data.data || []).forEach(role => {
                    const opt = document.createElement('option');
                    opt.value = role.id;
                    opt.textContent = role.name;
                    if (selectedRoleId && Number(role.id) === Number(selectedRoleId)) {
                        opt.selected = true;
                    }
                    select.appendChild(opt);
                });
            });
    }

    function openEditUserRole(userId, userLabel, deptId, roleId) {
        if (!canManageUserRole) return;
        $('#edit_role_user_id').val(userId);
        $('#edit_role_user_label').val(userLabel);
        $('#edit_user_department_id').val(deptId || '');
        loadEditRoles(deptId, roleId);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('editUserRoleModal')).show();
    }

    document.addEventListener('DOMContentLoaded', function() {
        $(document).on('click', '.btn-edit-user-role', function() {
            const $btn = $(this);
            openEditUserRole(
                $btn.data('user-id'),
                $btn.data('user-label'),
                $btn.data('dept-id') || '',
                $btn.data('role-id') || null
            );
        });
        const editDept = document.getElementById('edit_user_department_id');
        if (editDept) {
            editDept.addEventListener('change', function() {
                loadEditRoles(this.value, null);
            });
        }

        $('#formEditUserRole').on('submit', function(e) {
            e.preventDefault();
            if (!canManageUserRole) return;
            const userId = $('#edit_role_user_id').val();
            $.ajax({
                url: `/users/${userId}/role`,
                type: 'POST',
                data: {
                    _method: 'PUT',
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    department_id: $('#edit_user_department_id').val(),
                    role_id: $('#edit_user_role_id').val(),
                },
                success: function(response) {
                    if (response.success) {
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('editUserRoleModal')).hide();
                        Swal.fire({
                            title: 'Berhasil!',
                            text: response.message,
                            icon: 'success',
                            timer: 1400,
                            showConfirmButton: false
                        }).then(() => location.reload());
                    }
                },
                error: function(xhr) {
                    const msg = xhr.responseJSON?.message || 'Gagal merubah role user.';
                    Swal.fire('Gagal!', msg, 'error');
                }
            });
        });
    });
</script>
