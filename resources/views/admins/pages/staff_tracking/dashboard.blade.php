@extends('admins.layouts.master')
@section('title', 'Dashboard KPI Traffic Nhân Sự')

@section('content')
<div class="container-fluid">
    <div class="row page-titles mx-0 mb-3">
        <div class="col-sm-6 p-md-0">
            <h4 class="text-primary font-weight-bold mb-0">Dashboard KPI Traffic Nhân Sự</h4>
        </div>
        <div class="col-sm-6 p-md-0 d-flex justify-content-sm-end align-items-center" style="gap: 8px;">
            <input type="date" id="kpiStartDate" class="form-control form-control-sm" style="width: 150px;" value="{{ \App\Support\StaffTrackingConfig::now()->subDays(6)->format('Y-m-d') }}">
            <span>→</span>
            <input type="date" id="kpiEndDate" class="form-control form-control-sm" style="width: 150px;" value="{{ \App\Support\StaffTrackingConfig::today() }}">
            <button type="button" class="btn btn-primary btn-sm" onclick="loadKpiStats()"><i class="fa fa-filter mr-1"></i> Lọc</button>
        </div>
    </div>

    <div class="row" id="kpiSummaryCards">
        <div class="col-xl-3 col-sm-6 mb-3">
            <div class="card"><div class="card-body"><div class="text-muted small">Tổng lượt ghi nhận</div><h3 class="mt-1 mb-0 text-dark" id="stTotalLogs">0</h3></div></div>
        </div>
        <div class="col-xl-3 col-sm-6 mb-3">
            <div class="card"><div class="card-body"><div class="text-muted small">Lượt hợp lệ</div><h3 class="mt-1 mb-0 text-success" id="stValidLogs">0</h3></div></div>
        </div>
        <div class="col-xl-3 col-sm-6 mb-3">
            <div class="card"><div class="card-body"><div class="text-muted small">Tỷ lệ hợp lệ</div><h3 class="mt-1 mb-0 text-primary" id="stValidRate">0%</h3></div></div>
        </div>
        <div class="col-xl-3 col-sm-6 mb-3">
            <div class="card"><div class="card-body"><div class="text-muted small">Thời lượng TB</div><h3 class="mt-1 mb-0 text-info" id="stAvgDuration">0s</h3></div></div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-6 mb-4">
            <div class="card h-100">
                <div class="card-header"><h5 class="card-title mb-0">Top Nhân sự chạy Traffic</h5></div>
                <div class="card-body table-responsive p-0">
                    <table class="table table-hover mb-0">
                        <thead><tr><th>Mã NV</th><th>Họ tên</th><th>Lớp / Team</th><th class="text-right">Lượt hợp lệ</th></tr></thead>
                        <tbody id="topStaffBody"><tr><td colspan="4" class="text-center py-4 text-muted">Đang tải...</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-6 mb-4">
            <div class="card h-100">
                <div class="card-header"><h5 class="card-title mb-0">Top Trang đích được chạy</h5></div>
                <div class="card-body table-responsive p-0">
                    <table class="table table-hover mb-0">
                        <thead><tr><th>Đường dẫn</th><th class="text-right">Lượt hợp lệ</th></tr></thead>
                        <tbody id="topPagesBody"><tr><td colspan="2" class="text-center py-4 text-muted">Đang tải...</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-4 mb-4">
            <div class="card h-100">
                <div class="card-header"><h5 class="card-title mb-0">Top Lớp</h5></div>
                <div class="card-body" id="topClassesBox">Đang tải...</div>
            </div>
        </div>
        <div class="col-lg-4 mb-4">
            <div class="card h-100">
                <div class="card-header"><h5 class="card-title mb-0">Top Team</h5></div>
                <div class="card-body" id="topTeamsBox">Đang tải...</div>
            </div>
        </div>
        <div class="col-lg-4 mb-4">
            <div class="card h-100">
                <div class="card-header"><h5 class="card-title mb-0">Thiết bị &amp; Trình duyệt</h5></div>
                <div class="card-body" id="deviceBrowserBox">Đang tải...</div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
function loadKpiStats() {
    $.get("{{ route('admin.api.staff_tracking.kpi') }}", {
        start_date: $('#kpiStartDate').val(),
        end_date: $('#kpiEndDate').val()
    }, function(res) {
        if (!res.success) return;
        const d = res.data;
        $('#stTotalLogs').text(d.summary.total_logs);
        $('#stValidLogs').text(d.summary.valid_logs);
        $('#stValidRate').text(d.summary.valid_rate + '%');
        $('#stAvgDuration').text(d.summary.avg_duration + 's');

        $('#topStaffBody').html((d.top_staff || []).map(r => `<tr><td><strong>${r.emp_code}</strong></td><td>${r.user_name}</td><td>${r.class_code} / ${r.team}</td><td class="text-right font-weight-bold text-primary">${r.total}</td></tr>`).join('') || '<tr><td colspan="4" class="text-center py-3 text-muted">Chưa có dữ liệu</td></tr>');
        $('#topPagesBody').html((d.top_pages || []).map(r => `<tr><td class="text-break">${r.page_path}</td><td class="text-right font-weight-bold">${r.total}</td></tr>`).join('') || '<tr><td colspan="2" class="text-center py-3 text-muted">Chưa có dữ liệu</td></tr>');
        $('#topClassesBox').html((d.top_classes || []).map(r => `<div class="d-flex justify-content-between py-1 border-bottom"><span>${r.class_code}</span><strong>${r.total}</strong></div>`).join('') || '<span class="text-muted">Chưa có dữ liệu</span>');
        $('#topTeamsBox').html((d.top_teams || []).map(r => `<div class="d-flex justify-content-between py-1 border-bottom"><span>${r.team}</span><strong>${r.total}</strong></div>`).join('') || '<span class="text-muted">Chưa có dữ liệu</span>');

        const devHtml = Object.entries(d.devices || {}).map(([k, v]) => `<span class="badge badge-info mr-1">${k}: ${v}</span>`).join(' ');
        const brHtml = Object.entries(d.browsers || {}).map(([k, v]) => `<span class="badge badge-secondary mr-1">${k}: ${v}</span>`).join(' ');
        $('#deviceBrowserBox').html(`<div class="mb-2"><strong>Thiết bị:</strong><br>${devHtml || 'N/A'}</div><div><strong>Trình duyệt:</strong><br>${brHtml || 'N/A'}</div>`);
    });
}
$(document).ready(loadKpiStats);
</script>
@endsection
