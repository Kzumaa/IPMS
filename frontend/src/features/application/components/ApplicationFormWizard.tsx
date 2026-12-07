import React, { useState, useEffect, useMemo } from 'react';
import { useForm, FormProvider } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useAppDispatch, useAppSelector } from '../../../store/hooks';
import {
    StepIndicator,
    BasicInfoStep,
    PartiesStep,
    AttachmentsStep,
    ReviewStep,
} from './wizard';
import {
    createApplication,
    updateApplication,
    submitApplication,
    uploadAttachment,
    deleteAttachment,
    addParty,
    updateParty,
    deleteParty,
    saveMetrics,
    analyzeAttachments,
    setFormStep,
} from '../store/applicationSlice';
import { basicInfoSchema, getPartiesSchema } from '../schemas/applicationSchemas';
import type { BasicInfoFormData, PartiesFormData } from '../schemas/applicationSchemas';
import { AppType, PartyType, AttachmentType } from '../types/enums';
import type { Application, ApplicationMetric, ApplicationParty, CreatePartyDTO, PriorityKind } from '../types/applicationTypes';

interface ApplicationFormWizardProps {
    applicationId?: number;
    initialData?: Partial<Application>;
}

const STEPS = [
    { id: 1, titleKey: 'application.steps.basicInfo.title', descriptionKey: 'application.steps.basicInfo.description' },
    { id: 2, titleKey: 'application.steps.parties.title', descriptionKey: 'application.steps.parties.description' },
    { id: 3, titleKey: 'application.steps.attachments.title', descriptionKey: 'application.steps.attachments.description' },
    { id: 4, titleKey: 'application.steps.review.title', descriptionKey: 'application.steps.review.description' },
];

