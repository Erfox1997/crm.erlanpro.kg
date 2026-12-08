<script setup>
import Checkbox from '@/Components/Checkbox.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

defineProps({
    canResetPassword: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const { t } = useI18n();

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head :title="t('auth.login.title')" />

        <div class="mb-8">
            <h1 class="text-2xl font-extrabold tracking-tight text-[#10203a]">
                {{ t('auth.login.heading') }}
            </h1>
            <p class="mt-2 text-sm text-slate-600">
                {{ t('auth.login.sub') }}
            </p>
        </div>

        <div
            v-if="status"
            class="mb-6 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-800"
        >
            {{ status }}
        </div>

        <form @submit.prevent="submit">
            <div>
                <InputLabel for="email" :value="t('common.email')" />

                <TextInput
                    id="email"
                    type="email"
                    class="mt-1 block w-full rounded-xl border-slate-200 bg-[#f7f9fc] px-3 py-2.5 focus:border-[#2f6bff] focus:ring-[#2f6bff]"
                    v-model="form.email"
                    required
                    autofocus
                    autocomplete="username"
                />

                <InputError class="mt-2" :message="form.errors.email" />
            </div>

            <div class="mt-5">
                <InputLabel for="password" :value="t('common.password')" />

                <TextInput
                    id="password"
                    type="password"
                    class="mt-1 block w-full rounded-xl border-slate-200 bg-[#f7f9fc] px-3 py-2.5 focus:border-[#2f6bff] focus:ring-[#2f6bff]"
                    v-model="form.password"
                    required
                    autocomplete="current-password"
                />

                <InputError class="mt-2" :message="form.errors.password" />
            </div>

            <div class="mt-5 flex items-center">
                <label class="flex items-center">
                    <Checkbox name="remember" v-model:checked="form.remember" />
                    <span class="ms-2 text-sm text-slate-600">
                        {{ t('auth.login.remember') }}
                    </span>
                </label>
            </div>

            <div class="mt-8 flex flex-col gap-4">
                <button
                    type="submit"
                    class="inline-flex w-full items-center justify-center rounded-full bg-[#2f6bff] px-4 py-3 text-sm font-semibold text-white shadow-[0_10px_24px_-12px_rgba(47,107,255,0.9)] transition hover:bg-[#2457d6] focus:outline-none focus:ring-2 focus:ring-[#2f6bff] focus:ring-offset-2 disabled:opacity-25"
                    :disabled="form.processing"
                >
                    {{ t('auth.login.submit') }}
                </button>

                <div
                    class="flex flex-col gap-3 text-center text-sm sm:flex-row sm:justify-between sm:text-left"
                >
                    <Link
                        v-if="canResetPassword"
                        :href="route('password.request')"
                        class="font-medium text-slate-500 transition hover:text-[#2f6bff]"
                    >
                        {{ t('auth.login.forgot') }}
                    </Link>
                    <Link
                        :href="route('register')"
                        class="font-medium text-slate-500 transition hover:text-[#2f6bff] sm:ml-auto"
                    >
                        {{ t('auth.login.create') }}
                    </Link>
                </div>
            </div>
        </form>

        <p class="mt-8 text-center text-sm text-slate-500">
            <Link
                href="/"
                class="font-semibold text-[#2f6bff] hover:text-[#2457d6]"
            >
                {{ t('common.backHome') }}
            </Link>
        </p>
    </GuestLayout>
</template>
