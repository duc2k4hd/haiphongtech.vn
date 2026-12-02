<?php

namespace App\Http\Controllers\Admins\StaffTracking;

use App\Http\Controllers\Controller;
use App\Services\StaffTracking\PaymentGatewayService;
use App\Support\StaffTrackingConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function __construct(
        private readonly PaymentGatewayService $gatewayService
    ) {
    }

    public function index()
    {
        $config = StaffTrackingConfig::all();
        return view('admins.pages.staff_tracking.settings', compact('config'));
    }

    public function apiGet(): JsonResponse
    {
        return response()->json(['success' => true, 'data' => StaffTrackingConfig::all()]);
    }

    public function apiSave(Request $request): JsonResponse
    {
        $request->validate([
            'st_onsite_threshold'    => 'required|integer|min:1|max:3600',
            'st_scroll_threshold'    => 'required|integer|min:1|max:100',
            'st_rate_limit'          => 'required|integer|min:0|max:3600',
            'st_toast_duration'      => 'required|integer|min:1|max:60',
            'st_scroll_idle_timeout' => 'required|integer|min:3|max:600',
            'st_payout_per_kpi'      => 'required|numeric|min:0',
            'st_gear_password'       => 'required|string|max:100',
            'st_qr_duration'         => 'required|integer|min:1|max:1440',
        ]);

        $allowedKeys = array_keys(StaffTrackingConfig::DEFAULTS);
        $toSave = [];
        foreach ($allowedKeys as $key) {
            if ($request->has($key)) {
                $toSave[$key] = $request->input($key);
            }
        }
        $toSave['st_scroll_idle_enabled'] = $request->boolean('st_scroll_idle_enabled') ? 1 : 0;
        $toSave['st_require_confirm']     = $request->boolean('st_require_confirm') ? 1 : 0;
        $toSave['st_show_messages']       = $request->boolean('st_show_messages') ? 1 : 0;

        StaffTrackingConfig::setMany($toSave);

        return response()->json(['success' => true, 'message' => 'Đã lưu cấu hình Traffic Nhân sự!']);
    }

    public function apiTestConnection(string $gateway): JsonResponse
    {
        $res = $this->gatewayService->testConnection($gateway);
        return response()->json($res, $res['success'] ? 200 : 400);
    }
}
