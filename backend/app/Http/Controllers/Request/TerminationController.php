<?php

declare(strict_types=1);

namespace App\Http\Controllers\Request;

use App\Enums\RequestType;
use App\Http\Controllers\Controller;
use App\Http\Resources\ApplicationRequestResource;
use App\Models\Application;
use App\Models\ApplicationRequest;
use App\Services\Request\TerminationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TerminationController extends Controller
{
    public function __construct(
        private readonly TerminationService $terminationService
    ) {}

    /**
     * List terminations for an application.
     */
    public function index(int $applicationId): JsonResponse
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('view', $application);

        $terminations = $application->requests()
            ->where('type', RequestType::TERMINATION)
            ->with(['termination', 'feeQuote', 'feeQuote.lines', 'creator'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['data' => ApplicationRequestResource::collection($terminations)]);
    }

    /**
     * Create a new termination request.
     */
    public function store(Request $request, int $applicationId): JsonResponse
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('update', $application);

        $validated = $request->validate([
            'reason' => 'nullable|string|max:2000',
        ]);

        $terminationRequest = $this->terminationService->createTermination(
            $application,
            Auth::id(),
            $validated['reason'] ?? null
        );

        return response()->json([
            'data' => new ApplicationRequestResource($terminationRequest->load(['creator'])),
            'message' => 'Termination request created successfully.',
        ], 201);
    }

    /**
     * Get a specific termination request.
     */
    public function show(int $applicationId, int $requestId): JsonResponse
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('view', $application);

        $request = ApplicationRequest::with(['application', 'creator', 'termination', 'feeQuote', 'feeQuote.lines', 'attachments.file'])
            ->where('application_id', $applicationId)
            ->where('type', RequestType::TERMINATION)
            ->findOrFail($requestId);

        return response()->json(['data' => new ApplicationRequestResource($request)]);
    }

    /**
     * Update a draft termination request.
     */
    public function update(Request $request, int $applicationId, int $requestId): JsonResponse
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('update', $application);

        $terminationRequest = ApplicationRequest::with(['application', 'termination', 'creator', 'feeQuote.lines'])
            ->where('application_id', $applicationId)
            ->where('type', RequestType::TERMINATION)
            ->findOrFail($requestId);

        if (!$terminationRequest->canEdit()) {
            return response()->json([
                'message' => 'Only draft terminations can be updated.',
            ], 400);
        }

        $validated = $request->validate([
            'reason' => 'nullable|string|max:2000',
        ]);

        $updateData = [];
        if (array_key_exists('reason', $validated)) {
            $updateData['reason'] = $validated['reason'];
        }

        $terminationRequest->termination->update($updateData);

        return response()->json([
            'data' => new ApplicationRequestResource($terminationRequest->fresh(['termination', 'creator', 'feeQuote.lines'])),
            'message' => 'Termination updated successfully.',
        ]);
    }

    /**
     * Delete a draft termination request.
     */
    public function destroy(int $applicationId, int $requestId): JsonResponse
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('update', $application);

        $request = ApplicationRequest::with('application')
            ->where('application_id', $applicationId)
            ->where('type', RequestType::TERMINATION)
            ->findOrFail($requestId);

        $this->terminationService->deleteTermination($request);

        return response()->json([
            'message' => 'Termination deleted successfully.',
        ]);
    }

    /**
     * Submit a termination request.
     */
    public function submit(int $applicationId, int $requestId): JsonResponse
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('update', $application);

        $request = ApplicationRequest::with(['application', 'termination', 'feeQuote'])
            ->where('application_id', $applicationId)
            ->where('type', RequestType::TERMINATION)
            ->findOrFail($requestId);

        $submittedRequest = $this->terminationService->submitRequest($request);

        return response()->json([
            'data' => new ApplicationRequestResource($submittedRequest->load(['creator', 'termination', 'feeQuote', 'feeQuote.lines'])),
            'message' => 'Termination submitted successfully.',
        ]);
    }
}
