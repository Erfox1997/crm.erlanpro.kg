<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const { t, locale } = useI18n();

const props = defineProps({
    campaigns: { type: Array, default: () => [] },
    pipelines: { type: Array, default: () => [] },
    clientFields: { type: Array, default: () => [] },
    channels: { type: Array, default: () => [] },
    defaultChannel: { type: String, default: null },
    pageTitle: { type: String, default: '' },
});

const showCreateModal = ref(false);
const riskConfirmOpen = ref(false);
const riskDialog = ref(null);
const preview = ref({ total: 0, sendable: 0, skipped: 0 });
const previewLoading = ref(false);
const previewError = ref('');

const connectedChannels = computed(() =>
    props.channels.filter((channel) => channel.connected),
);

const dateLocaleTag = computed(() => (locale.value === 'en' ? 'en-US' : 'ru-RU'));

const unofficialChannels = ['wappi', 'wappi_erfox'];

const stats = computed(() => ({
    total: props.campaigns.length,
    active: props.campaigns.filter((campaign) => ['queued', 'running', 'scheduled'].includes(campaign.status)).length,
    sent: props.campaigns.reduce((sum, campaign) => sum + (Number(campaign.sent_count) || 0), 0),
}));

const form = useForm({
    name: '',
    channel: props.defaultChannel || connectedChannels.value[0]?.value || props.channels[0]?.value || 'wappi',
    audience_type: 'funnel',
    pipeline_id: props.pipelines[0]?.id ?? null,
    stage_id: props.pipelines[0]?.stages?.[0]?.id ?? null,
    field_filters: [{ key: props.clientFields[0]?.key ?? '', value: '' }],
    body: '',
    delay_seconds: 5,
    scheduled_at: '',
    schedule_mode: 'now',
});

const isUnofficialWhatsapp = computed(() => unofficialChannels.includes(form.channel));

const selectedPipeline = computed(() =>
    props.pipelines.find((pipeline) => pipeline.id === Number(form.pipeline_id)) ?? null,
);

const stages = computed(() => selectedPipeline.value?.stages ?? []);

const statusClass = {
    scheduled: 'bg-sky-100 text-sky-800',
    queued: 'bg-amber-100 text-amber-800',
    running: 'bg-indigo-100 text-indigo-800',
    completed: 'bg-emerald-100 text-emerald-800',
    cancelled: 'bg-slate-100 text-slate-600',
    failed: 'bg-rose-100 text-rose-800',
    draft: 'bg-slate-100 text-slate-600',
};

function statusLabel(status) {
    const key = status === 'running' ? 'sending' : status;
    return t(`broadcasts.status.${key}`);
}

function openCreateModal() {
    form.clearErrors();
    form.reset();
    form.channel = props.defaultChannel || connectedChannels.value[0]?.value || props.channels[0]?.value || 'wappi';
    form.audience_type = 'funnel';
    form.pipeline_id = props.pipelines[0]?.id ?? null;
    form.stage_id = props.pipelines[0]?.stages?.[0]?.id ?? null;
    form.field_filters = [{ key: props.clientFields[0]?.key ?? '', value: '' }];
    form.delay_seconds = 5;
    form.schedule_mode = 'now';
    form.scheduled_at = '';
    preview.value = { total: 0, sendable: 0, skipped: 0 };
    previewError.value = '';
    riskConfirmOpen.value = false;
    showCreateModal.value = true;
    refreshPreview();
}

watch(riskConfirmOpen, async (open) => {
    await nextTick();
    const dialog = riskDialog.value;
    if (!dialog) {
        return;
    }

    if (open && !dialog.open) {
        dialog.showModal();
    } else if (!open && dialog.open) {
        dialog.close();
    }
});

watch(
    () => form.pipeline_id,
    () => {
        const firstStage = stages.value[0]?.id ?? null;
        if (!stages.value.some((stage) => stage.id === Number(form.stage_id))) {
            form.stage_id = firstStage;
        }
    },
);

watch(
    () => [
        form.channel,
        form.audience_type,
        form.pipeline_id,
        form.stage_id,
        JSON.stringify(form.field_filters),
    ],
    () => {
        if (showCreateModal.value) {
            refreshPreview();
        }
    },
);

