<?php

namespace App\Http\Controllers\Admins\StaffTracking;

use App\Http\Controllers\Controller;
use App\Models\StaffTracking\StaffTrafficLog;
use App\Support\StaffTrackingConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardController extends Controller
{
    public function index()
    {
        return view('admins.pages.staff_tracking.dashboard');
    }

    public function logsIndex()
    {
        return view('admins.pages.staff_tracking.logs');
    }

    public function apiKpiStats(Request $request): JsonResponse
    {
        $startDate = $request->input('start_date') ?: StaffTrackingConfig::now()->subDays(6)->format('Y-m-d');
        $endDate   = $request->input('end_date') ?: StaffTrackingConfig::today();
        $cacheKey  = "st_admin_dashboard_kpi_v1_{$startDate}_{$endDate}";

        $data = Cache::remember($cacheKey, 600, function () use ($startDate, $endDate) {
            $base = StaffTrafficLog::whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);

            $totalLogs = (clone $base)->count();
            $validLogs = (clone $base)->where('is_valid', true)->count();
            $avgDuration = (int) round((float) ((clone $base)->where('is_valid', true)->avg('duration') ?? 0));
            $validRate = $totalLogs > 0 ? round(($validLogs / $totalLogs) * 100, 1) : 0;

            $topStaff = (clone $base)->where('is_valid', true)
                ->selectRaw('emp_code, MAX(user_name) as user_name, MAX(class_code) as class_code, MAX(team) as team, COUNT(*) as total')
                ->groupBy('emp_code')
                ->orderByDesc('total')
                ->limit(10)
                ->get();

            $topClasses = (clone $base)->where('is_valid', true)
                ->selectRaw('class_code, COUNT(*) as total')
                ->groupBy('class_code')
                ->orderByDesc('total')
                ->limit(10)
                ->get();

            $topTeams = (clone $base)->where('is_valid', true)
                ->selectRaw('team, COUNT(*) as total')
                ->groupBy('team')
                ->orderByDesc('total')
                ->limit(10)
                ->get();

            $topPages = (clone $base)->where('is_valid', true)
                ->selectRaw('page_path, COUNT(*) as total')
                ->groupBy('page_path')
                ->orderByDesc('total')
                ->limit(10)
                ->get();

            $devices = (clone $base)->where('is_valid', true)
                ->selectRaw('device_type, COUNT(*) as total')
                ->groupBy('device_type')
                ->pluck('total', 'device_type');

            $browsers = (clone $base)->where('is_valid', true)
                ->selectRaw('browser, COUNT(*) as total')
                ->groupBy('browser')
                ->orderByDesc('total')
                ->limit(6)
                ->pluck('total', 'browser');

            $byDay = (clone $base)
                ->selectRaw('DATE(created_at) as d, SUM(CASE WHEN is_valid = 1 THEN 1 ELSE 0 END) as valid_cnt, COUNT(*) as total_cnt')
                ->groupBy('d')
                ->orderBy('d')
                ->get();

            return [
                'summary' => [
                    'total_logs'   => $totalLogs,
                    'valid_logs'   => $validLogs,
                    'valid_rate'   => $validRate,
                    'avg_duration' => $avgDuration,
                ],
                'top_staff'   => $topStaff,
                'top_classes' => $topClasses,
                'top_teams'   => $topTeams,
                'top_pages'   => $topPages,
                'devices'     => $devices,
                'browsers'    => $browsers,
                'by_day'      => $byDay,
            ];
        });

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function apiLogs(Request $request): JsonResponse
    {
        $query = StaffTrafficLog::query();

        if ($request->filled('start_date')) {
            $query->where('created_at', '>=', $request->input('start_date') . ' 00:00:00');
        }
        if ($request->filled('end_date')) {
            $query->where('created_at', '<=', $request->input('end_date') . ' 23:59:59');
        }
        if ($request->filled('emp_code')) {
            $emp = trim((string) $request->input('emp_code'));
            if ($request->boolean('exact_match')) {
                $query->whereRaw('LOWER(emp_code) = ?', [mb_strtolower($emp, 'UTF-8')]);
            } else {
                $query->where('emp_code', 'like', "%{$emp}%");
            }
        }
        if ($request->filled('class_code')) {
            $query->where('class_code', $request->input('class_code'));
        }
        if ($request->filled('team')) {
            $query->where('team', $request->input('team'));
        }
        if ($request->filled('valid') && $request->input('valid') !== 'all') {
            $query->where('is_valid', (int) $request->input('valid') === 1);
        }
        if ($request->filled('staff')) {
            $kw = trim((string) $request->input('staff'));
            $query->where(function ($q) use ($kw) {
                $q->where('user_name', 'like', "%{$kw}%")
                  ->orWhere('emp_code', 'like', "%{$kw}%")
                  ->orWhere('page_path', 'like', "%{$kw}%");
            });
        }

        $perPage = max(10, min(100, (int) $request->input('per_page', 25)));
        $logs = $query->orderByDesc('id')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data'    => $logs->items(),
            'meta'    => [
                'total'        => $logs->total(),
                'current_page' => $logs->currentPage(),
                'last_page'    => $logs->lastPage(),
            ],
        ]);
    }

    public function apiLogBehavior($id): JsonResponse
    {
        $log = StaffTrafficLog::with('behaviors')->findOrFail($id);
        return response()->json([
            'success' => true,
            'log'     => $log,
            'events'  => $log->behaviors,
        ]);
    }

    public function apiDeleteLog($id): JsonResponse
    {
        $log = StaffTrafficLog::findOrFail($id);
        $log->delete();
        Cache::forget('st_admin_dashboard_kpi_v1');

        return response()->json(['success' => true, 'message' => 'Đã xóa log traffic.']);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $query = StaffTrafficLog::query()->orderByDesc('id');
        if ($request->filled('start_date')) {
            $query->where('created_at', '>=', $request->input('start_date') . ' 00:00:00');
        }
        if ($request->filled('end_date')) {
            $query->where('created_at', '<=', $request->input('end_date') . ' 23:59:59');
        }
        if ($request->filled('valid') && $request->input('valid') !== 'all') {
            $query->where('is_valid', (int) $request->input('valid') === 1);
        }

        $response = new StreamedResponse(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputs($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($handle, ['ID', 'Họ tên', 'Mã NV', 'Mã lớp', 'Team', 'Đường dẫn', 'Thời lượng (s)', 'Cuộn (%)', 'Hợp lệ', 'Thiết bị', 'Trình duyệt', 'IP', 'Thời gian']);

            $query->chunk(500, function ($rows) use ($handle) {
                foreach ($rows as $r) {
                    fputcsv($handle, [
                        $r->id,
                        $r->user_name,
                        $r->emp_code,
                        $r->class_code,
                        $r->team,
                        $r->page_path,
                        $r->duration,
                        $r->max_scroll,
                        $r->is_valid ? 'Hợp lệ' : 'Không hợp lệ',
                        $r->device_type,
                        $r->browser,
                        $r->ip,
                        $r->created_at?->timezone(StaffTrackingConfig::TIMEZONE)->format('Y-m-d H:i:s'),
                    ]);
                }
            });
            fclose($handle);
        });

        $filename = 'staff_traffic_logs_' . date('Ymd_His') . '.csv';
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', "attachment; filename=\"{$filename}\"");
        return $response;
    }
}
