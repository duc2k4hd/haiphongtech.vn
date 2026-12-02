<?php

namespace App\Http\Middleware;

use App\Support\StaffTrackingConfig;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffTrackingAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('admin')->user();
        if (!$user || $user->role !== 'admin') {
            if ($request->expectsJson() || $request->is('admin/api/*')) {
                return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
            }
            return redirect()->route('admin.login');
        }

        $allowedRaw = trim((string) StaffTrackingConfig::get('st_allowed_admins', ''));
        if ($allowedRaw !== '') {
            $allowed = array_values(array_filter(array_map(
                fn ($v) => mb_strtolower(trim($v), 'UTF-8'),
                explode(',', $allowedRaw)
            )));

            $email = mb_strtolower(trim((string) $user->email), 'UTF-8');
            $name  = mb_strtolower(trim((string) $user->name), 'UTF-8');
            $idStr = (string) $user->id;

            if (!empty($allowed) && !in_array($email, $allowed, true) && !in_array($name, $allowed, true) && !in_array($idStr, $allowed, true)) {
                if ($request->expectsJson() || $request->is('admin/api/*')) {
                    return response()->json(['success' => false, 'message' => 'Tài khoản không nằm trong danh sách quản trị Traffic được cấp phép.'], 403);
                }
                abort(403, 'Tài khoản không nằm trong danh sách quản trị Traffic được cấp phép.');
            }
        }

        return $next($request);
    }
}
