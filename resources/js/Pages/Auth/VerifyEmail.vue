<script setup>
import { computed } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    status: {
        type: String,
    },
});

const { t } = useI18n();
const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};

const verificationLinkSent = computed(
    () => props.status === 'verification-link-sent',
);
</script>

<template>
    <GuestLayout>
        <Head :title="t('auth.verify.title')" />

        <div class="mb-4 text-sm text-gray-600">
            {{ t('auth.verify.body') }}
        </div>

        <div
            v-if="verificationLinkSent"
            class="mb-4 text-sm font-medium text-green-600"
        >
            {{ t('auth.verify.sent') }}
        </div>

        <InputError class="mb-4" :message="form.errors.email" />

        <form @submit.prevent="submit">
            <div class="mt-6 flex flex-col gap-4">
                <button
                    type="submit"
                    class="inline-flex w-full items-center justify-center rounded-full bg-[#2f6bff] px-4 py-3 text-sm font-semibold text-white shadow-[0_10px_24px_-12px_rgba(47,107,255,0.9)] transition hover:bg-[#2457d6] disabled:opacity-25"
                    :disabled="form.processing"
                >
                    {{ t('auth.verify.resend') }}
                </button>

                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="text-center text-sm font-medium text-slate-500 hover:text-[#2f6bff]"
                >
                    {{ t('auth.verify.logout') }}
                </Link>
            </div>
        </form>
    </GuestLayout>
</template>
