@extends('admins.layouts.master')

@section('title', 'Tính tiền & Chi trả Hoa hồng')

@section('content')
<div class="container-fluid">
    <div class="row page-titles mx-0 mb-3">
        <div class="col-sm-6 p-md-0">
            <h4 class="mb-0 font-weight-bold text-dark">Tính tiền &amp; Chi trả Hoa hồng</h4>
        </div>
        <div class="col-sm-6 p-md-0 d-flex justify-content-sm-end" style="gap: 8px;">
            <button type="button" class="btn btn-info btn-sm" onclick="recalculatePayouts()">Tính lại tiền</button>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-body py-2 d-flex flex-wrap align-items-center justify-content-between" style="gap: 8px;">
            <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
                <select id="payoutAssignFilter" class="form-control form-control-sm" style="width: 240px;" onchange="loadPayouts()">
                    <option value="">Tất cả nhiệm vụ</option>
                    @foreach($assignments as $a)
                        <option value="{{ $a->id }}">{{ $a->title }} ({{ $a->period_value }})</option>
                    @endforeach
                </select>
                <select id="payoutStatusFilter" class="form-control form-control-sm" style="width: 150px;" onchange="loadPayouts()">
                    <option value="all">Tất cả trạng thái</option>
                    <option value="unpaid" selected>Chưa thanh toán</option>
                    <option value="paid">Đã thanh toán</option>
                </select>
            </div>
            <div class="btn-group btn-group-sm">
                <button type="button" class="btn btn-primary" id="btnGroupPhone" onclick="setPayoutView('phone')">Gộp theo SĐT</button>
                <button type="button" class="btn btn-outline-secondary" id="btnGroupIndividual" onclick="setPayoutView('individual')">Từng tài khoản</button>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body p-0 table-responsive">
            <table class="table table-hover table-sm mb-0">
                <thead id="payoutThead"></thead>
                <tbody id="payoutTbody"></tbody>
            </table>
        </div>
    </div>
</div>

