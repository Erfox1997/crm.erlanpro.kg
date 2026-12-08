<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const form = useForm({
    company_name: '',
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    terms_accepted: false,
});

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head :title="t('auth.register.title')" />

        <div class="mb-8">
            <h1 class="text-2xl font-extrabold tracking-tight text-[#10203a]">
                {{ t('auth.register.heading') }}
            </h1>
            <p class="mt-2 text-sm text-slate-600">
                {{ t('auth.register.sub') }}
            </p>
        </div>

        <form @submit.prevent="submit">
            <div>
                <InputLabel
                    for="company_name"
                    :value="t('auth.register.company')"
                />

                <TextInput
                    id="company_name"
                    type="text"
                    class="mt-1 block w-full"
                    v-model="form.company_name"
                    required
                    autofocus
                    autocomplete="organization"
                />

                <InputError class="mt-2" :message="form.errors.company_name" />
            </div>

            <div class="mt-5">
                <InputLabel for="name" :value="t('auth.register.yourName')" />

                <TextInput
                    id="name"
                    type="text"
                    class="mt-1 block w-full"
                    v-model="form.name"
                    required
                    autocomplete="name"
                />

                <InputError class="mt-2" :message="form.errors.name" />
            </div>

            <div class="mt-5">
                <InputLabel for="email" :value="t('common.email')" />

                <TextInput
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    v-model="form.email"
                    required
                    autocomplete="username"
                />

                <InputError class="mt-2" :message="form.errors.email" />
            </div>

            <div class="mt-5">
                <InputLabel for="password" :value="t('common.password')" />

                <TextInput
                    id="password"
                    type="password"
                    class="mt-1 block w-full"
                    v-model="form.password"
                    required
                    autocomplete="new-password"
                />

                <InputError class="mt-2" :message="form.errors.password" />
            </div>

            <div class="mt-5">
                <InputLabel
                    for="password_confirmation"
                    :value="t('auth.register.passwordConfirm')"
                />

                <TextInput
                    id="password_confirmation"
                    type="password"
                    class="mt-1 block w-full"
                    v-model="form.password_confirmation"
                    required
                    autocomplete="new-password"
                />

                <InputError
                    class="mt-2"
                    :message="form.errors.password_confirmation"
                />
            </div>

            <div class="mt-6">
                <label class="flex items-start gap-3">
                    <input
                        id="terms_accepted"
                        v-model="form.terms_accepted"
                        type="checkbox"
                        class="mt-1 rounded border-slate-300 text-[#2f6bff] shadow-sm focus:ring-[#2f6bff]"
                        required
                    />
                    <span class="text-sm leading-relaxed text-slate-600">
                        {{ t('auth.register.accept') }}
                        <Link
                            :href="route('terms')"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="font-medium text-[#2f6bff] underline decoration-[#2f6bff]/30 underline-offset-2 hover:text-[#2457d6]"
                        >
                            {{ t('auth.register.terms') }}
                        </Link>
                        {{ t('auth.register.and') }}
                        <Link
                            :href="route('privacy')"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="font-medium text-[#2f6bff] underline decoration-[#2f6bff]/30 underline-offset-2 hover:text-[#2457d6]"
                        >
                            {{ t('auth.register.privacy') }}
                        </Link>
                    </span>
                </label>

                <InputError class="mt-2" :message="form.errors.terms_accepted" />
            </div>

            <div class="mt-8 flex flex-col gap-4">
                <button
                    type="submit"
                    class="inline-flex w-full items-center justify-center rounded-full bg-[#2f6bff] px-4 py-3 text-sm font-semibold text-white shadow-[0_10px_24px_-12px_rgba(47,107,255,0.9)] transition hover:bg-[#2457d6] focus:outline-none focus:ring-2 focus:ring-[#2f6bff] focus:ring-offset-2 disabled:opacity-25"
                    :disabled="form.processing || !form.terms_accepted"
                >
                    {{ t('auth.register.submit') }}
                </button>

                <p class="text-center text-sm text-slate-600">
                    {{ t('auth.register.hasAccount') }}
                    <Link
                        :href="route('login')"
                        class="font-semibold text-[#2f6bff] hover:text-[#2457d6]"
                    >
                        {{ t('auth.register.login') }}
                    </Link>
                </p>
            </div>
        </form>

        <p class="mt-8 text-center text-sm text-slate-500">
            <Link
                href="/"
                class="font-medium text-[#2f6bff] hover:text-[#2457d6]"
            >
                {{ t('common.backHome') }}
            </Link>
        </p>
    </GuestLayout>
</template>
