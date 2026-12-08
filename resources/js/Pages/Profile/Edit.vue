<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import { Head } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
    managerBotUsername: {
        type: String,
        default: '',
    },
    telegramLinked: {
        type: Boolean,
        default: false,
    },
});

const { t } = useI18n();
</script>

<template>
    <Head :title="t('profile.title')" />

    <AuthenticatedLayout>
        <div class="px-4 py-5 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-3xl space-y-4">
                <h1 class="text-[26px] font-bold tracking-tight text-slate-900">{{ t('profile.title') }}</h1>
                <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5 sm:p-8">
                    <UpdateProfileInformationForm
                        :must-verify-email="mustVerifyEmail"
                        :status="status"
                        :manager-bot-username="managerBotUsername"
                        :telegram-linked="telegramLinked"
                        class="max-w-xl"
                    />
                </div>

                <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5 sm:p-8">
                    <UpdatePasswordForm class="max-w-xl" />
                </div>

                <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5 sm:p-8">
                    <DeleteUserForm class="max-w-xl" />
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
