<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = defineProps({
    mode: {
        type: String,
        required: true,
    },
    modes: {
        type: Array,
        default: () => [],
    },
    eligibleAgents: {
        type: Array,
        default: () => [],
    },
    pageTitle: {
        type: String,
        default: null,
    },
});

const title = computed(() => props.pageTitle || t('chatDistribution.title'));

const form = useForm({
    mode: props.mode,
});

function submit() {
    form.put(route('chat-distribution.update'), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="title" />

    <AuthenticatedLayout>
        <div class="px-4 py-5 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-3xl">
                <div
                    v-if="$page.props.flash?.success"
                    class="mb-6 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
                >
                    {{ $page.props.flash.success }}
                </div>

                <h1 class="mb-5 text-[26px] font-bold tracking-tight text-slate-900">{{ t('chatDistribution.title') }}</h1>

                <form
                    class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-900/5"
                    @submit.prevent="submit"
                >
                    <div class="space-y-3 p-5 sm:p-6">
                        <label
                            v-for="option in modes"
                            :key="option.value"
                            class="flex cursor-pointer gap-3 rounded-xl border p-4 transition"
                            :class="
                                form.mode === option.value
                                    ? 'border-[#2f6bff] bg-blue-50 ring-1 ring-[#2f6bff]/20'
                                    : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50'
                            "
                        >
                            <input
                                v-model="form.mode"
                                type="radio"
                                class="mt-1 border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                :value="option.value"
                                name="mode"
                            >
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-slate-900">
                                    {{ option.label }}
                                </p>
                            </div>
                        </label>
                    </div>

                    <div class="border-t border-slate-100 bg-slate-50 px-5 py-4 sm:px-6">
                        <div class="mb-4">
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                {{ t('chatDistribution.agentsWithAccess') }}
                            </p>
                            <p
                                v-if="eligibleAgents.length === 0"
                                class="mt-2 text-sm text-amber-700"
                            >
                                {{ t('chatDistribution.noAgents') }}
                            </p>
                            <ul v-else class="mt-2 divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white">
                                <li
                                    v-for="agent in eligibleAgents"
                                    :key="agent.id"
                                    class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm"
                                >
                                    <div class="min-w-0">
                                        <p class="font-medium text-slate-900">{{ agent.name }}</p>
                                        <p class="truncate text-slate-500">{{ agent.email }}</p>
                                    </div>
                                    <span class="shrink-0 text-xs text-slate-400">
                                        {{ agent.position_name || t('chatDistribution.noPosition') }}
                                    </span>
                                </li>
                            </ul>
                        </div>

                        <div class="flex justify-end">
                            <PrimaryButton :disabled="form.processing || form.mode === mode">
                                {{ form.processing ? t('chatDistribution.saving') : t('common.save') }}
                            </PrimaryButton>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
