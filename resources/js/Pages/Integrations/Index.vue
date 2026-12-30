<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import IntegrationProviderIcon from '@/Components/IntegrationProviderIcon.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

function asList(value) {
    if (Array.isArray(value)) {
        return value;
    }

    if (value && typeof value === 'object') {
        return Object.values(value);
    }

    return [];
}

const props = defineProps({
    integrations: {
        type: Array,
        default: () => [],
    },
    pageTitle: {
        type: String,
        default: null,
    },
    wappiWebhookUrl: {
        type: String,
        default: '',
    },
    chatGptModels: {
        type: Array,
        default: () => [
            'gpt-4.1-mini',
            'gpt-4.1',
            'gpt-4o-mini',
            'gpt-4o',
            'gpt-4-turbo',
            'o4-mini',
            'gpt-3.5-turbo',
        ],
    },
    loadError: {
        type: String,
        default: null,
    },
});

const title = computed(() => props.pageTitle || t('integrations.title'));
const integrationItems = computed(() => asList(props.integrations));
const modelOptions = computed(() => asList(props.chatGptModels));

const page = usePage();
const showManualToken = reactive({
    instagram: false,
    facebook: false,
});

const tokenInputs = reactive(
    Object.fromEntries(
        integrationItems.value.map((item) => [item.provider, '']),
    ),
);

const profileIdInputs = reactive(
    Object.fromEntries(
        integrationItems.value.map((item) => [
            item.provider,
            item.provider === 'wappi' ? (item.profile_id ?? '') : '',
        ]),
    ),
);

const chatGptModelInput = reactive({
    chatgpt: integrationItems.value.find((item) => item.provider === 'chatgpt')?.model
        || modelOptions.value[0]
        || 'gpt-4.1-mini',
});

const shopUrlInputs = reactive(
    Object.fromEntries(
        integrationItems.value.map((item) => [
            item.provider,
            item.provider === 'shop' ? (item.shop_url ?? '') : '',
        ]),
    ),
);

const forms = reactive(
    Object.fromEntries(
        integrationItems.value.map((item) => [
            item.provider,
            useForm(
                item.provider === 'wappi'
                    ? { api_token: '', profile_id: '' }
                    : item.provider === 'chatgpt'
                        ? { api_token: '', model: item.model || '' }
                        : item.provider === 'shop'
                            ? { api_token: '', shop_url: item.shop_url || '' }
                            : { api_token: '' },
            ),
        ]),
    ),
);

const providerAccent = {
    wappi: 'border-emerald-200 bg-emerald-50/40',
    whatsapp: 'border-emerald-300 bg-emerald-50/70',
    instagram: 'border-pink-200 bg-pink-50/40',
    telegram: 'border-sky-200 bg-sky-50/40',
    facebook: 'border-blue-200 bg-blue-50/40',
    google: 'border-red-200 bg-red-50/30',
    chatgpt: 'border-teal-200 bg-teal-50/40',
    shop: 'border-amber-200 bg-amber-50/40',
};

function saveToken(provider) {
    const form = forms[provider];
    form.api_token = tokenInputs[provider];
    if (provider === 'chatgpt') {
        form.model = chatGptModelInput.chatgpt;
    }
    form.put(route('integrations.update', provider), {
        preserveScroll: true,
        onSuccess: () => {
            tokenInputs[provider] = '';
            form.reset('api_token');
        },
    });
}

function chatGptCanSave(item) {
    const form = forms.chatgpt;

    return (
        !form.processing &&
        !!chatGptModelInput.chatgpt?.trim() &&
        (!!tokenInputs.chatgpt?.trim() || item.has_token)
    );
}

function saveWappi() {
    const form = forms.wappi;
    form.api_token = tokenInputs.wappi;
    form.profile_id = profileIdInputs.wappi;
    form.put(route('integrations.update', 'wappi'), {
        preserveScroll: true,
        onSuccess: () => {
            tokenInputs.wappi = '';
            form.reset('api_token');
        },
    });
}

