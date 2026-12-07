import React, { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useTranslation } from 'react-i18next';
import { useAppSelector } from '@/store/hooks';
import { assignmentSchema, type AssignmentFormData } from '../../schemas/requestSchemas';
import { TransferTypeValues, TransferTypeLabels } from '../../types/enums';
import LicenseeSearch from '../LicenseeSearch';
import type { UserSearchResult } from '@/features/application/types/applicationTypes';

interface AssignmentFormProps {
  defaultValues?: Partial<AssignmentFormData>;
  onSubmit: (data: AssignmentFormData) => void;
  onCancel: () => void;
  loading?: boolean;
}

const AssignmentForm: React.FC<AssignmentFormProps> = ({
  defaultValues,
  onSubmit,
  onCancel,
  loading = false,
}) => {
  const { t } = useTranslation();
  const { user } = useAppSelector((state) => state.auth);
  const currentUserId = user?.id ?? 0;
  const [selectedAssignee, setSelectedAssignee] = useState<UserSearchResult | null>(null);

  const {
    register,
    handleSubmit,
    setValue,
    watch,
    formState: { errors },
  } = useForm<AssignmentFormData>({
    resolver: zodResolver(assignmentSchema),
    defaultValues: {
      assignor_user_id: defaultValues?.assignor_user_id || currentUserId,
      assignee_user_id: defaultValues?.assignee_user_id || 0,
      transfer_type: defaultValues?.transfer_type || 'CONTRACT',
      contract_number: defaultValues?.contract_number || '',
      contract_date: defaultValues?.contract_date || '',
    },
  });

  useEffect(() => {
    if (!defaultValues?.assignor_user_id && currentUserId) {
      setValue('assignor_user_id', currentUserId, { shouldValidate: true });
    }
  }, [currentUserId, defaultValues?.assignor_user_id, setValue]);

  const assignorId = watch('assignor_user_id') || currentUserId;

  const handleSelectAssignee = (assignee: UserSearchResult) => {
    setSelectedAssignee(assignee);
    setValue('assignee_user_id', assignee.id, { shouldValidate: true });
  };

  const handleClearAssignee = () => {
    setSelectedAssignee(null);
    setValue('assignee_user_id', 0, { shouldValidate: true });
  };

  return (
    <form onSubmit={handleSubmit(onSubmit)} className="space-y-6">
      {/* Transfer Type */}
      <div>
        <label
          htmlFor="transfer_type"
          className="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1"
        >
          {t('request.assignment.transferType')} <span className="text-red-500">*</span>
        </label>
        <select
          id="transfer_type"
          {...register('transfer_type')}
          className="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 rounded-lg
            bg-white dark:bg-slate-700 text-slate-900 dark:text-white
            focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
        >
          {TransferTypeValues.map((type) => (
            <option key={type} value={type}>
              {TransferTypeLabels[type]}
            </option>
          ))}
        </select>
        {errors.transfer_type && (
          <p className="mt-1 text-sm text-red-600">{errors.transfer_type.message}</p>
        )}
      </div>

      {/* Assignor (Auto-populated from logged-in owner) */}
      <div>
        <input type="hidden" {...register('assignor_user_id', { valueAsNumber: true })} />
        <label className="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">
          {t('request.assignment.assignor')} <span className="text-red-500">*</span>
        </label>
        {user ? (
          <div className="bg-slate-50 dark:bg-slate-700/50 border border-slate-200 dark:border-slate-600 rounded-lg p-3 flex items-center gap-3">
            <div className="w-8 h-8 bg-indigo-100 dark:bg-indigo-800 rounded-full flex items-center justify-center flex-shrink-0">
              <span className="material-symbols-outlined text-indigo-600 dark:text-indigo-400 !text-base">
                person
              </span>
            </div>
            <div className="min-w-0 flex-1">
              <p className="text-sm font-medium text-slate-900 dark:text-white truncate">
                {user.full_name}
              </p>
              <p className="text-xs text-slate-500 dark:text-slate-400 truncate">
                {user.email}
              </p>
            </div>
          </div>
        ) : (
          <input
            type="number"
            {...register('assignor_user_id', { valueAsNumber: true })}
            className="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 rounded-lg
              bg-white dark:bg-slate-700 text-slate-900 dark:text-white
              focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
            placeholder={t('request.assignment.assignorPlaceholder')}
          />
        )}
        {errors.assignor_user_id && (
          <p className="mt-1 text-sm text-red-600">{errors.assignor_user_id.message}</p>
        )}
      </div>

      {/* Assignee (Email search via LicenseeSearch) */}
      <div>
        <input type="hidden" {...register('assignee_user_id', { valueAsNumber: true })} />
        {selectedAssignee ? (
          <div>
            <label className="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">
              {t('request.assignment.assignee')} <span className="text-red-500">*</span>
            </label>
            <div className="bg-slate-50 dark:bg-slate-700/50 border border-slate-200 dark:border-slate-600 rounded-lg p-3 flex items-center justify-between gap-3">
              <div className="flex items-center gap-3 min-w-0">
                <div className="w-8 h-8 bg-green-100 dark:bg-green-900/40 rounded-full flex items-center justify-center flex-shrink-0">
                  <span className="material-symbols-outlined text-green-600 dark:text-green-400 !text-base">
                    person_check
                  </span>
                </div>
                <div className="min-w-0">
                  <p className="text-sm font-medium text-slate-900 dark:text-white truncate">
                    {selectedAssignee.full_name}
                  </p>
                  <p className="text-xs text-slate-500 dark:text-slate-400 truncate">
                    {selectedAssignee.email}
                  </p>
                </div>
              </div>
              <button
                type="button"
                onClick={handleClearAssignee}
                className="text-xs text-slate-500 hover:text-red-600 dark:text-slate-400 dark:hover:text-red-400 font-medium"
              >
                {t('common.change', 'Change')}
              </button>
            </div>
          </div>
        ) : (
          <LicenseeSearch
            label={t('request.assignment.assignee')}
            required
            onAdd={handleSelectAssignee}
            excludedUserIds={assignorId ? [assignorId] : []}
            placeholder={t('request.assignment.assigneeSearchPlaceholder', 'Search assignee by email...')}
            error={errors.assignee_user_id?.message}
          />
        )}
      </div>

      {/* Contract Number */}
      <div>
        <label
          htmlFor="contract_number"
          className="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1"
        >
          {t('request.assignment.contractNumber')}
        </label>
        <input
          type="text"
          id="contract_number"
          {...register('contract_number')}
          className="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 rounded-lg
            bg-white dark:bg-slate-700 text-slate-900 dark:text-white
            focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
          placeholder={t('request.assignment.contractNumberPlaceholder')}
        />
        {errors.contract_number && (
          <p className="mt-1 text-sm text-red-600">{errors.contract_number.message}</p>
        )}
      </div>

      {/* Contract Date */}
      <div>
        <label
          htmlFor="contract_date"
          className="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1"
        >
          {t('request.assignment.contractDate')}
        </label>
        <input
          type="date"
          id="contract_date"
          {...register('contract_date')}
          className="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 rounded-lg
            bg-white dark:bg-slate-700 text-slate-900 dark:text-white
            focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
        />
        {errors.contract_date && (
          <p className="mt-1 text-sm text-red-600">{errors.contract_date.message}</p>
        )}
      </div>

      {/* Actions */}
      <div className="flex justify-end space-x-3 pt-4 border-t border-slate-200 dark:border-slate-700">
        <button
          type="button"
          onClick={onCancel}
          className="px-4 py-2 text-slate-700 dark:text-slate-300 border border-slate-300 dark:border-slate-600
            rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors"
          disabled={loading}
        >
          {t('common.cancel')}
        </button>
        <button
          type="submit"
          className="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700
            transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center"
          disabled={loading}
        >
          {loading && (
            <span className="material-symbols-outlined animate-spin mr-2 !text-lg">refresh</span>
          )}
          {t('common.create')}
        </button>
      </div>
    </form>
  );
};

export default AssignmentForm;
