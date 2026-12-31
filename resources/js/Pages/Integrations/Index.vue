<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import IntegrationProviderIcon from '@/Components/IntegrationProviderIcon.vue';
import Modal from '@/Components/Modal.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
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
    wappiErfoxWebhookUrl: {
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
    whatsappRouting: {
        type: Object,
        default: () => ({
            chat_channel: null,
            broadcast_channel: null,
            connected: [],
        }),
    },
});

const title = computed(() => props.pageTitle || t('integrations.title'));
const integrationItems = computed(() => asList(props.integrations));
const modelOptions = computed(() => asList(props.chatGptModels));

const page = usePage();
const selectedProvider = ref(null);
const selectedItem = computed(() =>
    integrationItems.value.find((item) => item.provider === selectedProvider.value) ?? null,
);
const showManualToken = reactive({
    instagram: false,
    facebook: false,
});

const whatsappTemplates = ref([]);
const whatsappTemplatesError = ref('');
const whatsappTemplatesLoading = ref(false);
const whatsappTemplateSaving = ref(false);
const whatsappTemplateForm = reactive({
    name: '',
    language: 'ru',
    category: 'UTILITY',
    body: '',
    examples: {},
});

const whatsappTemplateVariables = computed(() => {
    const matches = whatsappTemplateForm.body.match(/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/g) || [];
    return [...new Set(matches.map((item) => item.replace(/[{}\s]/g, '')))];
});

function whatsappTemplateStatus(status) {
    if (status === 'APPROVED') {
        return t('integrations.whatsappTemplateApproved');
    }
    if (status === 'REJECTED') {
        return t('integrations.whatsappTemplateRejected');
    }
    return t('integrations.whatsappTemplatePending');
}

async function loadWhatsappTemplates() {
    whatsappTemplatesLoading.value = true;
    whatsappTemplatesError.value = '';
    try {
        const { data } = await window.axios.get(route('integrations.whatsapp.templates'));
        whatsappTemplates.value = data?.templates || [];
    } catch (error) {
        whatsappTemplates.value = [];
        whatsappTemplatesError.value = error?.response?.data?.message || t('common.unexpected');
    } finally {
        whatsappTemplatesLoading.value = false;
    }
}

async function submitWhatsappTemplate() {
    whatsappTemplateSaving.value = true;
    whatsappTemplatesError.value = '';
    try {
        await window.axios.post(route('integrations.whatsapp.templates.store'), {
            name: whatsappTemplateForm.name,
            language: whatsappTemplateForm.language,
            category: whatsappTemplateForm.category,
            body: whatsappTemplateForm.body,
            examples: whatsappTemplateVariables.value.map((name) => whatsappTemplateForm.examples[name] || ''),
        });
        whatsappTemplateForm.name = '';
        whatsappTemplateForm.body = '';
        whatsappTemplateForm.examples = {};
        await loadWhatsappTemplates();
    } catch (error) {
        whatsappTemplatesError.value = error?.response?.data?.message || t('common.unexpected');
    } finally {
        whatsappTemplateSaving.value = false;
    }
}

function openIntegration(provider) {
    selectedProvider.value = provider;
    resetSecretFields(provider);
    if (provider === 'whatsapp') {
        loadWhatsappTemplates();
    }
    nextTick(() => {
        window.setTimeout(() => {
            if (provider === 'shop' && shopUrlInputs.shop.includes('@')) {
                resetSecretFields(provider);
            }
        }, 250);
    });
}

function resetSecretFields(provider) {
    const item = integrationItems.value.find((row) => row.provider === provider);

    if (provider === 'shop') {
        shopUrlInputs.shop = item?.has_token ? (item.shop_url ?? '') : '';
        tokenInputs.shop = '';
    }

    if (provider === 'chatgpt') {
        tokenInputs.chatgpt = '';
    }

    if (provider === 'wappi' || provider === 'wappi_erfox') {
        tokenInputs[provider] = '';
        profileIdInputs[provider] = item?.has_token ? (item.profile_id ?? '') : '';
    }

    if (provider === 'telegram') {
        tokenInputs.telegram = '';
    }
}

function closeIntegration() {
    selectedProvider.value = null;
    showManualToken.instagram = false;
    showManualToken.facebook = false;
}

function providerTitle(item) {
    if (item.provider === 'wappi') {
        return 'wappi';
    }

    if (item.provider === 'wappi_erfox') {
        return 'Wappi Erfox';
    }

    if (item.provider === 'whatsapp') {
        return 'Whatsapp';
    }

    return item.name;
}

