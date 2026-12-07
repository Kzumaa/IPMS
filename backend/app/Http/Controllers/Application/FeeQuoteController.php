<?php


namespace App\Http\Controllers\Application;


use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\FeeQuote;
use App\Models\User;
use App\Services\Fee\QuoteGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;


class FeeQuoteController extends Controller
{
    /**
     * Get all active (non-superseded) fee quotes across the current user's applications and requests.
     */
    public function myFeeQuotes(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user instanceof User) {
            return response()->json(['data' => []]);
        }

        $userId = $user->id;

        $quotes = FeeQuote::with(['application', 'request', 'lines'])
            ->whereHas('application', fn($q) => $q->where('created_by', $userId))
            ->where('status', '!=', 'SUPERSEDED')
            // Exclude unsubmitted DRAFT application preview quotes from Fees Management
            ->where(function ($q) {
                $q->where('status', '!=', 'DRAFT')
                    ->orWhereHas('application', fn($aq) => $aq->where('status', '!=', ApplicationStatus::DRAFT->value));
            })
            ->orderByDesc('generated_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn($quote) => [
                'id' => $quote->id,
                'application_id' => $quote->application_id,
                'request_id' => $quote->request_id,
                'request_type' => $quote->request?->type?->value,
                'version' => $quote->version,
                'currency' => $quote->currency,
                'total_amount' => $quote->total_amount,
                'status' => $quote->status,
                'generated_at' => $quote->generated_at?->toISOString(),
                'law_version' => $quote->law_version,
                'application' => $quote->application ? [
                    'id' => $quote->application->id,
                    'filing_number' => $quote->application->app_no,
                    'title' => $quote->application->title,
                    'app_type' => $quote->application->app_type?->value,
                    'status' => $quote->application->status?->value,
                ] : null,
                'request' => $quote->request ? [
                    'id' => $quote->request->id,
                    'type' => $quote->request->type?->value,
                    'status' => $quote->request->status?->value,
                ] : null,
                'lines' => $quote->lines->map(fn($line) => [
                    'id' => $line->id,
                    'fee_quote_id' => $line->fee_quote_id,
                    'fee_code' => $line->fee_code,
                    'label' => $line->label,
                    'units' => $line->units,
                    'unit_price' => $line->unit_price,
                    'amount' => $line->amount,
                    'source' => $line->source,
                ])->values(),
            ]);

        return response()->json(['data' => $quotes]);
    }

    /**
     * Get all active (non-superseded) fee quotes for an application
     */
    public function index(int $applicationId)
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('view', $application);

        $quotes = $application->feeQuotes()
            ->with(['lines', 'request'])
            ->where('status', '!=', 'SUPERSEDED')
            ->orderBy('version', 'desc')
            ->get();

        return response()->json(['data' => $quotes]);
    }

    /**
     * Generate a new fee quote for an application
     */
    public function generate(Request $request, int $applicationId)
    {
        $request->validate([
            'law_version' => ['required', 'string', 'max:20'],
            'currency' => ['nullable', 'string', 'max:10'],
        ]);
        $app = Application::with(['metrics', 'ipcClasses', 'locarnoClasses'])->findOrFail($applicationId);
        $this->authorize('update', $app);

        if (in_array($app->status, [
            ApplicationStatus::GRANTED,
            ApplicationStatus::TERMINATED,
            ApplicationStatus::WITHDRAWN,
        ], true)) {
            return response()->json([
                'message' => 'Cannot generate an application fee quote for a finalized or terminal application.',
            ], 400);
        }

        $hasPaidAppQuote = $app->feeQuotes()
            ->whereNull('request_id')
            ->where('status', 'PAID')
            ->exists();

        if ($hasPaidAppQuote) {
            return response()->json([
                'message' => 'This application already has a paid fee quote.',
            ], 400);
        }

        $quoteStatus = $app->status === ApplicationStatus::DRAFT ? 'DRAFT' : 'PENDING';
        $quote = app(QuoteGenerator::class)->generate(
            $app,
            (string) $request->string('law_version'),
            'VND',
            $quoteStatus
        );
        return response()->json(['data' => $quote->load('lines')]);
    }
}
