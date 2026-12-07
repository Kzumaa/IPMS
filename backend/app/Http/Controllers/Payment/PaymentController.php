<?php

declare(strict_types=1);

namespace App\Http\Controllers\Payment;

use App\Enums\ApplicationStatus;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use App\Models\Application;
use App\Models\FeeQuote;
use App\Models\MaintenanceSchedule;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService
    ) {}

    private function isOwner(Request $request, ?Application $application): bool
    {
        $user = $request->user();
        return $application !== null
            && $user instanceof User
            && $application->created_by === $user->id;
    }

    /**
     * Create checkout session for application/request fees.
     */
    public function createCheckout(Request $request): JsonResponse
    {
        $request->validate([
            'fee_quote_id' => ['required', 'integer', 'exists:fee_quotes,id'],
            'success_url' => ['required', 'url'],
            'cancel_url' => ['required', 'url'],
        ]);

        $feeQuote = FeeQuote::with(['application', 'request'])->findOrFail($request->fee_quote_id);

        // Check if fee quote is already paid, superseded, or zero amount
        if ($feeQuote->status === 'PAID') {
            return response()->json([
                'error' => 'This fee quote has already been paid',
            ], 400);
        }

        if (in_array($feeQuote->status, ['SUPERSEDED', 'CANCELLED'], true)) {
            return response()->json([
                'error' => 'This fee quote has been superseded by a newer quote.',
            ], 400);
        }

        if ((float) $feeQuote->total_amount <= 0) {
            return response()->json([
                'error' => 'No payment is required for a zero-amount fee quote.',
            ], 400);
        }

        // Authorization check - user must be an applicant who owns the application
        $application = $feeQuote->application;
        if (!$this->isOwner($request, $application)) {
            return response()->json([
                'error' => 'You are not authorized to pay for this application',
            ], 403);
        }

        if ($application->status === ApplicationStatus::DRAFT) {
            return response()->json([
                'error' => 'Please submit the application before paying fees.',
            ], 400);
        }

        if ($feeQuote->request) {
            if ($feeQuote->request->status === RequestStatus::DRAFT) {
                return response()->json([
                    'error' => 'Please submit the request before paying fees.',
                ], 400);
            }
            if ($feeQuote->request->status === RequestStatus::REFUSED) {
                return response()->json([
                    'error' => 'Cannot pay for a refused request.',
                ], 400);
            }
        }

        $result = $this->paymentService->createCheckoutSession(
            $feeQuote,
            $request->success_url,
            $request->cancel_url,
            $request->user()->email
        );

        return response()->json([
            'data' => $result,
        ]);
    }

    /**
     * Create checkout session for maintenance fees.
     */
    public function createMaintenanceCheckout(Request $request, int $scheduleId): JsonResponse
    {
        $request->validate([
            'success_url' => ['required', 'url'],
            'cancel_url' => ['required', 'url'],
        ]);

        $schedule = MaintenanceSchedule::with('protectionTitle.application')->findOrFail($scheduleId);

        // Check if already paid or cancelled / inactive title
        if ($schedule->status === 'PAID') {
            return response()->json([
                'error' => 'This maintenance fee has already been paid',
            ], 400);
        }

        if ($schedule->status === 'CANCELLED' || $schedule->protectionTitle?->status !== 'ACTIVE') {
            return response()->json([
                'error' => 'This maintenance schedule is no longer active or payable.',
            ], 400);
        }

        // Authorization check (created_by column)
        $application = $schedule->protectionTitle?->application;
        if (!$this->isOwner($request, $application)) {
            return response()->json([
                'error' => 'You are not authorized to pay for this maintenance fee',
            ], 403);
        }

        $result = $this->paymentService->createMaintenanceCheckoutSession(
            $schedule,
            $request->success_url,
            $request->cancel_url,
            $request->user()->email
        );

        return response()->json([
            'data' => $result,
        ]);
    }

    /**
     * Get payment status by session ID.
     * This endpoint also verifies with Stripe and syncs the status if needed.
     */
    public function status(Request $request, string $sessionId): JsonResponse
    {
        $existingPayment = Payment::with('application')->byStripeSession($sessionId)->first();

        if (!$existingPayment) {
            return response()->json([
                'error' => 'Payment not found',
            ], 404);
        }

        if (!$this->isOwner($request, $existingPayment->application) && !$request->user()?->isStaff()) {
            return response()->json([
                'error' => 'You are not authorized to view this payment',
            ], 403);
        }

        // Verify with Stripe and sync status if payment is still pending
        $payment = $this->paymentService->verifyAndSyncPaymentStatus($sessionId);

        if (!$payment) {
            return response()->json([
                'error' => 'Payment not found',
            ], 404);
        }

        return response()->json([
            'data' => new PaymentResource($payment->load('feeQuote')),
        ]);
    }

    /**
     * Get all payments for the current user.
     */
    public function myPayments(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user instanceof User) {
            return response()->json([
                'data' => [],
            ]);
        }

        // Get all application IDs for the current user (created_by column)
        $applicationIds = Application::where('created_by', $user->id)
            ->pluck('id');

        $payments = Payment::whereIn('application_id', $applicationIds)
            ->with(['feeQuote', 'application'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'data' => PaymentResource::collection($payments),
        ]);
    }

    /**
     * List payments for an application.
     */
    public function index(Request $request, int $applicationId): JsonResponse
    {
        $application = Application::findOrFail($applicationId);

        // Authorization check (created_by column)
        if (!$this->isOwner($request, $application) && !$request->user()?->isStaff()) {
            return response()->json([
                'error' => 'You are not authorized to view these payments',
            ], 403);
        }

        $payments = Payment::where('application_id', $applicationId)
            ->with('feeQuote')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'data' => PaymentResource::collection($payments),
        ]);
    }

    /**
     * Show single payment.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $payment = Payment::with(['feeQuote', 'application'])->findOrFail($id);

        // Authorization check (created_by column)
        if (!$this->isOwner($request, $payment->application) && !$request->user()?->isStaff()) {
            return response()->json([
                'error' => 'You are not authorized to view this payment',
            ], 403);
        }

        return response()->json([
            'data' => new PaymentResource($payment),
        ]);
    }

    /**
     * Request refund (staff only).
     */
    public function refund(Request $request, int $id): JsonResponse
    {
        // Staff authorization
        if (!$request->user()->isStaff()) {
            return response()->json([
                'error' => 'Only staff members can process refunds',
            ], 403);
        }

        $request->validate([
            'amount' => ['nullable', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $payment = Payment::findOrFail($id);

        try {
            $payment = $this->paymentService->refund(
                $payment,
                $request->amount,
                $request->reason
            );

            return response()->json([
                'data' => new PaymentResource($payment),
                'message' => 'Refund processed successfully',
            ]);
        } catch (\InvalidArgumentException|\Stripe\Exception\ApiErrorException $e) {
            return response()->json([
                'error' => $e->getMessage(),
            ], 400);
        }
    }
}
