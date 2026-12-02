@extends('admins.layouts.master')

@section('title', 'Phân công KPI Traffic')

@section('content')
<div class="container-fluid">
    <div class="row page-titles mx-0 mb-3">
        <div class="col-sm-6 p-md-0">
            <h4 class="mb-0 font-weight-bold text-dark">Phân công KPI &amp; Báo cáo Tuần</h4>
        </div>
        <div class="col-sm-6 p-md-0 d-flex justify-content-sm-end" style="gap: 8px;">
            <button type="button" class="btn btn-outline-info btn-sm" onclick="syncAllData()">Đồng bộ dữ liệu</button>
            <button type="button" class="btn btn-primary btn-sm" onclick="openAssignModal()">+ Giao nhiệm vụ mới</button>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-body py-2 d-flex flex-wrap align-items-center justify-content-between" style="gap: 8px;">
            <div class="d-flex align-items-center" style="gap: 8px;">
                <select id="assignStatusFilter" class="form-control form-control-sm" style="width: 160px;" onchange="loadAssignments()">
                    <option value="active" selected>Đang chạy</option>
                    <option value="paused">Tạm dừng</option>
                    <option value="ended">Đã kết thúc</option>
                    <option value="all">Tất cả</option>
                </select>
                <input type="text" id="assignSearchInput" class="form-control form-control-sm" style="width: 220px;" placeholder="Tìm tên nhiệm vụ...">
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="loadAssignments()">Làm mới</button>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body p-0 table-responsive">
            <table class="table table-hover table-sm mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Tên nhiệm vụ</th>
                        <th>Chu kỳ</th>
                        <th>Đối tượng</th>
                        <th>Chế độ SP</th>
                        <th class="text-center">Chỉ tiêu / Ngày</th>
                        <th class="text-center">Trạng thái</th>
                        <th class="text-right">Hành động</th>
                    </tr>
                </thead>
                <tbody id="assignTbody"></tbody>
            </table>
        </div>
    </div>
</div>

{{-- Modal Giao / Sửa Nhiệm vụ --}}
<div class="modal fade" id="assignModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title text-white" id="assignModalTitle">Giao nhiệm vụ KPI mới</h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <form id="assignForm">
                <input type="hidden" id="aId">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 form-group"><label>Tên nhiệm vụ *</label><input type="text" class="form-control" id="aTitle" required></div>
                        <div class="col-md-3 form-group">
                            <label>Chu kỳ *</label>
                            <select class="form-control" id="aPeriodType">
                                <option value="month">Tháng</option>
                                <option value="week">Tuần</option>
                                <option value="day">Ngày</option>
                                <option value="year">Năm</option>
                            </select>
                        </div>
                        <div class="col-md-3 form-group"><label>Giá trị chu kỳ *</label><input type="text" class="form-control" id="aPeriodValue" value="{{ date('Y-m') }}" required></div>

                        <div class="col-md-4 form-group">
                            <label>Phạm vi giao</label>
                            <select class="form-control" id="aScope" onchange="toggleTargetBox()">
                                <option value="specific">Chỉ định nhóm / NV</option>
                                <option value="general">Toàn bộ nhân sự</option>
                            </select>
                        </div>
                        <div class="col-md-4 form-group target-box">
                            <label>Loại đối tượng</label>
                            <select class="form-control" id="aTargetType">
                                <option value="team">Team</option>
                                <option value="class_code">Mã lớp</option>
                                <option value="emp_code">Mã NV</option>
                            </select>
                        </div>
                        <div class="col-md-4 form-group target-box"><label>Giá trị (cách dấu phẩy)</label><input type="text" class="form-control" id="aTargetValue" placeholder="VD: Team A, Team B"></div>

                        <div class="col-md-4 form-group">
                            <label>Chế độ sản phẩm</label>
                            <select class="form-control" id="aProductSelection" onchange="toggleProductBoxes()">
                                <option value="all">Tất cả sản phẩm</option>
                                <option value="category">Theo danh mục</option>
                                <option value="custom">Chọn mã sản phẩm cụ thể</option>
                                <option value="random_all">Xoay vòng tất cả SP</option>
                                <option value="random_category">Xoay vòng theo danh mục</option>
                                <option value="random_custom">Xoay vòng mã cụ thể</option>
                            </select>
                        </div>
                        <div class="col-md-3 form-group"><label>Chỉ tiêu tổng KPI *</label><input type="number" class="form-control" id="aKpiTarget" value="100" min="1" required></div>
                        <div class="col-md-3 form-group"><label>Số mã / ngày *</label><input type="number" class="form-control" id="aDailyLimit" value="10" min="1" max="100" required></div>
                        <div class="col-md-2 form-group"><label>Đơn giá (đ)</label><input type="number" class="form-control" id="aPayoutRate" min="0" placeholder="Mặc định"></div>
                    </div>

                    <div id="aCategoryBox" class="form-group d-none">
                        <label>Chọn danh mục</label>
                        <select id="aCategoryIds" class="form-control" multiple>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div id="aCustomProductBox" class="form-group d-none">
                        <label>Tìm / Dán hàng loạt mã sản phẩm (tối đa 100 mã)</label>
                        <input type="text" id="aProductSearchInput" class="form-control form-control-sm mb-2" placeholder="Nhập hoặc dán nhiều mã SKU cách nhau bởi dấu phẩy, xuống dòng...">
                        <div id="aProductDropdown" class="border rounded bg-white p-1 mb-2 d-none" style="max-height:180px;overflow-y:auto;"></div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <small class="text-muted">Đã chọn: <strong id="aSelectedProdCount">0</strong> sản phẩm</small>
                            <button type="button" class="btn btn-xs btn-outline-danger" onclick="clearAllSelectedProducts()">Bỏ chọn tất cả</button>
                        </div>
                        <div id="aSelectedProdTags" class="d-flex flex-wrap border rounded p-2 bg-light" style="gap: 6px; min-height: 44px;"></div>
                    </div>

                    <div class="d-flex flex-wrap" style="gap: 16px;">
                        <div class="form-check"><input type="checkbox" class="form-check-input" id="aAllowSunday"><label class="form-check-label" for="aAllowSunday">Cho phép chạy Chủ nhật</label></div>
                        <div class="form-check"><input type="checkbox" class="form-check-input" id="aAllowHoliday"><label class="form-check-label" for="aAllowHoliday">Cho phép chạy Ngày lễ</label></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Đóng</button>
                    <button type="submit" class="btn btn-primary btn-sm">Lưu nhiệm vụ</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal Chi tiết Tiến độ & Duyệt ngày --}}