{{-- Modal QR Thanh Toán --}}
<div class="modal fade" id="qrModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title text-white">Quét mã QR thanh toán</h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body text-center" id="qrModalBody"></div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    let payoutViewMode = 'phone';
    let qrPollingTimer = null;
    let activeQrPayoutId = null;

    function setPayoutView(mode) {
        payoutViewMode = mode;
        $('#btnGroupPhone').toggleClass('btn-primary', mode === 'phone').toggleClass('btn-outline-secondary', mode !== 'phone');
        $('#btnGroupIndividual').toggleClass('btn-primary', mode === 'individual').toggleClass('btn-outline-secondary', mode !== 'individual');
        loadPayouts();
    }

    const fmtMoney = (n) => Number(n || 0).toLocaleString('vi-VN') + 'đ';

    function loadPayouts() {
        $.get("{{ route('admin.api.staff_tracking.payouts.list') }}", {
            assignment_id: $('#payoutAssignFilter').val(),
            status: $('#payoutStatusFilter').val()
        }, function(res) {
            if (payoutViewMode === 'phone') {
                $('#payoutThead').html('<tr><th>SĐT / Nhóm nhân sự</th><th>Ngân hàng</th><th class="text-right">Tổng tiền</th><th class="text-right">Đã trả</th><th class="text-right">Còn lại</th><th class="text-center">Trạng thái</th><th class="text-right">Thao tác</th></tr>');
                const html = (res.phone_groups || []).map(g => `
                    <tr>
                        <td><strong>${g.phone || g.emp_codes.join(', ')}</strong><br><small class="text-muted">${g.user_names.join(', ')}</small></td>
                        <td><small>${g.account_number ? `${g.bank_code} - ${g.account_number} (${g.account_name})` : 'Chưa có STK'}</small></td>
                        <td class="text-right">${fmtMoney(g.total_amount)}</td>
                        <td class="text-right text-success">${fmtMoney(g.paid_amount)}</td>
                        <td class="text-right font-weight-bold text-primary">${fmtMoney(g.remaining_amount)}</td>
                        <td class="text-center">${g.status === 'paid' ? '<span class="badge badge-success">Đã trả</span>' : '<span class="badge badge-warning">Chưa trả</span>'}</td>
                        <td class="text-right">
                            ${g.remaining_amount > 0 ? `<button class="btn btn-xs btn-success mr-1" onclick="payPhoneGroup([${g.payout_ids.join(',')}])">Đã chuyển</button>` : ''}
                            ${g.payout_ids.length === 1 && g.remaining_amount > 0 ? `<button class="btn btn-xs btn-primary" onclick="openQrModal(${g.payout_ids[0]})">Quét QR</button>` : ''}
                        </td>
                    </tr>
                `).join('') || '<tr><td colspan="7" class="text-center text-muted py-4">Không có dữ liệu</td></tr>';
                $('#payoutTbody').html(html);
                return;
            }

            $('#payoutThead').html('<tr><th>Nhân sự</th><th>Nhiệm vụ</th><th class="text-center">KPI x Đơn giá</th><th class="text-right">Tổng</th><th class="text-right">Còn lại</th><th class="text-center">Trạng thái</th><th class="text-right">Thao tác</th></tr>');
            const html = (res.data || []).map(p => `
                <tr>
                    <td><strong>${p.user_name}</strong><br><small class="text-muted">${p.emp_code} • ${p.phone || ''}</small></td>
                    <td>${p.assignment_title}<br><small class="text-muted">${p.period_value}</small></td>
                    <td class="text-center">${p.kpi_achieved} x ${fmtMoney(p.payout_rate)}</td>
                    <td class="text-right">${fmtMoney(p.amount)}</td>
                    <td class="text-right font-weight-bold text-primary">${fmtMoney(p.remaining_amount)}</td>
                    <td class="text-center">${p.status === 'paid' ? '<span class="badge badge-success">Đã trả</span>' : '<span class="badge badge-warning">Chưa trả</span>'}</td>
                    <td class="text-right">
                        ${p.remaining_amount > 0 ? `<button class="btn btn-xs btn-success mr-1" onclick="paySingle(${p.id})">Đã chuyển</button>` : ''}
                        ${p.remaining_amount > 0 ? `<button class="btn btn-xs btn-primary" onclick="openQrModal(${p.id})">Quét QR</button>` : ''}
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="7" class="text-center text-muted py-4">Không có dữ liệu</td></tr>';
            $('#payoutTbody').html(html);
        });
    }

    function recalculatePayouts() {
        $.post("{{ route('admin.api.staff_tracking.payouts.recalculate') }}", {
            assignment_id: $('#payoutAssignFilter').val()
        }, res => { toastr.success(res.message); loadPayouts(); });
    }

    function paySingle(id) {
        if (!confirm('Xác nhận đã chuyển khoản khoản này?')) return;
        $.post(`{{ url('admin/api/staff-tracking/payouts') }}/${id}/pay`, {}, res => {
            toastr.success(res.message);
            loadPayouts();
        });
    }

    function payPhoneGroup(ids) {
        if (!confirm('Xác nhận đã chuyển khoản cho nhóm SĐT này?')) return;
        const assignId = $('#payoutAssignFilter').val() || 0;
        $.post(`{{ url('admin/api/staff-tracking/assignments') }}/${assignId}/pay-phone-group`, { payout_ids: ids }, res => {
            toastr.success(res.message);
            loadPayouts();
        });
    }

    function openQrModal(id) {
        activeQrPayoutId = id;
        $.post(`{{ url('admin/api/staff-tracking/payouts') }}/${id}/qr`, {}, function(res) {
            $('#qrModalBody').html(`
                <p class="mb-2">Số tiền: <strong class="text-danger">${fmtMoney(res.amount)}</strong></p>
                <img src="${res.qr_url}" alt="QR Code" style="max-width:260px;" class="img-fluid border rounded p-2 mb-2">
                <div class="small text-muted">Mã đơn: <strong>${res.order_ref}</strong> — Tự động kiểm tra mỗi 3 giây...</div>
            `);
            $('#qrModal').modal('show');
            clearInterval(qrPollingTimer);
            qrPollingTimer = setInterval(() => {
                $.get(`{{ url('admin/api/staff-tracking/payouts') }}/${id}/status`, function(st) {
                    if (st.status === 'paid') {
                        clearInterval(qrPollingTimer);
                        $('#qrModal').modal('hide');
                        toastr.success('Đã nhận thanh toán thành công!');
                        loadPayouts();
                    }
                });
            }, 3000);
        }).fail(xhr => toastr.error(xhr.responseJSON?.message || 'Không thể tạo mã QR.'));
    }

    $('#qrModal').on('hidden.bs.modal', function() {
        clearInterval(qrPollingTimer);
        if (activeQrPayoutId) {
            $.post(`{{ url('admin/api/staff-tracking/payouts') }}/${activeQrPayoutId}/expire-qr`, {});
            activeQrPayoutId = null;
        }
    });

    $(document).ready(loadPayouts);
</script>
@endsection
