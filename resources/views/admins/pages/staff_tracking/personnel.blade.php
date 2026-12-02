@extends('admins.layouts.master')

@section('title', 'Quản lý Nhân sự chạy Traffic')

@section('content')
<div class="container-fluid">
    <div class="row page-titles mx-0 mb-3">
        <div class="col-sm-6 p-md-0">
            <h4 class="mb-0 font-weight-bold text-dark">Quản lý Nhân sự chạy Traffic</h4>
            <small class="text-muted">Quản lý lớp, nhân viên, đồng bộ tài khoản ngân hàng theo SĐT và nhập/xuất hàng loạt</small>
        </div>
        <div class="col-sm-6 p-md-0 d-flex justify-content-sm-end flex-wrap" style="gap: 8px;">
            <a href="{{ route('admin.staff_tracking.personnel.export_csv') }}" class="btn btn-success btn-sm">Xuất CSV</a>
            <button type="button" class="btn btn-info btn-sm" onclick="$('#importModal').modal('show')">Nhập Excel/CSV</button>
            <button type="button" class="btn btn-primary btn-sm" onclick="openPersonModal()">+ Thêm Nhân sự</button>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-body py-2 d-flex flex-wrap align-items-center justify-content-between" style="gap: 8px;">
            <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
                <button type="button" class="btn btn-sm btn-outline-primary" id="btnModeClasses" onclick="switchPersonnelMode('classes')">Theo Lớp</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="btnModeAll" onclick="switchPersonnelMode('personnel', '')">Tất cả Nhân sự</button>
                <span id="currentClassBadge" class="badge badge-info d-none"></span>
            </div>
            <div class="d-flex align-items-center" style="gap: 6px;">
                <input type="text" id="pSearchInput" class="form-control form-control-sm" style="width: 220px;" placeholder="Tìm tên, mã NV, SĐT...">
                <button type="button" class="btn btn-sm btn-primary" onclick="loadPersonnel(1)">Tìm</button>
            </div>
        </div>
    </div>

    {{-- Bulk Action Bar --}}
    <div id="bulkActionBar" class="alert alert-info d-none align-items-center justify-content-between py-2 mb-3">
        <div>Đã chọn <strong id="bulkSelectedCount">0</strong> nhân sự</div>
        <div class="d-flex flex-wrap" style="gap: 6px;">
            <button class="btn btn-xs btn-warning" onclick="bulkAction('change_class')">Đổi lớp</button>
            <button class="btn btn-xs btn-info" onclick="bulkAction('change_team')">Đổi team</button>
            <button class="btn btn-xs btn-primary" onclick="bulkAction('set_rate')">Set đơn giá / Giới hạn</button>
            <button class="btn btn-xs btn-secondary" onclick="bulkAction('delete_logs')">Xóa logs</button>
            <button class="btn btn-xs btn-danger" onclick="bulkAction('delete')">Xóa nhân sự</button>
            <button class="btn btn-xs btn-light" onclick="clearBulkSelection()">Bỏ chọn</button>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body p-0 table-responsive">
            <table class="table table-hover table-sm mb-0">
                <thead id="personnelThead"></thead>
                <tbody id="personnelTbody"></tbody>
            </table>
        </div>
        <div class="card-footer bg-white d-flex justify-content-between align-items-center" id="personnelPagination"></div>
    </div>
</div>

{{-- Modal Thêm / Sửa Nhân sự --}}
<div class="modal fade" id="personModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title text-white" id="personModalTitle">Thêm Nhân sự</h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <form id="personForm">
                <input type="hidden" id="pId">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 form-group"><label>Họ và tên *</label><input type="text" class="form-control" id="pUserName" required></div>
                        <div class="col-md-3 form-group"><label>Mã NV *</label><input type="text" class="form-control" id="pEmpCode" required></div>
                        <div class="col-md-3 form-group"><label>Mã lớp *</label><input type="text" class="form-control" id="pClassCode" required></div>
                        <div class="col-md-4 form-group"><label>Team *</label><input type="text" class="form-control" id="pTeam" required></div>
                        <div class="col-md-4 form-group"><label>Số điện thoại</label><input type="text" class="form-control" id="pPhone" placeholder="Tự động tra cứu STK..."></div>
                        <div class="col-md-2 form-group"><label>Đơn giá riêng</label><input type="number" class="form-control" id="pCustomRate" min="0"></div>
                        <div class="col-md-2 form-group"><label>Mã/ngày</label><input type="number" class="form-control" id="pCustomLimit" min="1" max="1000"></div>
                        <div class="col-md-4 form-group"><label>Ngân hàng</label><input type="text" class="form-control" id="pBankCode" placeholder="VD: BIDV, VCB, MB"></div>
                        <div class="col-md-4 form-group"><label>Số tài khoản</label><input type="text" class="form-control" id="pAccountNumber"></div>
                        <div class="col-md-4 form-group"><label>Chủ tài khoản</label><input type="text" class="form-control" id="pAccountName"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Đóng</button>
                    <button type="submit" class="btn btn-primary btn-sm">Lưu nhân sự</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal Import Excel/CSV --}}
