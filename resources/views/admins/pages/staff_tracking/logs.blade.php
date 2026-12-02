@extends('admins.layouts.master')
@section('title', 'Nhật ký Traffic Nhân Sự')

@section('content')
<div class="container-fluid">
    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center" style="gap: 10px;">
            <h4 class="card-title mb-0">Nhật ký Traffic Nhân Sự</h4>
            <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
                <input type="text" id="logSearch" class="form-control form-control-sm" style="width: 180px;" placeholder="Tìm tên, mã NV, URL...">
                <input type="date" id="logStart" class="form-control form-control-sm" style="width: 145px;">
                <input type="date" id="logEnd" class="form-control form-control-sm" style="width: 145px;">
                <select id="logValid" class="form-control form-control-sm" style="width: 130px;">
                    <option value="all">Tất cả</option>
                    <option value="1" selected>Hợp lệ</option>
                    <option value="0">Không hợp lệ</option>
                </select>
                <button type="button" class="btn btn-primary btn-sm" onclick="loadLogs(1)">Lọc</button>
                <a href="{{ route('admin.staff_tracking.logs.export_csv') }}" class="btn btn-success btn-sm"><i class="fa fa-download mr-1"></i> Xuất CSV</a>
            </div>
        </div>
        <div class="card-body table-responsive p-0">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>ID</th><th>Nhân sự</th><th>Lớp / Team</th><th>Đường dẫn</th><th>Thời lượng</th><th>Cuộn</th><th>Thiết bị</th><th>Thời gian</th><th class="text-right">Thao tác</th>
                    </tr>
                </thead>
                <tbody id="logsTableBody"><tr><td colspan="9" class="text-center py-4 text-muted">Đang tải...</td></tr></tbody>
            </table>
        </div>
        <div class="card-footer d-flex justify-content-between align-items-center">
            <span id="logsMeta" class="small text-muted"></span>
            <div>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="logsPrevBtn" onclick="loadLogs(currentLogPage - 1)">Trước</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="logsNextBtn" onclick="loadLogs(currentLogPage + 1)">Sau</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="behaviorModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Chi tiết hành vi phiên</h5><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>
            <div class="modal-body" id="behaviorModalBody">Đang tải...</div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
let currentLogPage = 1;
function loadLogs(page = 1) {
    currentLogPage = Math.max(1, page);
    $.get("{{ route('admin.api.staff_tracking.logs') }}", {
        page: currentLogPage,
        staff: $('#logSearch').val(),
        start_date: $('#logStart').val(),
        end_date: $('#logEnd').val(),
        valid: $('#logValid').val()
    }, function(res) {
        if (!res.success) return;
        const rows = (res.data || []).map(r => `
            <tr>
                <td>#${r.id}</td>
                <td><strong>${r.user_name}</strong><br><small class="text-muted">${r.emp_code}</small></td>
                <td>${r.class_code} / ${r.team}</td>
                <td class="text-break" style="max-width: 260px;">${r.page_path}</td>
                <td>${r.duration}s</td>
                <td>${r.max_scroll}%</td>
                <td><small>${r.device_type} • ${r.browser}</small></td>
                <td><small>${(r.created_at || '').replace('T', ' ').slice(0, 19)}</small></td>
                <td class="text-right">
                    <button type="button" class="btn btn-xs btn-outline-info mr-1" onclick="viewBehavior(${r.id})">Hành vi</button>
                    <button type="button" class="btn btn-xs btn-outline-danger" onclick="deleteLog(${r.id})">Xóa</button>
                </td>
            </tr>
        `).join('');
        $('#logsTableBody').html(rows || '<tr><td colspan="9" class="text-center py-4 text-muted">Không có log nào</td></tr>');
        $('#logsMeta').text(`Trang ${res.meta.current_page} / ${res.meta.last_page} (Tổng: ${res.meta.total})`);
        $('#logsPrevBtn').prop('disabled', res.meta.current_page <= 1);
        $('#logsNextBtn').prop('disabled', res.meta.current_page >= res.meta.last_page);
    });
}
function viewBehavior(id) {
    $('#behaviorModalBody').html('Đang tải...');
    $('#behaviorModal').modal('show');
    $.get(`{{ url('admin/api/staff-tracking/logs') }}/${id}/behavior`, function(res) {
        const list = (res.events || []).map(ev => `<li class="list-group-item d-flex justify-content-between"><span><strong>+${ev.offset_seconds}s</strong> — ${ev.event_type}</span><small class="text-muted">${JSON.stringify(ev.event_data || {})}</small></li>`).join('');
        $('#behaviorModalBody').html(`<ul class="list-group">${list || '<li class="list-group-item text-muted">Không có sự kiện chi tiết.</li>'}</ul>`);
    });
}
function deleteLog(id) {
    if (!confirm('Xóa bản ghi log này?')) return;
    $.ajax({ url: `{{ url('admin/api/staff-tracking/logs') }}/${id}`, type: 'DELETE', success: () => { toastr.success('Đã xóa'); loadLogs(currentLogPage); } });
}
$(document).ready(() => loadLogs(1));
</script>
@endsection
