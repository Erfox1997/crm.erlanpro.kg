<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

const props = defineProps({
    month: { type: String, required: true },
    monthLabel: { type: String, default: '' },
    total: { type: Number, default: 0 },
    rows: { type: Array, default: () => [] },
    pageTitle: { type: String, default: 'Откуда пришли клиенты' },
});

const month = ref(props.month);

watch(() => props.month, (value) => {
    month.value = value;
});

function applyMonth() {
    router.get(route('client-sources.index'), {
        month: month.value,
    }, { preserveState: true, replace: true });
}

function formatNumber(value) {
    return new Intl.NumberFormat('ru-RU').format(Number(value) || 0);
}
</script>

<template>
    <Head :title="pageTitle" />

    <AuthenticatedLayout>
        <div class="px-4 py-5 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-3xl">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 class="text-[26px] font-bold tracking-tight text-slate-900">Откуда пришли клиенты</h1>
                        <p class="mt-1 text-sm text-slate-500">{{ monthLabel }}</p>
                    </div>
                    <form class="flex items-end gap-2" @submit.prevent="applyMonth">
                        <label class="text-xs text-slate-500">
                            Месяц
                            <input
                                v-model="month"
                                type="month"
                                class="mt-1 block rounded-lg border-slate-200 text-sm text-slate-900"
                                @change="applyMonth"
                            >
                        </label>
                    </form>
                </div>

                <div class="mt-5 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-900/5">
                    <p class="text-sm text-slate-500">Новых клиентов</p>
                    <p class="mt-1 text-[28px] font-bold leading-none tracking-tight text-slate-900">{{ formatNumber(total) }}</p>
                </div>

                <div class="mt-4 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-900/5">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 text-left text-slate-500">
                            <tr>
                                <th class="px-4 py-3 font-medium">Источник</th>
                                <th class="px-4 py-3 text-right font-medium">Клиенты</th>
                                <th class="px-4 py-3 text-right font-medium">Доля</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="row in rows" :key="row.source">
                                <td class="px-4 py-3">
                                    <p class="font-medium text-slate-900">{{ row.source }}</p>
                                    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100">
                                        <div
                                            class="h-full rounded-full bg-[#2f6bff]"
                                            :style="{ width: `${Math.min(100, row.percent)}%` }"
                                        />
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right font-semibold text-slate-900">{{ formatNumber(row.count) }}</td>
                                <td class="px-4 py-3 text-right text-slate-600">{{ row.percent }}%</td>
                            </tr>
                            <tr v-if="rows.length === 0">
                                <td colspan="3" class="px-4 py-8 text-center text-slate-400">За этот месяц клиентов нет.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
