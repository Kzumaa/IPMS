import React, { useState, useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import staffService, {
    type ClassificationSummary,
    type ClassificationAssignRequest,
    type IpcClassInfo,
    type LocarnoClassInfo
} from '../services/staffService';

interface ClassificationAssignmentModalProps {
    applicationId: number;
    appType: 'PATENT' | 'UTILITY' | 'INDUSTRIAL_DESIGN';
    isOpen: boolean;
    onClose: () => void;
    onSuccess?: () => void;
}

const ClassificationAssignmentModal: React.FC<ClassificationAssignmentModalProps> = ({
    applicationId,
    appType,
    isOpen,
    onClose,
    onSuccess,
}) => {
    const { t } = useTranslation();
    const [loading, setLoading] = useState(false);
    const [fetchLoading, setFetchLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const [classification, setClassification] = useState<ClassificationSummary | null>(null);

    // IPC class form state (for Patent/Utility)
    const [ipcClasses, setIpcClasses] = useState<IpcClassInfo[]>([]);
    const [newIpc, setNewIpc] = useState<IpcClassInfo>({
        section: '',
        class_code: '',
        subclass: '',
        group: '',
        subgroup: '',
        label: '',
    });

    // Locarno class form state (for Industrial Design)
    const [locarnoClasses, setLocarnoClasses] = useState<LocarnoClassInfo[]>([]);
    const [newLocarno, setNewLocarno] = useState<LocarnoClassInfo>({
        class_no: '',
        subclass_no: '',
        field_of_use: '',
    });

    const [recalculateFees, setRecalculateFees] = useState(true);

    const isDesign = appType === 'INDUSTRIAL_DESIGN';

    useEffect(() => {
        if (isOpen && applicationId) {
            fetchClassification();
        }
    }, [isOpen, applicationId]);

    const fetchClassification = async () => {
        try {
            setFetchLoading(true);
            setError(null);
            const response = await staffService.getClassificationSummary(applicationId);
            setClassification(response.data);
            // Initialize with existing classes
            if (response.data.ipc_classes) {
                setIpcClasses(response.data.ipc_classes);
            }
            if (response.data.locarno_classes) {
                setLocarnoClasses(response.data.locarno_classes);
            }
        } catch (err) {
            console.error('Failed to fetch classification:', err);
            setError(t('staff.classification.loadError', 'Failed to load classification data'));
        } finally {
            setFetchLoading(false);
        }
    };

    const handleAddIpc = () => {
        if (!newIpc.section || !newIpc.class_code) {
            return;
        }
        setIpcClasses([...ipcClasses, { ...newIpc }]);
        setNewIpc({
            section: '',
            class_code: '',
            subclass: '',
            group: '',
            subgroup: '',
            label: '',
        });
    };

    const handleRemoveIpc = (index: number) => {
        setIpcClasses(ipcClasses.filter((_, i) => i !== index));
    };

    const handleAddLocarno = () => {
        if (!newLocarno.class_no) {
            return;
        }
        setLocarnoClasses([...locarnoClasses, { ...newLocarno }]);
        setNewLocarno({
            class_no: '',
            subclass_no: '',
            field_of_use: '',
        });
    };

    const handleRemoveLocarno = (index: number) => {
        setLocarnoClasses(locarnoClasses.filter((_, i) => i !== index));
    };

    const formatIpcCode = (ipc: IpcClassInfo): string => {
        if (ipc.ipc_code && ipc.ipc_code.trim()) {
            return ipc.ipc_code.trim();
        }
        const base = `${ipc.section || ''}${ipc.class_code || ''}${ipc.subclass || ''}`;
        if (!ipc.group) {
            return base.trim();
        }
        const suffix = ipc.subgroup ? `${ipc.group}/${ipc.subgroup}` : ipc.group;
        return `${base} ${suffix}`.trim();
    };

    const handleSubmit = async () => {
        try {
            setLoading(true);
            setError(null);

            const data: ClassificationAssignRequest = {
                recalculate_fees: recalculateFees,
            };

            if (!isDesign) {
                data.ipc_classes = ipcClasses.map(ipc => {
                    const fullCode = formatIpcCode(ipc);

                    return {
                        ipc_code: fullCode,
                        section: ipc.section || undefined,
                        class_code: ipc.class_code || undefined,
                        subclass: ipc.subclass || undefined,
                        group: ipc.group || undefined,
                        subgroup: ipc.subgroup || undefined,
                        label: ipc.label || undefined,
                    };
                });
            } else {
                data.locarno_classes = locarnoClasses.map(loc => ({
                    class_no: loc.class_no,
                    subclass_no: loc.subclass_no || undefined,
                    field_of_use: loc.field_of_use || undefined,
                }));
            }

            await staffService.assignClassification(applicationId, data);
            onSuccess?.();
            onClose();
        } catch (err: unknown) {
            const errorMessage = err instanceof Error ? err.message : t('staff.classification.assignError', 'Failed to assign classification');
            setError(errorMessage);
        } finally {
            setLoading(false);
        }
    };

    if (!isOpen) return null;

    const hasClasses = isDesign ? locarnoClasses.length > 0 : ipcClasses.length > 0;

    return (
        <div className="fixed inset-0 z-50 overflow-y-auto">
            {/* Backdrop */}
            <div
                className="fixed inset-0 bg-black/50 transition-opacity"
                onClick={onClose}
                aria-hidden="true"
            />

            {/* Modal */}
            <div className="flex min-h-full items-center justify-center p-4">
                <div className="relative w-full max-w-2xl transform rounded-lg bg-white dark:bg-slate-800 shadow-xl transition-all">
                    {/* Header */}
                    <div className="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 px-6 py-4">
                        <h2 className="text-lg font-semibold text-slate-900 dark:text-white">
                            {t('staff.classification.title', 'Assign Classification')}
                        </h2>
                        <button
                            type="button"
                            onClick={onClose}
                            className="text-slate-400 hover:text-slate-500 dark:hover:text-slate-300"
                        >
                            <span className="material-symbols-outlined">close</span>
                        </button>
                    </div>

                    {/* Content */}
                    <div className="px-6 py-4 max-h-[60vh] overflow-y-auto">
                        {fetchLoading ? (
                            <div className="flex items-center justify-center py-8">
                                <span className="material-symbols-outlined animate-spin text-indigo-600 mr-2">
                                    refresh
                                </span>
                                <span className="text-slate-500 dark:text-slate-400">
                                    {t('common.loading')}
                                </span>
                            </div>
                        ) : (
                            <div className="space-y-6">
                                {/* Info box */}
                                <div className="p-4 bg-blue-50 dark:bg-blue-900/20 rounded-lg border border-blue-200 dark:border-blue-800">
                                    <div className="flex items-start gap-2">
                                        <span className="material-symbols-outlined text-blue-600 dark:text-blue-400 !text-lg mt-0.5">
                                            info
                                        </span>
                                        <p className="text-sm text-blue-700 dark:text-blue-300">
                                            {isDesign
                                                ? t('staff.classification.locarnoInfo', 'Assign Locarno classification codes for this industrial design application.')
                                                : t('staff.classification.ipcInfo', 'Assign IPC (International Patent Classification) codes for this patent/utility application.')}
                                        </p>
                                    </div>
                                </div>

                                {/* Existing classes */}
                                {classification && (
                                    <div>
                                        <h4 className="text-sm font-medium text-slate-700 dark:text-slate-300 mb-2">
                                            {t('staff.classification.currentClasses', 'Current Classification')}
                                        </h4>
                                        {!isDesign && classification.ipc_classes.length > 0 ? (
                                            <div className="flex flex-wrap gap-2">
                                                {classification.ipc_classes.map((ipc, index) => (
                                                    <span
                                                        key={index}
                                                        className={`inline-flex items-center px-2.5 py-1 rounded text-xs font-medium ${ipc.assigned_by_type === 'STAFF'
                                                                ? 'bg-purple-100 text-purple-700 dark:bg-purple-900/50 dark:text-purple-300'
                                                                : 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300'
                                                            }`}
                                                    >
                                                        {ipc.ipc_code}
                                                        {ipc.assigned_by_type === 'STAFF' && (
                                                            <span className="ml-1 text-purple-500">{t('staff.classification.assignedByStaff', '(Staff)')}</span>
                                                        )}
                                                    </span>
                                                ))}
                                            </div>
                                        ) : isDesign && classification.locarno_classes.length > 0 ? (
                                            <div className="flex flex-wrap gap-2">
                                                {classification.locarno_classes.map((loc, index) => (
                                                    <span
                                                        key={index}
                                                        className={`inline-flex items-center px-2.5 py-1 rounded text-xs font-medium ${loc.assigned_by_type === 'STAFF'
                                                                ? 'bg-purple-100 text-purple-700 dark:bg-purple-900/50 dark:text-purple-300'
                                                                : 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300'
                                                            }`}
                                                    >
                                                        {loc.class_no}
                                                        {loc.subclass_no && `-${loc.subclass_no}`}
                                                        {loc.assigned_by_type === 'STAFF' && (
                                                            <span className="ml-1 text-purple-500">{t('staff.classification.assignedByStaff', '(Staff)')}</span>
                                                        )}
                                                    </span>
                                                ))}
                                            </div>
                                        ) : (
                                            <p className="text-sm text-slate-500 dark:text-slate-400">
                                                {t('staff.classification.noClasses', 'No classification assigned yet')}
                                            </p>
                                        )}
                                    </div>
                                )}

                                {/* Add new classes */}
                                {!hasClasses && (
                                    <div>
                                        <h4 className="text-sm font-medium text-slate-700 dark:text-slate-300 mb-3">
                                            {t('staff.classification.addNew', 'Add Classification')}
                                        </h4>

                                        {!isDesign ? (
                                            // IPC Form
                                            <div className="space-y-3">
                                                <div className="grid grid-cols-6 gap-2">
                                                    <div>
                                                        <label className="block text-xs text-slate-500 dark:text-slate-400 mb-1">
                                                            {t('staff.classification.section', 'Section')}
                                                        </label>
                                                        <input
                                                            type="text"
                                                            value={newIpc.section}
                                                            onChange={(e) => setNewIpc({ ...newIpc, section: e.target.value.toUpperCase() })}
                                                            maxLength={1}
                                                            className="w-full px-2 py-1.5 border border-slate-300 dark:border-slate-600 rounded text-sm dark:bg-slate-700 dark:text-white"
                                                            placeholder="A"
                                                        />
                                                    </div>
                                                    <div>
                                                        <label className="block text-xs text-slate-500 dark:text-slate-400 mb-1">
                                                            {t('staff.classification.classCode', 'Class')}
                                                        </label>
                                                        <input
                                                            type="text"
                                                            value={newIpc.class_code}
                                                            onChange={(e) => setNewIpc({ ...newIpc, class_code: e.target.value })}
                                                            maxLength={2}
                                                            className="w-full px-2 py-1.5 border border-slate-300 dark:border-slate-600 rounded text-sm dark:bg-slate-700 dark:text-white"
                                                            placeholder="01"
                                                        />
                                                    </div>
                                                    <div>
                                                        <label className="block text-xs text-slate-500 dark:text-slate-400 mb-1">
                                                            {t('staff.classification.subclass', 'Subclass')}
                                                        </label>
                                                        <input
                                                            type="text"
                                                            value={newIpc.subclass || ''}
                                                            onChange={(e) => setNewIpc({ ...newIpc, subclass: e.target.value.toUpperCase() })}
                                                            maxLength={1}
                                                            className="w-full px-2 py-1.5 border border-slate-300 dark:border-slate-600 rounded text-sm dark:bg-slate-700 dark:text-white"
                                                            placeholder="B"
                                                        />
                                                    </div>
                                                    <div>
                                                        <label className="block text-xs text-slate-500 dark:text-slate-400 mb-1">
                                                            {t('staff.classification.group', 'Group')}
                                                        </label>
                                                        <input
                                                            type="text"
                                                            value={newIpc.group || ''}
                                                            onChange={(e) => setNewIpc({ ...newIpc, group: e.target.value })}
                                                            maxLength={4}
                                                            className="w-full px-2 py-1.5 border border-slate-300 dark:border-slate-600 rounded text-sm dark:bg-slate-700 dark:text-white"
                                                            placeholder="1"
                                                        />
                                                    </div>
                                                    <div>
                                                        <label className="block text-xs text-slate-500 dark:text-slate-400 mb-1">
                                                            {t('staff.classification.subgroup', 'Subgroup')}
                                                        </label>
                                                        <input
                                                            type="text"
                                                            value={newIpc.subgroup || ''}
                                                            onChange={(e) => setNewIpc({ ...newIpc, subgroup: e.target.value })}
                                                            maxLength={6}
                                                            className="w-full px-2 py-1.5 border border-slate-300 dark:border-slate-600 rounded text-sm dark:bg-slate-700 dark:text-white"
                                                            placeholder="00"
                                                        />
                                                    </div>
                                                    <div className="flex items-end">
                                                        <button
                                                            type="button"
                                                            onClick={handleAddIpc}
                                                            disabled={!newIpc.section || !newIpc.class_code}
                                                            className="w-full px-3 py-1.5 text-sm font-medium text-white bg-indigo-600 rounded hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed"
                                                        >
                                                            <span className="material-symbols-outlined !text-base">add</span>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        ) : (
                                            // Locarno Form
                                            <div className="space-y-3">
                                                <div className="grid grid-cols-4 gap-2">
                                                    <div>
                                                        <label className="block text-xs text-slate-500 dark:text-slate-400 mb-1">
                                                            {t('staff.classification.classCode', 'Class')}
                                                        </label>
                                                        <input
                                                            type="text"
                                                            value={newLocarno.class_no}
                                                            onChange={(e) => setNewLocarno({ ...newLocarno, class_no: e.target.value })}
                                                            maxLength={2}
                                                            className="w-full px-2 py-1.5 border border-slate-300 dark:border-slate-600 rounded text-sm dark:bg-slate-700 dark:text-white"
                                                            placeholder="01"
                                                        />
                                                    </div>
                                                    <div>
                                                        <label className="block text-xs text-slate-500 dark:text-slate-400 mb-1">
                                                            {t('staff.classification.subclass', 'Subclass')}
                                                        </label>
                                                        <input
                                                            type="text"
                                                            value={newLocarno.subclass_no || ''}
                                                            onChange={(e) => setNewLocarno({ ...newLocarno, subclass_no: e.target.value })}
                                                            maxLength={2}
                                                            className="w-full px-2 py-1.5 border border-slate-300 dark:border-slate-600 rounded text-sm dark:bg-slate-700 dark:text-white"
                                                            placeholder="01"
                                                        />
                                                    </div>
                                                    <div>
                                                        <label className="block text-xs text-slate-500 dark:text-slate-400 mb-1">
                                                            {t('staff.classification.label', 'Label')}
                                                        </label>
                                                        <input
                                                            type="text"
                                                            value={newLocarno.field_of_use || ''}
                                                            onChange={(e) => setNewLocarno({ ...newLocarno, field_of_use: e.target.value })}
                                                            className="w-full px-2 py-1.5 border border-slate-300 dark:border-slate-600 rounded text-sm dark:bg-slate-700 dark:text-white"
                                                            placeholder="Description"
                                                        />
                                                    </div>
                                                    <div className="flex items-end">
                                                        <button
                                                            type="button"
                                                            onClick={handleAddLocarno}
                                                            disabled={!newLocarno.class_no}
                                                            className="w-full px-3 py-1.5 text-sm font-medium text-white bg-indigo-600 rounded hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed"
                                                        >
                                                            <span className="material-symbols-outlined !text-base">add</span>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        )}
                                    </div>
                                )}

                                {/* Added Classes List */}
                                {(ipcClasses.length > 0 || locarnoClasses.length > 0) && (
                                    <div className="mt-3">
                                        <p className="text-xs text-slate-500 dark:text-slate-400 mb-2">
                                            {t('staff.classification.classesToAdd', 'Classes to add:')}
                                        </p>
                                        <div className="flex flex-wrap gap-2">
                                            {!isDesign ? ipcClasses.map((ipc, index) => (
                                                <span
                                                    key={index}
                                                    className="inline-flex items-center gap-1 px-2.5 py-1 rounded text-xs font-medium bg-indigo-100 text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-300"
                                                >
                                                    {formatIpcCode(ipc)}
                                                    <button
                                                        type="button"
                                                        onClick={() => handleRemoveIpc(index)}
                                                        className="text-indigo-500 hover:text-indigo-700"
                                                    >
                                                        <span className="material-symbols-outlined !text-sm">close</span>
                                                    </button>
                                                </span>
                                            )) : locarnoClasses.map((loc, index) => (
                                                <span
                                                    key={index}
                                                    className="inline-flex items-center gap-1 px-2.5 py-1 rounded text-xs font-medium bg-indigo-100 text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-300"
                                                >
                                                    {loc.class_no}
                                                    {loc.subclass_no && `-${loc.subclass_no}`}
                                                    {loc.field_of_use && ` (${loc.field_of_use})`}
                                                    <button
                                                        type="button"
                                                        onClick={() => handleRemoveLocarno(index)}
                                                        className="text-indigo-500 hover:text-indigo-700"
                                                    >
                                                        <span className="material-symbols-outlined !text-sm">close</span>
                                                    </button>
                                                </span>
                                            ))}
                                        </div>
                                        <p className="text-xs text-slate-500 mt-2 italic">
                                            {t('staff.classification.singleClassLimit', 'Only one classification can be assigned per application.')}
                                        </p>
                                    </div>
                                )}

                                {/* Fee recalculation toggle */}
                                <label className="flex items-start gap-2.5 p-3 rounded-lg bg-slate-50 dark:bg-slate-700/40 border border-slate-200 dark:border-slate-700 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={recalculateFees}
                                        onChange={(e) => setRecalculateFees(e.target.checked)}
                                        className="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                    />
                                    <div>
                                        <span className="block text-sm font-medium text-slate-800 dark:text-slate-200">
                                            {t('staff.classification.recalculateFees', 'Recalculate application fees')}
                                        </span>
                                        <span className="block text-xs text-slate-500 dark:text-slate-400">
                                            {t('staff.classification.recalculateFeesDesc', 'Update fee quote if classification changes affect fees')}
                                        </span>
                                    </div>
                                </label>

                                {/* Error message */}
                                {error && (
                                    <div className="p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg">
                                        <div className="flex items-center gap-2">
                                            <span className="material-symbols-outlined text-red-600 dark:text-red-400 !text-lg">
                                                error
                                            </span>
                                            <p className="text-sm text-red-700 dark:text-red-300">{error}</p>
                                        </div>
                                    </div>
                                )}
                            </div>
                        )}
                    </div>

                    {/* Footer */}
                    <div className="flex items-center justify-end gap-3 border-t border-slate-200 dark:border-slate-700 px-6 py-4">
                        <button
                            type="button"
                            onClick={onClose}
                            disabled={loading}
                            className="px-4 py-2 text-sm font-medium text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-700 border border-slate-300 dark:border-slate-600 rounded-md hover:bg-slate-50 dark:hover:bg-slate-600 disabled:opacity-50 transition-colors"
                        >
                            {t('common.cancel', 'Cancel')}
                        </button>
                        <button
                            type="button"
                            onClick={handleSubmit}
                            disabled={loading || !hasClasses}
                            className="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium text-white bg-indigo-600 rounded-md hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                        >
                            {loading ? (
                                <>
                                    <span className="material-symbols-outlined animate-spin !text-base">
                                        refresh
                                    </span>
                                    {t('common.processing', 'Processing...')}
                                </>
                            ) : (
                                <>
                                    <span className="material-symbols-outlined !text-base">check</span>
                                    {t('staff.classification.assign', 'Assign Classification')}
                                </>
                            )}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
};

export default ClassificationAssignmentModal;