const ApplicationFormWizard: React.FC<ApplicationFormWizardProps> = ({
    applicationId,
    initialData,
}) => {
    const { t } = useTranslation();
    const dispatch = useAppDispatch();
    const navigate = useNavigate();
    const { currentApplication, parties, attachments, loading, error, formStep } = useAppSelector(
        (state) => state.application
    );
    const { user } = useAppSelector((state) => state.auth);

    const [currentStep, setCurrentStep] = useState(formStep || 1);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [applicantIsInventor, setApplicantIsInventor] = useState<boolean>(
        initialData?.applicant_is_inventor ?? false
    );
    const [metricsState, setMetricsState] = useState<Partial<ApplicationMetric>>(
        initialData?.metrics || {}
    );
    const [metricsSaved, setMetricsSaved] = useState<boolean>(false);
    const [savingMetrics, setSavingMetrics] = useState<boolean>(false);
    const [analyzingPdfs, setAnalyzingPdfs] = useState<boolean>(false);
    const [metricsError, setMetricsError] = useState<string | null>(null);
    const [analyzeWarning, setAnalyzeWarning] = useState<string | null>(null);
    const [step3Errors, setStep3Errors] = useState<string[]>([]);

    const areRequiredMetricsPopulated = (m: Partial<ApplicationMetric> | null | undefined, type?: AppType): boolean => {
        if (!m) return false;
        if (type === AppType.INDUSTRIAL_DESIGN) {
            return (m.id_variants ?? 0) >= 1 && (m.id_images_per_variant ?? 0) >= 1;
        }
        const desc = m.description_pages ?? 0;
        const abs = m.abstract_pages ?? 0;
        const indep = m.claims_independent ?? 0;
        const total = m.claims_total ?? 0;
        return desc >= 1 && abs >= 1 && indep >= 1 && total >= 1 && indep <= total;
    };

    // Create default applicant from logged-in user data (preserving user_id for ownership actions)
    const defaultApplicantFromUser = useMemo(() => ({
        party_type: PartyType.APPLICANT,
        name: user?.is_org ? (user?.org_name || '') : (user?.full_name || ''),
        address: user?.address || '',
        nationality: 'Việt Nam',
        country_code: user?.country || 'VN',
        email: user?.email || '',
        phone: user?.phone || '',
        id_number: user?.citizen_id || null,
        id_type: user?.citizen_id ? 'CCCD' : null,
        is_primary: true,
        share_percentage: null,
        user_id: user?.id ?? null,
    }), [user]);

    // Form methods for each step
    const basicInfoMethods = useForm<BasicInfoFormData>({
        resolver: zodResolver(basicInfoSchema),
        defaultValues: {
            app_type: initialData?.app_type || undefined,
            title: initialData?.title || '',
            is_pct: initialData?.is_pct || false,
            pct_number: initialData?.pct_number || '',
            pct_filing_date: initialData?.pct_filing_date || '',
            pct_publication_date: initialData?.pct_publication_date || '',
            priority_date: initialData?.priority_date || '',
            priority_number: initialData?.priority_number || '',
            priority_country: initialData?.priority_country || '',
            // Populate priority claims
            has_priority_claim: (initialData?.priority_claims && initialData.priority_claims.length > 0) || !!initialData?.priority_number,
            priority_type: initialData?.priority_claims?.[0]?.kind as PriorityKind || undefined,
            priority_claims: initialData?.priority_claims
                ? initialData.priority_claims.map(c => ({
                    id: c.id,
                    kind: c.kind as PriorityKind,
                    number: c.number,
                    filing_date: c.filing_date,
                    country_code: c.country_code,
                    agreement_name: c.agreement_name
                }))
                : [],
            // Populate classification from backend arrays if available
            ipc_classification: initialData?.ipc_classes?.[0]?.ipc_code || '',
            locarno_classification: initialData?.locarno_classes?.[0]
                ? (initialData.locarno_classes[0].subclass_no
                    ? `${initialData.locarno_classes[0].class_no}-${initialData.locarno_classes[0].subclass_no}`
                    : initialData.locarno_classes[0].class_no)
                : '',
            field_of_use: initialData?.locarno_classes?.[0]?.field_of_use || '',

            // Populate SNTC info (State Budget Task)
            is_state_budget_task: !!(initialData?.sntc_info?.agency_name || initialData?.sntc_info?.project_name || initialData?.sntc_info?.project_code),
            managing_agency_name: initialData?.sntc_info?.agency_name || '',
            task_name: initialData?.sntc_info?.project_name || '',
            task_code: initialData?.sntc_info?.project_code || '',
        },
    });

    const partiesMethods = useForm<PartiesFormData>({
        resolver: zodResolver(getPartiesSchema(t)),
        defaultValues: {
            applicants: parties.filter(p => p.party_type === 'APPLICANT').length > 0
                ? parties
                    .filter(p => p.party_type === 'APPLICANT')
                    .sort((a, b) => (b.is_primary ? 1 : 0) - (a.is_primary ? 1 : 0)) // Primary first
                    .map(p => ({
                        id: p.id, // Include ID for update/delete operations
                        party_type: PartyType.APPLICANT,
                        name: p.name,
                        address: p.address,
                        nationality: p.nationality || 'Việt Nam',
                        country_code: p.country_code || 'VN',
                        email: p.email || '',
                        phone: p.phone || '',
                        id_number: p.id_number || null,
                        id_type: p.id_type || null,
                        is_primary: p.is_primary ?? false,
                        share_percentage: p.share_percentage || null,
                        user_id: p.user_id ?? (p.is_primary ? (user?.id ?? null) : null),
                    }))
                : [defaultApplicantFromUser],
            inventors: parties.filter(p => p.party_type === 'INVENTOR').map(p => ({
                id: p.id, // Include ID for update/delete operations
                party_type: PartyType.INVENTOR,
                name: p.name,
                address: p.address,
                nationality: p.nationality || 'Việt Nam',
                country_code: p.country_code || 'VN',
                email: p.email || '',
                phone: p.phone || '',
                id_number: p.id_number || null,
                id_type: p.id_type || null,
                is_primary: p.is_primary ?? false,
                share_percentage: p.share_percentage || null,
                user_id: p.user_id ?? null,
            })),
        },
    });


    useEffect(() => {
        dispatch(setFormStep(currentStep));
    }, [currentStep, dispatch]);

    // Sync controlled metrics from currentApplication.metrics
    useEffect(() => {
        if (currentApplication?.metrics) {
            setMetricsState(currentApplication.metrics);
            setMetricsSaved(areRequiredMetricsPopulated(currentApplication.metrics, currentApplication.app_type));
        }
    }, [currentApplication?.metrics, currentApplication?.app_type]);

    // Suggest drawings count when DRAWINGS attachments are added
    useEffect(() => {
        const drawingsCount = attachments.filter((att) => att.attachment_type === AttachmentType.DRAWINGS).length;
        if (drawingsCount > 0) {
            setMetricsState((prev) => ({
                ...prev,
                drawings_images: prev.drawings_images ?? drawingsCount,
            }));
        }
    }, [attachments]);

    // Clear Step 3 banner once attachments or metrics change
    useEffect(() => {
        if (step3Errors.length > 0) {
            setStep3Errors([]);
        }
    }, [attachments.length, metricsState]);

    const handleMetricChange = (field: keyof ApplicationMetric, value: number | boolean | null | undefined) => {
        setMetricsError(null);
        setMetricsState((prev) => ({
            ...prev,
            [field]: value,
        }));
        setMetricsSaved(false);
    };

    const handleSaveMetrics = async (): Promise<boolean> => {
        if (!currentApplication?.id) return false;
        setMetricsError(null);
        setSavingMetrics(true);
        try {
            const basicInfo = basicInfoMethods.getValues();
            const hasPriority = !!(
                basicInfo.has_priority_claim ||
                (basicInfo.priority_claims && basicInfo.priority_claims.length > 0) ||
                basicInfo.priority_number ||
                basicInfo.priority_date
            );
            const payload: Partial<ApplicationMetric> = {
                ...metricsState,
                has_priority: hasPriority,
                priority_count: hasPriority ? (basicInfo.priority_claims?.length || metricsState.priority_count || 1) : 0,
            };
            const saved = await dispatch(
                saveMetrics({ applicationId: currentApplication.id, data: payload })
            ).unwrap();
            setMetricsState(saved);
            setMetricsSaved(areRequiredMetricsPopulated(saved, currentApplication.app_type));
            return true;
        } catch (err: unknown) {
            const msg = typeof err === 'string' ? err : (err as { message?: string })?.message || 'Failed to save metrics';
            setMetricsError(msg);
            return false;
        } finally {
            setSavingMetrics(false);
        }
    };

    const handleAnalyzePdfs = async () => {
        if (!currentApplication?.id) return;
        setMetricsError(null);
        setAnalyzeWarning(null);
        setAnalyzingPdfs(true);
        try {
            const result = await dispatch(analyzeAttachments(currentApplication.id)).unwrap();
            if (result.application_metrics) {
                setMetricsState(result.application_metrics);
                setMetricsSaved(areRequiredMetricsPopulated(result.application_metrics, currentApplication.app_type));
            }
            if (result.warning) {
                setAnalyzeWarning(result.warning);
            }
        } catch (err: unknown) {
            const msg = typeof err === 'string' ? err : (err as { message?: string })?.message || 'Failed to analyze PDFs';
            setMetricsError(msg);
        } finally {
            setAnalyzingPdfs(false);
        }
    };

    // Note: cleanup is handled by NewApplicationPage on unmount

    const buildBasicInfoPayload = (data: BasicInfoFormData) => {
        // Transform classification strings to arrays for backend
        const isDesign = data.app_type === AppType.INDUSTRIAL_DESIGN;
        let ipcClasses: Array<{ ipc_code: string }> | undefined = isDesign ? undefined : [];
        let locarnoClasses: Array<{ class_no: string; subclass_no?: string; field_of_use?: string }> | undefined = isDesign ? [] : undefined;

        if (!isDesign && data.ipc_classification?.trim()) {
            ipcClasses = [{ ipc_code: data.ipc_classification.trim() }];
        }

        if (isDesign && data.locarno_classification?.trim()) {
            const parts = data.locarno_classification.trim().split('-');
            if (parts.length >= 1 && parts[0]) {
                locarnoClasses = [{
                    class_no: parts[0],
                    subclass_no: parts[1] || undefined,
                    field_of_use: data.field_of_use || undefined,
                }];
            }
        }

        return {
            ...data,
            applicant_is_inventor: applicantIsInventor,
            priority_claims: data.has_priority_claim ? (data.priority_claims || []) : [],
            pct_number: data.pct_number || undefined,
            pct_filing_date: data.pct_filing_date || undefined,
            pct_publication_date: data.pct_publication_date || undefined,
            priority_date: data.priority_date || undefined,
            priority_number: data.priority_number || undefined,
            priority_country: data.priority_country || undefined,
            ipc_classes: ipcClasses,
            locarno_classes: locarnoClasses,
        };
    };

    const validateStep3 = (): string[] => {
        const errorsList: string[] = [];
        const basicInfo = basicInfoMethods.getValues();
        const appType = basicInfo.app_type || currentApplication?.app_type;
        const uploadedTypes = new Set(attachments.map((att) => att.attachment_type));
        const hasPriority = !!(
            basicInfo.has_priority_claim ||
            (basicInfo.priority_claims && basicInfo.priority_claims.length > 0) ||
            basicInfo.priority_number ||
            basicInfo.priority_date
        );

        if (appType === AppType.INDUSTRIAL_DESIGN) {
            if (!uploadedTypes.has(AttachmentType.ID_DESCRIPTION)) {
                errorsList.push(t('application.steps.review.validation.missingIdDescription'));
            }
            if (!uploadedTypes.has(AttachmentType.ID_PHOTOS_SET)) {
                errorsList.push(t('application.steps.review.validation.missingIdPhotos'));
            }
            if ((metricsState.id_variants ?? 0) < 1) {
                errorsList.push(t('application.steps.attachments.validation.variantsRequired', 'Number of variants must be at least 1.'));
            }
            if ((metricsState.id_images_per_variant ?? 0) < 1) {
                errorsList.push(t('application.steps.attachments.validation.imagesPerVariantRequired', 'Images per variant must be at least 1.'));
            }
        } else {
            if (!uploadedTypes.has(AttachmentType.DESCRIPTION)) {
                errorsList.push(t('application.steps.review.validation.missingSpecification'));
            }
            if (!uploadedTypes.has(AttachmentType.CLAIMS)) {
                errorsList.push(t('application.steps.review.validation.missingClaims'));
            }
            if (!uploadedTypes.has(AttachmentType.ABSTRACT)) {
                errorsList.push(t('application.steps.review.validation.missingAbstract'));
            }
            if ((metricsState.description_pages ?? 0) < 1) {
                errorsList.push(t('application.steps.attachments.validation.descriptionPagesRequired', 'Description pages must be at least 1.'));
            }
            if ((metricsState.abstract_pages ?? 0) < 1) {
                errorsList.push(t('application.steps.attachments.validation.abstractPagesRequired', 'Abstract pages must be at least 1.'));
            }
            if ((metricsState.claims_independent ?? 0) < 1) {
                errorsList.push(t('application.steps.attachments.validation.independentClaimsRequired', 'Independent claims must be at least 1.'));
            }
            if ((metricsState.claims_total ?? 0) < 1) {
                errorsList.push(t('application.steps.attachments.validation.totalClaimsRequired', 'Total claims must be at least 1.'));
            }
            if (
                (metricsState.claims_total ?? 0) > 0 &&
                (metricsState.claims_independent ?? 0) > (metricsState.claims_total ?? 0)
            ) {
                errorsList.push(t('application.steps.attachments.validation.claimsOrder', 'Independent claims cannot exceed total claims.'));
            }
        }

        if (hasPriority && !uploadedTypes.has(AttachmentType.PRIORITY_DOC)) {
            errorsList.push(t('application.steps.review.validation.missingPriorityDoc'));
        }

        return errorsList;
    };

    const handleNext = async () => {
        let isValid = false;
        let hasApiError = false;

        switch (currentStep) {
            case 1:
                isValid = await basicInfoMethods.trigger();
                if (isValid) {
                    const cleanData = buildBasicInfoPayload(basicInfoMethods.getValues());
                    if (currentApplication?.id) {
                        const result = await dispatch(updateApplication({ id: currentApplication.id, data: cleanData }));
                        hasApiError = updateApplication.rejected.match(result);
                    } else {
                        const result = await dispatch(createApplication(cleanData));
                        hasApiError = createApplication.rejected.match(result);
                    }
                }
                break;
            case 2:
                isValid = await partiesMethods.trigger();
                if (isValid && currentApplication?.id) {
                    // Save parties - sync with backend (create, update, delete)
                    const formData = partiesMethods.getValues();

                    // Ensure first applicant has is_primary: true and user_id, others have is_primary: false
                    const applicantsWithPrimary = formData.applicants.map((p, index) => ({
                        ...p,
                        party_type: PartyType.APPLICANT,
                        is_primary: index === 0,
                        user_id: index === 0 ? (p.user_id ?? user?.id ?? null) : (p.user_id ?? null),
                    }));

                    const allFormParties = [
                        ...applicantsWithPrimary,
                        ...(formData.inventors || []).map(p => ({
                            ...p,
                            party_type: PartyType.INVENTOR,
                            is_primary: false,
                            user_id: p.user_id ?? null,
                        })),
                    ];

                    // Get IDs of parties currently in the form
                    const formPartyIds = allFormParties
                        .map(p => (p as { id?: number }).id)
                        .filter((id): id is number => id !== undefined);

                    // Delete parties that exist in Redux but not in form (user removed them)
                    const partiesToDelete = parties.filter(p => p.id && !formPartyIds.includes(p.id));
                    for (const party of partiesToDelete) {
                        const result = await dispatch(deleteParty({
                            applicationId: currentApplication.id,
                            partyId: party.id,
                        }));
                        if (deleteParty.rejected.match(result)) {
                            hasApiError = true;
                            break;
                        }
                    }

                    if (hasApiError) break;

                    const savedParties: ApplicationParty[] = [];

                    // Create or update parties and capture returned DB IDs
                    for (const party of allFormParties) {
                        const partyWithId = party as { id?: number } & typeof party;
                        if (partyWithId.id) {
                            const result = await dispatch(updateParty({
                                applicationId: currentApplication.id,
                                partyId: partyWithId.id,
                                data: party as CreatePartyDTO,
                            }));
                            if (updateParty.rejected.match(result)) {
                                hasApiError = true;
                                break;
                            }
                            savedParties.push(result.payload as ApplicationParty);
                        } else {
                            const result = await dispatch(addParty({
                                applicationId: currentApplication.id,
                                data: party as CreatePartyDTO,
                            }));
                            if (addParty.rejected.match(result)) {
                                hasApiError = true;
                                break;
                            }
                            savedParties.push(result.payload as ApplicationParty);
                        }
                    }

                    if (!hasApiError) {
                        // Sync saved IDs back to form so Back -> Next does not duplicate/recreate parties
                        const mapSavedToForm = (p: ApplicationParty) => ({
                            id: p.id,
                            party_type: p.party_type,
                            name: p.name,
                            address: p.address,
                            nationality: p.nationality || 'Việt Nam',
                            country_code: p.country_code || 'VN',
                            email: p.email || '',
                            phone: p.phone || '',
                            id_number: p.id_number || null,
                            id_type: p.id_type || null,
                            is_primary: p.is_primary ?? false,
                            share_percentage: p.share_percentage || null,
                            user_id: p.user_id ?? null,
                        });
                        partiesMethods.reset({
                            applicants: savedParties.filter((p) => p.party_type === PartyType.APPLICANT).map(mapSavedToForm),
                            inventors: savedParties.filter((p) => p.party_type === PartyType.INVENTOR).map(mapSavedToForm),
                        });

                        // Persist applicant_is_inventor flag on the application
                        await dispatch(updateApplication({
                            id: currentApplication.id,
                            data: { applicant_is_inventor: applicantIsInventor },
                        }));
                    }
                }
                break;
            case 3: {
                const errorsList = validateStep3();
                if (errorsList.length > 0) {
                    setStep3Errors(errorsList);
                    isValid = false;
                } else {
                    setStep3Errors([]);
                    if (!metricsSaved) {
                        const savedOk = await handleSaveMetrics();
                        isValid = savedOk;
                        hasApiError = !savedOk;
                    } else {
                        isValid = true;
                    }
                }
                break;
            }
            default:
                isValid = true;
        }

        if (isValid && !hasApiError && currentStep < STEPS.length) {
            setCurrentStep(currentStep + 1);
        }
    };

    const handlePrev = () => {
        if (currentStep > 1) {
            setCurrentStep(currentStep - 1);
        }
    };

    const handleStepClick = (step: number) => {
        if (step <= currentStep) {
            setCurrentStep(step);
        }
    };

    const handleUploadAttachment = async (file: File, type: AttachmentType, description?: string) => {
        if (!currentApplication?.id) return;

        await dispatch(uploadAttachment({
            applicationId: currentApplication.id,
            data: { file, attachment_type: type, description },
        }));
    };

    const handleDeleteAttachment = async (attachmentId: number) => {
        if (!currentApplication?.id) return;

        await dispatch(deleteAttachment({
            applicationId: currentApplication.id,
            attachmentId,
        }));
    };

    const handleSubmit = async () => {
        if (!currentApplication?.id) return;

        setIsSubmitting(true);
        try {
            const result = await dispatch(submitApplication(currentApplication.id));
            if (submitApplication.fulfilled.match(result)) {
                navigate('/app/applications');
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    const handleSaveDraft = async () => {
        if (currentStep === 1) {
            const isValid = await basicInfoMethods.trigger();
            if (isValid) {
                const cleanData = buildBasicInfoPayload(basicInfoMethods.getValues());
                if (currentApplication?.id) {
                    await dispatch(updateApplication({ id: currentApplication.id, data: cleanData }));
                } else {
                    await dispatch(createApplication(cleanData));
                }
            }
        }

        navigate('/app/applications');
    };

    const renderStep = () => {
        switch (currentStep) {
            case 1:
                return (
                    <FormProvider {...basicInfoMethods}>
                        <BasicInfoStep />
                    </FormProvider>
                );
            case 2:
                return (
                    <FormProvider {...partiesMethods}>
                        <PartiesStep
                            appType={basicInfoMethods.watch('app_type')}
                            applicantIsInventor={applicantIsInventor}
                            onToggleApplicantIsInventor={setApplicantIsInventor}
                        />
                    </FormProvider>
                );
            case 3: {
                // Get contextual info for conditional document requirements
                const basicInfo = basicInfoMethods.getValues();
                const hasPriorityClaim = !!(
                    basicInfo.has_priority_claim ||
                    (basicInfo.priority_claims && basicInfo.priority_claims.length > 0) ||
                    basicInfo.priority_number ||
                    basicInfo.priority_date
                );
                const isDesign = basicInfo.app_type === AppType.INDUSTRIAL_DESIGN;
                const userClassificationCount = isDesign
                    ? (basicInfo.locarno_classification?.trim() ? 1 : (currentApplication?.locarno_classes?.length || 0))
                    : (basicInfo.ipc_classification?.trim() ? 1 : (currentApplication?.ipc_classes?.length || 0));

                return (
                    <AttachmentsStep
                        attachments={attachments}
                        onUpload={handleUploadAttachment}
                        onDelete={handleDeleteAttachment}
                        isLoading={loading}
                        isPct={basicInfo.is_pct}
                        hasPriorityClaim={hasPriorityClaim}
                        appType={basicInfo.app_type}
                        applicationId={currentApplication?.id}
                        metrics={metricsState}
                        onMetricChange={handleMetricChange}
                        onSaveMetrics={async () => { await handleSaveMetrics(); }}
                        onAnalyzePdfs={handleAnalyzePdfs}
                        metricsSaved={metricsSaved}
                        savingMetrics={savingMetrics}
                        analyzingPdfs={analyzingPdfs}
                        metricsError={metricsError}
                        analyzeWarning={analyzeWarning}
                        stepValidationErrors={step3Errors}
                        userClassificationCount={userClassificationCount}
                    />
                );
            }
            case 4: {
                const basicValues = basicInfoMethods.getValues();
                const reviewApplication = {
                    ...currentApplication,
                    ...basicValues,
                    priority_claims: basicValues.has_priority_claim
                        ? (basicValues.priority_claims || currentApplication?.priority_claims)
                        : [],
                };
                return (
                    <FormProvider {...basicInfoMethods}>
                        <ReviewStep
                            application={reviewApplication}
                            parties={parties}
                            attachments={attachments}
                            onSubmit={handleSubmit}
                            isSubmitting={isSubmitting}
                        />
                    </FormProvider>
                );
            }
            default:
                return null;
        }
    };

    return (
        <div className="max-w-4xl mx-auto">
            {/* Header */}
            <div className="mb-6">
                <h1 className="text-2xl font-bold text-slate-900 dark:text-white">
                    {applicationId ? t('application.form.editTitle') : t('application.form.createTitle')}
                </h1>
                <p className="text-slate-500 dark:text-slate-400 mt-1">
                    {t('application.form.subtitle')}
                </p>
            </div>

            {/* Error Display */}
            {error && (
                <div className="mb-6 p-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg">
                    <div className="flex items-center">
                        <span className="material-symbols-outlined text-red-600 dark:text-red-400 mr-2">error</span>
                        <span className="text-red-700 dark:text-red-300">{error}</span>
                    </div>
                </div>
            )}

            {/* Step Indicator */}
            <StepIndicator
                steps={STEPS}
                currentStep={currentStep}
                onStepClick={handleStepClick}
            />

            {/* Step Content */}
            <div className="mb-8">
                {renderStep()}
            </div>

            {/* Navigation Buttons */}
            <div className="flex items-center justify-between pt-6 border-t border-slate-200 dark:border-slate-700">
                <div>
                    <button
                        type="button"
                        onClick={handleSaveDraft}
                        disabled={loading}
                        className="px-4 py-2 text-sm font-medium text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors"
                    >
                        {t('application.form.saveDraft')}
                    </button>
                </div>

                <div className="flex items-center space-x-3">
                    {currentStep > 1 && (
                        <button
                            type="button"
                            onClick={handlePrev}
                            disabled={loading}
                            className="flex items-center px-4 py-2 text-sm font-medium text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors"
                        >
                            <span className="material-symbols-outlined mr-1 !text-lg">chevron_left</span>
                            {t('application.form.back')}
                        </button>
                    )}

                    {currentStep < STEPS.length && (
                        <button
                            type="button"
                            onClick={handleNext}
                            disabled={loading}
                            className="flex items-center px-4 py-2 text-sm font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition-colors disabled:opacity-50"
                        >
                            {loading ? (
                                <>
                                    <span className="material-symbols-outlined animate-spin mr-1 !text-lg">refresh</span>
                                    {t('application.form.processing')}
                                </>
                            ) : (
                                <>
                                    {t('application.form.next')}
                                    <span className="material-symbols-outlined ml-1 !text-lg">chevron_right</span>
                                </>
                            )}
                        </button>
                    )}
                </div>
            </div>
        </div>
    );
};

export default ApplicationFormWizard;
