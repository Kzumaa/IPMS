import axiosClient from '../../../api/axiosClient';
import type {
    Application,
    ApplicationParty,
    ApplicationAttachment,
    ProtectionTitle,
    FeeQuote,
    ApplicationMetric,
    PriorityClaim,
    SntcInfo,
    UserSearchResult,
    TimelineEvent,
    CreateApplicationDTO,
    CreatePartyDTO,
    CreateProtectionTitleDTO,
    UploadAttachmentDTO,
    ApplicationFilters,
    PaginatedResponse,
    ApiResponse,
    ApplicationVersion,
    VersionComparison,
    SplitApplicationDTO,
    AmendmentData,
    CreateEditModeAmendmentDTO,
    PendingVersion,
    AnalyzeFilesResponse,
} from '../types/applicationTypes';

const BASE_URL = '/applications';

// Transform frontend party DTO to backend format
function transformPartyToBackend(data: CreatePartyDTO) {
    return {
        role: data.party_type,
        snapshot_name: data.name,
        snapshot_address: data.address,
        snapshot_email: data.email || null,
        phone: data.phone || null,
        id_number: data.id_number || null,
        id_type: data.id_type || null,
        // Backend 'nationality' is 2-char country code
        nationality: data.country_code || null,
        // Backend 'nationality_text' is full nationality text like "Việt Nam"
        nationality_text: data.nationality || null,
        is_primary: data.is_primary ?? false,
        user_id: data.user_id || null,
    };
}

