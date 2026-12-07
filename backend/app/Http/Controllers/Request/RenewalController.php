<?php

declare(strict_types=1);

namespace App\Http\Controllers\Request;

use App\Enums\RequestType;
use App\Http\Controllers\Controller;
use App\Http\Resources\ApplicationRequestResource;
use App\Models\Application;
use App\Models\ApplicationRequest;
use App\Services\Request\RenewalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RenewalController extends Controller
{
    public function __construct(
        private readonly RenewalService $renewalService
    ) {}

    /**
     * List renewals for an application.
     */
    public function index(int $applicationId): JsonResponse
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('view', $application);

        $renewals = $application->requests()
            ->where('type', RequestType::RENEWAL)
            ->with(['renewal', 'feeQuote', 'feeQuote.lines', 'creator'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['data' => ApplicationRequestResource::collection($renewals)]);
    }

    /**
     * Create a new renewal request.
     */
    public function store(Request $request, int $applicationId): JsonResponse
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('update', $application);

        $renewalRequest = $this->renewalService->createRenewal(
            $application,
            Auth::id()
        );

        return response()->json([
            'data' => new ApplicationRequestResource($renewalRequest->load(['creator'])),
            'message' => 'Renewal request created successfully.',
        ], 201);
    }

    /**
     * Get a specific renewal request.
     */
    public function show(int $applicationId, int $requestId): JsonResponse
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('view', $application);

        $request = ApplicationRequest::with(['application', 'creator', 'renewal', 'feeQuote', 'feeQuote.lines', 'attachments.file'])
            ->where('application_id', $applicationId)
            ->where('type', RequestType::RENEWAL)
            ->findOrFail($requestId);

        return response()->json(['data' => new ApplicationRequestResource($request)]);
    }

    /**
     * Update a draft renewal request.
     */
    public function update(Request $request, int $applicationId, int $requestId): JsonResponse
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('update', $application);

        $renewalRequest = ApplicationRequest::with(['application', 'renewal', 'creator', 'feeQuote.lines'])
            ->where('application_id', $applicationId)
            ->where('type', RequestType::RENEWAL)
            ->findOrFail($requestId);

        if (!$renewalRequest->canEdit()) {
            return response()->json([
                'message' => 'Only draft renewals can be updated.',
            ], 400);
        }

        // Renewal duration is fixed for Industrial Designs, so no update logic for years needed.
        return response()->json([
            'data' => new ApplicationRequestResource($renewalRequest),
            'message' => 'Renewal updated successfully.',
        ]);
    }

    /**
     * Delete a draft renewal request.
     */
    public function destroy(int $applicationId, int $requestId): JsonResponse
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('update', $application);

        $request = ApplicationRequest::with('application')
            ->where('application_id', $applicationId)
            ->where('type', RequestType::RENEWAL)
            ->findOrFail($requestId);

        $this->renewalService->deleteRenewal($request);

        return response()->json([
            'message' => 'Renewal deleted successfully.',
        ]);
    }

    /**
     * Submit a renewal request.
     */
    public function submit(int $applicationId, int $requestId): JsonResponse
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('update', $application);

        $request = ApplicationRequest::with(['application', 'renewal', 'feeQuote'])
            ->where('application_id', $applicationId)
            ->where('type', RequestType::RENEWAL)
            ->findOrFail($requestId);

        $submittedRequest = $this->renewalService->submitRequest($request);

        return response()->json([
            'data' => new ApplicationRequestResource($submittedRequest->load(['creator', 'renewal', 'feeQuote', 'feeQuote.lines'])),
            'message' => 'Renewal submitted successfully.',
        ]);
    }
}