function statusLabel(item) {
    if (item.provider === 'whatsapp' && item.has_token && !item.has_real_number) {
        return t('integrations.whatsappTestConnected');
    }

    return item.has_token ? t('integrations.connected') : t('integrations.disconnected');
}

const tokenInputs = reactive(
    Object.fromEntries(
        integrationItems.value.map((item) => [item.provider, '']),
    ),
);

const profileIdInputs = reactive(
    Object.fromEntries(
        integrationItems.value.map((item) => [
            item.provider,
            item.provider === 'wappi' || item.provider === 'wappi_erfox' ? (item.profile_id ?? '') : '',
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
            item.provider === 'shop' && item.has_token ? (item.shop_url ?? '') : '',
        ]),
    ),
);

const forms = reactive(
    Object.fromEntries(
        integrationItems.value.map((item) => [
            item.provider,
            useForm(
                item.provider === 'wappi' || item.provider === 'wappi_erfox'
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
    const provider = selectedItem.value?.provider;
    if (provider !== 'wappi' && provider !== 'wappi_erfox') {
        return;
    }

    const form = forms[provider];
    form.api_token = tokenInputs[provider];
    form.profile_id = profileIdInputs[provider];
    form.put(route('integrations.update', provider), {
        preserveScroll: true,
        onSuccess: () => {
            tokenInputs[provider] = '';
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

function isMetaProvider(provider) {
    return provider === 'instagram' || provider === 'facebook';
}

function isWappiProvider(provider) {
    return provider === 'wappi' || provider === 'wappi_erfox';
}

function wappiWebhookUrlFor(provider) {
    return provider === 'wappi_erfox' ? props.wappiErfoxWebhookUrl : props.wappiWebhookUrl;
}

function wappiTokenHint(provider) {
    return provider === 'wappi_erfox' ? t('integrations.wappiErfoxTokenHint') : t('integrations.wappiTokenHint');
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

const routingForm = useForm({
    chat_channel: props.whatsappRouting?.chat_channel || '',
    broadcast_channel: props.whatsappRouting?.broadcast_channel || '',
});

const routingChannels = computed(() => asList(props.whatsappRouting?.connected));
const routingModalOpen = ref(false);

watch(
    () => props.whatsappRouting,
    (value) => {
        routingForm.chat_channel = value?.chat_channel || '';
        routingForm.broadcast_channel = value?.broadcast_channel || '';
    },
);

function routingChannelLabel(value) {
    return routingChannels.value.find((channel) => channel.value === value)?.label || value || '';
}

const routingSummary = computed(() => t('integrations.whatsappRoutingSummary', {
    chat: routingChannelLabel(props.whatsappRouting?.chat_channel),
    broadcast: routingChannelLabel(props.whatsappRouting?.broadcast_channel),
}));

function openRoutingModal() {
    routingForm.chat_channel = props.whatsappRouting?.chat_channel || '';
    routingForm.broadcast_channel = props.whatsappRouting?.broadcast_channel || '';
    routingForm.clearErrors();
    routingModalOpen.value = true;
}

function closeRoutingModal() {
    routingModalOpen.value = false;
}

function saveWhatsappRouting() {
    routingForm.put(route('integrations.whatsapp-routing'), {
        preserveScroll: true,
        onSuccess: () => {
            routingModalOpen.value = false;
        },
    });
}

function blockedWappiLabel(item) {
    if (item?.blocked_by === 'wappi') {
        return 'wappi';
    }

    if (item?.blocked_by === 'wappi_erfox') {
        return 'Wappi Erfox';
    }

    return '';
}

function wappiCanSave() {
    const provider = selectedItem.value?.provider;
    if (provider !== 'wappi' && provider !== 'wappi_erfox') {
        return false;
    }

    const form = forms[provider];
    const item = integrationItems.value.find((row) => row.provider === provider);

    return (
        !form.processing &&
        !!profileIdInputs[provider]?.trim() &&
        (!!tokenInputs[provider]?.trim() || !!item?.has_token)
    );
}
</script>

<template>
    <Head :title="title" />

    <AuthenticatedLayout>
        <div class="px-4 py-6 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-5xl">
                <h1 class="mb-6 text-[26px] font-bold tracking-tight text-slate-900">{{ title }}</h1>

                <div
                    v-if="loadError"
                    class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
                >
                    {{ loadError }}
                </div>

                <div
                    v-if="page.props.flash?.success"
                    class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
                >
                    {{ page.props.flash.success }}
                </div>

                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <button
                        v-if="routingChannels.length"
                        type="button"
                        class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-4 text-left shadow-sm transition hover:border-slate-300 hover:shadow-md"
                        @click="openRoutingModal"
                    >
                        <IntegrationProviderIcon provider="whatsapp" />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-[15px] font-semibold text-slate-900">
                                {{ t('integrations.whatsappRoutingTitle') }}
                            </span>
                            <span class="mt-1 block truncate text-xs font-medium text-emerald-700">
                                {{ routingSummary }}
                            </span>
                        </span>
                    </button>
                    <button
                        v-for="item in integrationItems"
                        :key="item.provider"
                        type="button"
                        class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-4 text-left shadow-sm transition hover:border-slate-300 hover:shadow-md"
                        @click="openIntegration(item.provider)"
                    >
                        <IntegrationProviderIcon :provider="item.provider" />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-[15px] font-semibold text-slate-900">
                                {{ providerTitle(item) }}
                            </span>
                            <span
                                class="mt-1 inline-flex items-center gap-1.5 text-xs font-medium"
                                :class="item.has_token ? (item.provider === 'whatsapp' && !item.has_real_number ? 'text-amber-700' : 'text-emerald-700') : 'text-slate-400'"
                            >
                                <span
                                    class="h-1.5 w-1.5 rounded-full"
                                    :class="item.has_token ? (item.provider === 'whatsapp' && !item.has_real_number ? 'bg-amber-500' : 'bg-emerald-500') : 'bg-slate-300'"
                                />
                                {{ statusLabel(item) }}
                            </span>
                        </span>
                    </button>
                </div>
            </div>
        </div>

        <Modal
            :show="routingModalOpen"
            max-width="lg"
            @close="closeRoutingModal"
        >
            <div class="p-6">
                <div class="flex items-start gap-3">
                    <IntegrationProviderIcon provider="whatsapp" />
                    <div class="min-w-0 flex-1">
                        <h2 class="text-lg font-semibold text-slate-900">
                            {{ t('integrations.whatsappRoutingTitle') }}
                        </h2>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ t('integrations.whatsappRoutingHint') }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg px-2 py-1 text-sm text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                        @click="closeRoutingModal"
                    >
                        {{ t('common.close') }}
                    </button>
                </div>

                <form class="mt-5 grid gap-4 sm:grid-cols-2" @submit.prevent="saveWhatsappRouting">
                    <div>
                        <InputLabel :value="t('integrations.whatsappChatChannel')" />
                        <select
                            v-model="routingForm.chat_channel"
                            class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-[#2f6bff] focus:ring-[#2f6bff]"
                        >
                            <option
                                v-for="channel in routingChannels"
                                :key="'chat-' + channel.value"
                                :value="channel.value"
                            >
                                {{ channel.label }}
                            </option>
                        </select>
                        <InputError class="mt-2" :message="routingForm.errors.chat_channel" />
                    </div>
                    <div>
                        <InputLabel :value="t('integrations.whatsappBroadcastChannel')" />
                        <select
                            v-model="routingForm.broadcast_channel"
                            class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-[#2f6bff] focus:ring-[#2f6bff]"
                        >
                            <option
                                v-for="channel in routingChannels"
                                :key="'broadcast-' + channel.value"
                                :value="channel.value"
                            >
                                {{ channel.label }}
                            </option>
                        </select>
                        <InputError class="mt-2" :message="routingForm.errors.broadcast_channel" />
                    </div>
                    <div class="sm:col-span-2">
                        <PrimaryButton type="submit" :disabled="routingForm.processing">
                            {{ t('integrations.save') }}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>

        <Modal
            :show="selectedItem !== null"
            max-width="lg"
            @close="closeIntegration"
        >
            <div
                v-if="selectedItem"
                class="p-6"
            >
                <div class="flex items-start gap-3">
                    <IntegrationProviderIcon :provider="selectedItem.provider" />
                    <div class="min-w-0 flex-1">
                        <h2 class="text-lg font-semibold text-slate-900">
                            {{ providerTitle(selectedItem) }}
                        </h2>
                        <p
                            class="mt-1 text-sm"
                            :class="selectedItem.has_token ? 'text-emerald-700' : 'text-slate-500'"
                        >
                            {{ statusLabel(selectedItem) }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg px-2 py-1 text-sm text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                        @click="closeIntegration"
                    >
                        {{ t('common.close') }}
                    </button>
                </div>

                <InputError
                    v-if="isMetaProvider(selectedItem.provider) || isGoogleProvider(selectedItem.provider)"
                    class="mt-4"
                    :message="page.props.errors?.[selectedItem.provider]"
                />

                <div
                    v-if="isGoogleProvider(selectedItem.provider)"
                    class="mt-5 space-y-4"
                >
                    <p
                        v-if="selectedItem.account?.email"
                        class="text-sm font-medium text-slate-800"
                    >
                        {{ selectedItem.account.email }}
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <a
                            :href="selectedItem.oauth_url"
                            class="inline-flex items-center rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800"
                        >
                            {{ selectedItem.has_token ? t('integrations.reconnect') : t('integrations.connect') }}
                        </a>
                        <SecondaryButton
                            v-if="selectedItem.has_token"
                            type="button"
                            @click="disconnect(selectedItem.provider)"
                        >
                            {{ t('integrations.disconnect') }}
                        </SecondaryButton>
                    </div>
                </div>

                <div
                    v-else-if="isMetaProvider(selectedItem.provider)"
                    class="mt-5 space-y-4"
                >
                    <ul
                        v-if="selectedItem.connections?.length"
                        class="divide-y divide-slate-100 rounded-xl border border-slate-200"
                    >
                        <li
                            v-for="connection in selectedItem.connections"
                            :key="connection.id"
                            class="flex items-center justify-between gap-3 px-3 py-2.5 text-sm"
                        >
                            <span class="font-medium text-slate-800">{{ connection.label }}</span>
                            <button
                                type="button"
                                class="text-xs font-semibold text-red-600 hover:text-red-500"
                                @click="disconnect(selectedItem.provider, connection.id)"
                            >
                                {{ t('integrations.disconnect') }}
                            </button>
                        </li>
                    </ul>

                    <div class="flex flex-wrap gap-2">
                        <a
                            :href="selectedItem.oauth_url"
                            class="inline-flex items-center rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800"
                        >
                            {{ selectedItem.has_token ? t('integrations.addPage') : t('integrations.connect') }}
                        </a>
                    </div>

                    <button
                        type="button"
                        class="text-sm text-slate-500 hover:text-slate-800"
                        @click="showManualToken[selectedItem.provider] = !showManualToken[selectedItem.provider]"
                    >
                        {{ showManualToken[selectedItem.provider] ? t('common.hide') : t('integrations.manualToken') }}
                    </button>

                    <form
                        v-if="showManualToken[selectedItem.provider]"
                        class="space-y-3"
                        @submit.prevent="saveToken(selectedItem.provider)"
                    >
                        <div>
                            <InputLabel
                                :for="'token_' + selectedItem.provider"
                                :value="t('integrations.token')"
                            />
                            <TextInput
                                :id="'token_' + selectedItem.provider"
                                v-model="tokenInputs[selectedItem.provider]"
                                type="password"
                                class="mt-1 block w-full font-mono text-sm"
                                autocomplete="off"
                            />
                            <InputError
                                class="mt-2"
                                :message="forms[selectedItem.provider]?.errors?.api_token"
                            />
                        </div>
                        <PrimaryButton
                            type="submit"
                            :disabled="forms[selectedItem.provider]?.processing || !tokenInputs[selectedItem.provider]?.trim()"
                        >
                            {{ t('common.save') }}
                        </PrimaryButton>
                    </form>
                </div>

                <div
                    v-else-if="isWappiProvider(selectedItem.provider) && selectedItem.blocked_by && !selectedItem.has_token"
                    class="mt-5 space-y-3"
                >
                    <p class="text-sm text-slate-600">
                        {{ t('integrations.wappiExclusive', { name: blockedWappiLabel(selectedItem) }) }}
                    </p>
                </div>

                <form
                    v-else-if="isWappiProvider(selectedItem.provider)"
                    class="mt-5 space-y-4"
                    @submit.prevent="saveWappi()"
                >
                    <p
                        v-if="selectedItem.has_token && (selectedItem.account?.name || selectedItem.account?.profile_id)"
                        class="text-sm font-medium text-slate-800"
                    >
                        {{ selectedItem.account.name || selectedItem.account.profile_id }}
                    </p>
                    <p
                        v-if="selectedItem.has_token && selectedItem.key_hint"
                        class="font-mono text-sm text-slate-700"
                    >
                        {{ selectedItem.key_hint }}
                    </p>
                    <div>
                        <InputLabel :for="selectedItem.provider + '_api_token'" :value="t('integrations.apiToken')" />
                        <TextInput
                            :id="selectedItem.provider + '_api_token'"
                            v-model="tokenInputs[selectedItem.provider]"
                            type="password"
                            class="mt-1 block w-full font-mono text-sm"
                            autocomplete="off"
                        />
                        <p class="mt-1 text-xs text-slate-500">
                            {{ wappiTokenHint(selectedItem.provider) }}
                        </p>
                        <InputError class="mt-2" :message="forms[selectedItem.provider]?.errors?.api_token" />
                    </div>
                    <div>
                        <InputLabel :for="selectedItem.provider + '_profile_id'" :value="t('integrations.profileId')" />
                        <TextInput
                            :id="selectedItem.provider + '_profile_id'"
                            v-model="profileIdInputs[selectedItem.provider]"
                            type="text"
                            class="mt-1 block w-full font-mono text-sm"
                            autocomplete="off"
                        />
                        <InputError class="mt-2" :message="forms[selectedItem.provider]?.errors?.profile_id" />
                    </div>
                    <p
                        v-if="selectedItem.has_token && wappiWebhookUrlFor(selectedItem.provider)"
                        class="break-all rounded-xl bg-slate-50 px-3 py-2 font-mono text-xs text-slate-600"
                    >
                        {{ wappiWebhookUrlFor(selectedItem.provider) }}
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <PrimaryButton type="submit" :disabled="!wappiCanSave()">
                            {{ t('common.save') }}
                        </PrimaryButton>
                        <SecondaryButton
                            v-if="selectedItem.has_token"
                            type="button"
                            @click="disconnect(selectedItem.provider)"
                        >
                            {{ t('integrations.disconnect') }}
                        </SecondaryButton>
                    </div>
                </form>

                <form
                    v-else-if="isTelegramProvider(selectedItem.provider)"
                    class="mt-5 space-y-4"
                    @submit.prevent="saveToken(selectedItem.provider)"
                >
                    <p
                        v-if="selectedItem.account?.username || selectedItem.account?.name"
                        class="text-sm font-medium text-slate-800"
                    >
                        {{ selectedItem.account.username ? '@' + selectedItem.account.username : selectedItem.account.name }}
                    </p>
                    <div>
                        <InputLabel for="telegram_api_token" :value="t('integrations.botToken')" />
                        <TextInput
                            id="telegram_api_token"
                            v-model="tokenInputs.telegram"
                            type="password"
                            class="mt-1 block w-full font-mono text-sm"
                            autocomplete="off"
                        />
                        <InputError class="mt-2" :message="forms.telegram?.errors?.api_token" />
                    </div>
                    <p
                        v-if="selectedItem.webhook_url"
                        class="break-all rounded-xl bg-slate-50 px-3 py-2 font-mono text-xs text-slate-600"
                    >
                        {{ selectedItem.webhook_url }}
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <PrimaryButton
                            type="submit"
                            :disabled="forms.telegram?.processing || !tokenInputs.telegram?.trim()"
                        >
                            {{ t('common.save') }}
                        </PrimaryButton>
                        <SecondaryButton
                            v-if="selectedItem.has_token"
                            type="button"
                            @click="disconnect(selectedItem.provider)"
                        >
                            {{ t('integrations.disconnect') }}
                        </SecondaryButton>
                    </div>
                </form>

                <form
                    v-else-if="isShopProvider(selectedItem.provider)"
                    class="mt-5 space-y-4"
                    autocomplete="off"
                    @submit.prevent="saveShop()"
                >
                    <p
                        v-if="selectedItem.has_token && selectedItem.shop_url"
                        class="text-sm font-medium text-slate-800"
                    >
                        {{ selectedItem.shop_url }}
                    </p>
                    <p
                        v-if="selectedItem.has_token && selectedItem.key_hint"
                        class="font-mono text-sm text-slate-700"
                    >
                        {{ selectedItem.key_hint }}
                    </p>
                    <div>
                        <InputLabel for="shop_url" :value="t('integrations.shopUrl')" />
                        <TextInput
                            id="shop_url"
                            v-model="shopUrlInputs.shop"
                            type="url"
                            name="shop-store-url"
                            class="mt-1 block w-full font-mono text-sm"
                            autocomplete="off"
                            readonly
                            @focus="$event.target.removeAttribute('readonly')"
                        />
                        <InputError class="mt-2" :message="forms.shop?.errors?.shop_url" />
                    </div>
                    <div>
                        <InputLabel for="shop_api_token" :value="t('integrations.apiKey')" />
                        <TextInput
                            id="shop_api_token"
                            v-model="tokenInputs.shop"
                            type="password"
                            name="shop-store-key"
                            class="mt-1 block w-full font-mono text-sm"
                            autocomplete="new-password"
                            readonly
                            @focus="$event.target.removeAttribute('readonly')"
                        />
                        <InputError class="mt-2" :message="forms.shop?.errors?.api_token" />
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <PrimaryButton type="submit" :disabled="!shopCanSave()">
                            {{ t('common.save') }}
                        </PrimaryButton>
                        <SecondaryButton
                            v-if="selectedItem.has_token"
                            type="button"
                            @click="disconnect(selectedItem.provider)"
                        >
                            {{ t('integrations.disconnect') }}
                        </SecondaryButton>
                    </div>
                </form>

                <form
                    v-else-if="isChatGptProvider(selectedItem.provider)"
                    class="mt-5 space-y-4"
                    autocomplete="off"
                    @submit.prevent="saveToken(selectedItem.provider)"
                >
                    <p
                        v-if="selectedItem.has_token && selectedItem.key_hint"
                        class="font-mono text-sm text-slate-700"
                    >
                        {{ selectedItem.key_hint }}
                    </p>
                    <div>
                        <InputLabel for="chatgpt_api_token" :value="t('integrations.openaiKey')" />
                        <TextInput
                            id="chatgpt_api_token"
                            v-model="tokenInputs.chatgpt"
                            type="password"
                            name="chatgpt-api-key"
                            class="mt-1 block w-full font-mono text-sm"
                            autocomplete="new-password"
                            readonly
                            @focus="$event.target.removeAttribute('readonly')"
                        />
                        <InputError class="mt-2" :message="forms.chatgpt?.errors?.api_token" />
                    </div>
                    <div>
                        <InputLabel for="chatgpt_model" :value="t('integrations.model')" />
                        <select
                            id="chatgpt_model"
                            v-model="chatGptModelInput.chatgpt"
                            class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        >
                            <option
                                v-for="model in modelOptions"
                                :key="model"
                                :value="model"
                            >
                                {{ model }}
                            </option>
                            <option
                                v-if="selectedItem.model && !modelOptions.includes(selectedItem.model)"
                                :value="selectedItem.model"
                            >
                                {{ selectedItem.model }}
                            </option>
                        </select>
                        <InputError class="mt-2" :message="forms.chatgpt?.errors?.model" />
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <PrimaryButton type="submit" :disabled="!chatGptCanSave(selectedItem)">
                            {{ t('common.save') }}
                        </PrimaryButton>
                        <SecondaryButton
                            v-if="selectedItem.has_token"
                            type="button"
                            @click="disconnect(selectedItem.provider)"
                        >
                            {{ t('integrations.disconnect') }}
                        </SecondaryButton>
                    </div>
                </form>

                <div
                    v-else-if="isWhatsappProvider(selectedItem.provider)"
                    class="mt-5 space-y-4"
                >
                    <ul
                        v-if="selectedItem.connections?.length"
                        class="divide-y divide-slate-100 rounded-xl border border-slate-200"
                    >
                        <li
                            v-for="connection in selectedItem.connections"
                            :key="connection.id"
                            class="flex items-center justify-between gap-3 px-3 py-2.5 text-sm"
                        >
                            <span class="font-medium text-slate-800">
                                {{ connection.phone }}
                                <span v-if="connection.name" class="font-normal text-slate-500"> · {{ connection.name }}</span>
                                <span v-if="connection.is_test" class="font-normal text-amber-700"> · {{ t('integrations.whatsappTestNumber') }}</span>
                            </span>
                            <button
                                type="button"
                                class="text-xs font-semibold text-red-600 hover:text-red-500"
                                @click="disconnect(selectedItem.provider, connection.id)"
                            >
                                {{ t('integrations.disconnect') }}
                            </button>
                        </li>
                    </ul>
                    <InputError :message="whatsappSignupForm.errors.api_token || whatsappSignupError" />
                    <PrimaryButton
                        type="button"
                        :disabled="whatsappSignupBusy || whatsappSignupForm.processing || !whatsappSignupConfig(selectedItem)?.ready"
                        @click="connectWhatsappBusiness(selectedItem)"
                    >
                        {{ whatsappSignupBusy || whatsappSignupForm.processing ? t('integrations.whatsappConnecting') : t('integrations.whatsappConnect') }}
                    </PrimaryButton>
                    <InputError
                        v-if="!whatsappSignupConfig(selectedItem)?.ready"
                        :message="t('integrations.whatsappSignupMissing')"
                    />

                    <div
                        v-if="selectedItem.has_token"
                        class="space-y-3 border-t border-slate-100 pt-4"
                    >
                        <h3 class="text-sm font-semibold text-slate-900">
                            {{ t('integrations.whatsappTemplates') }}
                        </h3>
                        <p class="text-sm text-slate-500">
                            {{ t('integrations.whatsappTemplateHint') }}
                        </p>
                        <InputError :message="whatsappTemplatesError" />
                        <ul
                            v-if="whatsappTemplates.length"
                            class="divide-y divide-slate-100 rounded-xl border border-slate-200"
                        >
                            <li
                                v-for="template in whatsappTemplates"
                                :key="template.id || `${template.name}-${template.language}`"
                                class="px-3 py-2.5 text-sm"
                            >
                                <div class="flex items-center justify-between gap-3">
                                    <span class="font-medium text-slate-800">{{ template.name }}</span>
                                    <span class="text-xs text-slate-500">{{ whatsappTemplateStatus(template.status) }}</span>
                                </div>
                                <p class="mt-1 whitespace-pre-wrap text-slate-600">{{ template.body }}</p>
                            </li>
                        </ul>
                        <p
                            v-else-if="!whatsappTemplatesLoading"
                            class="text-sm text-slate-500"
                        >
                            {{ t('integrations.whatsappTemplateEmpty') }}
                        </p>
                        <form
                            class="space-y-3"
                            @submit.prevent="submitWhatsappTemplate"
                        >
                            <div>
                                <InputLabel for="whatsapp_template_name" :value="t('integrations.whatsappTemplateName')" />
                                <TextInput
                                    id="whatsapp_template_name"
                                    v-model="whatsappTemplateForm.name"
                                    class="mt-1 block w-full"
                                    autocomplete="off"
                                />
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <InputLabel for="whatsapp_template_language" :value="t('integrations.whatsappTemplateLanguage')" />
                                    <select
                                        id="whatsapp_template_language"
                                        v-model="whatsappTemplateForm.language"
                                        class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm"
                                    >
                                        <option value="ru">ru</option>
                                        <option value="en_US">en_US</option>
                                    </select>
                                </div>
                                <div>
                                    <InputLabel for="whatsapp_template_category" :value="t('integrations.whatsappTemplateCategory')" />
                                    <select
                                        id="whatsapp_template_category"
                                        v-model="whatsappTemplateForm.category"
                                        class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm"
                                    >
                                        <option value="UTILITY">{{ t('integrations.whatsappTemplateUtility') }}</option>
                                        <option value="MARKETING">{{ t('integrations.whatsappTemplateMarketing') }}</option>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <InputLabel for="whatsapp_template_body" :value="t('integrations.whatsappTemplateBody')" />
                                <textarea
                                    id="whatsapp_template_body"
                                    v-model="whatsappTemplateForm.body"
                                    rows="3"
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm"
                                />
                            </div>
                            <div
                                v-for="variable in whatsappTemplateVariables"
                                :key="variable"
                            >
                                <InputLabel
                                    :for="'whatsapp_template_example_' + variable"
                                    :value="t('integrations.whatsappTemplateExample', { name: variable })"
                                />
                                <TextInput
                                    :id="'whatsapp_template_example_' + variable"
                                    v-model="whatsappTemplateForm.examples[variable]"
                                    class="mt-1 block w-full"
                                    autocomplete="off"
                                />
                            </div>
                            <PrimaryButton
                                type="submit"
                                :disabled="whatsappTemplateSaving || !whatsappTemplateForm.name.trim() || !whatsappTemplateForm.body.trim()"
                            >
                                {{ t('integrations.whatsappTemplateSubmit') }}
                            </PrimaryButton>
                        </form>
                    </div>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
