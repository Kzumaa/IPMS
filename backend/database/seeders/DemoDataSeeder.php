<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ApplicationStatus;
use App\Enums\AppType;
use App\Enums\LicenseType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\StaffRole;
use App\Enums\TransferType;
use App\Models\Application;
use App\Models\ApplicationAssignment;
use App\Models\ApplicationAttachment;
use App\Models\ApplicationMetric;
use App\Models\ApplicationParty;
use App\Models\ApplicationPendingVersion;
use App\Models\ApplicationRequest;
use App\Models\ApplicationVersion;
use App\Models\AuthorityOrg;
use App\Models\AuthorityStaff;
use App\Models\DecisionRecord;
use App\Models\FeeQuote;
use App\Models\FeeQuoteLine;
use App\Models\File;
use App\Models\FormalityExamRecord;
use App\Models\IpcClass;
use App\Models\LocarnoClass;
use App\Models\MaintenanceSchedule;
use App\Models\Payment;
use App\Models\PctInfo;
use App\Models\PriorityClaim;
use App\Models\ProtectionTitle;
use App\Models\RequestAmendment;
use App\Models\RequestAssignment;
use App\Models\RequestComplaint;
use App\Models\RequestExaminationRecord;
use App\Models\RequestLicense;
use App\Models\RequestLicenseLicensee;
use App\Models\RequestRenewal;
use App\Models\SntcInfo;
use App\Models\SubstantiveExamRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class DemoDataSeeder extends Seeder
{
    /**
     * Seed comprehensive, idempotent demo data for all IPMS roles and workflows.
     */
    public function run(): void
    {
        $this->call([
            FeeCatalogSeeder::class,
            RequestFeeCatalogSeeder::class,
            FeeRulesSeeder::class,
        ]);

        $passwordHash = Hash::make('password');

        // 1. Authority Organizations & Staff Accounts
        $hq = AuthorityOrg::firstOrCreate(
            ['name' => 'National Office of Intellectual Property of Vietnam (NOIP)'],
            [
                'org_type' => 'HQ',
                'address' => '386 Nguyen Trai, Thanh Xuan, Hanoi, Vietnam',
            ]
        );

        $dept = AuthorityOrg::firstOrCreate(
            ['name' => 'Patent & Industrial Design Examination Department'],
            [
                'org_type' => 'DEPARTMENT',
                'parent_id' => $hq->id,
                'address' => '386 Nguyen Trai, Thanh Xuan, Hanoi, Vietnam',
            ]
        );

        $admin = $this->seedStaff(
            'admin@ipvietnam.gov.vn',
            'Nguyen Quang Minh',
            StaffRole::AUTH_ADMIN->value,
            $hq->id,
            $passwordHash
        );

        $formalityOfficer = $this->seedStaff(
            'formality@ipvietnam.gov.vn',
            'Tran Thi Lan',
            StaffRole::FORMALITY_OFFICER->value,
            $dept->id,
            $passwordHash,
            $admin->id
        );

        $examiner = $this->seedStaff(
            'examiner@ipvietnam.gov.vn',
            'Le Hoang Nam',
            StaffRole::EXAMINER->value,
            $dept->id,
            $passwordHash,
            $admin->id
        );

        $cashier = $this->seedStaff(
            'cashier@ipvietnam.gov.vn',
            'Pham Thu Ha',
            StaffRole::CASHIER->value,
            $hq->id,
            $passwordHash,
            $admin->id
        );

        // 2. Applicant Accounts
        $applicant = User::updateOrCreate(
            ['email' => 'applicant@example.com'],
            [
                'full_name' => 'Nguyen Van An',
                'password' => $passwordHash,
                'phone' => '0901234567',
                'citizen_id' => '001092004512',
                'org_name' => null,
                'address' => '123 Xuan Thuy, Cau Giay, Hanoi, Vietnam',
                'country' => 'VN',
                'is_org' => false,
            ]
        );

        $companyUser = User::updateOrCreate(
            ['email' => 'company@example.com'],
            [
                'full_name' => 'VietTech Innovations JSC',
                'password' => $passwordHash,
                'phone' => '02838221100',
                'citizen_id' => null,
                'org_name' => 'VietTech Innovations JSC',
                'address' => '456 Nguyen Hue, District 1, Ho Chi Minh City, Vietnam',
                'country' => 'VN',
                'is_org' => true,
            ]
        );

        $partner = User::updateOrCreate(
            ['email' => 'partner@example.com'],
            [
                'full_name' => 'Dr. Tran Minh Khoi',
                'password' => $passwordHash,
                'phone' => '0918456789',
                'citizen_id' => '048085009821',
                'org_name' => null,
                'address' => '78 Bach Dang, Hai Chau, Da Nang, Vietnam',
                'country' => 'VN',
                'is_org' => false,
            ]
        );

        $now = now();

        // 3. Seed 11 Demo Applications Covering All Stages & Modules

        // --- App 1: DRAFT (PATENT) - Ready for Wizard Edit & Submit ---
        $app1 = Application::firstOrCreate(
            [
                'created_by' => $applicant->id,
                'title' => 'AI-Driven Smart Irrigation Controller with Soil Moisture Sensor Fusion',
            ],
            [
                'app_type' => AppType::PATENT,
                'status' => ApplicationStatus::DRAFT,
                'applicant_is_inventor' => true,
                'publication_early_requested' => false,
                'receiving_org_id' => $hq->id,
                'current_version' => 1,
            ]
        );
        $this->seedPrimaryAndInventor($app1, $applicant, $partner, $now->copy()->subDays(3));
        $this->seedMetrics($app1, [
            'description_pages' => 8,
            'abstract_pages' => 1,
            'claims_independent' => 1,
            'claims_total' => 6,
            'drawings_images' => 3,
            'ipc_groups' => 1,
            'has_priority' => false,
            'priority_count' => 0,
            'is_user_classified' => true,
        ]);
        IpcClass::firstOrCreate(
            ['application_id' => $app1->id, 'ipc_code' => 'A01G 25/16'],
            ['version' => '2024.01', 'sort_order' => 1, 'assigned_by_type' => 'APPLICANT', 'assigned_at' => $now->copy()->subDays(3)]
        );
        $this->attachFile($app1, $this->createSamplePdf('demo_app1_description.pdf', 'Specification - AI Smart Irrigation Controller', 'Detailed technical disclosure of multi-sensor soil moisture fusion and adaptive valve control.', $applicant, 8), 'DESCRIPTION');
        $this->attachFile($app1, $this->createSamplePdf('demo_app1_claims.pdf', 'Patent Claims - AI Smart Irrigation Controller', 'Claims 1-6 covering distributed dielectric probe calibration and LoRaWAN gateway scheduling.', $applicant, 2), 'CLAIMS');

        // --- App 2: SUBMITTED (PATENT, SNTC) - Ready for Staff "Start Formality Exam" ---
        $app2Date = $now->copy()->subDays(5);
        $app2 = Application::firstOrCreate(
            [
                'created_by' => $applicant->id,
                'title' => 'Solid-State Lithium-Sulfur Battery Separator Membrane',
            ],
            [
                'app_type' => AppType::PATENT,
                'filing_date' => $app2Date,
                'submitted_at' => $app2Date,
                'status' => ApplicationStatus::SUBMITTED,
                'applicant_is_inventor' => true,
                'publication_early_requested' => true,
                'receiving_org_id' => $hq->id,
                'current_assignee_id' => $formalityOfficer->id,
                'current_version' => 1,
            ]
        );
        $this->seedPrimaryAndInventor($app2, $applicant, null, $app2Date);
        $this->seedMetrics($app2, [
            'description_pages' => 10,
            'abstract_pages' => 1,
            'claims_independent' => 2,
            'claims_total' => 8,
            'drawings_images' => 4,
            'ipc_groups' => 1,
            'has_priority' => false,
            'priority_count' => 0,
            'is_user_classified' => true,
        ]);
        IpcClass::firstOrCreate(
            ['application_id' => $app2->id, 'ipc_code' => 'H01M 50/403'],
            ['version' => '2024.01', 'sort_order' => 1, 'assigned_by_type' => 'APPLICANT', 'assigned_at' => $app2Date]
        );
        SntcInfo::firstOrCreate(
            ['application_id' => $app2->id],
            [
                'agency_name' => 'Ministry of Science and Technology (MOST)',
                'project_name' => 'National Key Program on Clean Energy Storage',
                'project_code' => 'KC.02/24-28',
            ]
        );
        ApplicationAssignment::firstOrCreate(
            ['application_id' => $app2->id, 'stage' => 'FORMALITY_EXAM', 'staff_id' => $formalityOfficer->id],
            [
                'status' => 'ACTIVE',
                'assigned_by_id' => $admin->id,
                'assigned_at' => $app2Date,
                'due_date' => $now->copy()->addDays(25),
                'notes' => 'Assigned for initial formality examination.',
            ]
        );
        $this->seedPatentCoreDocs($app2, 'demo_app2', 'Solid-State Li-S Battery Separator', $applicant);
        $this->seedQuoteWithPayment($app2, 1, [
            ['code' => 'PAT-FILING', 'label' => 'Lệ phí nộp đơn', 'units' => 1, 'unit_price' => 150000],
            ['code' => 'PAT-EXAM-FORMALITY-BASE', 'label' => 'Phí thẩm định hình thức (20% mức thu 900k)', 'units' => 1, 'unit_price' => 180000],
            ['code' => 'PAT-EXAM-SUBSTANTIVE-BASE', 'label' => 'Phí thẩm định nội dung (80% mức thu 900k)', 'units' => 1, 'unit_price' => 720000],
        ], 'PAID', null, $applicant, $app2Date);
        $this->seedInitialVersion($app2, $applicant, $app2Date);

        // --- App 3: SUBMITTED with PENDING FeeQuote (UTILITY -> WAITING_FOR_PAYMENT) ---
        $app3Date = $now->copy()->subDays(2);
        $app3 = Application::firstOrCreate(
            [
                'created_by' => $applicant->id,
                'title' => 'Biodegradable Rice-Husk Thermal Packaging Composite',
            ],
            [
                'app_type' => AppType::UTILITY,
                'filing_date' => $app3Date,
                'submitted_at' => $app3Date,
                'status' => ApplicationStatus::SUBMITTED,
                'applicant_is_inventor' => true,
                'receiving_org_id' => $hq->id,
                'current_version' => 1,
            ]
        );
        $this->seedPrimaryAndInventor($app3, $applicant, null, $app3Date);
        $this->seedMetrics($app3, [
            'description_pages' => 6,
            'abstract_pages' => 1,
            'claims_independent' => 1,
            'claims_total' => 4,
            'drawings_images' => 2,
            'ipc_groups' => 1,
            'has_priority' => false,
            'priority_count' => 0,
            'is_user_classified' => true,
        ]);
        IpcClass::firstOrCreate(
            ['application_id' => $app3->id, 'ipc_code' => 'B65D 65/46'],
            ['version' => '2024.01', 'sort_order' => 1, 'assigned_by_type' => 'APPLICANT', 'assigned_at' => $app3Date]
        );
        $this->attachFile($app3, $this->createSamplePdf('demo_app3_description.pdf', 'Utility Solution Description - Rice-Husk Packaging', 'Compression-molded agricultural byproduct liner with natural starch binder.', $applicant, 6), 'DESCRIPTION');
        $this->attachFile($app3, $this->createSamplePdf('demo_app3_claims.pdf', 'Utility Solution Claims - Rice-Husk Packaging', 'Independent claim 1 and dependent claims 2-4 defining density and moisture barrier layers.', $applicant, 2), 'CLAIMS');
        $this->attachFile($app3, $this->createSamplePdf('demo_app3_abstract.pdf', 'Utility Solution Abstract - Rice-Husk Packaging', 'Biodegradable thermal insulation container fabricated from rice husk silica.', $applicant, 1), 'ABSTRACT');
        $this->seedQuoteWithPayment($app3, 1, [
            ['code' => 'UTL-FILING', 'label' => 'Lệ phí nộp đơn', 'units' => 1, 'unit_price' => 150000],
            ['code' => 'UTL-EXAM-FORMALITY-BASE', 'label' => 'Phí thẩm định hình thức (20% mức thu 900k)', 'units' => 1, 'unit_price' => 180000],
        ], 'PENDING');
        $this->seedInitialVersion($app3, $applicant, $app3Date);

        // --- App 4: FORMALITY_EXAM (INDUSTRIAL_DESIGN) - Ready for Staff Formality + Classification ---
        $app4Date = $now->copy()->subDays(12);
        $app4 = Application::firstOrCreate(
            [
                'created_by' => $applicant->id,
                'title' => 'Ergonomic Foldable Electric Scooter Frame',
            ],
            [
                'app_type' => AppType::INDUSTRIAL_DESIGN,
                'filing_date' => $app4Date,
                'submitted_at' => $app4Date,
                'status' => ApplicationStatus::FORMALITY_EXAM,
                'applicant_is_inventor' => true,
                'receiving_org_id' => $hq->id,
                'current_assignee_id' => $formalityOfficer->id,
                'current_version' => 1,
            ]
        );
        $this->seedPrimaryAndInventor($app4, $applicant, $partner, $app4Date);
        $this->seedMetrics($app4, [
            'id_variants' => 2,
            'id_images_per_variant' => 6,
            'has_priority' => false,
            'priority_count' => 0,
            'is_user_classified' => true,
        ]);
        LocarnoClass::firstOrCreate(
            ['application_id' => $app4->id, 'class_no' => '12', 'subclass_no' => '11'],
            [
                'version' => '14',
                'field_of_use' => 'Personal urban electric mobility',
                'sort_order' => 1,
                'assigned_by_type' => 'APPLICANT',
                'assigned_at' => $app4Date,
            ]
        );
        ApplicationAssignment::firstOrCreate(
            ['application_id' => $app4->id, 'stage' => 'FORMALITY_EXAM', 'staff_id' => $formalityOfficer->id],
            [
                'status' => 'ACTIVE',
                'assigned_by_id' => $admin->id,
                'assigned_at' => $app4Date,
                'due_date' => $now->copy()->addDays(18),
                'notes' => 'Formality check in progress.',
            ]
        );
        $this->attachFile($app4, $this->createSamplePdf('demo_app4_id_desc.pdf', 'Design Description - Ergonomic Foldable Scooter', 'Visual appearance characterized by tapered magnesium alloy stem and concealed latch.', $applicant, 4), 'ID_DESCRIPTION');
        $this->attachFile($app4, $this->createSamplePdf('demo_app4_id_photos.pdf', 'Design Photos Set - Variants 1 & 2', 'Six orthographic views (front, back, left, right, top, bottom) plus perspective views.', $applicant, 12), 'ID_PHOTOS_SET');
        $this->seedQuoteWithPayment($app4, 1, [
            ['code' => 'ID-FILING', 'label' => 'Lệ phí nộp đơn', 'units' => 1, 'unit_price' => 150000],
            ['code' => 'ID-EXAM-BASE', 'label' => 'Phí thẩm định đơn', 'units' => 1, 'unit_price' => 700000],
        ], 'PAID', null, $applicant, $app4Date);
        $this->seedInitialVersion($app4, $applicant, $app4Date);

        // --- App 5: FORMALITY_PASSED (PATENT, PCT + Priority) - Ready for Staff "Publish" ---
        $app5Date = $now->copy()->subDays(28);
        $app5 = Application::firstOrCreate(
            ['app_no' => '1-2026-00105'],
            [
                'app_type' => AppType::PATENT,
                'title' => 'High-Efficiency Perovskite-Silicon Tandem Solar Cell Architecture',
                'filing_date' => $app5Date,
                'submitted_at' => $app5Date,
                'status' => ApplicationStatus::FORMALITY_PASSED,
                'applicant_is_inventor' => false,
                'publication_early_requested' => true,
                'receiving_org_id' => $hq->id,
                'current_assignee_id' => $examiner->id,
                'created_by' => $companyUser->id,
                'current_version' => 1,
            ]
        );
        $this->seedParty($app5, 'APPLICANT', $companyUser, $companyUser->full_name, $companyUser->email, (string) $companyUser->address, (string) $companyUser->phone, true);
        $this->seedParty($app5, 'INVENTOR', $partner, $partner->full_name, $partner->email, (string) $partner->address, (string) $partner->phone, false, $partner->citizen_id, 'CCCD');
        $this->seedMetrics($app5, [
            'description_pages' => 14,
            'abstract_pages' => 1,
            'claims_independent' => 2,
            'claims_total' => 10,
            'drawings_images' => 5,
            'ipc_groups' => 1,
            'has_priority' => true,
            'priority_count' => 1,
            'is_user_classified' => false,
        ]);
        IpcClass::firstOrCreate(
            ['application_id' => $app5->id, 'ipc_code' => 'H10K 39/15'],
            [
                'version' => '2024.01',
                'sort_order' => 1,
                'assigned_by_type' => 'STAFF',
                'assigned_by_id' => $formalityOfficer->id,
                'assigned_at' => $now->copy()->subDays(10),
            ]
        );
        PctInfo::firstOrCreate(
            ['application_id' => $app5->id],
            [
                'pct_app_no' => 'PCT/VN2025/000042',
                'pct_filing_date' => $now->copy()->subMonths(14),
                'pct_pub_no' => 'WO2025/112233',
                'pct_pub_date' => $now->copy()->subMonths(8),
                'amended_on_national_phase' => false,
            ]
        );
        PriorityClaim::firstOrCreate(
            ['application_id' => $app5->id, 'number' => '2024-088192', 'country_code' => 'JP'],
            [
                'kind' => 'PARIS',
                'filing_date' => $now->copy()->subMonths(20),
                'agreement_name' => 'Paris Convention',
            ]
        );
        FormalityExamRecord::firstOrCreate(
            ['application_id' => $app5->id, 'result' => 'PASS'],
            [
                'examiner_id' => $formalityOfficer->id,
                'exam_date' => $now->copy()->subDays(9),
                'notes' => 'Formal documents, PCT national phase entry, and Paris priority certified.',
            ]
        );
        ApplicationAssignment::firstOrCreate(
            ['application_id' => $app5->id, 'stage' => 'FORMALITY_EXAM', 'staff_id' => $formalityOfficer->id],
            [
                'status' => 'COMPLETED',
                'assigned_by_id' => $admin->id,
                'assigned_at' => $app5Date,
                'completed_at' => $now->copy()->subDays(9),
                'notes' => 'Formality passed; handed over to substantive examiner.',
            ]
        );
        $this->seedPatentCoreDocs($app5, 'demo_app5', 'Perovskite-Silicon Tandem Solar Cell', $companyUser);
        $this->attachFile($app5, $this->createSamplePdf('demo_app5_priority.pdf', 'Certified Priority Document JP 2024-088192', 'Priority certificate issued by Japan Patent Office for tandem photovoltaic cell.', $companyUser, 4), 'PRIORITY_DOC');
        $this->seedQuoteWithPayment($app5, 1, [
            ['code' => 'PAT-FILING', 'label' => 'Lệ phí nộp đơn', 'units' => 1, 'unit_price' => 150000],
            ['code' => 'PAT-EXAM-FORMALITY-BASE', 'label' => 'Phí thẩm định hình thức (20% mức thu 900k)', 'units' => 1, 'unit_price' => 180000],
            ['code' => 'PAT-PRIORITY-EXAM', 'label' => 'Phí thẩm định yêu cầu hưởng quyền ưu tiên', 'units' => 1, 'unit_price' => 600000],
        ], 'PAID', null, $companyUser, $app5Date);
        $this->seedInitialVersion($app5, $companyUser, $app5Date);

        // --- App 6: SUB_EXAM (PATENT, v1->v2 History) - Ready for Substantive Exam & Decision ---
        $app6Date = $now->copy()->subMonths(5);
        $app6 = Application::firstOrCreate(
            ['app_no' => '1-2025-00412'],
            [
                'app_type' => AppType::PATENT,
                'title' => 'Low-Latency Edge Neural Speech Recognition Chip for Vietnamese Dialects',
                'filing_date' => $app6Date,
                'submitted_at' => $app6Date,
                'status' => ApplicationStatus::SUB_EXAM,
                'applicant_is_inventor' => true,
                'receiving_org_id' => $hq->id,
                'current_assignee_id' => $examiner->id,
                'created_by' => $applicant->id,
                'current_version' => 2,
            ]
        );
        $this->seedPrimaryAndInventor($app6, $applicant, $partner, $app6Date);
        $this->seedMetrics($app6, [
            'description_pages' => 12,
            'abstract_pages' => 1,
            'claims_independent' => 2,
            'claims_total' => 9,
            'drawings_images' => 4,
            'ipc_groups' => 2,
            'has_priority' => false,
            'priority_count' => 0,
            'is_user_classified' => true,
        ]);
        IpcClass::firstOrCreate(
            ['application_id' => $app6->id, 'ipc_code' => 'G10L 15/16'],
            ['version' => '2024.01', 'sort_order' => 1, 'assigned_by_type' => 'STAFF', 'assigned_by_id' => $examiner->id, 'assigned_at' => $now->copy()->subMonths(4)]
        );
        IpcClass::firstOrCreate(
            ['application_id' => $app6->id, 'ipc_code' => 'G06N 3/063'],
            ['version' => '2024.01', 'sort_order' => 2, 'assigned_by_type' => 'STAFF', 'assigned_by_id' => $examiner->id, 'assigned_at' => $now->copy()->subMonths(4)]
        );
        FormalityExamRecord::firstOrCreate(
            ['application_id' => $app6->id, 'result' => 'PASS'],
            ['examiner_id' => $formalityOfficer->id, 'exam_date' => $now->copy()->subMonths(4), 'notes' => 'Formality passed without deficiency.']
        );
        SubstantiveExamRecord::firstOrCreate(
            ['application_id' => $app6->id, 'result' => 'OBJECTION'],
            ['examiner_id' => $examiner->id, 'exam_date' => $now->copy()->subDays(40), 'notes' => 'Office action issued regarding Claim 1 hardware quantization clarity; applicant response received.']
        );
        ApplicationAssignment::firstOrCreate(
            ['application_id' => $app6->id, 'stage' => 'SUBSTANTIVE_EXAM', 'staff_id' => $examiner->id],
            [
                'status' => 'ACTIVE',
                'assigned_by_id' => $admin->id,
                'assigned_at' => $now->copy()->subMonths(3),
                'due_date' => $now->copy()->addDays(20),
                'notes' => 'Final substantive review after applicant response.',
            ]
        );
        $this->seedPatentCoreDocs($app6, 'demo_app6', 'Edge Neural Speech Chip', $applicant);
        $this->seedQuoteWithPayment($app6, 1, [
            ['code' => 'PAT-FILING', 'label' => 'Lệ phí nộp đơn', 'units' => 1, 'unit_price' => 150000],
            ['code' => 'PAT-EXAM-FORMALITY-BASE', 'label' => 'Phí thẩm định hình thức (20% mức thu 900k)', 'units' => 1, 'unit_price' => 180000],
            ['code' => 'PAT-EXAM-SUBSTANTIVE-BASE', 'label' => 'Phí thẩm định nội dung (80% mức thu 900k)', 'units' => 1, 'unit_price' => 720000],
        ], 'PAID', null, $applicant, $app6Date);
        $this->seedInitialVersion($app6, $applicant, $app6Date);
        ApplicationVersion::firstOrCreate(
            ['application_id' => $app6->id, 'version_number' => 2],
            [
                'snapshot_data' => [
                    'title' => $app6->title,
                    'app_type' => $app6->app_type->value,
                    'applicant_is_inventor' => true,
                    'metrics' => [
                        'description_pages' => 12,
                        'abstract_pages' => 1,
                        'claims_independent' => 2,
                        'claims_total' => 9,
                    ],
                ],
                'change_summary' => 'Clarified tonal acoustic weight quantization in Claims 1-4.',
                'field_changes' => [
                    'title' => [
                        'old' => 'Edge Neural Speech Recognition Chip',
                        'new' => $app6->title,
                    ],
                    'metrics' => [
                        'old' => ['description_pages' => 10, 'claims_total' => 7],
                        'new' => ['description_pages' => 12, 'claims_total' => 9],
                    ],
                ],
                'created_by' => $applicant->id,
                'created_at' => $now->copy()->subDays(25),
            ]
        );

        // --- App 7: UNDER_AMENDMENT (PATENT + Edit-Mode Amendment with PendingVersion) ---
        $app7Date = $now->copy()->subMonths(4);
        $oldApp7Title = 'Automated Aquaculture Water Quality Monitoring Buoy';
        $newApp7Title = 'Solar-Assisted Automated Aquaculture Water Quality Monitoring Buoy';
        $app7 = Application::firstOrCreate(
            ['app_no' => '1-2025-00588'],
            [
                'app_type' => AppType::PATENT,
                'title' => $oldApp7Title,
                'filing_date' => $app7Date,
                'submitted_at' => $app7Date,
                'status' => ApplicationStatus::UNDER_AMENDMENT,
                'previous_status' => ApplicationStatus::PUBLISHED,
                'applicant_is_inventor' => true,
                'receiving_org_id' => $hq->id,
                'current_assignee_id' => $examiner->id,
                'created_by' => $applicant->id,
                'current_version' => 1,
            ]
        );
        $this->seedPrimaryAndInventor($app7, $applicant, null, $app7Date);
        $this->seedMetrics($app7, [
            'description_pages' => 10,
            'abstract_pages' => 1,
            'claims_independent' => 1,
            'claims_total' => 8,
            'drawings_images' => 3,
            'ipc_groups' => 1,
            'has_priority' => false,
            'priority_count' => 0,
            'is_user_classified' => true,
        ]);
        IpcClass::firstOrCreate(
            ['application_id' => $app7->id, 'ipc_code' => 'G01N 33/18'],
            ['version' => '2024.01', 'sort_order' => 1, 'assigned_by_type' => 'APPLICANT', 'assigned_at' => $app7Date]
        );
        FormalityExamRecord::firstOrCreate(
            ['application_id' => $app7->id, 'result' => 'PASS'],
            ['examiner_id' => $formalityOfficer->id, 'exam_date' => $now->copy()->subMonths(3), 'notes' => 'Formality passed and published.']
        );
        $this->seedPatentCoreDocs($app7, 'demo_app7', 'Aquaculture Monitoring Buoy', $applicant);
        $this->seedQuoteWithPayment($app7, 1, [
            ['code' => 'PAT-FILING', 'label' => 'Lệ phí nộp đơn', 'units' => 1, 'unit_price' => 150000],
            ['code' => 'PAT-EXAM-FORMALITY-BASE', 'label' => 'Phí thẩm định hình thức (20% mức thu 900k)', 'units' => 1, 'unit_price' => 180000],
        ], 'PAID', null, $applicant, $app7Date);
        $this->seedInitialVersion($app7, $applicant, $app7Date);

        $amendReq = ApplicationRequest::firstOrCreate(
            ['application_id' => $app7->id, 'type' => RequestType::AMENDMENT, 'created_by' => $applicant->id],
            [
                'status' => RequestStatus::EXAMINING,
                'request_date' => $now->copy()->subDays(4),
                'processed_by' => $examiner->id,
            ]
        );
        RequestExaminationRecord::firstOrCreate(
            ['request_id' => $amendReq->id, 'action' => 'STARTED'],
            [
                'examined_by' => $examiner->id,
                'notes' => 'Reviewing edit-mode amendment diff and updated claims count.',
                'examined_at' => $now->copy()->subDays(2),
            ]
        );
        $this->seedQuoteWithPayment($app7, 2, [
            ['code' => 'PAT-REQ-AMEND', 'label' => 'Phí thẩm định yêu cầu sửa đổi đơn', 'units' => 1, 'unit_price' => 160000],
        ], 'PAID', $amendReq->id, $applicant, $now->copy()->subDays(4));

        $pendingVersion = ApplicationPendingVersion::firstOrCreate(
            ['request_id' => $amendReq->id],
            [
                'application_id' => $app7->id,
                'version_number' => 2,
                'proposed_data' => [
                    'title' => $newApp7Title,
                    'applicant_is_inventor' => true,
                    'metrics' => [
                        'description_pages' => 12,
                        'abstract_pages' => 1,
                        'claims_independent' => 1,
                        'claims_total' => 10,
                        'drawings_images' => 3,
                    ],
                    'priority_claims' => [
                        [
                            'kind' => 'VN_FIRST',
                            'country_code' => 'VN',
                            'number' => '1-2025-00110',
                            'filing_date' => $now->copy()->subMonths(6)->toDateString(),
                        ],
                    ],
                ],
                'changed_fields' => ['title', 'metrics', 'priority_claims'],
                'field_changes' => [
                    'title' => ['old' => $oldApp7Title, 'new' => $newApp7Title],
                    'metrics' => [
                        'old' => [
                            'description_pages' => 10,
                            'abstract_pages' => 1,
                            'claims_independent' => 1,
                            'claims_total' => 8,
                            'drawings_images' => 3,
                        ],
                        'new' => [
                            'description_pages' => 12,
                            'abstract_pages' => 1,
                            'claims_independent' => 1,
                            'claims_total' => 10,
                            'drawings_images' => 3,
                        ],
                    ],
                    'priority_claims' => [
                        'added' => [
                            [
                                'kind' => 'VN_FIRST',
                                'country_code' => 'VN',
                                'number' => '1-2025-00110',
                                'filing_date' => $now->copy()->subMonths(6)->toDateString(),
                            ],
                        ],
                        'removed' => [],
                    ],
                ],
                'created_by' => $applicant->id,
                'created_at' => $now->copy()->subDays(4),
            ]
        );
        RequestAmendment::firstOrCreate(
            ['request_id' => $amendReq->id],
            [
                'section' => ['BASIC_INFO', 'METRICS', 'PRIORITY'],
                'change_summary' => 'Updated invention title to specify solar-assisted power, expanded specification & claims, and added domestic priority claim.',
                'pending_version_id' => $pendingVersion->id,
            ]
        );

        // --- App 8: GRANTED (PATENT + Title + Maintenance + Approved License + Submitted Assignment) ---
        $app8Date = $now->copy()->subYears(3);
        $app8Expiry = $app8Date->copy()->addYears(20);
        $app8Issue = $app8Date->copy()->addMonths(14);
        $app8 = Application::firstOrCreate(
            ['app_no' => '1-2023-00219'],
            [
                'app_type' => AppType::PATENT,
                'title' => 'Smart Grid Real-Time Fault Localization Relay',
                'filing_date' => $app8Date,
                'submitted_at' => $app8Date,
                'expiry_date' => $app8Expiry->toDateString(),
                'status' => ApplicationStatus::GRANTED,
                'applicant_is_inventor' => true,
                'receiving_org_id' => $hq->id,
                'current_assignee_id' => $examiner->id,
                'created_by' => $applicant->id,
                'current_version' => 1,
            ]
        );
        $this->seedPrimaryAndInventor($app8, $applicant, $partner, $app8Date);
        $this->seedMetrics($app8, [
            'description_pages' => 16,
            'abstract_pages' => 1,
            'claims_independent' => 2,
            'claims_total' => 12,
            'drawings_images' => 5,
            'ipc_groups' => 1,
            'has_priority' => false,
            'priority_count' => 0,
            'is_user_classified' => true,
        ]);
        IpcClass::firstOrCreate(
            ['application_id' => $app8->id, 'ipc_code' => 'H02H 7/26'],
            ['version' => '2023.01', 'sort_order' => 1, 'assigned_by_type' => 'STAFF', 'assigned_by_id' => $examiner->id, 'assigned_at' => $app8Date->copy()->addMonths(2)]
        );
        FormalityExamRecord::firstOrCreate(
            ['application_id' => $app8->id, 'result' => 'PASS'],
            ['examiner_id' => $formalityOfficer->id, 'exam_date' => $app8Date->copy()->addMonths(1), 'notes' => 'Formality approved.']
        );
        SubstantiveExamRecord::firstOrCreate(
            ['application_id' => $app8->id, 'result' => 'ACCEPTABLE'],
            ['examiner_id' => $examiner->id, 'exam_date' => $app8Issue->copy()->subDays(15), 'notes' => 'Novelty, inventive step, and industrial applicability confirmed.']
        );
        DecisionRecord::firstOrCreate(
            ['application_id' => $app8->id, 'type' => 'GRANT'],
            ['decision_date' => $app8Issue, 'notes' => 'Patent granted for 20 years from filing date.']
        );
        $title8 = ProtectionTitle::firstOrCreate(
            ['application_id' => $app8->id],
            [
                'registration_number' => 'VN-1-0038421',
                'issue_date' => $app8Issue,
                'expiry_date' => $app8Expiry,
                'status' => 'ACTIVE',
            ]
        );
        foreach (range(1, 5) as $year) {
            $isPaid = $year <= 2;
            MaintenanceSchedule::firstOrCreate(
                ['protection_title_id' => $title8->id, 'year' => $year],
                [
                    'due_date' => $year === 3 ? $now->copy()->addDays(45) : $app8Date->copy()->addYears($year),
                    'amount' => 100000,
                    'status' => $isPaid ? 'PAID' : 'PENDING',
                    'paid_at' => $isPaid ? $app8Date->copy()->addYears($year)->subDays(10) : null,
                ]
            );
        }
        $this->seedPatentCoreDocs($app8, 'demo_app8', 'Smart Grid Fault Localization Relay', $applicant);
        $this->attachFile($app8, $this->createSamplePdf('demo_app8_certificate.pdf', 'Patent Certificate VN-1-0038421', 'Granted to Nguyen Van An for Smart Grid Real-Time Fault Localization Relay.', $applicant, 1), 'CERTIFICATE');
        $this->seedQuoteWithPayment($app8, 1, [
            ['code' => 'PAT-FILING', 'label' => 'Lệ phí nộp đơn', 'units' => 1, 'unit_price' => 150000],
            ['code' => 'PAT-EXAM-FORMALITY-BASE', 'label' => 'Phí thẩm định hình thức (20% mức thu 900k)', 'units' => 1, 'unit_price' => 180000],
            ['code' => 'PAT-EXAM-SUBSTANTIVE-BASE', 'label' => 'Phí thẩm định nội dung (80% mức thu 900k)', 'units' => 1, 'unit_price' => 720000],
        ], 'PAID', null, $applicant, $app8Date);
        $this->seedInitialVersion($app8, $applicant, $app8Date);

        // Approved License on App 8 (Company holds active license -> "Licensed to Me" for company@example.com)
        $licReq8 = ApplicationRequest::firstOrCreate(
            ['application_id' => $app8->id, 'type' => RequestType::LICENSE, 'created_by' => $applicant->id],
            [
                'status' => RequestStatus::APPROVED,
                'request_date' => $now->copy()->subMonths(6),
                'processed_date' => $now->copy()->subMonths(5),
                'processed_by' => $admin->id,
                'processing_notes' => 'License agreement verified and recorded.',
            ]
        );
        RequestLicense::firstOrCreate(
            ['request_id' => $licReq8->id],
            [
                'licensor_user_id' => $applicant->id,
                'license_type' => LicenseType::NON_EXCLUSIVE,
                'scope_territory' => 'Vietnam',
                'scope_products' => 'Substation protection relays and grid telemetry firmware',
                'valid_from' => $now->copy()->subMonths(5)->toDateString(),
                'valid_to' => $now->copy()->addYears(5)->toDateString(),
                'contract_number' => 'LIC-2025-0088',
            ]
        );
        RequestLicenseLicensee::firstOrCreate([
            'request_id' => $licReq8->id,
            'licensee_user_id' => $companyUser->id,
        ]);
        $this->seedParty(
            $app8,
            'LICENSEE',
            $companyUser,
            $companyUser->full_name,
            $companyUser->email,
            (string) $companyUser->address,
            (string) $companyUser->phone,
            false,
            null,
            null,
            $now->copy()->subMonths(5)->toDateString(),
            null,
            $licReq8->id
        );
        $this->seedQuoteWithPayment($app8, 2, [
            ['code' => 'PAT-LICENSE-CERT', 'label' => 'Lệ phí cấp Giấy chứng nhận đăng ký hợp đồng', 'units' => 1, 'unit_price' => 120000],
            ['code' => 'PAT-LICENSE-EXAM', 'label' => 'Phí thẩm định hồ sơ đăng ký hợp đồng', 'units' => 1, 'unit_price' => 230000],
            ['code' => 'PAT-LICENSE-PUB', 'label' => 'Phí công bố Quyết định ghi nhận chuyển quyền sử dụng', 'units' => 1, 'unit_price' => 120000],
            ['code' => 'PAT-LICENSE-REG', 'label' => 'Phí đăng bạ Quyết định ghi nhận chuyển quyền sử dụng', 'units' => 1, 'unit_price' => 120000],
        ], 'PAID', $licReq8->id, $applicant, $now->copy()->subMonths(6));

        // Submitted Assignment on App 8 (Applicant -> Partner) - Ready for Staff Ownership Transfer Demo
        $assignReq8 = ApplicationRequest::firstOrCreate(
            ['application_id' => $app8->id, 'type' => RequestType::ASSIGNMENT, 'created_by' => $applicant->id],
            [
                'status' => RequestStatus::SUBMITTED,
                'request_date' => $now->copy()->subDays(1),
            ]
        );
        RequestAssignment::firstOrCreate(
            ['request_id' => $assignReq8->id],
            [
                'assignor_user_id' => $applicant->id,
                'assignee_user_id' => $partner->id,
                'transfer_type' => TransferType::CONTRACT,
                'contract_number' => 'ASN-2026-0014',
                'contract_date' => $now->copy()->subDays(3)->toDateString(),
            ]
        );
        $this->seedQuoteWithPayment($app8, 3, [
            ['code' => 'PAT-REQ-ASSIGN', 'label' => 'Phí ghi nhận chuyển nhượng quyền sở hữu', 'units' => 1, 'unit_price' => 160000],
        ], 'PAID', $assignReq8->id, $applicant, $now->copy()->subDays(1));

        // --- App 9: GRANTED (INDUSTRIAL_DESIGN + Approved License to Applicant + Unpaid RENEWAL) ---
        $app9Date = $now->copy()->subYears(5)->addMonths(4);
        $app9Expiry = $app9Date->copy()->addYears(5); // Expires ~4 months from now (inside 6-month renewal window)
        $app9Issue = $app9Date->copy()->addMonths(8);
        $app9 = Application::firstOrCreate(
            ['app_no' => '3-2021-00774'],
            [
                'app_type' => AppType::INDUSTRIAL_DESIGN,
                'title' => 'Minimalist Modular Ceramic Coffee Dripper',
                'filing_date' => $app9Date,
                'submitted_at' => $app9Date,
                'expiry_date' => $app9Expiry->toDateString(),
                'status' => ApplicationStatus::GRANTED,
                'applicant_is_inventor' => false,
                'receiving_org_id' => $hq->id,
                'current_assignee_id' => $examiner->id,
                'created_by' => $companyUser->id,
                'current_version' => 1,
            ]
        );
        $this->seedParty($app9, 'APPLICANT', $companyUser, $companyUser->full_name, $companyUser->email, (string) $companyUser->address, (string) $companyUser->phone, true);
        $this->seedParty($app9, 'INVENTOR', $partner, $partner->full_name, $partner->email, (string) $partner->address, (string) $partner->phone, false, $partner->citizen_id, 'CCCD');
        $this->seedMetrics($app9, [
            'id_variants' => 1,
            'id_images_per_variant' => 6,
            'has_priority' => false,
            'priority_count' => 0,
            'is_user_classified' => true,
        ]);
        LocarnoClass::firstOrCreate(
            ['application_id' => $app9->id, 'class_no' => '07', 'subclass_no' => '01'],
            ['version' => '13', 'field_of_use' => 'Coffee brewing ceramic ware', 'sort_order' => 1, 'assigned_by_type' => 'STAFF', 'assigned_by_id' => $formalityOfficer->id, 'assigned_at' => $app9Date->copy()->addMonth()]
        );
        FormalityExamRecord::firstOrCreate(
            ['application_id' => $app9->id, 'result' => 'PASS'],
            ['examiner_id' => $formalityOfficer->id, 'exam_date' => $app9Date->copy()->addMonth(), 'notes' => 'Design photos complete.']
        );
        SubstantiveExamRecord::firstOrCreate(
            ['application_id' => $app9->id, 'result' => 'ACCEPTABLE'],
            ['examiner_id' => $examiner->id, 'exam_date' => $app9Issue->copy()->subDays(10), 'notes' => 'Design meets novelty and distinctiveness requirements.']
        );
        DecisionRecord::firstOrCreate(
            ['application_id' => $app9->id, 'type' => 'GRANT'],
            ['decision_date' => $app9Issue, 'notes' => 'Industrial Design Patent granted for 5 years.']
        );
        ProtectionTitle::firstOrCreate(
            ['application_id' => $app9->id],
            [
                'registration_number' => 'VN-3-0031905',
                'issue_date' => $app9Issue,
                'expiry_date' => $app9Expiry,
                'status' => 'ACTIVE',
            ]
        );
        $this->attachFile($app9, $this->createSamplePdf('demo_app9_id_desc.pdf', 'Design Description - Modular Ceramic Coffee Dripper', 'Ribbed spiral inner geometry with detachable base ring.', $companyUser, 3), 'ID_DESCRIPTION');
        $this->attachFile($app9, $this->createSamplePdf('demo_app9_id_photos.pdf', 'Design Photos Set - Modular Ceramic Dripper', 'Orthographic views of ceramic coffee dripper body and base.', $companyUser, 6), 'ID_PHOTOS_SET');
        $this->seedQuoteWithPayment($app9, 1, [
            ['code' => 'ID-FILING', 'label' => 'Lệ phí nộp đơn', 'units' => 1, 'unit_price' => 150000],
            ['code' => 'ID-EXAM-BASE', 'label' => 'Phí thẩm định đơn', 'units' => 1, 'unit_price' => 700000],
        ], 'PAID', null, $companyUser, $app9Date);
        $this->seedInitialVersion($app9, $companyUser, $app9Date);

        // Active Licensee for applicant@example.com -> shows in applicant's "Assets -> Licensed to Me"
        $licReq9 = ApplicationRequest::firstOrCreate(
            ['application_id' => $app9->id, 'type' => RequestType::LICENSE, 'created_by' => $companyUser->id],
            [
                'status' => RequestStatus::APPROVED,
                'request_date' => $now->copy()->subYear(),
                'processed_date' => $now->copy()->subMonths(11),
                'processed_by' => $admin->id,
                'processing_notes' => 'Recorded design license.',
            ]
        );
        RequestLicense::firstOrCreate(
            ['request_id' => $licReq9->id],
            [
                'licensor_user_id' => $companyUser->id,
                'license_type' => LicenseType::EXCLUSIVE,
                'scope_territory' => 'Northern Vietnam',
                'scope_products' => 'Handcrafted stoneware coffee drippers',
                'valid_from' => $now->copy()->subMonths(11)->toDateString(),
                'valid_to' => $app9Expiry->toDateString(),
                'contract_number' => 'LIC-2025-0019',
            ]
        );
        RequestLicenseLicensee::firstOrCreate([
            'request_id' => $licReq9->id,
            'licensee_user_id' => $applicant->id,
        ]);
        $this->seedParty(
            $app9,
            'LICENSEE',
            $applicant,
            $applicant->full_name,
            $applicant->email,
            (string) $applicant->address,
            (string) $applicant->phone,
            false,
            $applicant->citizen_id,
            'CCCD',
            $now->copy()->subMonths(11)->toDateString(),
            null,
            $licReq9->id
        );

        // Submitted Renewal with PENDING Fee Quote for company@example.com
        $renewReq9 = ApplicationRequest::firstOrCreate(
            ['application_id' => $app9->id, 'type' => RequestType::RENEWAL, 'created_by' => $companyUser->id],
            [
                'status' => RequestStatus::SUBMITTED,
                'request_date' => $now->copy()->subDays(2),
            ]
        );
        RequestRenewal::firstOrCreate(
            ['request_id' => $renewReq9->id],
            [
                'renewal_years' => 5,
                'current_expiration_date' => $app9Expiry->toDateString(),
                'new_expiration_date' => $app9Expiry->copy()->addYears(5)->toDateString(),
            ]
        );
        $this->seedQuoteWithPayment($app9, 2, [
            ['code' => 'ID-REQ-RENEWAL', 'label' => 'Phí gia hạn hiệu lực văn bằng', 'units' => 1, 'unit_price' => 100000],
        ], 'PENDING', $renewReq9->id);

        // --- App 10: COMPLAINING (UTILITY + Active EXAMINING Complaint) ---
        $app10Date = $now->copy()->subMonths(7);
        $app10RefuseDate = $now->copy()->subDays(20);
        $app10 = Application::firstOrCreate(
            ['app_no' => '2-2025-00311'],
            [
                'app_type' => AppType::UTILITY,
                'title' => 'Solar-Powered Ultrasonic Pest Deterrent for Rice Paddies',
                'filing_date' => $app10Date,
                'submitted_at' => $app10Date,
                'status' => ApplicationStatus::COMPLAINING,
                'applicant_is_inventor' => true,
                'receiving_org_id' => $hq->id,
                'current_assignee_id' => $examiner->id,
                'created_by' => $applicant->id,
                'current_version' => 1,
            ]
        );
        $this->seedPrimaryAndInventor($app10, $applicant, null, $app10Date);
        $this->seedMetrics($app10, [
            'description_pages' => 7,
            'abstract_pages' => 1,
            'claims_independent' => 1,
            'claims_total' => 5,
            'drawings_images' => 2,
            'ipc_groups' => 1,
            'has_priority' => false,
            'priority_count' => 0,
            'is_user_classified' => true,
        ]);
        IpcClass::firstOrCreate(
            ['application_id' => $app10->id, 'ipc_code' => 'A01M 29/18'],
            ['version' => '2024.01', 'sort_order' => 1, 'assigned_by_type' => 'APPLICANT', 'assigned_at' => $app10Date]
        );
        FormalityExamRecord::firstOrCreate(
            ['application_id' => $app10->id, 'result' => 'PASS'],
            ['examiner_id' => $formalityOfficer->id, 'exam_date' => $app10Date->copy()->addMonth(), 'notes' => 'Formality approved.']
        );
        SubstantiveExamRecord::firstOrCreate(
            ['application_id' => $app10->id, 'result' => 'REJECTED'],
            ['examiner_id' => $examiner->id, 'exam_date' => $app10RefuseDate->copy()->subDays(2), 'notes' => 'Prior art reference KR-2019-0044112 cited against Claim 1 frequency sweep module.']
        );
        DecisionRecord::firstOrCreate(
            ['application_id' => $app10->id, 'type' => 'REFUSE'],
            ['decision_date' => $app10RefuseDate, 'notes' => 'Refused for lack of novelty over cited prior art.']
        );
        $this->seedPatentCoreDocs($app10, 'demo_app10', 'Ultrasonic Rice Pest Deterrent', $applicant);
        $this->seedQuoteWithPayment($app10, 1, [
            ['code' => 'UTL-FILING', 'label' => 'Lệ phí nộp đơn', 'units' => 1, 'unit_price' => 150000],
            ['code' => 'UTL-EXAM-FORMALITY-BASE', 'label' => 'Phí thẩm định hình thức (20% mức thu 900k)', 'units' => 1, 'unit_price' => 180000],
        ], 'PAID', null, $applicant, $app10Date);
        $this->seedInitialVersion($app10, $applicant, $app10Date);

        $compReq10 = ApplicationRequest::firstOrCreate(
            ['application_id' => $app10->id, 'type' => RequestType::COMPLAINT, 'created_by' => $applicant->id],
            [
                'status' => RequestStatus::EXAMINING,
                'request_date' => $now->copy()->subDays(5),
                'processed_by' => $examiner->id,
            ]
        );
        RequestComplaint::firstOrCreate(
            ['request_id' => $compReq10->id],
            [
                'grounds' => 'Cited prior art KR-2019-0044112 operates at fixed 22kHz without adaptive dual-transducer harmonic modulation synchronized to paddy humidity telemetry as claimed in Claim 1.',
                'deadline' => $app10RefuseDate->copy()->addDays(90)->toDateString(),
                'complaint_number' => 1,
            ]
        );
        RequestExaminationRecord::firstOrCreate(
            ['request_id' => $compReq10->id, 'action' => 'STARTED'],
            [
                'examined_by' => $examiner->id,
                'notes' => 'Reviewing applicant distinction arguments against cited prior art.',
                'examined_at' => $now->copy()->subDays(2),
            ]
        );
        $this->seedQuoteWithPayment($app10, 2, [
            ['code' => 'UTL-REQ-COMPLAINT', 'label' => 'Phí thẩm định khiếu nại', 'units' => 1, 'unit_price' => 500000],
        ], 'PAID', $compReq10->id, $applicant, $now->copy()->subDays(5));

        // --- App 11: DECLINED (UTILITY, Refused 15 days ago) - Ready for Applicant to File New Complaint ---
        $app11Date = $now->copy()->subMonths(6);
        $app11RefuseDate = $now->copy()->subDays(15);
        $app11 = Application::firstOrCreate(
            ['app_no' => '2-2026-00089'],
            [
                'app_type' => AppType::UTILITY,
                'title' => 'Compact Magnetic Induction Water Descaler',
                'filing_date' => $app11Date,
                'submitted_at' => $app11Date,
                'status' => ApplicationStatus::DECLINED,
                'applicant_is_inventor' => true,
                'receiving_org_id' => $hq->id,
                'current_assignee_id' => $examiner->id,
                'created_by' => $applicant->id,
                'current_version' => 1,
            ]
        );
        $this->seedPrimaryAndInventor($app11, $applicant, null, $app11Date);
        $this->seedMetrics($app11, [
            'description_pages' => 5,
            'abstract_pages' => 1,
            'claims_independent' => 1,
            'claims_total' => 4,
            'drawings_images' => 2,
            'ipc_groups' => 1,
            'has_priority' => false,
            'priority_count' => 0,
            'is_user_classified' => true,
        ]);
        IpcClass::firstOrCreate(
            ['application_id' => $app11->id, 'ipc_code' => 'C02F 1/48'],
            ['version' => '2024.01', 'sort_order' => 1, 'assigned_by_type' => 'APPLICANT', 'assigned_at' => $app11Date]
        );
        FormalityExamRecord::firstOrCreate(
            ['application_id' => $app11->id, 'result' => 'PASS'],
            ['examiner_id' => $formalityOfficer->id, 'exam_date' => $app11Date->copy()->addMonth(), 'notes' => 'Formality requirements met.']
        );
        SubstantiveExamRecord::firstOrCreate(
            ['application_id' => $app11->id, 'result' => 'REJECTED'],
            ['examiner_id' => $examiner->id, 'exam_date' => $app11RefuseDate->copy()->subDay(), 'notes' => 'Insufficient experimental scaling comparison data in description.']
        );
        DecisionRecord::firstOrCreate(
            ['application_id' => $app11->id, 'type' => 'REFUSE'],
            ['decision_date' => $app11RefuseDate, 'notes' => 'Application declined under Utility Solution substantive review; eligible for complaint within 90 days.']
        );
        $this->seedPatentCoreDocs($app11, 'demo_app11', 'Compact Magnetic Induction Water Descaler', $applicant);
        $this->seedQuoteWithPayment($app11, 1, [
            ['code' => 'UTL-FILING', 'label' => 'Lệ phí nộp đơn', 'units' => 1, 'unit_price' => 150000],
            ['code' => 'UTL-EXAM-FORMALITY-BASE', 'label' => 'Phí thẩm định hình thức (20% mức thu 900k)', 'units' => 1, 'unit_price' => 180000],
        ], 'PAID', null, $applicant, $app11Date);
        $this->seedInitialVersion($app11, $applicant, $app11Date);

        if ($this->command) {
            $this->command->info('DemoDataSeeder completed successfully!');
            $this->command->info('--- Demo Staff Accounts (password: password) ---');
            $this->command->info('Admin:             admin@ipvietnam.gov.vn');
            $this->command->info('Formality Officer: formality@ipvietnam.gov.vn');
            $this->command->info('Examiner:          examiner@ipvietnam.gov.vn');
            $this->command->info('Cashier:           cashier@ipvietnam.gov.vn');
            $this->command->info('--- Demo Applicant Accounts (password: password) ---');
            $this->command->info('Individual:        applicant@example.com');
            $this->command->info('Organization:      company@example.com');
            $this->command->info('Co-Inventor/Assignee: partner@example.com');
            $this->command->info('Seeded 11 applications across DRAFT -> GRANTED/DECLINED + License, Assignment, Amendment, Renewal, Complaint requests.');
        }
    }

    private function seedStaff(
        string $email,
        string $fullName,
        string $role,
        int $orgId,
        string $passwordHash,
        ?int $managerId = null
    ): AuthorityStaff {
        return AuthorityStaff::updateOrCreate(
            ['email' => $email],
            [
                'full_name' => $fullName,
                'password' => $passwordHash,
                'org_id' => $orgId,
                'role' => $role,
                'manager_id' => $managerId,
                'is_active' => true,
            ]
        );
    }

    private function seedPrimaryAndInventor(
        Application $app,
        User $primary,
        ?User $coInventor,
        Carbon $validFrom
    ): void {
        $this->seedParty(
            $app,
            'APPLICANT',
            $primary,
            $primary->full_name,
            $primary->email,
            (string) $primary->address,
            (string) $primary->phone,
            true,
            $primary->citizen_id,
            $primary->citizen_id ? 'CCCD' : null,
            $validFrom->toDateString()
        );

        $inventor = $coInventor ?? $primary;
        $this->seedParty(
            $app,
            'INVENTOR',
            $inventor,
            $inventor->full_name,
            $inventor->email,
            (string) $inventor->address,
            (string) $inventor->phone,
            false,
            $inventor->citizen_id,
            $inventor->citizen_id ? 'CCCD' : null,
            $validFrom->toDateString()
        );
    }

    private function seedParty(
        Application $app,
        string $role,
        ?User $user,
        string $name,
        string $email,
        string $address,
        string $phone,
        bool $isPrimary = false,
        ?string $idNumber = null,
        ?string $idType = null,
        ?string $validFrom = null,
        ?string $validTo = null,
        ?int $sourceRequestId = null
    ): ApplicationParty {
        return ApplicationParty::firstOrCreate(
            [
                'application_id' => $app->id,
                'role' => $role,
                'snapshot_email' => $email,
                'source_request_id' => $sourceRequestId,
            ],
            [
                'user_id' => $user?->id,
                'snapshot_name' => $name,
                'snapshot_address' => $address,
                'phone' => $phone,
                'id_number' => $idNumber,
                'id_type' => $idType,
                'nationality' => 'VN',
                'nationality_text' => 'Việt Nam',
                'is_primary' => $isPrimary,
                'valid_from' => $validFrom ?? now()->toDateString(),
                'valid_to' => $validTo,
            ]
        );
    }

    /**
     * @param  array<string, int|bool>  $attributes
     */
    private function seedMetrics(Application $app, array $attributes): void
    {
        ApplicationMetric::firstOrCreate(
            ['application_id' => $app->id],
            array_merge([
                'description_pages' => 0,
                'abstract_pages' => 0,
                'claims_independent' => 0,
                'claims_total' => 0,
                'drawings_images' => 0,
                'ipc_groups' => 0,
                'id_variants' => 0,
                'id_images_per_variant' => 0,
                'has_priority' => false,
                'priority_count' => 0,
                'is_user_classified' => false,
            ], $attributes)
        );
    }

    private function seedPatentCoreDocs(Application $app, string $prefix, string $subject, User $uploader): void
    {
        $this->attachFile(
            $app,
            $this->createSamplePdf("{$prefix}_description.pdf", "Specification - {$subject}", "Technical background, detailed embodiment, and industrial applicability of {$subject}.", $uploader, 10),
            'DESCRIPTION'
        );
        $this->attachFile(
            $app,
            $this->createSamplePdf("{$prefix}_claims.pdf", "Claims - {$subject}", "Independent and dependent protection claims defining {$subject}.", $uploader, 3),
            'CLAIMS'
        );
        $this->attachFile(
            $app,
            $this->createSamplePdf("{$prefix}_abstract.pdf", "Abstract - {$subject}", "Concise technical summary of {$subject}.", $uploader, 1),
            'ABSTRACT'
        );
        $this->attachFile(
            $app,
            $this->createSamplePdf("{$prefix}_drawings.pdf", "Drawings - {$subject}", "System block diagram and cross-sectional structural figures for {$subject}.", $uploader, 4),
            'DRAWINGS'
        );
    }

    private function createSamplePdf(
        string $filename,
        string $title,
        string $bodyLine,
        User $uploader,
        int $pageCount = 1
    ): File {
        $pdfBytes = $this->buildPdfBytes($title, $bodyLine);
        $objectKey = "demo/{$filename}";
        $disk = (string) config('filesystems.default', 'local');
        $storage = match ($disk) {
            's3' => 'S3',
            'r2' => 'R2',
            default => 'LOCAL',
        };
        $bucket = config("filesystems.disks.{$disk}.bucket") ?? $disk;

        Storage::disk($disk)->put($objectKey, $pdfBytes);

        return File::firstOrCreate(
            ['sha256' => hash('sha256', $pdfBytes)],
            [
                'storage' => $storage,
                'bucket' => $bucket,
                'object_key' => $objectKey,
                'filename' => $filename,
                'mime' => 'application/pdf',
                'size_bytes' => strlen($pdfBytes),
                'uploaded_by' => $uploader->id,
                'uploaded_at' => now(),
                'page_count' => $pageCount,
                'language' => 'en',
            ]
        );
    }

    private function attachFile(
        Application $app,
        File $file,
        string $docType,
        ?int $requestId = null,
        bool $isCurrent = true,
        ?string $notes = null
    ): ApplicationAttachment {
        return ApplicationAttachment::firstOrCreate(
            [
                'application_id' => $app->id,
                'file_id' => $file->id,
                'doc_type' => $docType,
                'request_id' => $requestId,
            ],
            [
                'is_current' => $isCurrent,
                'notes' => $notes,
                'created_at' => now(),
            ]
        );
    }

    /**
     * @param  array<int, array{code: string, label: string, units: int|float, unit_price: int|float}>  $lines
     */
    private function seedQuoteWithPayment(
        Application $app,
        int $version,
        array $lines,
        string $quoteStatus,
        ?int $requestId = null,
        ?User $payer = null,
        ?Carbon $paidAt = null
    ): FeeQuote {
        $total = 0.0;
        foreach ($lines as $line) {
            $total += (float) $line['units'] * (float) $line['unit_price'];
        }

        $quote = FeeQuote::firstOrCreate(
            [
                'application_id' => $app->id,
                'version' => $version,
            ],
            [
                'request_id' => $requestId,
                'currency' => 'VND',
                'total_amount' => $total,
                'status' => $quoteStatus,
                'generated_at' => $paidAt ?? now(),
                'law_version' => 'TT263-2016',
            ]
        );

        foreach ($lines as $line) {
            FeeQuoteLine::firstOrCreate(
                [
                    'fee_quote_id' => $quote->id,
                    'fee_code' => $line['code'],
                ],
                [
                    'label' => $line['label'],
                    'units' => $line['units'],
                    'unit_price' => $line['unit_price'],
                    'amount' => (float) $line['units'] * (float) $line['unit_price'],
                    'source' => 'AUTO',
                ]
            );
        }

        if ($quoteStatus === 'PAID') {
            Payment::firstOrCreate(
                ['stripe_session_id' => "cs_demo_{$app->id}_v{$version}"],
                [
                    'application_id' => $app->id,
                    'fee_quote_id' => $quote->id,
                    'amount' => $total,
                    'currency' => 'vnd',
                    'method' => PaymentMethod::STRIPE,
                    'status' => PaymentStatus::COMPLETED,
                    'stripe_payment_intent_id' => "pi_demo_{$app->id}_v{$version}",
                    'paid_at' => $paidAt ?? now(),
                    'receipt_no' => "RCP-DEMO-{$app->id}-V{$version}",
                    'payer_name' => $payer?->full_name ?? 'Demo Payer',
                    'description' => "Demo payment for Quote v{$version} ({$app->title})",
                    'metadata' => ['seeded' => true],
                ]
            );
        }

        return $quote;
    }

    private function seedInitialVersion(Application $app, User $creator, Carbon $createdAt): void
    {
        ApplicationVersion::firstOrCreate(
            [
                'application_id' => $app->id,
                'version_number' => 1,
            ],
            [
                'snapshot_data' => [
                    'title' => $app->title,
                    'app_type' => $app->app_type->value,
                    'applicant_is_inventor' => (bool) $app->applicant_is_inventor,
                ],
                'change_summary' => 'Initial application submission.',
                'created_by' => $creator->id,
                'created_at' => $createdAt,
            ]
        );
    }

    private function buildPdfBytes(string $title, string $bodyLine): string
    {
        $escape = static fn (string $text): string => str_replace(
            ['\\', '(', ')'],
            ['\\\\', '\\(', '\\)'],
            preg_replace('/[^\x20-\x7E]/', ' ', $text) ?? ''
        );

        $safeTitle = $escape($title);
        $safeBody = $escape($bodyLine);

        $stream = "BT\n"
            . "/F1 15 Tf\n"
            . "50 750 Td\n"
            . "({$safeTitle}) Tj\n"
            . "0 -28 Td\n"
            . "/F1 11 Tf\n"
            . "({$safeBody}) Tj\n"
            . "ET\n";

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            4 => '<< /Length ' . strlen($stream) . " >>\nstream\n{$stream}endstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "{$num} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($objects as $num => $_) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$num]);
        }

        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }
}