export const applicationService = {
    // Application CRUD
    async getApplications(filters?: ApplicationFilters): Promise<PaginatedResponse<Application>> {
        const params = new URLSearchParams();
        if (filters?.status) params.append('status', filters.status);
        if (filters?.app_type) params.append('app_type', filters.app_type);
        if (filters?.search) params.append('search', filters.search);
        if (filters?.page) params.append('page', filters.page.toString());
        if (filters?.per_page) params.append('per_page', filters.per_page.toString());

        const response = await axiosClient.get(`${BASE_URL}?${params.toString()}`);
        return response.data;
    },

    async getApplication(id: number): Promise<ApiResponse<Application>> {
        const response = await axiosClient.get(`${BASE_URL}/${id}`);
        return response.data;
    },

    async createApplication(data: CreateApplicationDTO): Promise<ApiResponse<Application>> {
        const response = await axiosClient.post(BASE_URL, data);
        return response.data;
    },

    async updateApplication(id: number, data: Partial<CreateApplicationDTO>): Promise<ApiResponse<Application>> {
        const response = await axiosClient.put(`${BASE_URL}/${id}`, data);
        return response.data;
    },

    async deleteApplication(id: number): Promise<void> {
        await axiosClient.delete(`${BASE_URL}/${id}`);
    },

    async submitApplication(id: number): Promise<ApiResponse<Application>> {
        const response = await axiosClient.post(`${BASE_URL}/${id}/submit`);
        return response.data;
    },

    // Parties
    async getParties(applicationId: number): Promise<ApiResponse<ApplicationParty[]>> {
        const response = await axiosClient.get(`${BASE_URL}/${applicationId}/parties`);
        return response.data;
    },

    async addParty(applicationId: number, data: CreatePartyDTO): Promise<ApiResponse<ApplicationParty>> {
        const backendData = transformPartyToBackend(data);
        const response = await axiosClient.post(`${BASE_URL}/${applicationId}/parties`, backendData);
        return response.data;
    },

    async updateParty(applicationId: number, partyId: number, data: Partial<CreatePartyDTO>): Promise<ApiResponse<ApplicationParty>> {
        // Transform only provided fields
        const backendData: Record<string, unknown> = {};
        if (data.party_type !== undefined) backendData.role = data.party_type;
        if (data.name !== undefined) backendData.snapshot_name = data.name;
        if (data.address !== undefined) backendData.snapshot_address = data.address;
        if (data.email !== undefined) backendData.snapshot_email = data.email;
        if (data.phone !== undefined) backendData.phone = data.phone;
        if (data.id_number !== undefined) backendData.id_number = data.id_number;
        if (data.id_type !== undefined) backendData.id_type = data.id_type;
        // Backend 'nationality' is 2-char country code
        if (data.country_code !== undefined) backendData.nationality = data.country_code;
        // Backend 'nationality_text' is full nationality text
        if (data.nationality !== undefined) backendData.nationality_text = data.nationality;
        if (data.is_primary !== undefined) backendData.is_primary = data.is_primary;
        if (data.user_id !== undefined) backendData.user_id = data.user_id;

        const response = await axiosClient.put(`${BASE_URL}/${applicationId}/parties/${partyId}`, backendData);
        return response.data;
    },

    async deleteParty(applicationId: number, partyId: number): Promise<void> {
        await axiosClient.delete(`${BASE_URL}/${applicationId}/parties/${partyId}`);
    },

    // Attachments
    async getAttachments(applicationId: number): Promise<ApiResponse<ApplicationAttachment[]>> {
        const response = await axiosClient.get(`${BASE_URL}/${applicationId}/attachments`);
        return response.data;
    },

    async uploadAttachment(applicationId: number, data: UploadAttachmentDTO): Promise<ApiResponse<ApplicationAttachment>> {
        const formData = new FormData();
        formData.append('file', data.file);
        // Frontend now uses backend-compatible attachment types directly
        formData.append('doc_type', data.attachment_type);
        if (data.description) {
            formData.append('notes', data.description); // Backend uses 'notes' instead of 'description'
        }

        const response = await axiosClient.post(`${BASE_URL}/${applicationId}/attachments`, formData, {
            headers: {
                'Content-Type': 'multipart/form-data',
            },
        });
        return response.data;
    },

    async deleteAttachment(applicationId: number, attachmentId: number): Promise<void> {
        await axiosClient.delete(`${BASE_URL}/${applicationId}/attachments/${attachmentId}`);
    },

    async downloadAttachment(applicationId: number, attachmentId: number): Promise<Blob> {
        const response = await axiosClient.get(`${BASE_URL}/${applicationId}/attachments/${attachmentId}/download`, {
            responseType: 'blob',
        });
        return response.data;
    },

    // Protection Titles
    async getProtectionTitles(applicationId: number): Promise<ApiResponse<ProtectionTitle[]>> {
        const response = await axiosClient.get(`${BASE_URL}/${applicationId}/protection-titles`);
        return response.data;
    },

    async addProtectionTitle(applicationId: number, data: CreateProtectionTitleDTO): Promise<ApiResponse<ProtectionTitle>> {
        const response = await axiosClient.post(`${BASE_URL}/${applicationId}/protection-titles`, data);
        return response.data;
    },

    async deleteProtectionTitle(applicationId: number, titleId: number): Promise<void> {
        await axiosClient.delete(`${BASE_URL}/${applicationId}/protection-titles/${titleId}`);
    },

    // Fee Quotes
    async getMyFeeQuotes(): Promise<ApiResponse<FeeQuote[]>> {
        const response = await axiosClient.get('/fee-quotes');
        return response.data;
    },

    async getFeeQuotes(applicationId: number): Promise<ApiResponse<FeeQuote[]>> {
        const response = await axiosClient.get(`${BASE_URL}/${applicationId}/fee-quotes`);
        return response.data;
    },

    async calculateFees(applicationId: number, lawVersion: string = 'TT263-2016', currency: string = 'VND'): Promise<ApiResponse<FeeQuote>> {
        const response = await axiosClient.post(`${BASE_URL}/${applicationId}/calculate-fees`, {
            law_version: lawVersion,
            currency: currency,
        });
        return response.data;
    },

    // Metrics
    async saveMetrics(applicationId: number, data: Partial<ApplicationMetric>): Promise<ApplicationMetric> {
        const response = await axiosClient.put(`${BASE_URL}/${applicationId}/metrics`, data);
        return response.data;
    },

    async analyzeAttachments(applicationId: number): Promise<AnalyzeFilesResponse> {
        const response = await axiosClient.post(`${BASE_URL}/${applicationId}/analyze`);
        return response.data;
    },

    // Priority Claims
    async getPriorityClaims(applicationId: number): Promise<ApiResponse<PriorityClaim[]>> {
        const response = await axiosClient.get(`${BASE_URL}/${applicationId}/priority-claims`);
        return response.data;
    },

    async addPriorityClaim(applicationId: number, data: Omit<PriorityClaim, 'id' | 'application_id'>): Promise<ApiResponse<PriorityClaim>> {
        const response = await axiosClient.post(`${BASE_URL}/${applicationId}/priority-claims`, data);
        return response.data;
    },

    async updatePriorityClaim(applicationId: number, claimId: number, data: Partial<PriorityClaim>): Promise<ApiResponse<PriorityClaim>> {
        const response = await axiosClient.put(`${BASE_URL}/${applicationId}/priority-claims/${claimId}`, data);
        return response.data;
    },

    async deletePriorityClaim(applicationId: number, claimId: number): Promise<void> {
        await axiosClient.delete(`${BASE_URL}/${applicationId}/priority-claims/${claimId}`);
    },

    // SNTC Info (State Budget Science & Technology Task)
    async getSntcInfo(applicationId: number): Promise<ApiResponse<SntcInfo | null>> {
        const response = await axiosClient.get(`${BASE_URL}/${applicationId}/sntc-info`);
        return response.data;
    },

    async saveSntcInfo(applicationId: number, data: Omit<SntcInfo, 'application_id'>): Promise<ApiResponse<SntcInfo>> {
        const response = await axiosClient.post(`${BASE_URL}/${applicationId}/sntc-info`, data);
        return response.data;
    },

    async deleteSntcInfo(applicationId: number): Promise<void> {
        await axiosClient.delete(`${BASE_URL}/${applicationId}/sntc-info`);
    },

    // User Search (for adding co-applicants)
    async searchUserByEmail(email: string): Promise<ApiResponse<UserSearchResult[]>> {
        const response = await axiosClient.get(`/users/search?email=${encodeURIComponent(email)}`);
        return response.data;
    },

    // Timeline (aggregated events history)
    async getTimeline(applicationId: number): Promise<ApiResponse<TimelineEvent[]>> {
        const response = await axiosClient.get(`${BASE_URL}/${applicationId}/timeline`);
        return response.data;
    },

    // Version History
    async getVersionHistory(applicationId: number): Promise<ApiResponse<ApplicationVersion[]>> {
        const response = await axiosClient.get(`${BASE_URL}/${applicationId}/versions`);
        return response.data;
    },

    async getVersion(applicationId: number, versionNumber: number): Promise<ApiResponse<ApplicationVersion>> {
        const response = await axiosClient.get(`${BASE_URL}/${applicationId}/versions/${versionNumber}`);
        return response.data;
    },

    async compareVersions(applicationId: number, versionA: number, versionB: number): Promise<ApiResponse<VersionComparison>> {
        const response = await axiosClient.get(`${BASE_URL}/${applicationId}/versions/${versionA}/compare/${versionB}`);
        return response.data;
    },

    // Split Application
    async splitApplication(applicationId: number, data?: SplitApplicationDTO): Promise<ApiResponse<Application>> {
        const response = await axiosClient.post(`${BASE_URL}/${applicationId}/split`, data || {});
        return response.data;
    },

    // Edit-mode Amendment (versioning)
    async getAmendmentData(applicationId: number): Promise<ApiResponse<AmendmentData>> {
        const response = await axiosClient.get(`${BASE_URL}/${applicationId}/amendment-data`);
        return response.data;
    },

    async createEditModeAmendment(applicationId: number, data: CreateEditModeAmendmentDTO): Promise<ApiResponse<unknown>> {
        // Check if we have file uploads
        const hasFiles = data.new_attachments && data.new_attachments.length > 0;

        if (hasFiles) {
            // Use FormData for file uploads
            const formData = new FormData();
            formData.append('proposed_data', JSON.stringify(data.proposed_data));
            formData.append('change_summary', data.change_summary);

            if (data.removed_attachment_ids && data.removed_attachment_ids.length > 0) {
                formData.append('removed_attachment_ids', JSON.stringify(data.removed_attachment_ids));
            }

            // Append each file with its doc_type
            data.new_attachments!.forEach((attachment, index) => {
                formData.append(`attachments[${index}][file]`, attachment.file);
                formData.append(`attachments[${index}][doc_type]`, attachment.doc_type);
            });

            const response = await axiosClient.post(`${BASE_URL}/${applicationId}/amendments/edit-mode`, formData, {
                headers: {
                    'Content-Type': 'multipart/form-data',
                },
            });
            return response.data;
        } else {
            // No files, send JSON
            const response = await axiosClient.post(`${BASE_URL}/${applicationId}/amendments/edit-mode`, {
                proposed_data: data.proposed_data,
                change_summary: data.change_summary,
                removed_attachment_ids: data.removed_attachment_ids || [],
            });
            return response.data;
        }
    },

    async getPendingVersion(applicationId: number): Promise<ApiResponse<PendingVersion | null>> {
        const response = await axiosClient.get(`${BASE_URL}/${applicationId}/pending-version`);
        return response.data;
    },
};

export default applicationService;
