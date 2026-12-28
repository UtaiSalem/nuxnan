<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Academy;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AuditLogController extends Controller
{
    protected AuditLogService $auditLogService;

    public function __construct(AuditLogService $auditLogService)
    {
        $this->auditLogService = $auditLogService;
    }

    /** ?limit=-1 ทำให้ Query\Builder::limit() ทิ้ง LIMIT ทั้งหมด — ต้อง clamp เอง · ค่าที่ไม่ใช่ตัวเลข = ค่าเริ่มต้น */
    private function clampLimit(Request $request, string $key = 'limit', int $default = 50, int $max = 100): int
    {
        $raw = $request->query($key);

        return is_scalar($raw) && is_numeric($raw) ? max(1, min((int) $raw, $max)) : $default;
    }

    /**
     * Display a listing of audit logs.
     */
    public function index(Request $request)
    {
        $request->validate([
            'sort_by' => ['nullable', 'string', Rule::in(['created_at', 'id', 'action', 'module', 'user_id', 'entity_type'])],
            'sort_order' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'user_id' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:100'],
            'module' => ['nullable', 'string', 'max:100'],
            'entity_type' => ['nullable', 'string', 'max:100'],
            'entity_id' => ['nullable', 'string', 'max:64'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $query = AuditLog::with('user:id,name,profile_photo_path');

        // Filter by user
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        // Filter by action
        if ($request->filled('action')) {
            $query->where('action', $request->action);
        }

        // Filter by module
        if ($request->filled('module')) {
            $query->where('module', $request->module);
        }

        // Filter by entity type
        if ($request->filled('entity_type')) {
            $query->where('entity_type', 'like', '%'.$request->entity_type.'%');
        }

        // Filter by entity ID
        if ($request->filled('entity_id')) {
            $query->where('entity_id', $request->entity_id);
        }

        // Filter by date range
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        // Search in metadata or values
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereRaw('JSON_SEARCH(old_values, "one", ?) IS NOT NULL', ["%{$search}%"])
                    ->orWhereRaw('JSON_SEARCH(new_values, "one", ?) IS NOT NULL', ["%{$search}%"])
                    ->orWhereRaw('JSON_SEARCH(metadata, "one", ?) IS NOT NULL', ["%{$search}%"]);
            });
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // Pagination
        $perPage = $request->integer('per_page', 50);
        $logs = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $logs->items(),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
            ],
        ]);
    }

    /**
     * Display the specified audit log.
     */
    public function show(AuditLog $auditLog)
    {
        $auditLog->load('user:id,name,profile_photo_path');

        return response()->json([
            'success' => true,
            'data' => [
                ...$auditLog->toArray(),
                'description' => $auditLog->description,
                'changed_fields' => $auditLog->changed_fields,
            ],
        ]);
    }

    /**
     * SET-S9 / G28 — audit_logs ไม่มีคอลัมน์ academy_id จึงต้องผูกความเป็นเจ้าของผ่านตัว entity เอง
     * ชนิดที่ไม่อยู่ในลิสต์นี้ = ไม่มีใครพิสูจน์ได้ว่าเป็นของโรงเรียนไหน ⇒ ปฏิเสธ
     */
    private const ACADEMY_SCOPED_ENTITIES = [
        'Classroom' => Classroom::class,
    ];

    /**
     * Get audit logs for a specific entity.
     */
    /**
     * ประวัติการแก้ไข entity ของทั้งโรงเรียน (เมนู #22 แท็บ "ประวัติการแก้ไข").
     *
     * ใช้ audit_logs.academy_id ที่ AuditLogService::log() เติมให้ (log ที่มีบริบทโรงเรียน)
     * หมายเหตุ: log เก่าก่อนเพิ่มคอลัมน์จะ academy_id = null → ไม่โผล่ (ตั้งใจ · backfill เป็นงานแยก)
     */
    public function academyIndex(Academy $academy, Request $request)
    {
        $query = AuditLog::forAcademy($academy->id)
            ->with('user:id,name,profile_photo_path')
            ->orderBy('created_at', 'desc');

        if ($request->filled('action')) {
            $query->byAction($request->string('action'));
        }
        if ($request->filled('module')) {
            $query->byModule($request->string('module'));
        }
        if ($request->filled('from_date')) {
            $query->where('created_at', '>=', $request->date('from_date'));
        }
        if ($request->filled('to_date')) {
            $query->where('created_at', '<=', $request->string('to_date').' 23:59:59');
        }

        $perPage = $this->clampLimit($request, 'per_page', 20);
        $logs = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'logs' => $logs->getCollection()->map(function ($log) {
                return [
                    'id' => $log->id,
                    'action' => $log->action,
                    'module' => $log->module,
                    'entity_type' => class_basename($log->entity_type ?? ''),
                    'entity_id' => $log->entity_id,
                    'description' => $log->description,
                    'old_values' => $log->old_values,
                    'new_values' => $log->new_values,
                    'user' => $log->user ? [
                        'id' => $log->user->id,
                        'name' => $log->user->name,
                        'avatar' => $log->user->profile_photo_path,
                    ] : null,
                    'created_at' => $log->created_at->toIso8601String(),
                    'created_at_human' => $log->created_at->diffForHumans(),
                ];
            }),
            'pagination' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
            ],
        ], 200);
    }

    public function getEntityLogs(Academy $academy, Request $request)
    {
        $request->validate([
            'entity_type' => ['required', 'string', Rule::in(array_keys(self::ACADEMY_SCOPED_ENTITIES))],
            'entity_id' => 'required|integer',
        ]);

        $modelClass = self::ACADEMY_SCOPED_ENTITIES[$request->entity_type];

        $belongsToAcademy = $modelClass::query()
            ->whereKey($request->integer('entity_id'))
            ->where('academy_id', $academy->id)
            ->exists();

        if (! $belongsToAcademy) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบข้อมูลที่ร้องขอในโรงเรียนนี้',
            ], 404);
        }

        $logs = AuditLog::with('user:id,name,profile_photo_path')
            ->where('entity_type', $modelClass)
            ->where('entity_id', $request->entity_id)
            ->orderBy('created_at', 'desc')
            ->limit($this->clampLimit($request))
            ->get();

        return response()->json([
            'success' => true,
            'data' => $logs->map(function ($log) {
                return [
                    ...$log->toArray(),
                    'description' => $log->description,
                ];
            }),
        ]);
    }

    /**
     * Get audit logs for a specific entity (ฝั่งแอดมินแพลตฟอร์ม).
     *
     * SET-S9 — route ของแอดมินไม่มี {academy} ให้ผูก จึงแยกมาจาก getEntityLogs()
     * ที่บังคับ scope ตามโรงเรียน · เส้นนี้กันด้วย `admin:ADMIN`
     */
    public function adminEntityLogs(Request $request)
    {
        $request->validate([
            'entity_type' => 'required|string',
            'entity_id' => 'required|integer',
        ]);

        $logs = AuditLog::with('user:id,name,profile_photo_path')
            ->where('entity_type', 'App\\Models\\'.$request->entity_type)
            ->where('entity_id', $request->entity_id)
            ->orderBy('created_at', 'desc')
            ->limit($this->clampLimit($request))
            ->get();

        return response()->json([
            'success' => true,
            'data' => $logs->map(function ($log) {
                return [
                    ...$log->toArray(),
                    'description' => $log->description,
                ];
            }),
        ]);
    }

    /**
     * Get audit logs for the current user.
     */
    public function myLogs(Request $request)
    {
        $logs = AuditLog::where('user_id', $request->user()->id)
            ->orderBy('created_at', 'desc')
            ->limit($this->clampLimit($request))
            ->get();

        return response()->json([
            'success' => true,
            'data' => $logs->map(function ($log) {
                return [
                    ...$log->toArray(),
                    'description' => $log->description,
                ];
            }),
        ]);
    }

    /**
     * Get available actions for filtering.
     */
    public function getActions()
    {
        $actions = AuditLog::distinct('action')
            ->pluck('action')
            ->sort()
            ->values();

        return response()->json([
            'success' => true,
            'data' => $actions,
        ]);
    }

    /**
     * Get available modules for filtering.
     */
    public function getModules()
    {
        $modules = AuditLog::distinct('module')
            ->whereNotNull('module')
            ->pluck('module')
            ->sort()
            ->values();

        return response()->json([
            'success' => true,
            'data' => $modules,
        ]);
    }

    /**
     * Get audit logs summary/statistics.
     */
    public function summary(Request $request)
    {
        $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ]);

        $startDate = $request->query('start_date', now()->subDays(30)->toDateString());
        $endDate = $request->query('end_date', now()->toDateString());

        $summaryByAction = $this->auditLogService->getSummaryByAction($startDate, $endDate);
        $summaryByModule = $this->auditLogService->getSummaryByModule($startDate, $endDate);

        // Get daily activity
        $dailyActivity = AuditLog::selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('date')
            ->orderBy('date')
            ->pluck('count', 'date')
            ->toArray();

        // Get most active users
        $mostActiveUsers = AuditLog::selectRaw('user_id, COUNT(*) as action_count')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->whereNotNull('user_id')
            ->groupBy('user_id')
            ->orderBy('action_count', 'desc')
            ->limit(10)
            ->with('user:id,name,profile_photo_path')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'by_action' => $summaryByAction,
                'by_module' => $summaryByModule,
                'daily_activity' => $dailyActivity,
                'most_active_users' => $mostActiveUsers,
                'date_range' => [
                    'start' => $startDate,
                    'end' => $endDate,
                ],
            ],
        ]);
    }

    /**
     * Export audit logs.
     */
    public function export(Request $request)
    {
        $request->validate([
            'user_id' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:100'],
            'module' => ['nullable', 'string', 'max:100'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ]);

        $query = AuditLog::with('user:id,name,profile_photo_path');

        // Apply same filters as index
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }
        if ($request->filled('action')) {
            $query->where('action', $request->action);
        }
        if ($request->filled('module')) {
            $query->where('module', $request->module);
        }
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        $logs = $query->orderBy('created_at', 'desc')
            ->limit(10000) // Safety limit
            ->get();

        // Log the export action
        $this->auditLogService->logExport('audit_logs', $request->only(['user_id', 'action', 'module', 'start_date', 'end_date']));

        return response()->json([
            'success' => true,
            'data' => $logs,
            'meta' => [
                'total' => $logs->count(),
                'exported_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * Clean old audit logs (admin only).
     */
    public function cleanup(Request $request)
    {
        $request->validate([
            'retention_days' => 'required|integer|min:30|max:3650',
        ]);

        $deleted = $this->auditLogService->cleanOldLogs($request->retention_days);

        return response()->json([
            'success' => true,
            'message' => "ลบ audit logs ที่เก่ากว่า {$request->retention_days} วัน จำนวน {$deleted} รายการ",
            'data' => [
                'deleted_count' => $deleted,
                'retention_days' => $request->retention_days,
            ],
        ]);
    }
}