async function refreshPreview() {
    previewError.value = '';
    previewLoading.value = true;

    try {
        const xsrf = decodeURIComponent(
            document.cookie
                .split('; ')
                .find((row) => row.startsWith('XSRF-TOKEN='))
                ?.split('=')[1] ?? '',
        );

        const response = await fetch(route('broadcasts.preview'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': xsrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                channel: form.channel,
                audience_type: form.audience_type,
                pipeline_id: form.pipeline_id,
                stage_id: form.stage_id,
                field_filters: form.audience_type === 'client_fields'
                    ? form.field_filters.filter((row) => row.key && row.value)
                    : [],
            }),
        });

        const data = await response.json();

        if (!response.ok) {
            previewError.value = data.message || t('broadcasts.previewErr');
            preview.value = { total: 0, sendable: 0, skipped: 0 };
            return;
        }

        preview.value = data;
    } catch (error) {
        previewError.value = t('broadcasts.previewErr');
        preview.value = { total: 0, sendable: 0, skipped: 0 };
    } finally {
        previewLoading.value = false;
    }
}

function addFieldFilter() {
    form.field_filters.push({
        key: props.clientFields[0]?.key ?? '',
        value: '',
    });
}

function removeFieldFilter(index) {
    if (form.field_filters.length === 1) {
        form.field_filters[0] = { key: props.clientFields[0]?.key ?? '', value: '' };
        return;
    }
    form.field_filters.splice(index, 1);
}

function closeCreateModal() {
    if (riskConfirmOpen.value) {
        riskConfirmOpen.value = false;
        return;
    }

    showCreateModal.value = false;
}

function submitCreate() {
    if (isUnofficialWhatsapp.value) {
        riskConfirmOpen.value = true;
        return;
    }

    postCampaign(false);
}

function confirmUnofficialSend() {
    riskConfirmOpen.value = false;
    postCampaign(true);
}

function postCampaign(acknowledged) {
    form
        .transform((data) => {
            const payload = {
                name: data.name || null,
                channel: data.channel,
                audience_type: data.audience_type,
                body: data.body,
                delay_seconds: Number(data.delay_seconds) || 5,
                scheduled_at: data.schedule_mode === 'now' ? null : data.scheduled_at || null,
                unofficial_whatsapp_acknowledged: acknowledged,
            };

            if (data.audience_type === 'funnel') {
                payload.pipeline_id = data.pipeline_id;
                payload.stage_id = data.stage_id;
                payload.field_filters = [];
            } else {
                payload.pipeline_id = null;
                payload.stage_id = null;
                payload.field_filters = data.field_filters.filter(
                    (row) => row.key && String(row.value).trim() !== '',
                );
            }

            return payload;
        })
        .post(route('broadcasts.store'), {
            preserveScroll: true,
            onSuccess: () => {
                showCreateModal.value = false;
            },
        });
}