function disconnect(provider, integrationId = null) {
    if (!confirm(t('integrations.confirmDisconnect'))) {
        return;
    }

    const url = integrationId
        ? `${route('integrations.destroy', provider)}?integration_id=${integrationId}`
        : route('integrations.destroy', provider);

    router.delete(url, {
        preserveScroll: true,
    });
}

function accountLabel(item) {
    if (Array.isArray(item.connections) && item.connections.length > 1) {
        return t('integrations.pagesConnected', { count: item.connections.length });
    }

    if (!item.account) {
        return null;
    }

    if (item.account.username) {
        return `@${item.account.username}`;
    }

    if (item.account.email) {
        return item.account.email;
    }

    if (item.account.page_name) {
        return item.account.page_name;
    }

    if (item.account.profile_id) {
        return item.account.name
            ? `${item.account.name} · ${item.account.profile_id}`
            : item.account.profile_id;
    }

    return item.account.name;
}

function isMetaProvider(provider) {
    return provider === 'instagram' || provider === 'facebook';
}

function isWappiProvider(provider) {
    return provider === 'wappi';
}

function isWhatsappProvider(provider) {
    return provider === 'whatsapp';
}

const whatsappSignupForm = useForm({
    code: '',
    waba_id: '',
    phone_number_id: '',
    business_id: '',
    event: '',
    is_on_biz_app: false,
    messaging_account_ids: [],
});
const whatsappSignupError = ref('');
const whatsappSignupBusy = ref(false);
const pendingSignup = {
    code: '',
    session: null,
};

function whatsappSignupConfig(item) {
    return item?.embedded_signup && typeof item.embedded_signup === 'object'
        ? item.embedded_signup
        : null;
}

function loadFacebookSdk(appId, version) {
    return new Promise((resolve, reject) => {
        const finish = () => {
            if (!window.FB) {
                reject(new Error('facebook-sdk'));
                return;
            }

            window.FB.init({
                appId,
                autoLogAppEvents: true,
                xfbml: true,
                version,
            });
            resolve(window.FB);
        };

        if (window.FB) {
            finish();
            return;
        }

        window.fbAsyncInit = finish;

        if (!document.getElementById('facebook-jssdk')) {
            const script = document.createElement('script');
            script.id = 'facebook-jssdk';
            script.async = true;
            script.src = 'https://connect.facebook.net/en_US/sdk.js';
            script.onerror = () => reject(new Error('facebook-sdk'));
            document.body.appendChild(script);
        }
    });
}

function submitWhatsappSignup() {
    if (!pendingSignup.code || !pendingSignup.session || whatsappSignupForm.processing) {
        return;
    }

    const session = pendingSignup.session;
    const data = session.data && typeof session.data === 'object' ? session.data : {};
    const accountIds = Array.isArray(data.messaging_account_ids)
        ? data.messaging_account_ids
        : (data.waba_id ? [data.waba_id] : []);

    whatsappSignupForm.code = pendingSignup.code;
    whatsappSignupForm.waba_id = data.waba_id || accountIds[0] || '';
    whatsappSignupForm.phone_number_id = data.phone_number_id || '';
    whatsappSignupForm.business_id = data.business_id || '';
    whatsappSignupForm.event = session.event || '';
    whatsappSignupForm.is_on_biz_app = Boolean(data.is_on_biz_app)
        || session.event === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING';
    whatsappSignupForm.messaging_account_ids = accountIds;
    pendingSignup.code = '';
    pendingSignup.session = null;
    whatsappSignupBusy.value = false;

    whatsappSignupForm.post(route('integrations.whatsapp.embedded-signup'), {
        preserveScroll: true,
        onError: () => {
            whatsappSignupError.value = '';
        },
    });
}

