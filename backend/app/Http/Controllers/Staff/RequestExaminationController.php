<?php

declare(strict_types=1);

namespace App\Http\Controllers\Staff;

use App\Enums\ComplaintResolution;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Http\Controllers\Controller;
use App\Http\Resources\ApplicationRequestResource;
use App\Models\ApplicationRequest;
use App\Models\AuthorityStaff;
use App\Models\RequestExaminationRecord;
use App\Services\Request\AmendmentService;
use App\Services\Request\AssignmentService;
use App\Services\Request\BaseRequestService;
use App\Services\Request\ComplaintService;
use App\Services\Request\LicenseService;
use App\Services\Request\RenewalService;
use App\Services\Request\SplitService;
use App\Services\Request\TerminationService;
use App\Services\Request\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RequestExaminationController extends Controller
{
    protected AmendmentService $amendmentService;
    protected AssignmentService $assignmentService;
    protected LicenseService $licenseService;
    protected SplitService $splitService;
    protected ComplaintService $complaintService;
    protected RenewalService $renewalService;
    protected TerminationService $terminationService;
    protected WithdrawalService $withdrawalService;

    public function __construct(
        AmendmentService $amendmentService,
        AssignmentService $assignmentService,
        LicenseService $licenseService,
        SplitService $splitService,
        ComplaintService $complaintService,
        RenewalService $renewalService,
        TerminationService $terminationService,
        WithdrawalService $withdrawalService
    ) {
        $this->amendmentService = $amendmentService;
        $this->assignmentService = $assignmentService;
        $this->licenseService = $licenseService;
        $this->splitService = $splitService;
        $this->complaintService = $complaintService;
        $this->renewalService = $renewalService;
        $this->terminationService = $terminationService;
        $this->withdrawalService = $withdrawalService;
    }

    /**
     * Ensure the authenticated user is an active AuthorityStaff member.
     */
    private function ensureActiveStaff(Request $request): ?JsonResponse
    {
        $user = $request->user();
        if (!$user instanceof AuthorityStaff) {
            return response()->json(['message' => 'Unauthorized - Staff only'], 403);
        }

        if (!$user->is_active) {
            return response()->json(['message' => 'Staff account is inactive'], 403);
        }

        if (!in_array($user->role, ['FORMALITY_OFFICER', 'EXAMINER', 'AUTH_ADMIN'], true)) {
            return response()->json(['message' => 'Unauthorized - Insufficient staff role'], 403);
        }

        return null;
    }

    /**
     * List all pending requests for staff review.
     */
    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->ensureActiveStaff($request)) {
            return $denied;
        }

        $validated = $request->validate([
            'type' => 'nullable|string|in:' . implode(',', array_column(RequestType::cases(), 'value')),
            'status' => 'nullable|string|in:' . implode(',', array_column(RequestStatus::cases(), 'value')),
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $query = ApplicationRequest::with([
            'application',
            'creator',
            'amendment',
            'assignment',
            'license',
            'complaint',
            'renewal',
            'termination',
            'withdrawal',
            'feeQuote',
        ]);

        // Always exclude drafts for staff
        $query->where('status', '!=', RequestStatus::DRAFT->value);

        // Filter by status if provided
        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (!empty($validated['type'])) {
            $query->where('type', $validated['type']);
        }

        // Only show requests where fee is paid
        $query->whereHas('feeQuote', function ($q) {
            $q->where('status', 'PAID');
        });

        $perPage = $validated['per_page'] ?? 20;
        $requests = $query->orderBy('request_date', 'asc')->paginate($perPage);

        return response()->json([
            'data' => ApplicationRequestResource::collection($requests->items()),
            'meta' => [
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
                'per_page' => $requests->perPage(),
                'total' => $requests->total(),
            ],
        ]);
    }

    /**
     * Show a specific request for review.
     */
    public function show(Request $httpRequest, int $requestId): JsonResponse
    {
        if ($denied = $this->ensureActiveStaff($httpRequest)) {
            return $denied;
        }

        $request = ApplicationRequest::with([
            'application',
            'creator',
            'amendment',
            'amendment.pendingVersion',
            'assignment',
            'assignment.assignor',
            'assignment.assignee',
            'license',
            'license.licensor',
            'license.licensees.licensee',
            'complaint',
            'renewal',
            'termination',
            'withdrawal',
            'attachments',
            'attachments.file',
            'feeQuote',
            'feeQuote.lines',
        ])->findOrFail($requestId);

        return response()->json([
            'data' => new ApplicationRequestResource($request),
        ]);
    }

    /**
     * Start examining a request.
     */
    public function startExamination(Request $httpRequest, int $requestId): JsonResponse
    {
        if ($denied = $this->ensureActiveStaff($httpRequest)) {
            return $denied;
        }

        $applicationRequest = ApplicationRequest::with(['application', 'feeQuote'])->findOrFail($requestId);

        if ($applicationRequest->status !== RequestStatus::SUBMITTED) {
            return response()->json([
                'message' => 'Only submitted requests can be examined.',
            ], 400);
        }

        if (
            $applicationRequest->feeQuote &&
            (float) $applicationRequest->feeQuote->total_amount > 0 &&
            $applicationRequest->feeQuote->status !== 'PAID'
        ) {
            return response()->json([
                'message' => 'Request fee must be paid before starting examination.',
            ], 400);
        }

        $staffId = Auth::id();

        $applicationRequest = DB::transaction(function () use ($applicationRequest, $staffId) {
            if ($applicationRequest->type === RequestType::COMPLAINT) {
                $updated = $this->complaintService->startExamination($applicationRequest, $staffId);
            } else {
                $applicationRequest->update([
                    'status' => RequestStatus::EXAMINING,
                    'processed_by' => $staffId,
                ]);
                $updated = $applicationRequest;
            }

            // Create examination record
            RequestExaminationRecord::create([
                'request_id' => $updated->id,
                'examined_by' => $staffId,
                'action' => 'STARTED',
                'notes' => 'Started examination',
                'examined_at' => now(),
            ]);

            return $updated;
        });

        return response()->json([
            'data' => new ApplicationRequestResource($applicationRequest->fresh([
                'application',
                'creator',
                'amendment',
                'amendment.pendingVersion',
                'assignment',
                'assignment.assignor',
                'assignment.assignee',
                'license',
                'license.licensor',
                'license.licensees.licensee',
                'complaint',
                'renewal',
                'termination',
                'withdrawal',
                'feeQuote',
                'feeQuote.lines',
            ])),
        ]);
    }

    /**
     * Approve a request.
     */
    public function approve(Request $request, int $requestId): JsonResponse
    {
        if ($denied = $this->ensureActiveStaff($request)) {
            return $denied;
        }

        $applicationRequest = ApplicationRequest::findOrFail($requestId);

        if ($applicationRequest->type === RequestType::COMPLAINT) {
            return response()->json([
                'message' => 'Complaint requests must be resolved via the resolve-complaint endpoint.',
            ], 400);
        }

        if ($applicationRequest->status !== RequestStatus::EXAMINING) {
            return response()->json([
                'message' => 'Only requests currently under examination (EXAMINING) can be approved.',
            ], 400);
        }

        $staffId = Auth::id();

        $validated = $request->validate([
            'notes' => 'nullable|string|max:5000',
        ]);

        $service = $this->getServiceForType($applicationRequest->type);
        $approvedRequest = DB::transaction(function () use ($service, $applicationRequest, $staffId, $validated) {
            $approved = $service->approveRequest(
                $applicationRequest,
                $staffId,
                $validated['notes'] ?? null
            );

            // Create examination record
            RequestExaminationRecord::create([
                'request_id' => $approved->id,
                'examined_by' => $staffId,
                'action' => 'APPROVED',
                'notes' => $validated['notes'] ?? 'Request approved',
                'examined_at' => now(),
            ]);

            return $approved;
        });

        return response()->json([
            'data' => new ApplicationRequestResource($approvedRequest->load([
                'application',
                'creator',
                'amendment',
                'assignment',
                'assignment.assignor',
                'assignment.assignee',
                'license',
                'complaint',
                'renewal',
                'termination',
                'withdrawal',
                'feeQuote',
            ])),
            'message' => 'Request approved successfully.',
        ]);
    }

    /**
     * Refuse a request.
     */
    public function refuse(Request $request, int $requestId): JsonResponse
    {
        if ($denied = $this->ensureActiveStaff($request)) {
            return $denied;
        }

        $applicationRequest = ApplicationRequest::findOrFail($requestId);

        if ($applicationRequest->type === RequestType::COMPLAINT) {
            return response()->json([
                'message' => 'Complaint requests must be resolved via the resolve-complaint endpoint.',
            ], 400);
        }

        if ($applicationRequest->status !== RequestStatus::EXAMINING) {
            return response()->json([
                'message' => 'Only requests currently under examination (EXAMINING) can be refused.',
            ], 400);
        }

        $staffId = Auth::id();

        $validated = $request->validate([
            'notes' => 'required|string|max:5000',
        ]);

        $service = $this->getServiceForType($applicationRequest->type);
        $refusedRequest = DB::transaction(function () use ($service, $applicationRequest, $staffId, $validated) {
            $refused = $service->refuseRequest(
                $applicationRequest,
                $staffId,
                $validated['notes']
            );

            // Create examination record
            RequestExaminationRecord::create([
                'request_id' => $refused->id,
                'examined_by' => $staffId,
                'action' => 'REFUSED',
                'notes' => $validated['notes'],
                'examined_at' => now(),
            ]);

            return $refused;
        });

        return response()->json([
            'data' => new ApplicationRequestResource($refusedRequest),
            'message' => 'Request refused.',
        ]);
    }

    /**
     * Resolve a complaint with specific resolution.
     */
    public function resolveComplaint(Request $request, int $requestId): JsonResponse
    {
        if ($denied = $this->ensureActiveStaff($request)) {
            return $denied;
        }

        $applicationRequest = ApplicationRequest::with('feeQuote')->findOrFail($requestId);

        if ($applicationRequest->type !== RequestType::COMPLAINT) {
            return response()->json([
                'message' => 'This endpoint is only for complaint requests.',
            ], 400);
        }

        if ($applicationRequest->status !== RequestStatus::EXAMINING) {
            return response()->json([
                'message' => 'Only complaints currently under examination (EXAMINING) can be resolved.',
            ], 400);
        }

        if (
            $applicationRequest->feeQuote &&
            (float) $applicationRequest->feeQuote->total_amount > 0 &&
            $applicationRequest->feeQuote->status !== 'PAID'
        ) {
            return response()->json([
                'message' => 'Complaint fee must be paid before resolving.',
            ], 400);
        }

        $staffId = Auth::id();

        $validated = $request->validate([
            'resolution' => 'required|string|in:' . implode(',', array_column(ComplaintResolution::cases(), 'value')),
            'notes' => 'nullable|string|max:5000',
        ]);

        $resolution = ComplaintResolution::from($validated['resolution']);

        $resolvedRequest = DB::transaction(function () use ($applicationRequest, $staffId, $resolution, $validated) {
            $resolved = $this->complaintService->resolveComplaint(
                $applicationRequest,
                $staffId,
                $resolution,
                $validated['notes'] ?? null
            );

            RequestExaminationRecord::create([
                'request_id' => $resolved->id,
                'examined_by' => $staffId,
                'action' => $resolution === ComplaintResolution::ACCEPTED ? 'APPROVED' : 'REFUSED',
                'notes' => $validated['notes'] ?? "Complaint resolved: {$resolution->value}",
                'examined_at' => now(),
            ]);

            return $resolved;
        });

        return response()->json([
            'data' => new ApplicationRequestResource($resolvedRequest->load(['complaint'])),
            'message' => 'Complaint resolved.',
        ]);
    }

    /**
     * Get the appropriate service for a request type.
     */
    private function getServiceForType(RequestType $type): BaseRequestService
    {
        return match ($type) {
            RequestType::AMENDMENT => $this->amendmentService,
            RequestType::ASSIGNMENT => $this->assignmentService,
            RequestType::LICENSE => $this->licenseService,
            RequestType::SPLIT => $this->splitService,
            RequestType::COMPLAINT => $this->complaintService,
            RequestType::RENEWAL => $this->renewalService,
            RequestType::TERMINATION => $this->terminationService,
            RequestType::WITHDRAWAL => $this->withdrawalService,
            default => throw new \InvalidArgumentException("Unsupported request type: {$type->value}"),
        };
    }
}
