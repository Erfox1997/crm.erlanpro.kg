<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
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
const user = usePage().props.auth.user;

const form = useForm({
    name: user.name,
    email: user.email,
    telegram_username: user.telegram_username || '',
});

const page = usePage();
const logoForm = useForm({
    logo: null,
});
const logoPreview = ref('');
const currentLogo = computed(() => logoPreview.value || page.props.company?.logo_url || '');

function onLogo(event) {
    const file = event.target.files?.[0] ?? null;
    logoForm.logo = file;
    if (logoPreview.value) {
        URL.revokeObjectURL(logoPreview.value);
    }
    logoPreview.value = file ? URL.createObjectURL(file) : '';
}

function saveLogo() {
    logoForm.post(route('profile.logo'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            logoForm.reset();
            if (logoPreview.value) {
                URL.revokeObjectURL(logoPreview.value);
                logoPreview.value = '';
            }
        },
    });
}
</script>

<template>
    <section>
        <header>
            <h2 class="text-lg font-semibold text-slate-900">
                {{ t('profile.information') }}
            </h2>
        </header>

        <form v-if="page.props.company" class="mt-6 space-y-4" @submit.prevent="saveLogo">
            <div>
                <InputLabel :value="t('profile.logo')" />
                <div class="mt-2 flex items-center gap-4">
                    <img
                        v-if="currentLogo"
                        :src="currentLogo"
                        alt=""
                        class="h-16 w-16 rounded-xl border border-slate-200 bg-white object-contain"
                    >
                    <div
                        v-else
                        class="flex h-16 w-16 items-center justify-center rounded-xl border border-dashed border-slate-300 text-xs text-slate-400"
                    >
                        Logo
                    </div>
                    <input
                        type="file"
                        accept="image/jpeg,image/png,image/webp,image/gif"
                        class="block w-full text-sm text-slate-600"
                        @change="onLogo"
                    >
                </div>
                <p class="mt-1 text-xs text-slate-500">{{ t('profile.logoHint') }}</p>
                <InputError class="mt-2" :message="logoForm.errors.logo" />
            </div>
            <PrimaryButton :disabled="logoForm.processing || !logoForm.logo">
                {{ t('common.save') }}
            </PrimaryButton>
        </form>

        <form
            @submit.prevent="form.patch(route('profile.update'))"
            class="mt-6 space-y-6"
        >
            <div>
                <InputLabel for="name" :value="t('profile.name')" />

                <TextInput
                    id="name"
                    type="text"
                    class="mt-1 block w-full"
                    v-model="form.name"
                    required
                    autofocus
                    autocomplete="name"
                />

                <InputError class="mt-2" :message="form.errors.name" />
            </div>

            <div>
                <InputLabel for="email" :value="t('profile.email')" />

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

            <div>
                <InputLabel
                    for="telegram_username"
                    :value="t('profile.telegramUsername')"
                />

                <TextInput
                    id="telegram_username"
                    type="text"
                    class="mt-1 block w-full"
                    v-model="form.telegram_username"
                    placeholder="ivan_manager"
                    autocomplete="off"
                />

                <p
                    class="mt-1 text-xs font-medium"
                    :class="telegramLinked ? 'text-emerald-600' : 'text-amber-600'"
                >
                    {{ telegramLinked ? t('profile.telegramLinked') : t('profile.telegramWaiting') }}
                </p>

                <InputError class="mt-2" :message="form.errors.telegram_username" />
            </div>

            <div v-if="mustVerifyEmail && user.email_verified_at === null">
                <p class="mt-2 text-sm text-gray-800">
                    {{ t('profile.unverified') }}
                    <Link
                        :href="route('verification.send')"
                        method="post"
                        as="button"
                        class="rounded-md text-sm text-gray-600 underline hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                    >
                        {{ t('profile.resend') }}
                    </Link>
                </p>

                <div
                    v-show="status === 'verification-link-sent'"
                    class="mt-2 text-sm font-medium text-green-600"
                >
                    {{ t('profile.verificationSent') }}
                </div>
            </div>

            <div class="flex items-center gap-4">
                <PrimaryButton :disabled="form.processing">
                    {{ t('common.save') }}
                </PrimaryButton>

                <Transition
                    enter-active-class="transition ease-in-out"
                    enter-from-class="opacity-0"
                    leave-active-class="transition ease-in-out"
                    leave-to-class="opacity-0"
                >
                    <p
                        v-if="form.recentlySuccessful"
                        class="text-sm text-gray-600"
                    >
                        {{ t('common.saved') }}
                    </p>
                </Transition>
            </div>
        </form>
    </section>
</template>