<div class="modal fade" id="assignDetailModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title text-white" id="assignDetailTitle">Chi tiết KPI &amp; Tiến độ</h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body table-responsive" id="assignDetailBody"></div>
        </div>
    </div>
</div>

{{-- Modal Báo cáo Tuần & Xuất Ảnh PNG 16:9 --}}
<div class="modal fade" id="weeklyReportModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title text-white">Báo cáo Tiến độ Tuần</h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body" id="weeklyReportBody"></div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    let selectedProducts = new Map(); // id => label
    let prodSearchTimer = null;
    let currentDetailAssignId = null;

    function toggleTargetBox() {
        $('.target-box').toggleClass('d-none', $('#aScope').val() === 'general');
    }

    function toggleProductBoxes() {
        const sel = $('#aProductSelection').val();
        $('#aCategoryBox').toggleClass('d-none', sel !== 'category' && sel !== 'random_category');
        $('#aCustomProductBox').toggleClass('d-none', sel !== 'custom' && sel !== 'random_custom');
    }

    function renderSelectedProductTags() {
        $('#aSelectedProdCount').text(selectedProducts.size);
        let html = '';
        selectedProducts.forEach((label, id) => {
            html += `<span class="badge badge-primary d-inline-flex align-items-center" style="gap:6px;padding:6px 8px;">${label} <a href="javascript:void(0)" class="text-white font-weight-bold" onclick="removeSelectedProduct('${id}')">&times;</a></span>`;
        });
        $('#aSelectedProdTags').html(html || '<span class="text-muted small">Chưa chọn sản phẩm nào</span>');
    }

    function removeSelectedProduct(id) {
        selectedProducts.delete(String(id));
        renderSelectedProductTags();
    }

    function clearAllSelectedProducts() {
        if (!selectedProducts.size || !confirm('Bỏ chọn tất cả sản phẩm đã chọn?')) return;
        selectedProducts.clear();
        renderSelectedProductTags();
    }

    $('#aProductSearchInput').on('input', function() {
        clearTimeout(prodSearchTimer);
        const q = $(this).val().trim();
        if (!q) { $('#aProductDropdown').addClass('d-none').empty(); return; }
        prodSearchTimer = setTimeout(() => {
            $.get("{{ route('admin.api.staff_tracking.products.search') }}", { q }, function(items) {
                const filtered = (items || []).filter(it => !selectedProducts.has(String(it.value)));
                const html = filtered.map(it => `<div class="p-2 border-bottom small" style="cursor:pointer;" onclick="pickProduct('${it.value}', '${it.text.replace(/'/g, "\\'")}', this)">${it.text}</div>`).join('');
                $('#aProductDropdown').html(html || '<div class="p-2 small text-muted">Không tìm thấy mã khớp</div>').removeClass('d-none');
            });
        }, 300);
    });

    function pickProduct(id, text, el) {
        selectedProducts.set(String(id), text);
        $(el).remove();
        renderSelectedProductTags();
    }

    function loadAssignments() {
        $.get("{{ route('admin.api.staff_tracking.assignments.list') }}", {
            status: $('#assignStatusFilter').val(),
            search: $('#assignSearchInput').val()
        }, function(res) {
            const rows = (res.data || []).map(a => {
                const isEnded = a.status === 'ended';
                const badge = a.status === 'active' ? '<span class="badge badge-success">Đang chạy</span>' : (a.status === 'paused' ? '<span class="badge badge-warning">Tạm dừng</span>' : '<span class="badge badge-secondary">Đã kết thúc (Khóa)</span>');
                return `
                    <tr>
                        <td>#${a.id}</td>
                        <td><strong>${a.title}</strong><br><small class="text-muted">${a.start_date} → ${a.end_date}</small></td>
                        <td>${a.period_type} (${a.period_value})</td>
                        <td>${a.assign_scope === 'general' ? 'Toàn bộ' : `${a.target_type}: ${a.target_value || ''}`}</td>
                        <td><span class="badge badge-light border">${a.product_selection}</span></td>
                        <td class="text-center">${a.kpi_target} / ${a.daily_links_limit} mã/ngày</td>
                        <td class="text-center">${badge}</td>
                        <td class="text-right">
                            <button class="btn btn-xs btn-outline-primary mr-1" onclick="openDetailModal(${a.id})">Chi tiết</button>
                            <button class="btn btn-xs btn-outline-info mr-1" onclick="openWeeklyReport(${a.id})">Báo cáo tuần</button>
                            ${!isEnded ? `<button class="btn btn-xs btn-outline-warning mr-1" onclick='editAssignment(${JSON.stringify(a)})'>Sửa</button>` : ''}
                            ${!isEnded ? `<button class="btn btn-xs btn-outline-secondary mr-1" onclick="setAssignStatus(${a.id}, '${a.status === 'active' ? 'paused' : 'active'}')">${a.status === 'active' ? 'Tạm dừng' : 'Kích hoạt'}</button>` : ''}
                            ${!isEnded ? `<button class="btn btn-xs btn-outline-danger" onclick="deleteAssignment(${a.id})">Xóa</button>` : ''}
                        </td>
                    </tr>
                `;
            }).join('') || '<tr><td colspan="8" class="text-center text-muted py-4">Chưa có nhiệm vụ nào</td></tr>';
            $('#assignTbody').html(rows);
        });
    }

    function openAssignModal() {
        $('#assignForm')[0].reset();
        $('#aId').val('');
        selectedProducts.clear();
        renderSelectedProductTags();
        toggleTargetBox();
        toggleProductBoxes();
        $('#assignModalTitle').text('Giao nhiệm vụ KPI mới');
        $('#assignModal').modal('show');
    }

    function editAssignment(a) {
        $('#aId').val(a.id);
        $('#aTitle').val(a.title);
        $('#aPeriodType').val(a.period_type);
        $('#aPeriodValue').val(a.period_value);
        $('#aScope').val(a.assign_scope);
        $('#aTargetType').val(a.target_type || 'team');
        $('#aTargetValue').val(a.target_value || '');
        $('#aProductSelection').val(a.product_selection);
        $('#aKpiTarget').val(a.kpi_target);
        $('#aDailyLimit').val(a.daily_links_limit);
        $('#aPayoutRate').val(a.payout_rate ?? '');
        $('#aAllowSunday').prop('checked', Boolean(a.allow_sunday));
        $('#aAllowHoliday').prop('checked', Boolean(a.allow_holiday));
        $('#aCategoryIds').val((a.category_ids || '').split(',').filter(Boolean));
        selectedProducts.clear();
        if (a.product_ids) {
            $.get("{{ route('admin.api.staff_tracking.products.search') }}", { ids: a.product_ids }, items => {
                (items || []).forEach(it => selectedProducts.set(String(it.value), it.text));
                renderSelectedProductTags();
            });
        } else {
            renderSelectedProductTags();
        }
        toggleTargetBox();
        toggleProductBoxes();
        $('#assignModalTitle').text('Chỉnh sửa nhiệm vụ #' + a.id);
        $('#assignModal').modal('show');
    }

    $('#assignForm').on('submit', function(e) {
        e.preventDefault();
        const id = $('#aId').val();
        const payload = {
            title: $('#aTitle').val(),
            period_type: $('#aPeriodType').val(),
            period_value: $('#aPeriodValue').val(),
            assign_scope: $('#aScope').val(),
            target_type: $('#aTargetType').val(),
            target_value: $('#aTargetValue').val(),
            product_selection: $('#aProductSelection').val(),
            kpi_target: $('#aKpiTarget').val(),
            daily_links_limit: $('#aDailyLimit').val(),
            payout_rate: $('#aPayoutRate').val(),
            category_ids: $('#aCategoryIds').val() || [],
            product_ids: Array.from(selectedProducts.keys()),
            allow_sunday: $('#aAllowSunday').is(':checked') ? 1 : 0,
            allow_holiday: $('#aAllowHoliday').is(':checked') ? 1 : 0,
        };
        $.ajax({
            url: id ? `{{ url('admin/api/staff-tracking/assignments') }}/${id}` : "{{ route('admin.api.staff_tracking.assignments.store') }}",
            type: id ? 'PUT' : 'POST',
            data: payload,
            success: res => { toastr.success(res.message); $('#assignModal').modal('hide'); loadAssignments(); },
            error: xhr => toastr.error(xhr.responseJSON?.message || 'Lỗi lưu nhiệm vụ.')
        });
    });

    function setAssignStatus(id, status) {
        $.ajax({
            url: `{{ url('admin/api/staff-tracking/assignments') }}/${id}`,
            type: 'PUT',
            data: { status_only: 1, status },
            success: res => { toastr.success(res.message); loadAssignments(); }
        });
    }

    function deleteAssignment(id) {
        if (!confirm('Xóa nhiệm vụ này?')) return;
        $.ajax({
            url: `{{ url('admin/api/staff-tracking/assignments') }}/${id}`,
            type: 'DELETE',
            success: res => { toastr.success(res.message); loadAssignments(); },
            error: xhr => toastr.error(xhr.responseJSON?.message || 'Không thể xóa.')
        });
    }

    function openDetailModal(id) {
        currentDetailAssignId = id;
        $.get(`{{ url('admin/api/staff-tracking/assignments') }}/${id}/details`, function(res) {
            const today = res.today;
            $('#assignDetailTitle').text(`Chi tiết tiến độ: ${res.assignment.title} (Hôm nay: ${today})`);
            const rows = (res.staff || []).map(s => `
                <tr>
                    <td><strong>${s.user_name}</strong><br><small class="text-muted">${s.emp_code} • ${s.team}</small></td>
                    <td class="text-center"><input type="number" class="form-control form-control-sm text-center mx-auto" style="width:70px" value="${s.daily_limit}" onchange="saveStaffSetting(${id}, '${s.emp_code}', 'daily_limit', this.value)"></td>
                    <td class="text-center"><input type="number" class="form-control form-control-sm text-center mx-auto" style="width:90px" value="${s.payout_rate}" onchange="saveStaffSetting(${id}, '${s.emp_code}', 'payout_rate', this.value)"></td>
                    <td class="text-center">${s.today_credited}/${s.daily_limit} ${s.today_is_done ? '<span class="badge badge-success">Đạt</span>' : '<span class="badge badge-warning">Chưa</span>'}</td>
                    <td class="text-center"><strong>${s.total_achieved}</strong> <small class="text-muted">(Thực: ${s.total_actual}, Bù: ${s.manual_bonus})</small></td>
                    <td class="text-right">
                        <button class="btn btn-xs ${s.today_is_manual ? 'btn-success' : 'btn-outline-primary'}" onclick="toggleManualDay(${id}, '${s.emp_code}', '${today}')">
                            ${s.today_is_manual ? '✅ Đã duyệt hôm nay' : '⚡ Duyệt hôm nay'}
                        </button>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="6" class="text-center text-muted py-4">Không có nhân sự</td></tr>';

            $('#assignDetailBody').html(`
                <div class="mb-2 d-flex justify-content-end" style="gap:8px;">
                    <button class="btn btn-xs btn-outline-warning" onclick="resetRR(${id})">Reset Round-Robin</button>
                    <a class="btn btn-xs btn-success" href="{{ url('admin/staff-tracking/assignments') }}/${id}/export-csv">Xuất Excel/CSV</a>
                </div>
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Nhân sự</th><th class="text-center">Mã/ngày</th><th class="text-center">Đơn giá</th><th class="text-center">Hôm nay</th><th class="text-center">Tổng KPI</th><th class="text-right">Duyệt ngày</th></tr></thead>
                    <tbody>${rows}</tbody>
                </table>
            `);
            $('#assignDetailModal').modal('show');
        });
    }

    function saveStaffSetting(id, empCode, field, value) {
        const data = { emp_code: empCode };
        data[field] = value;
        $.post(`{{ url('admin/api/staff-tracking/assignments') }}/${id}/staff-setting`, data, res => toastr.success(res.message));
    }

    function toggleManualDay(id, empCode, dateStr) {
        if (!confirm(`Xác nhận thay đổi trạng thái duyệt thủ công ngày ${dateStr} cho ${empCode}?`)) return;
        $.post(`{{ url('admin/api/staff-tracking/assignments') }}/${id}/staff/${encodeURIComponent(empCode)}/toggle-manual-day`, { date: dateStr }, function(res) {
            toastr.success(res.message);
            openDetailModal(id);
        });
    }

    function resetRR(id) {
        if (!confirm('Reset con trỏ chia link xoay vòng về 0 cho hôm nay?')) return;
        $.post(`{{ url('admin/api/staff-tracking/assignments') }}/${id}/round-robin-reset`, {}, res => toastr.success(res.message));
    }

    function openWeeklyReport(id) {
        $.get(`{{ url('admin/api/staff-tracking/assignments') }}/${id}/export-data`, function(res) {
            const d = res.data;
            const weekTh = (d.weeks || []).map(w => `<th class="text-center">${w.label}</th>`).join('');
            const bodyRows = (d.rows || []).map(r => {
                const wCells = (r.weeks || []).map(w => `<td class="text-center">${w.completed_days}d / ${w.traffic}L ${w.passed ? '<span class="badge badge-success">Đạt</span>' : '<span class="badge badge-light">Chưa</span>'}</td>`).join('');
                return `<tr><td><strong>${r.user_name}</strong> (${r.emp_code})</td>${wCells}<td class="text-center font-weight-bold">${r.total_achieved}</td></tr>`;
            }).join('');

            $('#weeklyReportBody').html(`
                <div class="mb-2 d-flex justify-content-between align-items-center">
                    <strong>${d.assignment.title} (${d.start_date} → ${d.end_date})</strong>
                    <div style="gap:6px" class="d-flex">
                        <button class="btn btn-xs btn-primary" onclick="downloadWeeklyPng('${d.assignment.title.replace(/'/g, '')}', ${id})">Tải ảnh PNG 16:9</button>
                        <a class="btn btn-xs btn-success" href="{{ url('admin/staff-tracking/assignments') }}/${id}/export-csv">Xuất CSV</a>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm"><thead><tr><th>Nhân sự</th>${weekTh}<th class="text-center">Tổng KPI</th></tr></thead><tbody>${bodyRows}</tbody></table>
                </div>
            `);
            $('#weeklyReportModal').modal('show');
        });
    }

    function downloadWeeklyPng(title, id) {
        const canvas = document.createElement('canvas');
        canvas.width = 1280;
        canvas.height = 720;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, 1280, 720);
        ctx.fillStyle = '#1e73be';
        ctx.fillRect(0, 0, 1280, 72);
        ctx.fillStyle = '#ffffff';
        ctx.font = 'bold 26px Arial';
        ctx.fillText('BÁO CÁO TIẾN ĐỘ TUẦN: ' + title, 32, 46);
        ctx.fillStyle = '#1e293b';
        ctx.font = '18px Arial';
        let y = 120;
        $('#weeklyReportBody table tbody tr').slice(0, 16).each(function() {
            const text = $(this).find('td').map((i, td) => $(td).text().trim()).get().join('   |   ');
            ctx.fillText(text.slice(0, 120), 32, y);
            y += 34;
        });
        const a = document.createElement('a');
        a.href = canvas.toDataURL('image/png');
        a.download = `bao-cao-tuan-${id}.png`;
        a.click();
    }

    function syncAllData() {
        if (!confirm('Đồng bộ và dọn dẹp dữ liệu thừa giữa Nhân sự - Phân công - Hoa hồng?')) return;
        $.post("{{ route('admin.api.staff_tracking.assignments.sync') }}", {}, res => {
            toastr.success(res.message);
            loadAssignments();
        });
    }

    $(document).ready(loadAssignments);
</script>
@endsection