function onEmbeddedSignupMessage(event) {
    if (typeof event.origin !== 'string' || !event.origin.endsWith('facebook.com')) {
        return;
    }

    let payload = event.data;
    if (typeof payload === 'string') {
        try {
            payload = JSON.parse(payload);
        } catch {
            return;
        }
    }

    if (!payload || payload.type !== 'WA_EMBEDDED_SIGNUP') {
        return;
    }

    if (payload.event === 'CANCEL') {
        whatsappSignupBusy.value = false;
        whatsappSignupError.value = t('integrations.whatsappSignupCancelled');
        pendingSignup.code = '';
        pendingSignup.session = null;
        return;
    }

    if (payload.event === 'ERROR') {
        whatsappSignupBusy.value = false;
        whatsappSignupError.value = payload.data?.error_message || t('integrations.whatsappSignupFailed');
        pendingSignup.code = '';
        pendingSignup.session = null;
        return;
    }

    if (payload.event !== 'FINISH' && payload.event !== 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING') {
        return;
    }

    pendingSignup.session = payload;
    submitWhatsappSignup();
}

async function connectWhatsappBusiness(item) {
    const config = whatsappSignupConfig(item);
    whatsappSignupError.value = '';

    if (!config?.ready || !config.app_id || !config.config_id) {
        whatsappSignupError.value = t('integrations.whatsappSignupMissing');
        return;
    }

    whatsappSignupBusy.value = true;
    pendingSignup.code = '';
    pendingSignup.session = null;

    try {
        const FB = await loadFacebookSdk(config.app_id, config.graph_version || 'v25.0');
        FB.login((response) => {
            const code = response?.authResponse?.code;
            if (!code) {
                whatsappSignupBusy.value = false;
                whatsappSignupError.value = t('integrations.whatsappSignupCancelled');
                return;
            }

            pendingSignup.code = code;
            submitWhatsappSignup();
        }, {
            config_id: config.config_id,
            response_type: 'code',
            override_default_response_type: true,
            extras: {
                version: 'v5',
                setup: {},
            },
        });
    } catch {
        whatsappSignupBusy.value = false;
        whatsappSignupError.value = t('integrations.whatsappSignupFailed');
    }
}

onMounted(() => {
    window.addEventListener('message', onEmbeddedSignupMessage);
});

onUnmounted(() => {
    window.removeEventListener('message', onEmbeddedSignupMessage);
});

function isTelegramProvider(provider) {
    return provider === 'telegram';
}

function isChatGptProvider(provider) {
    return provider === 'chatgpt';
}

function isShopProvider(provider) {
    return provider === 'shop';
}

function isGoogleProvider(provider) {
    return provider === 'google';
}

function saveShop() {
    const form = forms.shop;
    form.api_token = tokenInputs.shop;
    form.shop_url = shopUrlInputs.shop;
    form.put(route('integrations.update', 'shop'), {
        preserveScroll: true,
        onSuccess: () => {
            tokenInputs.shop = '';
            form.reset('api_token');
        },
    });
}

function shopCanSave() {
    const form = forms.shop;

    return (
        !form.processing &&
        shopUrlInputs.shop?.trim() &&
        tokenInputs.shop?.trim()
    );
}

function wappiCanSave() {
    const form = forms.wappi;

    return (
        !form.processing &&
        tokenInputs.wappi?.trim() &&
        profileIdInputs.wappi?.trim()
    );
}
</script>

