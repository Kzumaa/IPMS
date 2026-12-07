<?php

namespace App\Services\Application;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\ApplicationMetric;
use App\Models\ApplicationParty;
use App\Repositories\Application\ApplicationRepositoryInterface;
use App\Repositories\ApplicationMetric\ApplicationMetricRepositoryInterface;
use App\Repositories\ApplicationParty\ApplicationPartyRepositoryInterface;
use App\Services\Assignment\AssignmentService;
use App\Services\Fee\QuoteGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class ApplicationService
{
    protected AssignmentService $assignmentService;
    protected QuoteGenerator $quoteGenerator;
    protected ApplicationRepositoryInterface $applicationRepository;
    protected ApplicationMetricRepositoryInterface $applicationMetricRepository;
    protected ApplicationPartyRepositoryInterface $applicationPartyRepository;
    protected VersioningService $versioningService;

    public function __construct(
        AssignmentService $assignmentService,
        QuoteGenerator $quoteGenerator,
        ApplicationRepositoryInterface $applicationRepository,
        ApplicationMetricRepositoryInterface $applicationMetricRepository,
        ApplicationPartyRepositoryInterface $applicationPartyRepository,
        VersioningService $versioningService
    ) {
        $this->assignmentService = $assignmentService;
        $this->quoteGenerator = $quoteGenerator;
        $this->applicationRepository = $applicationRepository;
        $this->applicationMetricRepository = $applicationMetricRepository;
        $this->applicationPartyRepository = $applicationPartyRepository;
        $this->versioningService = $versioningService;
    }
    public function createApplication(array $data): Application
    {
        return DB::transaction(function () use ($data) {
            $user = Auth::user();

            $application = $this->applicationRepository->create([
                'app_type' => $data['app_type'],
                'title' => $data['title'],
                'status' => 'DRAFT',
                'created_by' => $user->id,
                'applicant_is_inventor' => $data['applicant_is_inventor'] ?? false,
                'publication_early_requested' => $data['publication_early_requested'] ?? false,
                'pub_delay_months' => $data['pub_delay_months'] ?? null,
            ]);

            // Create default metrics
            $this->applicationMetricRepository->create([
                'application_id' => $application->id,
            ]);

            // Handle PCT Info
            if (!empty($data['is_pct'])) {
                $application->pctInfo()->create([
                    'pct_app_no' => $data['pct_number'] ?? null,
                    'pct_filing_date' => $data['pct_filing_date'] ?? null,
                    'pct_pub_date' => $data['pct_publication_date'] ?? null,
                ]);
            }

            // Handle SNTC Info (State Budget)
            if (!empty($data['is_state_budget_task'])) {
                $application->sntcInfo()->create([
                    'agency_name' => $data['managing_agency_name'] ?? null,
                    'project_name' => $data['task_name'] ?? null,
                    'project_code' => $data['task_code'] ?? null,
                ]);
            }

            // Handle Priority Claims - Initial creation
            if (isset($data['priority_claims'])) {
                $this->applicationRepository->syncPriorityClaims($application, $data['priority_claims']);
                $this->updateMetrics($application, ['priority_count' => count($data['priority_claims'])]);
            }

            // Handle IPC Classes (Patent/Utility) - Initial creation
            if (!empty($data['ipc_classes'])) {
                $this->applicationRepository->syncIpcClasses($application, $data['ipc_classes']);
                
                $count = count($data['ipc_classes']);
                $this->updateMetrics($application, [
                    'ipc_groups' => $count,
                    'is_user_classified' => true
                ]);
            }

            // Handle Locarno Classes (Industrial Design) - Initial creation
            if (!empty($data['locarno_classes'])) {
                $this->applicationRepository->syncLocarnoClasses($application, $data['locarno_classes']);
                
                $count = count($data['locarno_classes']);
                $this->updateMetrics($application, [
                    'ipc_groups' => $count, // Reuse ipc_groups field for class count
                    'is_user_classified' => true
                ]);
            }

            // Note: Parties are created by the frontend in step 2 of the wizard
            // The frontend pre-populates the form with the logged-in user's data

            return $application;
        });
    }

    public function updateApplication(Application $application, array $data): Application
    {
        return DB::transaction(function () use ($application, $data) {
            $this->applicationRepository->update($application, $data);

            // Handle Priority Claims
            if (isset($data['priority_claims'])) {
                $this->applicationRepository->syncPriorityClaims($application, $data['priority_claims']);

                // Update metric: priority_count
                $this->updateMetrics($application, ['priority_count' => count($data['priority_claims'])]);
            }

            // Handle PCT Info
            if (isset($data['is_pct'])) {
                if ($data['is_pct']) {
                    $application->pctInfo()->updateOrCreate([], [
                        'pct_app_no' => $data['pct_number'] ?? null,
                        'pct_filing_date' => $data['pct_filing_date'] ?? null,
                        'pct_pub_date' => $data['pct_publication_date'] ?? null,
                    ]);
                } else {
                    $application->pctInfo()->delete();
                }
            }

            // Handle SNTC Info
            if (isset($data['is_state_budget_task'])) {
                if ($data['is_state_budget_task']) {
                    $application->sntcInfo()->updateOrCreate([], [
                        'agency_name' => $data['managing_agency_name'] ?? null,
                        'project_name' => $data['task_name'] ?? null,
                        'project_code' => $data['task_code'] ?? null,
                    ]);
                } else {
                    $application->sntcInfo()->delete();
                }
            }

            // Handle IPC Classes (Patent/Utility)
            if (isset($data['ipc_classes'])) {
                $this->applicationRepository->syncIpcClasses($application, $data['ipc_classes']);

                // Update metrics: ipc_groups, is_user_classified
                $count = count($data['ipc_classes']);
                $this->updateMetrics($application, [
                    'ipc_groups' => $count,
                    'is_user_classified' => $count > 0
                ]);
            }

            // Handle Locarno Classes (Industrial Design)
            if (isset($data['locarno_classes'])) {
                $this->applicationRepository->syncLocarnoClasses($application, $data['locarno_classes']);

                // Update metrics: ipc_groups (used for Locarno count too), is_user_classified
                $count = count($data['locarno_classes']);
                $this->updateMetrics($application, [
                    'ipc_groups' => $count,
                    'is_user_classified' => $count > 0
                ]);
            }

            return $application->refresh();
        });
    }

    public function updateMetrics(Application $application, array $data): ApplicationMetric
    {
        return $this->applicationMetricRepository->updateOrCreate(
            ['application_id' => $application->id],
            $data
        );
    }

    public function submitApplication(Application $application): Application
    {
        return DB::transaction(function () use ($application) {
            $application = Application::lockForUpdate()->findOrFail($application->id);

            if ($application->status !== ApplicationStatus::DRAFT) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'status' => 'Application must be in DRAFT status to submit.',
                ]);
            }

            // 1. Validate Files
            $validationResults = $this->validateFiles($application);
            if (!empty($validationResults)) {
                $this->applicationRepository->update($application, ['file_validation_results' => $validationResults]);
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'files' => 'Missing required documents: ' . implode(', ', $validationResults)
                ]);
            }

            // 2. Calculate Deadlines
            $deadlines = $this->calculateDeadlines($application);

            $this->applicationRepository->update($application, [
                'status' => ApplicationStatus::SUBMITTED,
                'filing_date' => now(), // Set filing date on submission
                'submitted_at' => now(), // Set exact submission timestamp for timeline ordering
                'deadlines' => $deadlines,
                'file_validation_results' => null, // Clear errors on success
                'current_version' => 1,
            ]);

            // 3. Generate a finalized PENDING fee quote reflecting final submitted metrics
            $hasPaidAppQuote = $application->feeQuotes()
                ->whereNull('request_id')
                ->where('status', 'PAID')
                ->exists();

            if (!$hasPaidAppQuote) {
                $this->quoteGenerator->generate(
                    $application->fresh(['metrics']),
                    'TT263-2016',
                    'VND',
                    'PENDING'
                );
            }

            // 4. Create initial version snapshot
            $this->versioningService->createInitialVersion($application, Auth::id());

            $this->assignmentService->assignToFormalityExaminer($application);
            return $application->fresh(['metrics', 'parties', 'feeQuotes.request', 'feeQuotes.lines']);
        });
    }

    protected function validateFiles(Application $application): array
    {
        $missing = [];
        $attachments = $application->attachments()
            ->where('is_current', true)
            ->whereNull('request_id')
            ->pluck('doc_type')
            ->toArray();
        \Illuminate\Support\Facades\Log::info('Validating files for app ' . $application->id, ['type' => $application->app_type, 'attachments' => $attachments]);

        // Map requirements based on AppType using DocType enum
        $required = match ($application->app_type) {
            \App\Enums\AppType::PATENT, \App\Enums\AppType::UTILITY => [
                \App\Enums\DocType::DESCRIPTION->value,
                \App\Enums\DocType::CLAIMS->value,
                \App\Enums\DocType::ABSTRACT->value,
            ],
            \App\Enums\AppType::INDUSTRIAL_DESIGN => [
                \App\Enums\DocType::ID_DESCRIPTION->value,
                \App\Enums\DocType::ID_PHOTOS_SET->value,
            ],
            default => []
        };

        foreach ($required as $req) {
            if (!in_array($req, $attachments)) {
                $missing[] = $req;
            }
        }

        // Conditional Check: Priority Claims
        if ($application->priorityClaims()->exists() || ($application->metrics->priority_count ?? 0) > 0) {
            if (!in_array(\App\Enums\DocType::PRIORITY_DOC->value, $attachments)) {
                $missing[] = \App\Enums\DocType::PRIORITY_DOC->value;
            }
        }

        return $missing;
    }

    protected function calculateDeadlines(Application $application): array
    {
        $filingDate = now();
        $deadlines = [];

        // Formality Exam: 1 month from filing (all types)
        $deadlines['formality_exam'] = $filingDate->copy()->addMonth()->toIso8601String();

        if ($application->app_type === \App\Enums\AppType::INDUSTRIAL_DESIGN) {
            // Industrial Design: Deadlines depend on acceptance date
            // Publication: 2 months from acceptance (set on formality exam pass)
            // Substantive Exam: 7 months from publication
            // These will be set by recalculateDeadlinesOnAcceptance() when formality exam passes
            $deadlines['publication'] = null;
            $deadlines['substantive_exam'] = null;
        } else {
            // Patent/Utility
            // Get earliest priority date from priorityClaims relationship
            $priorityDate = $application->priorityClaims()
                ->orderBy('filing_date', 'asc')
                ->first()?->filing_date;

            // Publication: 19th month from priority date or filing date
            $baseDate = $priorityDate ?? $filingDate;
            $deadlines['publication'] = $baseDate->copy()->addMonths(19)->toIso8601String();

            // Substantive Exam Request Deadline (from filing date)
            $months = $application->app_type === \App\Enums\AppType::PATENT ? 42 : 36;
            $deadlines['substantive_exam_request'] = $filingDate->copy()->addMonths($months)->toIso8601String();
        }

        return $deadlines;
    }

    /**
     * Recalculate deadlines for Industrial Design applications when formality exam passes.
     * This sets the publication and substantive exam deadlines based on actual acceptance date.
     */
    public function recalculateDeadlinesOnAcceptance(Application $application): void
    {
        if ($application->app_type !== \App\Enums\AppType::INDUSTRIAL_DESIGN) {
            return;
        }

        $acceptanceDate = now();
        $deadlines = $application->deadlines ?? [];

        // Publication: 2 months from acceptance
        $deadlines['publication'] = $acceptanceDate->copy()->addMonths(2)->toIso8601String();

        // Substantive Exam: 7 months from publication (= 9 months from acceptance)
        $deadlines['substantive_exam'] = $acceptanceDate->copy()->addMonths(9)->toIso8601String();

        $this->applicationRepository->update($application, ['deadlines' => $deadlines]);
    }

    /**
     * Split an application into a new draft application.
     * The new application references the original via origin_application_id.
     *
     * @param Application $original The original application to split from
     * @param int $userId The user creating the split
     * @param array $modifications Optional modifications for the new application (e.g., title)
     * @return Application The newly created draft application
     * @throws \Illuminate\Validation\ValidationException
     */
    public function splitApplication(Application $original, int $userId, array $modifications = []): Application
    {
        // Validate: Cannot split GRANTED or DECLINED applications
        if (in_array($original->status, [ApplicationStatus::GRANTED, ApplicationStatus::DECLINED])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'application' => 'Cannot split an application that has been granted or declined.',
            ]);
        }

        return DB::transaction(function () use ($original, $userId, $modifications) {
            // Create new application in DRAFT status
            $newApplication = $this->applicationRepository->create([
                'app_type' => $original->app_type,
                'title' => $modifications['title'] ?? $original->title . ' (Split)',
                'status' => ApplicationStatus::DRAFT,
                'created_by' => $userId,
                'applicant_is_inventor' => $original->applicant_is_inventor,
                'publication_early_requested' => $original->publication_early_requested,
                'pub_delay_months' => $original->pub_delay_months,
                'origin_application_id' => $original->id,
            ]);

            // Create default metrics
            $this->applicationMetricRepository->create([
                'application_id' => $newApplication->id,
            ]);

            // Copy active parties from original
            $original->load('activeParties');
            foreach ($original->activeParties as $party) {
                $this->applicationPartyRepository->create([
                    'application_id' => $newApplication->id,
                    'role' => $party->role,
                    'user_id' => $party->user_id,
                    'snapshot_name' => $party->snapshot_name,
                    'snapshot_email' => $party->snapshot_email,
                    'snapshot_address' => $party->snapshot_address,
                    'phone' => $party->phone,
                    'id_number' => $party->id_number,
                    'id_type' => $party->id_type,
                    'nationality' => $party->nationality,
                    'nationality_text' => $party->nationality_text,
                    'is_primary' => $party->is_primary,
                    'valid_from' => now()->toDateString(),
                ]);
            }

            // Copy priority claims from original
            foreach ($original->priorityClaims as $claim) {
                $newApplication->priorityClaims()->create([
                    'country_code' => $claim->country_code,
                    'number' => $claim->number,
                    'filing_date' => $claim->filing_date,
                    'kind' => $claim->kind,
                    'agreement_name' => $claim->agreement_name,
                ]);
            }

            return $newApplication->refresh();
        });
    }
}
