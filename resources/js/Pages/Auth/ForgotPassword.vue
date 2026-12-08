<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

defineProps({
    status: {
        type: String,
    },
});

const { t } = useI18n();

const form = useForm({
    email: '',
});

const submit = () => {
    form.post(route('password.email'));
};
</script>

<template>
    <GuestLayout>
        <Head :title="t('auth.forgot.title')" />

        <div class="mb-4 text-sm text-gray-600">
            {{ t('auth.forgot.body') }}
        </div>

        <div
            v-if="status"
            class="mb-4 text-sm font-medium text-green-600"
        >
            {{ status }}
        </div>

        <form @submit.prevent="submit">
            <div>
                <InputLabel for="email" :value="t('common.email')" />

                <TextInput
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    v-model="form.email"
                    required
                    autofocus
                    autocomplete="username"
                />

                <InputError class="mt-2" :message="form.errors.email" />
            </div>

            <div class="mt-6">
                <button
                    type="submit"
                    class="inline-flex w-full items-center justify-center rounded-full bg-[#2f6bff] px-4 py-3 text-sm font-semibold text-white shadow-[0_10px_24px_-12px_rgba(47,107,255,0.9)] transition hover:bg-[#2457d6] disabled:opacity-25"
                    :disabled="form.processing"
                >
                    {{ t('auth.forgot.submit') }}
                </button>
            </div>
        </form>
    </GuestLayout>
</template>