<template>
    <Head :title="title" />

    <AuthenticatedLayout>
        <div class="px-4 py-5 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-4xl">
                <h1 class="mb-5 text-[26px] font-bold tracking-tight text-slate-900">{{ title }}</h1>
                <div
                    v-if="loadError"
                    class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
                >
                    {{ loadError }}
                </div>

                <div
                    v-if="page.props.flash?.success"
                    class="mb-6 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
                >
                    {{ page.props.flash.success }}
                </div>

                <div class="grid gap-6">
                    <section
                        v-for="item in integrationItems"
                        :key="item.provider"
                        class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-900/5"
                        :class="providerAccent[item.provider]"
                    >
                        <div class="flex min-w-0 gap-4">
                            <IntegrationProviderIcon
                                :provider="item.provider"
                            />
                            <div class="min-w-0 flex-1">
                                <div
                                    class="flex flex-wrap items-center gap-2"
                                >
                                    <h3
                                        class="text-lg font-semibold text-slate-900"
                                    >
                                        {{ item.provider === 'whatsapp' ? t('integrations.whatsappOfficial') : item.name }}
                                    </h3>
                                    <span
                                        v-if="item.provider === 'whatsapp' && item.has_token && !item.has_real_number"
                                        class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800"
                                    >
                                        {{ t('integrations.whatsappTestConnected') }}
                                    </span>
                                    <span
                                        v-else-if="item.has_token"
                                        class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                                    >
                                        {{ t('integrations.connected') }}
                                    </span>
                                    <span
                                        v-else
                                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600"
                                    >
                                        {{ t('integrations.disconnected') }}
                                    </span>
                                </div>
                                <p
                                    v-if="item.provider !== 'whatsapp'"
                                    class="mt-1 text-sm text-slate-600"
                                >
                                    {{ item.description }}
                                </p>
                                <p
                                    v-if="item.provider !== 'whatsapp' && item.has_token && accountLabel(item)"
                                    class="mt-2 text-sm font-medium text-slate-800"
                                >
                                    {{ accountLabel(item) }}
                                </p>
                            </div>
                        </div>

                        <InputError
                            v-if="isMetaProvider(item.provider) || isGoogleProvider(item.provider)"
                            class="mt-4"
                            :message="page.props.errors?.[item.provider]"
                        />

                        <div
                            v-if="isGoogleProvider(item.provider)"
                            class="mt-5 space-y-3"
                        >
                            <div class="flex flex-wrap gap-2">
                                <a
                                    :href="item.oauth_url"
                                    class="inline-flex items-center rounded-md border border-transparent bg-[#4285F4] px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition hover:bg-[#3367d6]"
                                >
                                    {{ item.has_token ? t('integrations.reconnect') : t('integrations.connectGoogle') }}
                                </a>
                                <SecondaryButton
                                    v-if="item.has_token"
                                    type="button"
                                    @click="disconnect(item.provider)"
                                >
                                    {{ t('integrations.disconnect') }}
                                </SecondaryButton>
                            </div>
                        </div>

                        <div
                            v-else-if="isMetaProvider(item.provider)"
                            class="mt-5 space-y-3"
                        >
                            <div class="flex flex-wrap gap-2">
                                <a
                                    :href="item.oauth_url"
                                    class="inline-flex items-center rounded-md border border-transparent bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition hover:bg-indigo-500"
                                >
                                    {{ item.has_token ? t('integrations.addPage') : t('integrations.connect') }}
                                </a>
                                <SecondaryButton
                                    v-if="item.has_token && !(item.connections?.length > 1)"
                                    type="button"
                                    @click="disconnect(item.provider)"
                                >
                                    {{ t('integrations.disconnect') }}
                                </SecondaryButton>
                            </div>

                            <ul
                                v-if="item.connections?.length"
                                class="space-y-2 rounded-lg border border-slate-200 bg-white/70 p-3"
                            >
                                <li
                                    v-for="connection in item.connections"
                                    :key="connection.id"
                                    class="flex items-center justify-between gap-3 text-sm"
                                >
                                    <span class="font-medium text-slate-800">
                                        {{ connection.label }}
                                    </span>
                                    <button
                                        type="button"
                                        class="text-xs font-semibold text-red-600 hover:text-red-500"
                                        @click="disconnect(item.provider, connection.id)"
                                    >
                                        {{ t('integrations.disconnect') }}
                                    </button>
                                </li>
                            </ul>

                            <button
                                type="button"
                                class="text-xs text-slate-500 hover:text-slate-700"
                                @click="showManualToken[item.provider] = !showManualToken[item.provider]"
                            >
                                {{ showManualToken[item.provider] ? t('common.hide') : t('integrations.manualToken') }}
                            </button>

                            <form
                                v-if="showManualToken[item.provider]"
                                class="space-y-3 border-t border-slate-200 pt-3"
                                @submit.prevent="saveToken(item.provider)"
                            >
                                <div>
                                    <InputLabel
                                        :for="'token_' + item.provider"
                                        :value="t('integrations.token')"
                                    />
                                    <TextInput
                                        :id="'token_' + item.provider"
                                        v-model="tokenInputs[item.provider]"
                                        type="password"
                                        class="mt-1 block w-full font-mono text-sm"
                                        placeholder="EAA..."
                                        autocomplete="off"
                                    />
                                    <InputError
                                        class="mt-2"
                                        :message="forms[item.provider]?.errors?.api_token"
                                    />
                                </div>
                                <PrimaryButton
                                    type="submit"
                                    :disabled="
                                        forms[item.provider]?.processing ||
                                        !tokenInputs[item.provider]?.trim()
                                    "
                                >
                                    {{ t('common.save') }}
                                </PrimaryButton>
                            </form>
                        </div>

                        <form
                            v-else-if="isWappiProvider(item.provider)"
                            class="mt-5 space-y-4"
                            @submit.prevent="saveWappi()"
                        >
                            <div>
                                <InputLabel
                                    for="wappi_api_token"
                                    :value="t('integrations.apiToken')"
                                />
                                <TextInput
                                    id="wappi_api_token"
                                    v-model="tokenInputs.wappi"
                                    type="password"
                                    class="mt-1 block w-full font-mono text-sm"
                                    :placeholder="
                                        item.has_token
                                            ? t('integrations.newApiToken')
                                            : t('integrations.wappiTokenHint')
                                    "
                                    autocomplete="off"
                                />
                                <InputError
                                    class="mt-2"
                                    :message="forms.wappi?.errors?.api_token"
                                />
                            </div>

                            <div>
                                <InputLabel
                                    for="wappi_profile_id"
                                    :value="t('integrations.profileId')"
                                />
                                <TextInput
                                    id="wappi_profile_id"
                                    v-model="profileIdInputs.wappi"
                                    type="text"
                                    class="mt-1 block w-full font-mono text-sm"
                                    placeholder="497962cd-95e5"
                                    autocomplete="off"
                                />
                                <InputError
                                    class="mt-2"
                                    :message="forms.wappi?.errors?.profile_id"
                                />
                            </div>

                            <div
                                v-if="wappiWebhookUrl"
                                class="rounded-lg border border-emerald-200 bg-emerald-50/60 px-3 py-2.5 text-xs text-emerald-900"
                            >
                                <p class="font-medium">
                                    {{ t('integrations.webhookAuto') }}
                                </p>
                                <p class="mt-1 break-all font-mono text-[11px] text-emerald-800">
                                    {{ wappiWebhookUrl }}
                                </p>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <PrimaryButton
                                    type="submit"
                                    :disabled="!wappiCanSave()"
                                >
                                    {{ t('common.save') }}
                                </PrimaryButton>
                                <SecondaryButton
                                    v-if="item.has_token"
                                    type="button"
                                    @click="disconnect(item.provider)"
                                >
                                    {{ t('integrations.disconnect') }}
                                </SecondaryButton>
                            </div>
                        </form>

                        <form
                            v-else-if="isTelegramProvider(item.provider)"
                            class="mt-5 space-y-4"
                            @submit.prevent="saveToken(item.provider)"
                        >
                            <div>
                                <InputLabel
                                    for="telegram_api_token"
                                    :value="t('integrations.botToken')"
                                />
                                <TextInput
                                    id="telegram_api_token"
                                    v-model="tokenInputs.telegram"
                                    type="password"
                                    class="mt-1 block w-full font-mono text-sm"
                                    :placeholder="
                                        item.has_token
                                            ? t('integrations.newBotToken')
                                            : t('integrations.botFatherHint')
                                    "
                                    autocomplete="off"
                                />
                                <InputError
                                    class="mt-2"
                                    :message="forms.telegram?.errors?.api_token"
                                />
                            </div>

                            <div
                                v-if="item.webhook_url"
                                class="rounded-lg border border-sky-200 bg-sky-50/60 px-3 py-2.5 text-xs text-sky-900"
                            >
                                <p class="font-medium">
                                    {{ t('integrations.webhookAuto') }}
                                </p>
                                <p class="mt-1 break-all font-mono text-[11px] text-sky-800">
                                    {{ item.webhook_url }}
                                </p>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <PrimaryButton
                                    type="submit"
                                    :disabled="
                                        forms.telegram?.processing ||
                                        !tokenInputs.telegram?.trim()
                                    "
                                >
                                    {{ t('common.save') }}
                                </PrimaryButton>
                                <SecondaryButton
                                    v-if="item.has_token"
                                    type="button"
                                    @click="disconnect(item.provider)"
                                >
                                    {{ t('integrations.disconnect') }}
                                </SecondaryButton>
                            </div>
                        </form>

                        <form
                            v-else-if="isShopProvider(item.provider)"
                            class="mt-5 space-y-4"
                            @submit.prevent="saveShop()"
                        >
                            <div>
                                <InputLabel
                                    for="shop_url"
                                    :value="t('integrations.shopUrl')"
                                />
                                <TextInput
                                    id="shop_url"
                                    v-model="shopUrlInputs.shop"
                                    type="url"
                                    class="mt-1 block w-full font-mono text-sm"
                                    placeholder="https://mag.ulan.kg"
                                    autocomplete="off"
                                />
                                <InputError
                                    class="mt-2"
                                    :message="forms.shop?.errors?.shop_url"
                                />
                            </div>

                            <div>
                                <InputLabel
                                    for="shop_api_token"
                                    :value="t('integrations.apiKey')"
                                />
                                <TextInput
                                    id="shop_api_token"
                                    v-model="tokenInputs.shop"
                                    type="password"
                                    class="mt-1 block w-full font-mono text-sm"
                                    :placeholder="
                                        item.has_token
                                            ? t('integrations.newShopKey')
                                            : t('integrations.shopKeyPh')
                                    "
                                    autocomplete="off"
                                />
                                <InputError
                                    class="mt-2"
                                    :message="forms.shop?.errors?.api_token"
                                />
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <PrimaryButton
                                    type="submit"
                                    :disabled="!shopCanSave()"
                                >
                                    {{ t('common.save') }}
                                </PrimaryButton>
                                <SecondaryButton
                                    v-if="item.has_token"
                                    type="button"
                                    @click="disconnect(item.provider)"
                                >
                                    {{ t('integrations.disconnect') }}
                                </SecondaryButton>
                            </div>
                        </form>

                        <form
                            v-else-if="isChatGptProvider(item.provider)"
                            class="mt-5 space-y-4"
                            @submit.prevent="saveToken(item.provider)"
                        >
                            <div>
                                <InputLabel
                                    for="chatgpt_api_token"
                                    :value="t('integrations.openaiKey')"
                                />
                                <TextInput
                                    id="chatgpt_api_token"
                                    v-model="tokenInputs.chatgpt"
                                    type="password"
                                    class="mt-1 block w-full font-mono text-sm"
                                    :placeholder="
                                        item.has_token
                                            ? t('integrations.openaiLeaveEmpty')
                                            : 'sk-...'
                                    "
                                    autocomplete="off"
                                />
                                <InputError
                                    class="mt-2"
                                    :message="forms.chatgpt?.errors?.api_token"
                                />
                            </div>

                            <div>
                                <InputLabel
                                    for="chatgpt_model"
                                    :value="t('integrations.model')"
                                />
                                <select
                                    id="chatgpt_model"
                                    v-model="chatGptModelInput.chatgpt"
                                    class="mt-1 block w-full rounded-md border-gray-300 font-mono text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                >
                                    <option
                                        v-for="model in modelOptions"
                                        :key="model"
                                        :value="model"
                                    >
                                        {{ model }}
                                    </option>
                                    <option
                                        v-if="item.model && !modelOptions.includes(item.model)"
                                        :value="item.model"
                                    >
                                        {{ item.model }}
                                    </option>
                                </select>
                                <InputError
                                    class="mt-2"
                                    :message="forms.chatgpt?.errors?.model"
                                />
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <PrimaryButton
                                    type="submit"
                                    :disabled="!chatGptCanSave(item)"
                                >
                                    {{ t('common.save') }}
                                </PrimaryButton>
                                <SecondaryButton
                                    v-if="item.has_token"
                                    type="button"
                                    @click="disconnect(item.provider)"
                                >
                                    {{ t('integrations.disconnect') }}
                                </SecondaryButton>
                            </div>
                        </form>

                        <div
                            v-else-if="isWhatsappProvider(item.provider)"
                            class="mt-5 space-y-3"
                        >
                            <ul
                                v-if="item.connections?.length"
                                class="space-y-2 rounded-lg border border-slate-200 bg-white/70 p-3"
                            >
                                <li
                                    v-for="connection in item.connections"
                                    :key="connection.id"
                                    class="flex items-center justify-between gap-3 text-sm"
                                >
                                    <span class="font-medium text-slate-800">
                                        {{ connection.phone }}
                                        <span
                                            v-if="connection.name"
                                            class="font-normal text-slate-500"
                                        >
                                            · {{ connection.name }}
                                        </span>
                                        <span
                                            v-if="connection.is_test"
                                            class="font-normal text-amber-700"
                                        >
                                            · {{ t('integrations.whatsappTestNumber') }}
                                        </span>
                                    </span>
                                    <button
                                        type="button"
                                        class="text-xs font-semibold text-red-600 hover:text-red-500"
                                        @click="disconnect(item.provider, connection.id)"
                                    >
                                        {{ t('integrations.disconnect') }}
                                    </button>
                                </li>
                            </ul>
                            <InputError
                                :message="whatsappSignupForm.errors.api_token || whatsappSignupError"
                            />
                            <div class="flex flex-wrap gap-2">
                                <PrimaryButton
                                    type="button"
                                    :disabled="whatsappSignupBusy || whatsappSignupForm.processing || !whatsappSignupConfig(item)?.ready"
                                    @click="connectWhatsappBusiness(item)"
                                >
                                    {{ whatsappSignupBusy || whatsappSignupForm.processing ? t('integrations.whatsappConnecting') : t('integrations.whatsappConnect') }}
                                </PrimaryButton>
                            </div>
                            <p
                                v-if="!whatsappSignupConfig(item)?.ready"
                                class="text-xs text-amber-700"
                            >
                                {{ t('integrations.whatsappSignupMissing') }}
                            </p>
                        </div>

                        <form
                            v-else-if="!isMetaProvider(item.provider) && !isGoogleProvider(item.provider)"
                            class="mt-5 space-y-4"
                            @submit.prevent="saveToken(item.provider)"
                        >
                            <div>
                                <InputLabel
                                    :for="'token_' + item.provider"
                                    :value="t('integrations.apiTokenGeneric')"
                                />
                                <TextInput
                                    :id="'token_' + item.provider"
                                    v-model="tokenInputs[item.provider]"
                                    type="password"
                                    class="mt-1 block w-full font-mono text-sm"
                                    :placeholder="
                                        item.has_token
                                            ? t('integrations.newToken')
                                            : t('integrations.apiTokenGeneric')
                                    "
                                    autocomplete="off"
                                />
                                <InputError
                                    class="mt-2"
                                    :message="
                                        forms[item.provider]?.errors?.api_token
                                    "
                                />
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <PrimaryButton
                                    type="submit"
                                    :disabled="
                                        forms[item.provider]?.processing ||
                                        !tokenInputs[item.provider]?.trim()
                                    "
                                >
                                    {{ t('common.save') }}
                                </PrimaryButton>
                                <SecondaryButton
                                    v-if="item.has_token"
                                    type="button"
                                    @click="disconnect(item.provider)"
                                >
                                    {{ t('integrations.disconnect') }}
                                </SecondaryButton>
                            </div>
                        </form>
                    </section>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
