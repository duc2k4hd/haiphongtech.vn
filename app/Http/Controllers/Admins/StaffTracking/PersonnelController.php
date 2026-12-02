<?php

namespace App\Http\Controllers\Admins\StaffTracking;

use App\Http\Controllers\Controller;
use App\Models\StaffTracking\StaffBankAccount;
use App\Models\StaffTracking\StaffPersonnel;
use App\Models\StaffTracking\StaffTrafficLog;
use App\Services\StaffTracking\TrafficValidatorService;
use App\Support\StaffTrackingConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PersonnelController extends Controller
{
    public function index()
    {
        return view('admins.pages.staff_tracking.personnel');
    }

    public function apiList(Request $request): JsonResponse
    {
        $mode = $request->input('mode', 'classes');

        if ($mode === 'classes') {
            $classes = StaffPersonnel::selectRaw('class_code, COUNT(*) as staff_count')
                ->groupBy('class_code')
                ->orderBy('class_code')
                ->get();

            $logCounts = StaffTrafficLog::where('is_valid', true)
                ->selectRaw('class_code, COUNT(*) as valid_logs')
                ->groupBy('class_code')
                ->pluck('valid_logs', 'class_code');

            $data = $classes->map(fn ($c) => [
                'class_code'  => $c->class_code,
                'staff_count' => (int) $c->staff_count,
                'valid_logs'  => (int) ($logCounts[$c->class_code] ?? 0),
            ]);

            return response()->json(['success' => true, 'mode' => 'classes', 'data' => $data]);
        }

        $query = StaffPersonnel::query();

        if ($request->filled('class')) {
            $query->where('class_code', $request->input('class'));
        }
        if ($request->filled('team')) {
            $query->where('team', $request->input('team'));
        }
        if ($request->filled('search')) {
            $kw = trim((string) $request->input('search'));
            $query->where(function ($q) use ($kw) {
                $q->where('user_name', 'like', "%{$kw}%")
                  ->orWhere('emp_code', 'like', "%{$kw}%")
                  ->orWhere('phone', 'like', "%{$kw}%");
            });
        }

        $perPage = max(10, min(100, (int) $request->input('per_page', 30)));
        $list = $query->orderBy('class_code')->orderBy('emp_code')->paginate($perPage);

        // Batch count valid logs cho danh sách đang hiển thị
        $empCodes = collect($list->items())->pluck('emp_code')->all();
        $logQuery = StaffTrafficLog::where('is_valid', true)->whereIn('emp_code', $empCodes);
        if ($request->filled('start_date')) {
            $logQuery->where('created_at', '>=', $request->input('start_date') . ' 00:00:00');
        }
        if ($request->filled('end_date')) {
            $logQuery->where('created_at', '<=', $request->input('end_date') . ' 23:59:59');
        }
        $logMap = $logQuery->selectRaw('emp_code, COUNT(*) as cnt')->groupBy('emp_code')->pluck('cnt', 'emp_code');

        $rows = collect($list->items())->map(function ($p) use ($logMap) {
            $arr = $p->toArray();
            $arr['valid_logs'] = (int) ($logMap[$p->emp_code] ?? 0);
            return $arr;
        });

        return response()->json([
            'success' => true,
            'mode'    => 'personnel',
            'data'    => $rows,
            'meta'    => [
                'total'        => $list->total(),
                'current_page' => $list->currentPage(),
                'last_page'    => $list->lastPage(),
            ],
        ]);
    }

    public function apiBankByPhone(Request $request): JsonResponse
    {
        $phone = trim((string) $request->input('phone', ''));
        if ($phone === '') {
            return response()->json(['success' => true, 'data' => null]);
        }

        $person = StaffPersonnel::where('phone', $phone)
            ->where('account_number', '!=', '')
            ->first(['bank_code', 'account_number', 'account_name', 'custom_rate']);

        return response()->json(['success' => true, 'data' => $person]);
    }

    public function apiStore(Request $request): JsonResponse
    {
        $request->validate([
            'user_name'          => 'required|string|max:255',
            'emp_code'           => 'required|string|max:100',
            'class_code'         => 'required|string|max:100',
            'team'               => 'required|string|max:255',
            'phone'              => 'nullable|string|max:20',
            'custom_rate'        => 'nullable|numeric|min:0',
            'custom_daily_limit' => 'nullable|integer|min:1|max:1000',
        ]);

        foreach (['user_name', 'emp_code', 'class_code', 'team'] as $f) {
            if (!TrafficValidatorService::isSafeText((string) $request->input($f))) {
                return response()->json(['success' => false, 'message' => "Trường {$f} chứa ký tự hoặc từ không hợp lệ."], 422);
            }
        }

        $empCode = trim((string) $request->input('emp_code'));
        $classCode = trim((string) $request->input('class_code'));
        if (StaffPersonnel::whereRaw('LOWER(emp_code) = ?', [mb_strtolower($empCode, 'UTF-8')])->whereRaw('LOWER(class_code) = ?', [mb_strtolower($classCode, 'UTF-8')])->exists()) {
            return response()->json(['success' => false, 'message' => 'Mã nhân viên đã tồn tại trong lớp này.'], 400);
        }

        $phone = trim((string) $request->input('phone', ''));
        $bankCode = trim((string) $request->input('bank_code', ''));
        $accNum   = trim((string) $request->input('account_number', ''));
        $accName  = mb_strtoupper(trim((string) $request->input('account_name', '')), 'UTF-8');

        // BR-010: Kế thừa STK theo SĐT nếu bỏ trống
        if ($phone !== '' && $accNum === '') {
            $existingByPhone = StaffPersonnel::where('phone', $phone)->where('account_number', '!=', '')->first();
            if ($existingByPhone) {
                $bankCode = $existingByPhone->bank_code;
                $accNum   = $existingByPhone->account_number;
                $accName  = $existingByPhone->account_name;
            }
        }

        $person = StaffPersonnel::create([
            'user_name'          => trim((string) $request->input('user_name')),
            'emp_code'           => $empCode,
            'class_code'         => $classCode,
            'team'               => trim((string) $request->input('team')),
            'phone'              => $phone,
            'custom_rate'        => $request->filled('custom_rate') ? (float) $request->input('custom_rate') : null,
            'custom_daily_limit' => $request->filled('custom_daily_limit') ? (int) $request->input('custom_daily_limit') : null,
            'bank_code'          => $bankCode,
            'account_number'     => $accNum,
            'account_name'       => $accName,
        ]);

        $this->syncBankAndRateByPhone($person);

        return response()->json(['success' => true, 'message' => 'Thêm nhân sự thành công!', 'data' => $person], 201);
    }

    public function apiUpdate(Request $request, $id): JsonResponse
    {
        $person = StaffPersonnel::findOrFail($id);

        $request->validate([
            'user_name'          => 'required|string|max:255',
            'class_code'         => 'required|string|max:100',
            'team'               => 'required|string|max:255',
            'phone'              => 'nullable|string|max:20',
            'custom_rate'        => 'nullable|numeric|min:0',
            'custom_daily_limit' => 'nullable|integer|min:1|max:1000',
        ]);

        $person->update([
            'user_name'          => trim((string) $request->input('user_name')),
            'class_code'         => trim((string) $request->input('class_code')),
            'team'               => trim((string) $request->input('team')),
            'phone'              => trim((string) $request->input('phone', '')),
            'custom_rate'        => $request->filled('custom_rate') ? (float) $request->input('custom_rate') : null,
            'custom_daily_limit' => $request->filled('custom_daily_limit') ? (int) $request->input('custom_daily_limit') : null,
            'bank_code'          => trim((string) $request->input('bank_code', '')),
            'account_number'     => trim((string) $request->input('account_number', '')),
            'account_name'       => mb_strtoupper(trim((string) $request->input('account_name', '')), 'UTF-8'),
        ]);

        $this->syncBankAndRateByPhone($person);

        return response()->json(['success' => true, 'message' => 'Cập nhật nhân sự thành công!', 'data' => $person]);
    }

    public function apiDestroy($id): JsonResponse
    {
        $person = StaffPersonnel::findOrFail($id);
        $person->delete();
        return response()->json(['success' => true, 'message' => 'Đã xóa nhân sự.']);
    }

    public function apiDestroyClass(Request $request): JsonResponse
    {
        $classCode = trim((string) $request->input('class_code', ''));
        if ($classCode === '') {
            return response()->json(['success' => false, 'message' => 'Thiếu mã lớp.'], 400);
        }
        $deleted = StaffPersonnel::where('class_code', $classCode)->delete();
        return response()->json(['success' => true, 'message' => "Đã xóa lớp {$classCode} ({$deleted} nhân sự)."]);
    }

    public function apiBulkAction(Request $request): JsonResponse
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('ids', []))));
        $action = (string) $request->input('action', '');
        if (empty($ids) || $action === '') {
            return response()->json(['success' => false, 'message' => 'Thiếu danh sách hoặc thao tác.'], 400);
        }

        $people = StaffPersonnel::whereIn('id', $ids)->get();
        if ($action === 'delete') {
            StaffPersonnel::whereIn('id', $ids)->delete();
            return response()->json(['success' => true, 'message' => 'Đã xóa ' . count($ids) . ' nhân sự.']);
        }
        if ($action === 'change_class' && $request->filled('class_code')) {
            StaffPersonnel::whereIn('id', $ids)->update(['class_code' => trim((string) $request->input('class_code'))]);
            return response()->json(['success' => true, 'message' => 'Đã đổi lớp hàng loạt.']);
        }
        if ($action === 'change_team' && $request->filled('team')) {
            StaffPersonnel::whereIn('id', $ids)->update(['team' => trim((string) $request->input('team'))]);
            return response()->json(['success' => true, 'message' => 'Đã đổi team hàng loạt.']);
        }
        if ($action === 'set_rate') {
            $rate = $request->filled('custom_rate') ? (float) $request->input('custom_rate') : null;
            $limit = $request->filled('custom_daily_limit') ? (int) $request->input('custom_daily_limit') : null;
            $upd = [];
            if ($request->has('custom_rate')) $upd['custom_rate'] = $rate;
            if ($request->has('custom_daily_limit')) $upd['custom_daily_limit'] = $limit;
            if (!empty($upd)) {
                StaffPersonnel::whereIn('id', $ids)->update($upd);
            }
            return response()->json(['success' => true, 'message' => 'Đã cập nhật đơn giá / giới hạn hàng loạt.']);
        }
        if ($action === 'delete_logs') {
            $empCodes = $people->pluck('emp_code')->all();
            StaffTrafficLog::whereIn('emp_code', $empCodes)->delete();
            return response()->json(['success' => true, 'message' => 'Đã xóa lịch sử traffic của các nhân sự đã chọn.']);
        }

        return response()->json(['success' => false, 'message' => 'Thao tác không hợp lệ.'], 400);
    }

    /**
     * FR-009: Nhập hàng loạt nhân sự (JSON batch 100 dòng từ SheetJS).
     */
    public function apiImport(Request $request): JsonResponse
    {
        $batch = (array) $request->input('batch', []);
        if (empty($batch)) {
            return response()->json(['success' => false, 'message' => 'Dữ liệu trống.'], 400);
        }

        $inserted = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        DB::transaction(function () use ($batch, &$inserted, &$updated, &$skipped, &$errors) {
            foreach ($batch as $idx => $row) {
                $userName  = trim((string) ($row['user_name'] ?? ''));
                $empCode   = trim((string) ($row['emp_code'] ?? ''));
                $classCode = trim((string) ($row['class_code'] ?? ''));
                $team      = trim((string) ($row['team'] ?? ''));
                $phone     = trim((string) ($row['phone'] ?? ''));

                if ($userName === '' || $empCode === '' || $classCode === '' || $team === '') {
                    $skipped++;
                    $errors[] = "Dòng " . ($idx + 1) . ": Thiếu thông tin bắt buộc.";
                    continue;
                }
                if (!TrafficValidatorService::isSafeText($userName) || !TrafficValidatorService::isSafeText($empCode)) {
                    $skipped++;
                    $errors[] = "Dòng " . ($idx + 1) . ": Chứa ký tự hoặc từ không hợp lệ.";
                    continue;
                }

                $existing = StaffPersonnel::whereRaw('LOWER(emp_code) = ?', [mb_strtolower($empCode, 'UTF-8')])
                    ->whereRaw('LOWER(class_code) = ?', [mb_strtolower($classCode, 'UTF-8')])
                    ->first();

                $payload = [
                    'user_name'      => $userName,
                    'emp_code'       => $empCode,
                    'class_code'     => $classCode,
                    'team'           => $team,
                    'phone'          => $phone,
                    'bank_code'      => trim((string) ($row['bank_code'] ?? '')),
                    'account_number' => trim((string) ($row['account_number'] ?? '')),
                    'account_name'   => mb_strtoupper(trim((string) ($row['account_name'] ?? '')), 'UTF-8'),
                ];

                if ($existing) {
                    $existing->update($payload);
                    $this->syncBankAndRateByPhone($existing);
                    $updated++;
                } else {
                    $p = StaffPersonnel::create($payload);
                    $this->syncBankAndRateByPhone($p);
                    $inserted++;
                }
            }
        });

        return response()->json([
            'success'  => true,
            'inserted' => $inserted,
            'updated'  => $updated,
            'skipped'  => $skipped,
            'errors'   => $errors,
        ]);
    }

    public function exportCsv(): StreamedResponse
    {
        $response = new StreamedResponse(function () {
            $handle = fopen('php://output', 'w');
            fputs($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($handle, ['ID', 'Họ tên', 'Mã NV', 'Mã lớp', 'Team', 'SĐT', 'Đơn giá riêng', 'Giới hạn/ngày', 'Ngân hàng', 'Số tài khoản', 'Chủ tài khoản']);

            StaffPersonnel::orderBy('class_code')->orderBy('emp_code')->chunk(500, function ($rows) use ($handle) {
                foreach ($rows as $r) {
                    fputcsv($handle, [
                        $r->id, $r->user_name, $r->emp_code, $r->class_code, $r->team, $r->phone,
                        $r->custom_rate, $r->custom_daily_limit, $r->bank_code, $r->account_number, $r->account_name,
                    ]);
                }
            });
            fclose($handle);
        });

        $filename = 'nhan_su_traffic_' . date('Ymd_His') . '.csv';
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', "attachment; filename=\"{$filename}\"");
        return $response;
    }

    private function syncBankAndRateByPhone(StaffPersonnel $person): void
    {
        $phone = trim((string) $person->phone);
        if ($phone === '') {
            return;
        }

        if ($person->account_number !== '') {
            StaffBankAccount::updateOrCreate(
                ['phone' => $phone, 'emp_code' => $person->emp_code],
                [
                    'bank_code'      => $person->bank_code,
                    'account_number' => $person->account_number,
                    'account_name'   => $person->account_name,
                    'is_default'     => true,
                ]
            );

            StaffPersonnel::where('phone', $phone)
                ->where('id', '!=', $person->id)
                ->update([
                    'bank_code'      => $person->bank_code,
                    'account_number' => $person->account_number,
                    'account_name'   => $person->account_name,
                ]);
        }

        if ($person->custom_rate !== null) {
            StaffPersonnel::where('phone', $phone)
                ->where('id', '!=', $person->id)
                ->update(['custom_rate' => $person->custom_rate]);
        }
    }
}
