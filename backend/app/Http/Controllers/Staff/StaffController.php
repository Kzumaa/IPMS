<?php

namespace App\Http\Controllers\Staff;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ApplicationResource;
use App\Models\Application;
use App\Models\AuthorityStaff;
use Illuminate\Http\Request;

class StaffController extends Controller
{
    /**
     * List all applications for staff (with filters and pagination)
     * Staff can view all applications in the system
     */
    public function listApplications(Request $request)
    {
        $user = $request->user();

        // Ensure user is staff
        if (!$user instanceof AuthorityStaff) {
            return response()->json(['message' => 'Unauthorized - Staff only'], 403);
        }

        if (!$user->is_active) {
            return response()->json(['message' => 'Staff account is inactive'], 403);
        }

        $query = Application::query()
            ->with(['metrics', 'parties', 'creator', 'feeQuotes'])
            ->where('status', '!=', ApplicationStatus::DRAFT->value);

        $this->applyApplicationFilters($query, $request);

        // Filter by assigned to me
        if ($request->boolean('assigned_to_me')) {
            $query->where('current_assignee_id', $user->id);
        }

        // Filter by published and above
        if ($request->boolean('published_only')) {
            $query->whereIn('status', [
                ApplicationStatus::PUBLISHED->value,
                ApplicationStatus::SUB_EXAM_REQ->value,
                ApplicationStatus::SUB_EXAM->value,
                ApplicationStatus::WAITING_RESPONSE->value,
                ApplicationStatus::GRANTED->value,
                ApplicationStatus::UNDER_AMENDMENT->value,
                ApplicationStatus::TERMINATED->value,
            ]);
        }

        // Order by most recent first
        $query->orderBy('created_at', 'desc');

        $perPage = $request->input('per_page', 15);
        $applications = $query->paginate($perPage);

        return ApplicationResource::collection($applications);
    }

    /**
     * Get statistics for staff dashboard
     */
    public function getDashboardStats(Request $request)
    {
        $user = $request->user();

        // Ensure user is staff
        if (!$user instanceof AuthorityStaff) {
            return response()->json(['message' => 'Unauthorized - Staff only'], 403);
        }

        if (!$user->is_active) {
            return response()->json(['message' => 'Staff account is inactive'], 403);
        }

        // Get top IPC classes
        $topIpc = \App\Models\IpcClass::selectRaw('ipc_code as name, COUNT(*) as count')
            ->groupBy('ipc_code')
            ->orderByDesc('count')
            ->limit(5)
            ->get();

        // Get top Locarno classes (using || for PostgreSQL string concatenation)
        $topLocarno = \App\Models\LocarnoClass::selectRaw("class_no || '-' || COALESCE(subclass_no, '') as name, COUNT(*) as count")
            ->groupBy('class_no', 'subclass_no')
            ->orderByDesc('count')
            ->limit(5)
            ->get();
        
        // Merge and format
        $byClass = $topIpc->concat($topLocarno)
            ->sortByDesc('count')
            ->take(10)
            ->values();

        $nonDraftFilter = fn ($q) => $q->where('status', '!=', ApplicationStatus::DRAFT->value);

        // Build by_status - convert enum to string for JSON keys
        $byStatusRaw = Application::selectRaw('status, COUNT(*) as count')
            ->where('status', '!=', ApplicationStatus::DRAFT->value)
            ->groupBy('status')
            ->get();
        $byStatus = [];
        foreach ($byStatusRaw as $item) {
            $key = $item->status instanceof \App\Enums\ApplicationStatus 
                ? $item->status->value 
                : (string) $item->status;
            $byStatus[$key] = $item->count;
        }

        // Build by_type - convert enum to string for JSON keys
        $byTypeRaw = Application::selectRaw('app_type, COUNT(*) as count')
            ->where('status', '!=', ApplicationStatus::DRAFT->value)
            ->groupBy('app_type')
            ->get();
        $byType = [];
        foreach ($byTypeRaw as $item) {
            $key = $item->app_type instanceof \App\Enums\AppType 
                ? $item->app_type->value 
                : (string) $item->app_type;
            $byType[$key] = $item->count;
        }

        $stats = [
            'total_applications' => Application::where('status', '!=', ApplicationStatus::DRAFT->value)->count(),
            'assigned_to_me' => Application::where('current_assignee_id', $user->id)
                ->where($nonDraftFilter)
                ->count(),
            'pending_formality_exam' => Application::where('status', ApplicationStatus::FORMALITY_EXAM->value)->count(),
            'pending_substantive_exam' => Application::whereIn('status', [
                ApplicationStatus::SUB_EXAM_REQ->value,
                ApplicationStatus::SUB_EXAM->value,
            ])->count(),
            'by_status' => $byStatus,
            'by_type' => $byType,
            'by_class' => $byClass
        ];

        return response()->json(['data' => $stats]);
    }

    /**
     * Get my assigned applications
     */
    public function getMyApplications(Request $request)
    {
        $user = $request->user();

        // Ensure user is staff
        if (!$user instanceof AuthorityStaff) {
            return response()->json(['message' => 'Unauthorized - Staff only'], 403);
        }

        if (!$user->is_active) {
            return response()->json(['message' => 'Staff account is inactive'], 403);
        }

        $query = Application::query()
            ->with(['metrics', 'parties', 'creator', 'feeQuotes'])
            ->where('current_assignee_id', $user->id)
            ->where('status', '!=', ApplicationStatus::DRAFT->value);

        $this->applyApplicationFilters($query, $request);

        // Order by most recent first
        $query->orderBy('created_at', 'desc');

        $perPage = $request->input('per_page', 15);
        $applications = $query->paginate($perPage);

        return ApplicationResource::collection($applications);
    }

    /**
     * Apply shared status, app_type, and case-insensitive search filters.
     */
    private function applyApplicationFilters($query, Request $request): void
    {
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('app_type')) {
            $query->where('app_type', $request->app_type);
        }

        if ($request->filled('search')) {
            $search = (string) $request->search;
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where(function ($q) use ($escaped) {
                $q->whereRaw('LOWER(app_no) LIKE LOWER(?)', ["%{$escaped}%"])
                    ->orWhereRaw('LOWER(title) LIKE LOWER(?)', ["%{$escaped}%"]);
            });
        }
    }
}
