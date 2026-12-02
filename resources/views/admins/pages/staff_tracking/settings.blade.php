@extends('admins.layouts.master')

@section('title', 'Cài đặt hệ thống Traffic Nhân sự')

@section('content')
<div class="container-fluid">
    <div class="row page-titles mx-0 mb-3">
        <div class="col-sm-6 p-md-0">
            <h4 class="mb-0 font-weight-bold text-dark">Cài đặt hệ thống Traffic &amp; KPI</h4>
        </div>
    </div>

    <form id="stSettingsForm">
        <div class="row">
            <div class="col-lg-6 mb-4">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-header bg-white"><h5 class="mb-0 font-weight-bold">1. Quy tắc đo lường &amp; Chống gian lận</h5></div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6 form-group"><label>Thời gian onsite tối thiểu (giây)</label><input type="number" class="form-control" name="st_onsite_threshold" value="{{ $config['st_onsite_threshold'] }}" min="1" required></div>
                            <div class="col-md-6 form-group"><label>Độ sâu cuộn tối thiểu (%)</label><input type="number" class="form-control" name="st_scroll_threshold" value="{{ $config['st_scroll_threshold'] }}" min="1" max="100" required></div>
                            <div class="col-md-6 form-group"><label>Rate limit giữa 2 lượt (giây)</label><input type="number" class="form-control" name="st_rate_limit" value="{{ $config['st_rate_limit'] }}" min="0" required></div>
                            <div class="col-md-6 form-group"><label>Thời gian hiện Toast (giây)</label><input type="number" class="form-control" name="st_toast_duration" value="{{ $config['st_toast_duration'] }}" min="1" max="60" required></div>
                            <div class="col-md-6 form-group"><label>Ngừng cuộn quá hạn (giây)</label><input type="number" class="form-control" name="st_scroll_idle_timeout" value="{{ $config['st_scroll_idle_timeout'] }}" min="3" required></div>
                            <div class="col-md-6 form-group"><label>Đơn giá chung mặc định (đ/KPI)</label><input type="number" class="form-control" name="st_payout_per_kpi" value="{{ $config['st_payout_per_kpi'] }}" min="0" required></div>
                            <div class="col-md-6 form-group"><label>Mật khẩu mở Popup bánh răng</label><input type="text" class="form-control" name="st_gear_password" value="{{ $config['st_gear_password'] }}" required></div>
                            <div class="col-md-6 form-group"><label>Admin được phép (email/ID, cách dấu phẩy)</label><input type="text" class="form-control" name="st_allowed_admins" value="{{ $config['st_allowed_admins'] }}" placeholder="Để trống = tất cả Admin"></div>
                        </div>
                        <div class="d-flex flex-wrap" style="gap: 16px;">
                            <div class="form-check"><input type="checkbox" class="form-check-input" id="chkIdle" name="st_scroll_idle_enabled" value="1" {{ (int)$config['st_scroll_idle_enabled'] === 1 ? 'checked' : '' }}><label class="form-check-label" for="chkIdle">Tạm dừng đếm khi ngừng cuộn</label></div>
                            <div class="form-check"><input type="checkbox" class="form-check-input" id="chkConfirm" name="st_require_confirm" value="1" {{ (int)$config['st_require_confirm'] === 1 ? 'checked' : '' }}><label class="form-check-label" for="chkConfirm">Bắt buộc bấm nút xác nhận</label></div>
                            <div class="form-check"><input type="checkbox" class="form-check-input" id="chkMsg" name="st_show_messages" value="1" {{ (int)$config['st_show_messages'] === 1 ? 'checked' : '' }}><label class="form-check-label" for="chkMsg">Hiện thông báo Toast</label></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6 mb-4">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-header bg-white"><h5 class="mb-0 font-weight-bold">2. Cổng thanh toán &amp; QR</h5></div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6 form-group">
                                <label>Cổng mặc định</label>
                                <select class="form-control" name="st_active_gateway">
                                    <option value="vietqr" {{ $config['st_active_gateway'] === 'vietqr' ? 'selected' : '' }}>VietQR (Tĩnh)</option>
                                    <option value="sepay" {{ $config['st_active_gateway'] === 'sepay' ? 'selected' : '' }}>SePay (BIDV VA)</option>
                                    <option value="momo" {{ $config['st_active_gateway'] === 'momo' ? 'selected' : '' }}>MoMo</option>
                                    <option value="vnpay" {{ $config['st_active_gateway'] === 'vnpay' ? 'selected' : '' }}>VNPAY</option>
                                </select>
                            </div>
                            <div class="col-md-6 form-group"><label>Thời hạn mã QR (phút)</label><input type="number" class="form-control" name="st_qr_duration" value="{{ $config['st_qr_duration'] }}" min="1" required></div>
                            <div class="col-md-6 form-group"><label>SePay API Token</label><input type="password" class="form-control" name="st_sepay_api_token" value="{{ $config['st_sepay_api_token'] }}"></div>
                            <div class="col-md-6 form-group"><label>SePay Webhook Secret</label><input type="password" class="form-control" name="st_sepay_webhook_secret" value="{{ $config['st_sepay_webhook_secret'] }}"></div>
                            <div class="col-md-6 form-group"><label>MoMo Partner Code</label><input type="text" class="form-control" name="st_momo_partner_code" value="{{ $config['st_momo_partner_code'] }}"></div>
                            <div class="col-md-6 form-group"><label>MoMo Secret Key</label><input type="password" class="form-control" name="st_momo_secret_key" value="{{ $config['st_momo_secret_key'] }}"></div>
                            <div class="col-md-6 form-group"><label>VNPAY TMN Code</label><input type="text" class="form-control" name="st_vnpay_tmn_code" value="{{ $config['st_vnpay_tmn_code'] }}"></div>
                            <div class="col-md-6 form-group"><label>VNPAY Hash Secret</label><input type="password" class="form-control" name="st_vnpay_hash_secret" value="{{ $config['st_vnpay_hash_secret'] }}"></div>
                        </div>
                        <div class="d-flex flex-wrap mt-2" style="gap: 8px;">
                            <button type="button" class="btn btn-xs btn-outline-info" onclick="testGateway('sepay')">Test SePay</button>
                            <button type="button" class="btn btn-xs btn-outline-info" onclick="testGateway('momo')">Test MoMo</button>
                            <button type="button" class="btn btn-xs btn-outline-info" onclick="testGateway('vnpay')">Test VNPAY</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white"><h5 class="mb-0 font-weight-bold">3. Mẫu thông báo Frontend (16 thông báo)</h5></div>
            <div class="card-body">
                <div class="row">
                    @foreach($config as $k => $v)
                        @if(str_starts_with($k, 'st_msg_'))
                            <div class="col-md-6 form-group">
                                <label class="small font-weight-bold">{{ $k }}</label>
                                <input type="text" class="form-control form-control-sm" name="{{ $k }}" value="{{ $v }}">
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
            <div class="card-footer bg-white text-right">
                <button type="submit" class="btn btn-primary px-4">Lưu tất cả cài đặt</button>
            </div>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script>
    $('#stSettingsForm').on('submit', function(e) {
        e.preventDefault();
        $.post("{{ route('admin.api.staff_tracking.settings.save') }}", $(this).serialize(), function(res) {
            toastr.success(res.message);
        }).fail(xhr => toastr.error(xhr.responseJSON?.message || 'Lỗi lưu cài đặt.'));
    });

    function testGateway(gw) {
        $.post(`{{ url('admin/api/staff-tracking/settings/test') }}/${gw}`, {}, function(res) {
            toastr.success(res.message);
        }).fail(xhr => toastr.error(xhr.responseJSON?.message || 'Kết nối thất bại.'));
    }
</script>
@endsection
