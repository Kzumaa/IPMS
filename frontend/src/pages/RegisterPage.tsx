import React, { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { registerApplicant } from '../features/auth/authSlice';
import { registerSchema, type RegisterSchema } from '../features/auth/schemas';

const RegisterPage: React.FC = () => {
    const navigate = useNavigate();
    const { t } = useTranslation();
    const dispatch = useAppDispatch();
    const { isLoading, error, isAuthenticated } = useAppSelector((state) => state.auth);
    const [isOrganization, setIsOrganization] = useState(false);

    const {
        register,
        handleSubmit,
        formState: { errors },
        setValue,
    } = useForm<RegisterSchema>({
        resolver: zodResolver(registerSchema),
        defaultValues: {
            is_org: false,
        },
    });

    useEffect(() => {
        if (isAuthenticated) {
            navigate('/app/dashboard');
        }
    }, [isAuthenticated, navigate]);

    useEffect(() => {
        setValue('is_org', isOrganization);
    }, [isOrganization, setValue]);

    const onSubmit = async (data: RegisterSchema) => {
        await dispatch(registerApplicant(data));
    };

    return (
        <div className="relative flex h-auto min-h-screen w-full flex-col bg-background-light dark:bg-background-dark group/design-root overflow-x-hidden" style={{ fontFamily: 'Inter, "Noto Sans", sans-serif' }}>
            <div className="layout-container flex h-full grow flex-col">
                <div className="flex flex-1 justify-center">
                    <div className="layout-content-container flex flex-col w-full flex-1">
                        <div className="grid grid-cols-1 lg:grid-cols-2 min-h-screen">
                            {/* Left Side: Form Section */}
                            <div className="flex flex-col justify-center items-center bg-white dark:bg-[#121520] p-8 sm:p-12 md:p-16">
                                <div className="w-full max-w-md">
                                    <div className="flex items-center gap-3 mb-8 cursor-pointer" onClick={() => navigate('/')}>
                                        <span className="material-symbols-outlined text-[#1e40af] text-4xl">hexagon</span>
                                        <h2 className="text-2xl font-bold text-[#111827] dark:text-white">{t('appName')}</h2>
                                    </div>
                                    <h1 className="text-[#111827] dark:text-white tracking-tight text-[32px] font-bold leading-tight text-left pb-3 pt-6">
                                        {t('register.title')}
                                    </h1>
                                    <p className="text-[#656d86] dark:text-gray-400 text-base font-normal leading-normal pb-6">
                                        {t('register.subtitle')}
                                    </p>

                                    {error && (
                                        <div className="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert">
                                            <span className="block sm:inline">{error}</span>
                                        </div>
                                    )}

                                    {/* Account Type Toggle */}
                                    <div className="flex gap-2 mb-6">
                                        <button
                                            type="button"
                                            onClick={() => setIsOrganization(false)}
                                            className={`flex-1 px-4 py-3 rounded-lg font-medium transition-colors ${
                                                !isOrganization
                                                    ? 'bg-[#1e40af] text-white'
                                                    : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700'
                                            }`}
                                        >
                                            {t('register.individual')}
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setIsOrganization(true)}
                                            className={`flex-1 px-4 py-3 rounded-lg font-medium transition-colors ${
                                                isOrganization
                                                    ? 'bg-[#1e40af] text-white'
                                                    : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700'
                                            }`}
                                        >
                                            {t('register.organization')}
                                        </button>
                                    </div>

                                    <form className="flex flex-col gap-4" onSubmit={handleSubmit(onSubmit)}>
                                        {/* Full Name / Organization Name */}
                                        <div className="flex flex-wrap items-end gap-4">
                                            <label className="flex flex-col w-full flex-1">
                                                <p className="text-[#111827] dark:text-gray-300 text-base font-medium leading-normal pb-2">
                                                    {isOrganization ? t('register.orgName') : t('register.fullName')}
                                                </p>
                                                <input
                                                    {...register('full_name')}
                                                    className={`form-input flex w-full min-w-0 flex-1 resize-none overflow-hidden rounded-lg text-[#111827] dark:text-white focus:outline-0 focus:ring-2 focus:ring-[#1e40af]/50 border ${
                                                        errors.full_name ? 'border-red-500' : 'border-[#d1d5db] dark:border-gray-600'
                                                    } bg-white dark:bg-gray-800 focus:border-[#1e40af] h-14 placeholder:text-[#656d86] p-[15px] text-base font-normal leading-normal`}
                                                    placeholder={isOrganization ? t('register.orgNamePlaceholder') : t('register.fullNamePlaceholder')}
                                                />
                                                {errors.full_name && <p className="text-red-500 text-sm mt-1">{errors.full_name.message}</p>}
                                            </label>
                                        </div>

                                        {/* Organization Name (if individual) */}
                                        {!isOrganization && (
                                            <div className="flex flex-wrap items-end gap-4">
                                                <label className="flex flex-col w-full flex-1">
                                                    <p className="text-[#111827] dark:text-gray-300 text-base font-medium leading-normal pb-2">
                                                        {t('register.orgNameOptional')}
                                                    </p>
                                                    <input
                                                        {...register('org_name')}
                                                        className="form-input flex w-full min-w-0 flex-1 resize-none overflow-hidden rounded-lg text-[#111827] dark:text-white focus:outline-0 focus:ring-2 focus:ring-[#1e40af]/50 border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-800 focus:border-[#1e40af] h-14 placeholder:text-[#656d86] p-[15px] text-base font-normal leading-normal"
                                                        placeholder={t('register.orgNamePlaceholder')}
                                                    />
                                                </label>
                                            </div>
                                        )}

                                        {/* Email */}
                                        <div className="flex flex-wrap items-end gap-4">
                                            <label className="flex flex-col w-full flex-1">
                                                <p className="text-[#111827] dark:text-gray-300 text-base font-medium leading-normal pb-2">
                                                    {t('register.email')}
                                                </p>
                                                <input
                                                    {...register('email')}
                                                    className={`form-input flex w-full min-w-0 flex-1 resize-none overflow-hidden rounded-lg text-[#111827] dark:text-white focus:outline-0 focus:ring-2 focus:ring-[#1e40af]/50 border ${
                                                        errors.email ? 'border-red-500' : 'border-[#d1d5db] dark:border-gray-600'
                                                    } bg-white dark:bg-gray-800 focus:border-[#1e40af] h-14 placeholder:text-[#656d86] p-[15px] text-base font-normal leading-normal`}
                                                    placeholder={t('register.emailPlaceholder')}
                                                    type="email"
                                                />
                                                {errors.email && <p className="text-red-500 text-sm mt-1">{errors.email.message}</p>}
                                            </label>
                                        </div>

                                        {/* Phone */}
                                        <div className="flex flex-wrap items-end gap-4">
                                            <label className="flex flex-col w-full flex-1">
                                                <p className="text-[#111827] dark:text-gray-300 text-base font-medium leading-normal pb-2">
                                                    {t('register.phone')}
                                                </p>
                                                <input
                                                    {...register('phone')}
                                                    className="form-input flex w-full min-w-0 flex-1 resize-none overflow-hidden rounded-lg text-[#111827] dark:text-white focus:outline-0 focus:ring-2 focus:ring-[#1e40af]/50 border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-800 focus:border-[#1e40af] h-14 placeholder:text-[#656d86] p-[15px] text-base font-normal leading-normal"
                                                    placeholder={t('register.phonePlaceholder')}
                                                />
                                            </label>
                                        </div>

                                        {/* Citizen ID (if individual) */}
                                        {!isOrganization && (
                                            <div className="flex flex-wrap items-end gap-4">
                                                <label className="flex flex-col w-full flex-1">
                                                    <p className="text-[#111827] dark:text-gray-300 text-base font-medium leading-normal pb-2">
                                                        {t('register.citizenId')}
                                                    </p>
                                                    <input
                                                        {...register('citizen_id')}
                                                        className="form-input flex w-full min-w-0 flex-1 resize-none overflow-hidden rounded-lg text-[#111827] dark:text-white focus:outline-0 focus:ring-2 focus:ring-[#1e40af]/50 border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-800 focus:border-[#1e40af] h-14 placeholder:text-[#656d86] p-[15px] text-base font-normal leading-normal"
                                                        placeholder={t('register.citizenIdPlaceholder')}
                                                    />
                                                </label>
                                            </div>
                                        )}

                                        {/* Address */}
                                        <div className="flex flex-wrap items-end gap-4">
                                            <label className="flex flex-col w-full flex-1">
                                                <p className="text-[#111827] dark:text-gray-300 text-base font-medium leading-normal pb-2">
                                                    {t('register.address')}
                                                </p>
                                                <textarea
                                                    {...register('address')}
                                                    className="form-input flex w-full min-w-0 flex-1 resize-none overflow-hidden rounded-lg text-[#111827] dark:text-white focus:outline-0 focus:ring-2 focus:ring-[#1e40af]/50 border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-800 focus:border-[#1e40af] placeholder:text-[#656d86] p-[15px] text-base font-normal leading-normal"
                                                    placeholder={t('register.addressPlaceholder')}
                                                    rows={2}
                                                />
                                            </label>
                                        </div>

                                        {/* Country */}
                                        <div className="flex flex-wrap items-end gap-4">
                                            <label className="flex flex-col w-full flex-1">
                                                <p className="text-[#111827] dark:text-gray-300 text-base font-medium leading-normal pb-2">
                                                    {t('register.country')}
                                                </p>
                                                <input
                                                    {...register('country')}
                                                    className={`form-input flex w-full min-w-0 flex-1 resize-none overflow-hidden rounded-lg text-[#111827] dark:text-white focus:outline-0 focus:ring-2 focus:ring-[#1e40af]/50 border ${
                                                        errors.country ? 'border-red-500' : 'border-[#d1d5db] dark:border-gray-600'
                                                    } bg-white dark:bg-gray-800 focus:border-[#1e40af] h-14 placeholder:text-[#656d86] p-[15px] text-base font-normal leading-normal uppercase`}
                                                    placeholder={t('register.countryPlaceholder')}
                                                    maxLength={2}
                                                />
                                                {errors.country && <p className="text-red-500 text-sm mt-1">{errors.country.message}</p>}
                                            </label>
                                        </div>

                                        {/* Password */}
                                        <div className="flex flex-wrap items-end gap-4">
                                            <label className="flex flex-col w-full flex-1">
                                                <p className="text-[#111827] dark:text-gray-300 text-base font-medium leading-normal pb-2">
                                                    {t('register.password')}
                                                </p>
                                                <input
                                                    {...register('password')}
                                                    className={`form-input flex w-full min-w-0 flex-1 resize-none overflow-hidden rounded-lg text-[#111827] dark:text-white focus:outline-0 focus:ring-2 focus:ring-[#1e40af]/50 border ${
                                                        errors.password ? 'border-red-500' : 'border-[#d1d5db] dark:border-gray-600'
                                                    } bg-white dark:bg-gray-800 focus:border-[#1e40af] h-14 placeholder:text-[#656d86] p-[15px] text-base font-normal leading-normal`}
                                                    placeholder={t('register.passwordPlaceholder')}
                                                    type="password"
                                                />
                                                {errors.password && <p className="text-red-500 text-sm mt-1">{errors.password.message}</p>}
                                            </label>
                                        </div>

                                        {/* Confirm Password */}
                                        <div className="flex flex-wrap items-end gap-4">
                                            <label className="flex flex-col w-full flex-1">
                                                <p className="text-[#111827] dark:text-gray-300 text-base font-medium leading-normal pb-2">
                                                    {t('register.confirmPassword')}
                                                </p>
                                                <input
                                                    {...register('password_confirmation')}
                                                    className={`form-input flex w-full min-w-0 flex-1 resize-none overflow-hidden rounded-lg text-[#111827] dark:text-white focus:outline-0 focus:ring-2 focus:ring-[#1e40af]/50 border ${
                                                        errors.password_confirmation ? 'border-red-500' : 'border-[#d1d5db] dark:border-gray-600'
                                                    } bg-white dark:bg-gray-800 focus:border-[#1e40af] h-14 placeholder:text-[#656d86] p-[15px] text-base font-normal leading-normal`}
                                                    placeholder={t('register.confirmPasswordPlaceholder')}
                                                    type="password"
                                                />
                                                {errors.password_confirmation && <p className="text-red-500 text-sm mt-1">{errors.password_confirmation.message}</p>}
                                            </label>
                                        </div>

                                        <button
                                            type="submit"
                                            disabled={isLoading}
                                            className="flex items-center justify-center gap-2 px-6 py-4 h-14 rounded-lg bg-[#1e40af] text-white text-base font-semibold leading-normal mt-4 hover:bg-[#1e40af]/90 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[#1e40af] disabled:opacity-50 disabled:cursor-not-allowed"
                                        >
                                            {isLoading ? t('register.registering') : t('register.createAccount')}
                                        </button>
                                    </form>
                                    <div className="flex items-center justify-center gap-2 mt-8">
                                        <p className="text-[#656d86] dark:text-gray-400 text-sm font-normal leading-normal">
                                            {t('register.alreadyHaveAccount')}
                                        </p>
                                        <a className="text-[#1e40af] text-sm font-semibold leading-normal underline cursor-pointer" onClick={() => navigate('/login')}>
                                            {t('register.signIn')}
                                        </a>
                                    </div>
                                </div>
                            </div>
                            {/* Right Side: Visual Section */}
                            <div className="hidden lg:flex flex-col items-center justify-center bg-[#1e40af] text-white p-12 lg:p-16">
                                <div className="flex flex-col max-w-lg text-center items-center">
                                    <div className="flex w-full grow bg-white @container p-0">
                                        <div className="w-full gap-1 overflow-hidden bg-white @[480px]:gap-2 aspect-square rounded-lg flex">
                                            <div className="w-full bg-center bg-no-repeat bg-cover aspect-auto rounded-lg flex-1" style={{ backgroundImage: 'url("https://lh3.googleusercontent.com/aida-public/AB6AXuC5O3dcmoMGr3VcSOA1cSC24yOdwo5jDr_YSHeKmmdc1FhUSejKOI0mjg64siJs8wS2Uv7yG6fD-jbIwdGABaJZE1YE7A13Zstdski5CPZSQFrvmm6X9TYpfEYXakevx_uPbdjauaVCgxMk4MxjRUhozItKPRf4oj1Wi54p4yu9IK15paflIn9exZCKP8B0nQfoGfUGbmlLHz1nsQvCEi74j9nvrccs4KPmn8P9Y-hkm04i3_r6aGLlw6mIL_0spKGuZr5f7Au6ew")' }}></div>
                                        </div>
                                    </div>
                                    <h3 className="text-white tracking-tight text-[28px] font-bold leading-tight mt-10">
                                        {t('register.startProtecting')}
                                    </h3>
                                    <p className="text-white/80 text-lg font-normal leading-relaxed mt-4">
                                        {t('register.startProtectingDesc')}
                                    </p>
                                    <div className="flex justify-center items-center gap-2 mt-10">
                                        <div className="h-2 w-2 rounded-full bg-white/50"></div>
                                        <div className="h-2 w-4 rounded-full bg-white"></div>
                                        <div className="h-2 w-2 rounded-full bg-white/50"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
};

export default RegisterPage;