function formatDate(value) {
    if (!value) return '—';
    try {
        return new Date(value).toLocaleString(dateLocaleTag.value, {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return value;
    }
}

function progressPercent(campaign) {
    if (!campaign.total_recipients) return 0;
    const done = campaign.sent_count + campaign.failed_count + campaign.skipped_count;
    return Math.min(100, Math.round((done / campaign.total_recipients) * 100));
}
</script>

<template>
    <Head :title="pageTitle || t('broadcasts.title')" />

    <AuthenticatedLayout>
        <div class="px-4 py-6 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-5xl">
                <div
                    v-if="$page.props.flash?.success"
                    class="mb-4 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
                >
                    {{ $page.props.flash.success }}
                </div>

                <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 class="text-[26px] font-bold tracking-tight text-slate-900">{{ t('broadcasts.title') }}</h1>
                        <p class="mt-1 max-w-xl text-sm text-slate-500">{{ t('broadcasts.subtitleFull') }}</p>
                    </div>
                    <button
                        type="button"
                        class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-slate-800"
                        @click="openCreateModal"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" d="M12 5v14M5 12h14" />
                        </svg>
                        {{ t('broadcasts.new') }}
                    </button>
                </div>

                <div
                    v-if="campaigns.length"
                    class="mt-6 grid gap-3 sm:grid-cols-3"
                >
                    <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3.5 shadow-sm">
                        <p class="text-xs font-medium uppercase tracking-wide text-slate-400">{{ t('broadcasts.title') }}</p>
                        <p class="mt-1 text-2xl font-semibold text-slate-900">{{ stats.total }}</p>
                    </div>
                    <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3.5 shadow-sm">
                        <p class="text-xs font-medium uppercase tracking-wide text-slate-400">{{ t('broadcasts.active') }}</p>
                        <p class="mt-1 text-2xl font-semibold text-slate-900">{{ stats.active }}</p>
                    </div>
                    <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3.5 shadow-sm">
                        <p class="text-xs font-medium uppercase tracking-wide text-slate-400">{{ t('broadcasts.sentTotal') }}</p>
                        <p class="mt-1 text-2xl font-semibold text-slate-900">{{ stats.sent }}</p>
                    </div>
                </div>

                <div
                    v-if="campaigns.length === 0"
                    class="mt-6 rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-16 text-center shadow-sm"
                >
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-500">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h10M4 18h7" />
                        </svg>
                    </div>
                    <p class="mt-4 text-base font-semibold text-slate-900">{{ t('broadcasts.empty') }}</p>
                    <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">{{ t('broadcasts.emptyFull') }}</p>
                    <button
                        type="button"
                        class="mt-5 inline-flex items-center rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800"
                        @click="openCreateModal"
                    >
                        {{ t('broadcasts.new') }}
                    </button>
                </div>

                <ul v-else class="mt-5 space-y-3">
                    <li
                        v-for="campaign in campaigns"
                        :key="campaign.id"
                    >
                        <Link
                            :href="route('broadcasts.show', campaign.id)"
                            class="block rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-slate-300 hover:shadow-md sm:p-5"
                        >
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="truncate text-[15px] font-semibold text-slate-900">
                                            {{ campaign.name || t('broadcasts.defaultName', { id: campaign.id }) }}
                                        </p>
                                        <span
                                            class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                            :class="statusClass[campaign.status] || 'bg-slate-100 text-slate-600'"
                                        >
                                            {{ statusLabel(campaign.status) || campaign.status }}
                                        </span>
                                    </div>
                                    <p class="mt-1.5 text-xs text-slate-500">
                                        <span class="rounded-md bg-slate-100 px-1.5 py-0.5 font-medium text-slate-700">{{ campaign.channel_label }}</span>
                                        <span class="mx-1.5">·</span>
                                        {{ campaign.audience_label }}
                                        <template v-if="campaign.pipeline">
                                            · {{ campaign.pipeline.name }}
                                            <template v-if="campaign.stage"> / {{ campaign.stage.name }}</template>
                                        </template>
                                    </p>
                                    <p class="mt-2 line-clamp-2 text-sm leading-relaxed text-slate-600">
                                        {{ campaign.body }}
                                    </p>
                                </div>
                                <div class="shrink-0 sm:text-right">
                                    <p class="text-sm font-semibold text-slate-900">
                                        {{ campaign.sent_count }}<span class="font-normal text-slate-400">/{{ campaign.total_recipients }}</span>
                                    </p>
                                    <p class="mt-1 text-xs text-slate-400">
                                        {{ formatDate(campaign.scheduled_at || campaign.created_at) }}
                                    </p>
                                </div>
                            </div>
                            <div class="mt-4">
                                <div class="h-1.5 overflow-hidden rounded-full bg-slate-100">
                                    <div
                                        class="h-full rounded-full bg-slate-900 transition-all"
                                        :style="{ width: `${progressPercent(campaign)}%` }"
                                    />
                                </div>
                                <div class="mt-2 flex gap-3 text-[11px] text-slate-400">
                                    <span>{{ t('broadcasts.sentCol') }} {{ campaign.sent_count }}</span>
                                    <span>{{ t('broadcasts.errors') }} {{ campaign.failed_count }}</span>
                                    <span>{{ t('broadcasts.skippedCol') }} {{ campaign.skipped_count }}</span>
                                </div>
                            </div>
                        </Link>
                    </li>
                </ul>
            </div>
        </div>

        <Modal :show="showCreateModal" max-width="2xl" @close="closeCreateModal">
            <div class="relative p-6">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">{{ t('broadcasts.new') }}</h3>
                        <p class="mt-1 text-sm text-slate-500">{{ t('broadcasts.newHint') }}</p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg px-2 py-1 text-sm text-slate-500 hover:bg-slate-100"
                        @click="closeCreateModal"
                    >
                        {{ t('common.close') }}
                    </button>
                </div>

                <form class="mt-5 space-y-4" @submit.prevent="submitCreate">
                    <div>
                        <InputLabel for="broadcast-name" :value="t('broadcasts.nameOptional')" />
                        <TextInput
                            id="broadcast-name"
                            v-model="form.name"
                            type="text"
                            class="mt-1 block w-full"
                            :placeholder="t('broadcasts.namePh')"
                        />
                        <InputError class="mt-1" :message="form.errors.name" />
                    </div>

                    <div>
                        <InputLabel :value="t('broadcasts.channel')" />
                        <select
                            v-model="form.channel"
                            class="mt-1 block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#2f6bff] focus:ring-[#2f6bff]"
                        >
                            <option
                                v-for="channel in channels"
                                :key="channel.value"
                                :value="channel.value"
                                :disabled="!channel.connected"
                            >
                                {{ channel.label }}{{ channel.connected ? '' : t('broadcasts.notConnected') }}
                            </option>
                        </select>
                        <InputError class="mt-1" :message="form.errors.channel" />
                        <div
                            v-if="isUnofficialWhatsapp"
                            class="mt-3 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-sm leading-relaxed text-amber-900"
                        >
                            {{ t('broadcasts.riskBanner') }}
                        </div>
                    </div>

                    <div>
                        <InputLabel :value="t('broadcasts.audienceType')" />
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            <label
                                class="flex cursor-pointer items-center gap-3 rounded-xl border px-3 py-3 text-sm"
                                :class="form.audience_type === 'funnel' ? 'border-[#2f6bff] bg-blue-50' : 'border-slate-200'"
                            >
                                <input v-model="form.audience_type" type="radio" value="funnel" class="mt-0.5" />
                                <span class="font-medium text-slate-800">{{ t('broadcasts.byFunnel') }}</span>
                            </label>
                            <label
                                class="flex cursor-pointer items-center gap-3 rounded-xl border px-3 py-3 text-sm"
                                :class="form.audience_type === 'client_fields' ? 'border-[#2f6bff] bg-blue-50' : 'border-slate-200'"
                            >
                                <input v-model="form.audience_type" type="radio" value="client_fields" class="mt-0.5" />
                                <span class="font-medium text-slate-800">{{ t('broadcasts.byFields') }}</span>
                            </label>
                        </div>
                        <InputError class="mt-1" :message="form.errors.audience_type" />
                    </div>

                    <div v-if="form.audience_type === 'funnel'" class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <InputLabel :value="t('broadcasts.pipeline')" />
                            <select
                                v-model="form.pipeline_id"
                                class="mt-1 block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#2f6bff] focus:ring-[#2f6bff]"
                            >
                                <option v-for="pipeline in pipelines" :key="pipeline.id" :value="pipeline.id">
                                    {{ pipeline.name }}
                                </option>
                            </select>
                            <InputError class="mt-1" :message="form.errors.pipeline_id" />
                        </div>
                        <div>
                            <InputLabel :value="t('broadcasts.stage')" />
                            <select
                                v-model="form.stage_id"
                                class="mt-1 block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#2f6bff] focus:ring-[#2f6bff]"
                            >
                                <option v-for="stage in stages" :key="stage.id" :value="stage.id">
                                    {{ stage.name }}
                                </option>
                            </select>
                            <InputError class="mt-1" :message="form.errors.stage_id" />
                        </div>
                    </div>

                    <div v-else class="space-y-3">
                        <div
                            v-if="clientFields.length === 0"
                            class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800"
                        >
                            {{ t('broadcasts.needFields') }}
                        </div>
                        <div
                            v-for="(row, index) in form.field_filters"
                            :key="index"
                            class="grid gap-2 rounded-lg border border-slate-200 bg-slate-50/70 p-3 sm:grid-cols-[1fr_1fr_auto]"
                        >
                            <div>
                                <InputLabel :value="t('broadcasts.field')" />
                                <select
                                    v-model="row.key"
                                    class="mt-1 block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#2f6bff] focus:ring-[#2f6bff]"
                                >
                                    <option
                                        v-for="field in clientFields"
                                        :key="field.key"
                                        :value="field.key"
                                    >
                                        {{ field.label }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <InputLabel :value="t('broadcasts.value')" />
                                <select
                                    v-if="(clientFields.find((f) => f.key === row.key)?.options || []).length"
                                    v-model="row.value"
                                    class="mt-1 block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#2f6bff] focus:ring-[#2f6bff]"
                                >
                                    <option value="">{{ t('common.select') }}</option>
                                    <option
                                        v-for="opt in clientFields.find((f) => f.key === row.key)?.options || []"
                                        :key="opt"
                                        :value="opt"
                                    >
                                        {{ opt }}
                                    </option>
                                </select>
                                <TextInput
                                    v-else
                                    v-model="row.value"
                                    type="text"
                                    class="mt-1 block w-full"
                                    :placeholder="t('broadcasts.valuePh')"
                                />
                            </div>
                            <div class="flex items-end">
                                <button
                                    type="button"
                                    class="mb-0.5 rounded-md px-2 py-2 text-xs text-rose-600 hover:bg-rose-50"
                                    @click="removeFieldFilter(index)"
                                >
                                    {{ t('common.remove') }}
                                </button>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="text-sm font-medium text-[#2f6bff] hover:text-[#2457d6]"
                            @click="addFieldFilter"
                        >
                            {{ t('broadcasts.moreFilter') }}
                        </button>
                        <InputError :message="form.errors.field_filters" />
                    </div>

                    <div>
                        <InputLabel for="broadcast-body" :value="t('broadcasts.message')" />
                        <textarea
                            id="broadcast-body"
                            v-model="form.body"
                            rows="4"
                            class="mt-1 block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#2f6bff] focus:ring-[#2f6bff]"
                            :placeholder="t('broadcasts.bodyPh')"
                        />
                        <InputError class="mt-1" :message="form.errors.body" />
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <InputLabel for="delay" :value="t('broadcasts.delay')" />
                            <TextInput
                                id="delay"
                                v-model="form.delay_seconds"
                                type="number"
                                min="1"
                                max="120"
                                class="mt-1 block w-full"
                            />
                            <p class="mt-1 text-xs text-slate-400">{{ t('broadcasts.delayHint') }}</p>
                            <InputError class="mt-1" :message="form.errors.delay_seconds" />
                        </div>
                        <div>
                            <InputLabel :value="t('broadcasts.when')" />
                            <div class="mt-2 space-y-2">
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input v-model="form.schedule_mode" type="radio" value="now" />
                                    {{ t('broadcasts.now') }}
                                </label>
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input v-model="form.schedule_mode" type="radio" value="later" />
                                    {{ t('broadcasts.schedule') }}
                                </label>
                                <TextInput
                                    v-if="form.schedule_mode === 'later'"
                                    v-model="form.scheduled_at"
                                    type="datetime-local"
                                    class="block w-full"
                                />
                            </div>
                            <InputError class="mt-1" :message="form.errors.scheduled_at" />
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700">
                        <template v-if="previewLoading">
                            {{ t('broadcasts.counting') }}
                        </template>
                        <template v-else-if="previewError">
                            <span class="text-rose-600">{{ previewError }}</span>
                        </template>
                        <template v-else>
                            {{ t('broadcasts.preview', {
                                total: preview.total,
                                sendable: preview.sendable,
                                noDialog: preview.skipped,
                            }) }}
                        </template>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <SecondaryButton type="button" @click="closeCreateModal">
                            {{ t('common.cancel') }}
                        </SecondaryButton>
                        <PrimaryButton :disabled="form.processing || preview.sendable < 1">
                            {{ form.schedule_mode === 'now' ? t('broadcasts.launch') : t('broadcasts.schedule') }}
                        </PrimaryButton>
                    </div>
                </form>

            </div>
        </Modal>

        <dialog
            ref="riskDialog"
            class="w-[calc(100%-2rem)] max-w-md rounded-2xl border-0 bg-white p-0 shadow-2xl backdrop:bg-slate-900/50"
            @cancel.prevent="riskConfirmOpen = false"
            @keydown.escape.stop="riskConfirmOpen = false"
        >
            <div class="p-6">
                <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-amber-100 text-amber-700">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 4.8l-7.4 12.8A2 2 0 004.6 21h14.8a2 2 0 001.7-3.4L13.7 4.8a2 2 0 00-3.4 0z" />
                    </svg>
                </div>
                <h4 class="mt-4 text-lg font-semibold text-slate-900">{{ t('broadcasts.riskTitle') }}</h4>
                <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ t('broadcasts.riskBody') }}</p>
                <div class="mt-5 flex justify-end gap-2">
                    <SecondaryButton type="button" @click="riskConfirmOpen = false">
                        {{ t('common.cancel') }}
                    </SecondaryButton>
                    <button
                        type="button"
                        class="inline-flex items-center rounded-xl bg-amber-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-amber-700 disabled:opacity-50"
                        :disabled="form.processing"
                        @click="confirmUnofficialSend"
                    >
                        {{ t('broadcasts.riskAgree') }}
                    </button>
                </div>
            </div>
        </dialog>
    </AuthenticatedLayout>
</template>
