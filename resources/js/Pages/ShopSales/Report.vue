<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { localeTag } from '@/i18n';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const { t, locale } = useI18n();

const props = defineProps({
    month: { type: String, required: true },
    managers: { type: Array, default: () => [] },
    days: { type: Array, default: () => [] },
    totals: { type: Object, required: true },
    pageTitle: { type: String, default: null },
});

const title = computed(() => props.pageTitle || t('shopSales.reportTitle'));

const daysWithSales = computed(() =>
    [...(props.days || [])].filter((day) => Number(day.sales_count) > 0).reverse(),
);

const maxDayAmount = computed(() =>
    Math.max(1, ...(props.days || []).map((day) => Number(day.total_amount) || 0)),
);

function onMonthChange(event) {
    router.get(route('shop-sales.report'), { month: event.target.value }, {
        preserveState: true,
        replace: true,
    });
}

function money(value) {
    return `${Number(value || 0).toLocaleString(localeTag(locale.value), {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    })} ${t('dashboard.som')}`;
}

function formatDay(iso) {
    const date = new Date(`${iso}T00:00:00`);

    return new Intl.DateTimeFormat(localeTag(locale.value), {
        day: 'numeric',
        month: 'short',
    }).format(date).replace(/\s*г\./, '');
}

function formatDuration(seconds) {
    if (seconds === null || seconds === undefined || Number.isNaN(Number(seconds))) {
        return '—';
    }

    const total = Math.max(0, Math.round(Number(seconds)));
    const hours = Math.floor(total / 3600);
    const minutes = Math.floor((total % 3600) / 60);
    const secs = total % 60;

    if (hours > 0) {
        return t('shopSales.hoursMinutes', { h: hours, m: minutes });
    }

    if (minutes > 0) {
        return t('shopSales.minutesSeconds', { m: minutes, s: secs });
    }

    return t('shopSales.secondsOnly', { s: secs });
}

function barHeight(amount) {
    return `${Math.max(4, ((Number(amount) || 0) / maxDayAmount.value) * 100)}%`;
}
</script>

<template>
    <Head :title="title" />

    <AuthenticatedLayout>
        <div class="px-4 py-5 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-5xl">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <h1 class="text-[26px] font-bold tracking-tight text-slate-900">{{ title }}</h1>
                    <div class="flex flex-wrap items-center gap-3">
                        <input
                            type="month"
                            class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 shadow-sm focus:border-[#2f6bff] focus:ring-[#2f6bff]"
                            :value="month"
                            @change="onMonthChange"
                        >
                        <Link
                            :href="route('shop-sales.index')"
                            class="text-sm font-semibold text-[#2f6bff] hover:text-[#2457d6]"
                        >
                            {{ t('shopSales.backHistory') }}
                        </Link>
                    </div>
                </div>

                <div class="mt-5 grid gap-4 sm:grid-cols-3">
                    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-900/5">
                        <p class="text-sm text-slate-500">{{ t('shopSales.salesCount') }}</p>
                        <p class="mt-1 text-[28px] font-bold leading-none tracking-tight text-slate-900">{{ totals.sales_count }}</p>
                    </div>
                    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-900/5">
                        <p class="text-sm text-slate-500">{{ t('shopSales.sum') }}</p>
                        <p class="mt-1 text-[28px] font-bold leading-none tracking-tight text-slate-900">{{ money(totals.total_amount) }}</p>
                    </div>
                    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-900/5">
                        <p class="text-sm text-slate-500">{{ t('shopSales.avgReply') }}</p>
                        <p class="mt-1 text-[28px] font-bold leading-none tracking-tight text-slate-900">
                            {{ formatDuration(totals.avg_response_seconds) }}
                        </p>
                    </div>
                </div>

                <section class="mt-4 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5">
                    <h2 class="text-base font-semibold text-slate-900">{{ t('shopSales.dailyTitle') }}</h2>
                    <div
                        v-if="days.length === 0"
                        class="py-10 text-center text-sm text-slate-400"
                    >
                        {{ t('shopSales.dailyEmpty') }}
                    </div>
                    <div v-else class="mt-4 flex h-36 items-end gap-1">
                        <div
                            v-for="day in days"
                            :key="day.date"
                            class="group flex h-full min-w-0 flex-1 flex-col justify-end"
                            :title="`${formatDay(day.date)} · ${money(day.total_amount)}`"
                        >
                            <div
                                class="w-full rounded-t-md bg-[#2f6bff]/80 transition group-hover:bg-[#2f6bff]"
                                :style="{ height: barHeight(day.total_amount) }"
                            />
                        </div>
                    </div>
                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="text-left text-xs font-semibold text-slate-400">
                                <tr>
                                    <th class="px-2 py-2">{{ t('shopSales.day') }}</th>
                                    <th class="px-2 py-2">{{ t('shopSales.salesCount') }}</th>
                                    <th class="px-2 py-2">{{ t('shopSales.cash') }}</th>
                                    <th class="px-2 py-2">{{ t('shopSales.card') }}</th>
                                    <th class="px-2 py-2 text-right">{{ t('shopSales.sum') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="day in daysWithSales" :key="`row-${day.date}`">
                                    <td class="px-2 py-2.5 font-medium text-slate-900">{{ formatDay(day.date) }}</td>
                                    <td class="px-2 py-2.5 text-slate-600">{{ day.sales_count }}</td>
                                    <td class="px-2 py-2.5 text-slate-600">{{ money(day.cash) }}</td>
                                    <td class="px-2 py-2.5 text-slate-600">{{ money(day.card) }}</td>
                                    <td class="px-2 py-2.5 text-right font-semibold text-slate-900">{{ money(day.total_amount) }}</td>
                                </tr>
                                <tr v-if="daysWithSales.length === 0">
                                    <td colspan="5" class="px-2 py-8 text-center text-slate-400">
                                        {{ t('shopSales.dailyEmpty') }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="mt-4 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-900/5">
                    <table class="min-w-full text-sm">
                        <thead class="text-left text-xs font-semibold text-slate-400">
                            <tr>
                                <th class="px-5 py-3">{{ t('shopSales.manager') }}</th>
                                <th class="px-5 py-3">{{ t('shopSales.salesCount') }}</th>
                                <th class="px-5 py-3">{{ t('shopSales.sum') }}</th>
                                <th class="px-5 py-3">{{ t('shopSales.avgReply') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="row in managers" :key="row.user_id">
                                <td class="px-5 py-3 font-medium text-slate-900">{{ row.name }}</td>
                                <td class="px-5 py-3">{{ row.sales_count }}</td>
                                <td class="px-5 py-3 font-medium">{{ money(row.total_amount) }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ formatDuration(row.avg_response_seconds) }}</td>
                            </tr>
                            <tr v-if="managers.length === 0">
                                <td colspan="4" class="px-5 py-10 text-center text-slate-400">
                                    {{ t('shopSales.noMonthData') }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