<div class="modal fade" id="importModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title text-white">Nhập danh sách Nhân sự (CSV/Excel)</h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Chọn file <code>.csv</code>, <code>.xls</code> hoặc <code>.xlsx</code> (cột: Họ tên, Mã NV, Mã lớp, Team, SĐT, Ngân hàng, STK, Chủ TK).</p>
                <input type="file" id="importFileInput" class="form-control-file mb-3" accept=".csv,.xls,.xlsx">
                <div class="progress d-none mb-2" id="importProgressWrap"><div class="progress-bar" id="importProgressBar" style="width:0%">0%</div></div>
                <div id="importResultLog" class="small"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary btn-sm" onclick="startImportPersonnel()">Bắt đầu nhập</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
<script>
    let currentMode = 'classes';
    let currentClass = '';
    let currentPage = 1;
    let selectedIds = new Set();

    function switchPersonnelMode(mode, cls = '') {
        currentMode = mode;
        currentClass = cls;
        $('#btnModeClasses').toggleClass('btn-outline-primary', mode === 'classes').toggleClass('btn-outline-secondary', mode !== 'classes');
        $('#btnModeAll').toggleClass('btn-outline-primary', mode === 'personnel' && !cls).toggleClass('btn-outline-secondary', !(mode === 'personnel' && !cls));
        if (cls) {
            $('#currentClassBadge').removeClass('d-none').text('Lớp: ' + cls);
        } else {
            $('#currentClassBadge').addClass('d-none');
        }
        loadPersonnel(1);
    }

    function loadPersonnel(page = 1) {
        currentPage = page;
        $.get("{{ route('admin.api.staff_tracking.personnel.list') }}", {
            mode: currentMode,
            class: currentClass,
            search: $('#pSearchInput').val(),
            page: currentPage
        }, function(res) {
            if (currentMode === 'classes') {
                $('#personnelThead').html('<tr><th>Mã lớp</th><th class="text-center">Số nhân sự</th><th class="text-center">Lượt hợp lệ</th><th class="text-right">Thao tác</th></tr>');
                const html = (res.data || []).map(c => `
                    <tr>
                        <td><a href="javascript:void(0)" class="font-weight-bold text-primary" onclick="switchPersonnelMode('personnel', '${c.class_code}')">${c.class_code}</a></td>
                        <td class="text-center"><span class="badge badge-info">${c.staff_count}</span></td>
                        <td class="text-center"><span class="badge badge-success">${c.valid_logs}</span></td>
                        <td class="text-right">
                            <button class="btn btn-xs btn-outline-primary mr-1" onclick="switchPersonnelMode('personnel', '${c.class_code}')">Xem</button>
                            <button class="btn btn-xs btn-outline-danger" onclick="deleteClass('${c.class_code}')">Xóa lớp</button>
                        </td>
                    </tr>
                `).join('') || '<tr><td colspan="4" class="text-center text-muted py-4">Chưa có lớp nào</td></tr>';
                $('#personnelTbody').html(html);
                $('#personnelPagination').html('');
                return;
            }

            $('#personnelThead').html('<tr><th><input type="checkbox" id="chkAllPersonnel" onchange="toggleSelectAll(this)"></th><th>Nhân sự</th><th>Lớp / Team</th><th>SĐT &amp; Ngân hàng</th><th class="text-center">Đơn giá / Giới hạn</th><th class="text-center">Hợp lệ</th><th class="text-right">Thao tác</th></tr>');
            const html = (res.data || []).map(p => `
                <tr>
                    <td><input type="checkbox" class="p-row-chk" value="${p.id}" ${selectedIds.has(p.id) ? 'checked' : ''} onchange="toggleRowSelect(${p.id}, this.checked)"></td>
                    <td><strong>${p.user_name}</strong><br><small class="text-muted">${p.emp_code}</small></td>
                    <td>${p.class_code}<br><small class="text-muted">${p.team}</small></td>
                    <td>${p.phone || '-'}<br><small class="text-muted">${p.bank_code ? `${p.bank_code} - ${p.account_number}` : 'Chưa có STK'}</small></td>
                    <td class="text-center"><small>${p.custom_rate !== null ? Number(p.custom_rate).toLocaleString('vi-VN') + 'đ' : 'Mặc định'} / ${p.custom_daily_limit || 'Mặc định'}</small></td>
                    <td class="text-center"><span class="badge badge-success">${p.valid_logs || 0}</span></td>
                    <td class="text-right">
                        <button class="btn btn-xs btn-outline-primary mr-1" onclick='editPerson(${JSON.stringify(p)})'>Sửa</button>
                        <button class="btn btn-xs btn-outline-danger" onclick="deletePerson(${p.id})">Xóa</button>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="7" class="text-center text-muted py-4">Không có nhân sự</td></tr>';
            $('#personnelTbody').html(html);

            const m = res.meta || {};
            $('#personnelPagination').html(`
                <small class="text-muted">Tổng: ${m.total || 0} nhân sự</small>
                <div>
                    <button class="btn btn-sm btn-outline-secondary" ${m.current_page <= 1 ? 'disabled' : ''} onclick="loadPersonnel(${(m.current_page || 1) - 1})">Trước</button>
                    <span class="mx-2 small">Trang ${m.current_page || 1} / ${m.last_page || 1}</span>
                    <button class="btn btn-sm btn-outline-secondary" ${m.current_page >= m.last_page ? 'disabled' : ''} onclick="loadPersonnel(${(m.current_page || 1) + 1})">Sau</button>
                </div>
            `);
        });
    }

    function toggleRowSelect(id, checked) {
        if (checked) selectedIds.add(id);
        else selectedIds.delete(id);
        updateBulkBar();
    }

    function toggleSelectAll(master) {
        $('.p-row-chk').each(function() {
            const id = parseInt(this.value, 10);
            this.checked = master.checked;
            if (master.checked) selectedIds.add(id);
            else selectedIds.delete(id);
        });
        updateBulkBar();
    }

    function clearBulkSelection() {
        selectedIds.clear();
        $('.p-row-chk, #chkAllPersonnel').prop('checked', false);
        updateBulkBar();
    }

    function updateBulkBar() {
        $('#bulkSelectedCount').text(selectedIds.size);
        $('#bulkActionBar').toggleClass('d-none', selectedIds.size === 0).toggleClass('d-flex', selectedIds.size > 0);
    }

    function bulkAction(action) {
        const ids = Array.from(selectedIds);
        if (!ids.length) return;
        const payload = { ids, action };
        if (action === 'change_class') {
            const val = prompt('Nhập mã lớp mới:');
            if (!val) return;
            payload.class_code = val;
        } else if (action === 'change_team') {
            const val = prompt('Nhập tên team mới:');
            if (!val) return;
            payload.team = val;
        } else if (action === 'set_rate') {
            const r = prompt('Nhập đơn giá riêng (để trống nếu giữ nguyên):');
            const l = prompt('Nhập số mã/ngày riêng (để trống nếu giữ nguyên):');
            if (r !== null && r !== '') payload.custom_rate = r;
            if (l !== null && l !== '') payload.custom_daily_limit = l;
        } else if (!confirm('Xác nhận thực hiện thao tác hàng loạt này?')) {
            return;
        }

        $.post("{{ route('admin.api.staff_tracking.personnel.bulk') }}", payload, function(res) {
            toastr.success(res.message);
            clearBulkSelection();
            loadPersonnel(currentPage);
        }).fail(xhr => toastr.error(xhr.responseJSON?.message || 'Lỗi thao tác.'));
    }

    function openPersonModal() {
        $('#personForm')[0].reset();
        $('#pId').val('');
        $('#pEmpCode').prop('disabled', false);
        $('#pClassCode').val(currentClass).prop('disabled', Boolean(currentClass));
        $('#personModalTitle').text('Thêm Nhân sự mới');
        $('#personModal').modal('show');
    }

    function editPerson(p) {
        $('#pId').val(p.id);
        $('#pUserName').val(p.user_name);
        $('#pEmpCode').val(p.emp_code).prop('disabled', true);
        $('#pClassCode').val(p.class_code).prop('disabled', false);
        $('#pTeam').val(p.team);
        $('#pPhone').val(p.phone || '');
        $('#pCustomRate').val(p.custom_rate ?? '');
        $('#pCustomLimit').val(p.custom_daily_limit ?? '');
        $('#pBankCode').val(p.bank_code || '');
        $('#pAccountNumber').val(p.account_number || '');
        $('#pAccountName').val(p.account_name || '');
        $('#personModalTitle').text('Sửa Nhân sự: ' + p.user_name);
        $('#personModal').modal('show');
    }

    let phoneLookupTimer = null;
    $('#pPhone').on('input blur', function() {
        clearTimeout(phoneLookupTimer);
        const phone = $(this).val().trim();
        if (!phone) return;
        phoneLookupTimer = setTimeout(() => {
            $.get("{{ route('admin.api.staff_tracking.personnel.bank_by_phone') }}", { phone }, function(res) {
                if (res.data) {
                    if (!$('#pBankCode').val()) $('#pBankCode').val(res.data.bank_code || '');
                    if (!$('#pAccountNumber').val()) $('#pAccountNumber').val(res.data.account_number || '');
                    if (!$('#pAccountName').val()) $('#pAccountName').val(res.data.account_name || '');
                    if (!$('#pCustomRate').val() && res.data.custom_rate !== null) $('#pCustomRate').val(res.data.custom_rate);
                }
            });
        }, 350);
    });

    $('#personForm').on('submit', function(e) {
        e.preventDefault();
        const id = $('#pId').val();
        const payload = {
            user_name: $('#pUserName').val(),
            emp_code: $('#pEmpCode').val(),
            class_code: $('#pClassCode').val(),
            team: $('#pTeam').val(),
            phone: $('#pPhone').val(),
            custom_rate: $('#pCustomRate').val(),
            custom_daily_limit: $('#pCustomLimit').val(),
            bank_code: $('#pBankCode').val(),
            account_number: $('#pAccountNumber').val(),
            account_name: $('#pAccountName').val(),
        };
        $.ajax({
            url: id ? `{{ url('admin/api/staff-tracking/personnel') }}/${id}` : "{{ route('admin.api.staff_tracking.personnel.store') }}",
            type: id ? 'PUT' : 'POST',
            data: payload,
            success: function(res) {
                toastr.success(res.message);
                $('#personModal').modal('hide');
                loadPersonnel(currentPage);
            },
            error: xhr => toastr.error(xhr.responseJSON?.message || 'Lỗi lưu dữ liệu.')
        });
    });

    function deletePerson(id) {
        if (!confirm('Xóa nhân sự này?')) return;
        $.ajax({
            url: `{{ url('admin/api/staff-tracking/personnel') }}/${id}`,
            type: 'DELETE',
            success: res => { toastr.success(res.message); loadPersonnel(currentPage); }
        });
    }

    function deleteClass(cls) {
        if (!confirm(`Xóa toàn bộ nhân sự trong lớp ${cls}?`)) return;
        $.ajax({
            url: "{{ route('admin.api.staff_tracking.personnel.destroy_class') }}",
            type: 'DELETE',
            data: { class_code: cls },
            success: res => { toastr.success(res.message); loadPersonnel(1); }
        });
    }

    async function startImportPersonnel() {
        const file = $('#importFileInput')[0].files[0];
        if (!file) return toastr.warning('Vui lòng chọn file Excel/CSV.');
        const buf = await file.arrayBuffer();
        const wb = XLSX.read(buf, { type: 'array' });
        const rows = XLSX.utils.sheet_to_json(wb.Sheets[wb.SheetNames[0]], { header: 1 });
        if (rows.length < 2) return toastr.warning('File không có dữ liệu.');

        const headerIdx = rows.findIndex(r => r.some(c => String(c || '').toLowerCase().includes('họ tên') || String(c || '').toLowerCase().includes('user_name')));
        const dataRows = rows.slice(headerIdx >= 0 ? headerIdx + 1 : 1).filter(r => r.length >= 4);
        const mapped = dataRows.map(r => {
            const hasPhone = r.length >= 9;
            return {
                user_name: r[0] || '',
                emp_code: r[1] || '',
                class_code: r[2] || '',
                team: r[3] || '',
                phone: hasPhone ? (r[4] || '') : '',
                bank_code: hasPhone ? (r[5] || '') : (r[4] || ''),
                account_number: hasPhone ? (r[6] || '') : (r[5] || ''),
                account_name: hasPhone ? (r[7] || '') : (r[6] || ''),
            };
        });

        $('#importProgressWrap').removeClass('d-none');
        let totalIns = 0, totalUpd = 0, totalSkip = 0;
        const batchSize = 100;
        for (let i = 0; i < mapped.length; i += batchSize) {
            const batch = mapped.slice(i, i + batchSize);
            const res = await $.post("{{ route('admin.api.staff_tracking.personnel.import') }}", { batch });
            totalIns += res.inserted || 0;
            totalUpd += res.updated || 0;
            totalSkip += res.skipped || 0;
            const pct = Math.min(100, Math.round(((i + batch.length) / mapped.length) * 100));
            $('#importProgressBar').css('width', pct + '%').text(pct + '%');
        }
        $('#importResultLog').html(`<div class="text-success">Hoàn tất: Thêm ${totalIns}, Cập nhật ${totalUpd}, Bỏ qua ${totalSkip}.</div>`);
        loadPersonnel(1);
    }

    $(document).ready(() => loadPersonnel(1));
</script>
@endsection
