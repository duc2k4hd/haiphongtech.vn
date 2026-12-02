<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StaffTracking\StaffPersonnel;
use App\Services\StaffTracking\TrackingIngestionService;
use App\Services\StaffTracking\TrafficValidatorService;
use App\Support\StaffTrackingConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffTrackingPublicController extends Controller
{
    public function __construct(
        private readonly TrackingIngestionService $ingestionService
    ) {
    }

    public function challenge(): JsonResponse
    {
        return response()->json([
            'token' => $this->ingestionService->issueChallenge(),
        ]);
    }

    public function checkMission(Request $request): JsonResponse
    {
        $input = $this->extractPayload($request);
        $result = $this->ingestionService->checkMission($input);
        return response()->json($result);
    }

    public function log(Request $request): JsonResponse
    {
        $input = $this->extractPayload($request);
        $result = $this->ingestionService->ingestLog(
            $input,
            (string) ($request->ip() ?? '0.0.0.0'),
            $request->userAgent()
        );

        $code = (int) ($result['http_code'] ?? 200);
        unset($result['http_code']);

        return response()->json($result, $code);
    }

    public function verifyGearPassword(Request $request): JsonResponse
    {
        $input = $this->extractPayload($request);
        $password = (string) ($input['password'] ?? '');
        $expected = (string) StaffTrackingConfig::get('st_gear_password', '');

        if ($password === '' || $expected === '' || !hash_equals($expected, $password)) {
            return response()->json([
                'success' => false,
                'error'   => 'Mật khẩu bảo mật không chính xác.',
            ], 200);
        }

        return response()->json([
            'success' => true,
            'date'    => StaffTrackingConfig::today(),
        ]);
    }

    public function verifyStaff(Request $request): JsonResponse
    {
        $input = $this->extractPayload($request);
        $empCode   = trim((string) ($input['emp_code'] ?? ''));
        $classCode = trim((string) ($input['class_code'] ?? ''));

        if ($empCode === '' || $classCode === '' || !TrafficValidatorService::isSafeText($empCode) || !TrafficValidatorService::isSafeText($classCode)) {
            return response()->json([
                'success' => false,
                'error'   => 'Mã nhân viên hoặc mã lớp không hợp lệ.',
            ], 200);
        }

        $person = StaffPersonnel::whereRaw('LOWER(emp_code) = ?', [mb_strtolower($empCode, 'UTF-8')])
            ->whereRaw('LOWER(class_code) = ?', [mb_strtolower($classCode, 'UTF-8')])
            ->first();

        if (!$person) {
            return response()->json([
                'success' => false,
                'error'   => 'Không tìm thấy nhân sự khớp Mã NV và Mã lớp.',
            ], 200);
        }

        return response()->json([
            'success'    => true,
            'user_name'  => $person->user_name,
            'emp_code'   => $person->emp_code,
            'class_code' => $person->class_code,
            'team'       => $person->team,
        ]);
    }

    public function memberDashboard(Request $request): JsonResponse
    {
        $input = $this->extractPayload($request);
        $empCode   = trim((string) ($input['emp_code'] ?? ''));
        $classCode = trim((string) ($input['class_code'] ?? ''));

        if ($empCode === '' || $classCode === '') {
            return response()->json(['success' => false, 'error' => 'Thiếu thông tin định danh nhân sự.'], 400);
        }

        $person = StaffPersonnel::whereRaw('LOWER(emp_code) = ?', [mb_strtolower($empCode, 'UTF-8')])
            ->whereRaw('LOWER(class_code) = ?', [mb_strtolower($classCode, 'UTF-8')])
            ->first();

        if (!$person) {
            return response()->json(['success' => false, 'error' => 'Nhân sự không tồn tại trong hệ thống.'], 403);
        }

        return response()->json($this->ingestionService->buildMemberDashboard($person));
    }

    public function memberHistory(Request $request): JsonResponse
    {
        $input = $this->extractPayload($request);
        $empCode   = trim((string) ($input['emp_code'] ?? ''));
        $classCode = trim((string) ($input['class_code'] ?? ''));
        $page      = max(1, (int) ($input['page'] ?? 1));
        $perPage   = max(1, min(20, (int) ($input['per_page'] ?? 5)));

        if ($empCode === '' || $classCode === '') {
            return response()->json(['success' => false, 'error' => 'Thiếu thông tin định danh nhân sự.'], 400);
        }

        $person = StaffPersonnel::whereRaw('LOWER(emp_code) = ?', [mb_strtolower($empCode, 'UTF-8')])
            ->whereRaw('LOWER(class_code) = ?', [mb_strtolower($classCode, 'UTF-8')])
            ->first();

        if (!$person) {
            return response()->json(['success' => false, 'error' => 'Nhân sự không tồn tại.'], 403);
        }

        return response()->json($this->ingestionService->getMemberHistory($person, $page, $perPage));
    }

    public function createWithdrawalDisabled(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Chức năng nhân sự tự tạo yêu cầu rút tiền hiện đang tạm khóa.',
        ], 403);
    }

    /**
     * Hỗ trợ đọc cả application/json lẫn text/plain từ navigator.sendBeacon.
     */
    private function extractPayload(Request $request): array
    {
        $all = $request->all();
        if (!empty($all)) {
            return $all;
        }
        $raw = trim((string) $request->getContent());
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return [];
    }
}
