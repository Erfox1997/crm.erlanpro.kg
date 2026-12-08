<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { localeTag } from '@/i18n';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    stats: {
        type: Object,
        default: null,
    },
    range: {
        type: Object,
        default: null,
    },
    salesByDay: {
        type: Array,
        default: () => [],
    },
    stages: {
        type: Array,
        default: () => [],
    },
    managers: {
        type: Array,
        default: () => [],
    },
    recent: {
        type: Array,
        default: () => [],
    },
    isPlatformAdmin: {
        type: Boolean,
        default: false,
    },
});

const page = usePage();
const { t, locale } = useI18n();
const rangeOpen = ref(false);
const hoverIndex = ref(null);

const firstName = computed(() => {
    const name = page.props.auth.user?.name ?? '';

    return name.split(/\s+/).filter(Boolean)[0] || name;
});

const formatNumber = (n) =>
    new Intl.NumberFormat(localeTag(locale.value)).format(Math.round(Number(n) || 0));

const formatSom = (n) => `${formatNumber(n)} ${t('dashboard.som')}`;

const formatDay = (iso) => {
    const date = new Date(`${iso}T00:00:00`);

    return new Intl.DateTimeFormat(localeTag(locale.value), {
        day: 'numeric',
        month: 'short',
    }).format(date);
};

const formatRange = (iso) => {
    const date = new Date(`${iso}T00:00:00`);

    return new Intl.DateTimeFormat(localeTag(locale.value), {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(date).replace(/\s*г\./, '');
};

const formatWhen = (iso) => {
    if (!iso) {
        return '';
    }

    const date = new Date(iso);
    const now = new Date();
    const sameDay = date.toDateString() === now.toDateString();
    const yesterday = new Date(now);
    yesterday.setDate(now.getDate() - 1);
    const time = new Intl.DateTimeFormat(localeTag(locale.value), {
        hour: '2-digit',
        minute: '2-digit',
    }).format(date);

    if (sameDay) {
        return `${t('dashboard.today')}, ${time}`;
    }

    if (date.toDateString() === yesterday.toDateString()) {
        return `${t('dashboard.yesterday')}, ${time}`;
    }

    const day = new Intl.DateTimeFormat(localeTag(locale.value), {
        day: 'numeric',
        month: 'short',
    }).format(date);

    return `${day}, ${time}`;
};

function setDays(days) {
    rangeOpen.value = false;
    router.get(route('dashboard'), { days }, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
}

function deltaText(delta, added) {
    if (delta === null || delta === undefined) {
        return t('dashboard.added', {
            n: formatNumber(added || 0),
            days: props.range?.days || 7,
        });
    }

    const value = Number(delta);
    const sign = value > 0 ? '+' : '';

    return t('dashboard.deltaPercent', {
        value: `${sign}${formatSigned(value)}%`,
        days: props.range?.days || 7,
    });
}

function formatSigned(value) {
    return new Intl.NumberFormat(localeTag(locale.value), {
        maximumFractionDigits: 1,
    }).format(value);
}

function deltaClass(delta) {
    const value = Number(delta);
    if (!Number.isFinite(value) || value === 0) {
        return 'text-slate-400';
    }

    return value > 0 ? 'text-emerald-600' : 'text-rose-600';
}

function deltaArrow(delta) {
    const value = Number(delta);
    if (!Number.isFinite(value) || value === 0) {
        return '•';
    }

    return value > 0 ? '↑' : '↓';
}

const chart = computed(() => {
    const points = props.salesByDay || [];
    const width = 640;
    const height = 220;
    const padL = 52;
    const padR = 16;
    const padT = 18;
    const padB = 28;
    const maxRaw = Math.max(0, ...points.map((point) => Number(point.amount) || 0));
    const max = niceMax(maxRaw);
    const innerW = width - padL - padR;
    const innerH = height - padT - padB;
    const step = points.length > 1 ? innerW / (points.length - 1) : 0;

    const coords = points.map((point, index) => {
        const amount = Number(point.amount) || 0;
        const x = padL + index * step;
        const y = padT + innerH - (amount / max) * innerH;

        return { ...point, x, y, amount };
    });

    const line = coords.map((point) => `${point.x},${point.y}`).join(' ');
    const area = coords.length
        ? `M ${coords[0].x} ${padT + innerH} L ${coords.map((point) => `${point.x} ${point.y}`).join(' L ')} L ${coords[coords.length - 1].x} ${padT + innerH} Z`
        : '';

    const ticks = [0, 0.5, 1].map((part) => ({
        value: max * part,
        y: padT + innerH - innerH * part,
    }));

    return { width, height, coords, line, area, ticks, max, padL };
});

function niceMax(max) {
    if (max <= 0) {
        return 1;
    }

    const pow = 10 ** Math.floor(Math.log10(max));
    const n = max / pow;
    const nice = n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10;

    return nice * pow;
}

const donut = computed(() => {
    const total = props.stages.reduce((sum, stage) => sum + Number(stage.count || 0), 0);
    let cursor = 0;
    const radius = 58;
    const circ = 2 * Math.PI * radius;
    const slices = props.stages.map((stage) => {
        const length = total > 0 ? (Number(stage.count) / total) * circ : 0;
        const slice = {
            ...stage,
            dash: `${length} ${circ - length}`,
            offset: circ - cursor,
        };
        cursor += length;

        return slice;
    });

    return { total, circ, radius, slices };
});

const managerColors = ['#2f6bff', '#f59e0b', '#22c55e', '#a855f7', '#f43f5e', '#06b6d4'];

function initial(name) {
    return (name || '?').trim().charAt(0).toUpperCase();
}

function recentTitle(item) {
    if (item.kind === 'sale') {
        return item.document_number
            ? t('dashboard.orderNo', { n: item.document_number })
            : t('dashboard.shopSale');
    }

    return item.title || t('dashboard.dealFallback');
}

function statusText(item) {
    return item.status_label || t(`dashboard.status.${item.status}`);
}

function statusClass(status) {
    if (status === 'won' || status === 'sold') {
        return 'bg-emerald-50 text-emerald-700';
    }
    if (status === 'lost') {
        return 'bg-rose-50 text-rose-600';
    }
    if (status === 'updated') {
        return 'bg-sky-50 text-sky-700';
    }

    return 'bg-amber-50 text-amber-700';
}

const canFunnels = computed(() => {
    const user = page.props.auth?.user;
    if (user?.company_role === 'owner' || user?.is_platform_admin) {
        return true;
    }

    return (page.props.pagePermissions || []).includes('funnels');
});

const hovered = computed(() => {
    if (hoverIndex.value === null) {
        return null;
    }

    return chart.value.coords[hoverIndex.value] || null;
});
</script>

<template>
    <Head :title="t('dashboard.title')" />

    <AuthenticatedLayout>
        <div class="px-4 py-5 sm:px-6 lg:px-8">
            <div
                v-if="!stats"
                class="mx-auto max-w-3xl rounded-2xl bg-white p-8 text-sm text-slate-600 shadow-sm"
            >
                {{ isPlatformAdmin ? t('dashboard.adminHint') : t('dashboard.emptyCompany') }}
            </div>

            <div v-else class="mx-auto max-w-[1180px]">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h1 class="text-[26px] font-bold tracking-tight text-slate-900 sm:text-[28px]">
                            {{ t('dashboard.welcomeName', { name: firstName }) }}
                        </h1>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ t('dashboard.overview') }}
                        </p>
                    </div>

                    <div class="relative">
                        <button
                            type="button"
                            class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm hover:border-slate-300"
                            @click="rangeOpen = !rangeOpen"
                        >
                            <svg class="h-4 w-4 text-slate-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                            </svg>
                            <span v-if="range">{{ formatRange(range.from) }} — {{ formatRange(range.to) }}</span>
                            <svg class="h-4 w-4 text-slate-400" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                            </svg>
                        </button>
                        <div
                            v-if="rangeOpen"
                            class="absolute right-0 z-10 mt-2 w-44 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 text-sm shadow-lg"
                        >
                            <button
                                v-for="days in [7, 30, 90]"
                                :key="days"
                                type="button"
                                class="block w-full px-3 py-2 text-left hover:bg-slate-50"
                                :class="range?.days === days ? 'font-semibold text-[#2f6bff]' : 'text-slate-700'"
                                @click="setDays(days)"
                            >
                                {{ t('dashboard.rangeDays', { days }) }}
                            </button>
                        </div>
                    </div>
                </div>

                <div class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-900/5">
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-blue-50 text-[#2f6bff]">
                            <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" /></svg>
                        </div>
                        <p class="mt-3 text-sm text-slate-500">{{ t('dashboard.stat.clients') }}</p>
                        <p class="mt-1 text-[28px] font-bold leading-none tracking-tight text-slate-900">{{ formatNumber(stats.clients_count) }}</p>
                        <p class="mt-2 text-xs font-semibold" :class="deltaClass(stats.clients_delta)">
                            {{ deltaArrow(stats.clients_delta) }} {{ deltaText(stats.clients_delta, stats.clients_added) }}
                        </p>
                    </div>

                    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-900/5">
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-violet-50 text-violet-600">
                            <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272M6 20.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm12.75 0a.75.75 0 11-1.5 0 .75.75 0 011.5 0z" /></svg>
                        </div>
                        <p class="mt-3 text-sm text-slate-500">{{ t('dashboard.stat.deals') }}</p>
                        <p class="mt-1 text-[28px] font-bold leading-none tracking-tight text-slate-900">{{ formatNumber(stats.deals_count) }}</p>
                        <p class="mt-2 text-xs font-semibold" :class="deltaClass(stats.deals_delta)">
                            {{ deltaArrow(stats.deals_delta) }} {{ deltaText(stats.deals_delta, stats.deals_added) }}
                        </p>
                    </div>

                    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-900/5">
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                            <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-13.5h.375" /></svg>
                        </div>
                        <p class="mt-3 text-sm text-slate-500">{{ t('dashboard.stat.revenue') }}</p>
                        <p class="mt-1 text-[28px] font-bold leading-none tracking-tight text-slate-900">{{ formatSom(stats.revenue) }}</p>
                        <p class="mt-2 text-xs font-semibold" :class="deltaClass(stats.revenue_delta)">
                            {{ deltaArrow(stats.revenue_delta) }}
                            <template v-if="stats.revenue_delta === null">{{ t('dashboard.newInPeriod', { days: range?.days || 7 }) }}</template>
                            <template v-else>{{ t('dashboard.deltaPercent', { value: `${Number(stats.revenue_delta) > 0 ? '+' : ''}${formatSigned(stats.revenue_delta)}%`, days: range?.days || 7 }) }}</template>
                        </p>
                    </div>

                    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-900/5">
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-orange-50 text-orange-500">
                            <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 01-.659 1.591l-5.432 5.432a2.25 2.25 0 00-.659 1.591v2.927a2.25 2.25 0 01-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 00-.659-1.591L3.659 7.409A2.25 2.25 0 013 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z" /></svg>
                        </div>
                        <p class="mt-3 text-sm text-slate-500">{{ t('dashboard.stat.conversion') }}</p>
                        <p class="mt-1 text-[28px] font-bold leading-none tracking-tight text-slate-900">{{ formatSigned(stats.conversion) }} %</p>
                        <p class="mt-2 text-xs font-semibold" :class="deltaClass(stats.conversion_delta)">
                            {{ deltaArrow(stats.conversion_delta) }}
                            {{ t('dashboard.deltaPoints', { value: `${Number(stats.conversion_delta) > 0 ? '+' : ''}${formatSigned(stats.conversion_delta)}`, days: range?.days || 7 }) }}
                        </p>
                    </div>
                </div>

                <div class="mt-4 grid gap-4 xl:grid-cols-5">
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5 xl:col-span-3">
                        <div class="flex items-baseline justify-between gap-3">
                            <h2 class="text-base font-semibold text-slate-900">{{ t('dashboard.salesByDay') }}</h2>
                            <p
                                v-if="chart.coords.every((point) => point.amount === 0)"
                                class="text-xs text-slate-400"
                            >
                                {{ t('dashboard.salesEmpty') }}
                            </p>
                        </div>
                        <div class="relative mt-3">
                            <svg :viewBox="`0 0 ${chart.width} ${chart.height}`" class="h-auto w-full">
                                <line
                                    v-for="tick in chart.ticks"
                                    :key="tick.y"
                                    :x1="chart.padL"
                                    :x2="chart.width - 12"
                                    :y1="tick.y"
                                    :y2="tick.y"
                                    stroke="#e8edf5"
                                />
                                <text
                                    v-for="tick in chart.ticks"
                                    :key="`l-${tick.y}`"
                                    :x="chart.padL - 8"
                                    :y="tick.y + 4"
                                    text-anchor="end"
                                    fill="#94a3b8"
                                    font-size="11"
                                >
                                    {{ formatNumber(tick.value) }}
                                </text>
                                <path :d="chart.area" fill="url(#dashSalesFill)" />
                                <polyline :points="chart.line" fill="none" stroke="#2f6bff" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" />
                                <circle
                                    v-for="(point, index) in chart.coords"
                                    :key="point.date"
                                    :cx="point.x"
                                    :cy="point.y"
                                    r="4"
                                    fill="#fff"
                                    stroke="#2f6bff"
                                    stroke-width="2"
                                    class="cursor-pointer"
                                    @mouseenter="hoverIndex = index"
                                    @mouseleave="hoverIndex = null"
                                />
                                <text
                                    v-for="(point, index) in chart.coords"
                                    :key="`d-${point.date}`"
                                    :x="point.x"
                                    :y="chart.height - 6"
                                    text-anchor="middle"
                                    fill="#94a3b8"
                                    font-size="11"
                                >
                                    <template v-if="chart.coords.length <= 7 || index % Math.ceil(chart.coords.length / 7) === 0">
                                        {{ formatDay(point.date) }}
                                    </template>
                                </text>
                                <defs>
                                    <linearGradient id="dashSalesFill" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="0%" stop-color="#2f6bff" stop-opacity="0.18" />
                                        <stop offset="100%" stop-color="#2f6bff" stop-opacity="0" />
                                    </linearGradient>
                                </defs>
                            </svg>
                            <div
                                v-if="hovered"
                                class="pointer-events-none absolute rounded-lg bg-white px-2.5 py-1.5 text-xs shadow-md ring-1 ring-slate-200"
                                :style="{ left: `${(hovered.x / chart.width) * 100}%`, top: `${(hovered.y / chart.height) * 100}%`, transform: 'translate(-50%, -140%)' }"
                            >
                                <p class="font-semibold text-slate-800">{{ formatDay(hovered.date) }}</p>
                                <p class="text-[#2f6bff]">{{ formatSom(hovered.amount) }}</p>
                            </div>
                        </div>
                    </section>

                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5 xl:col-span-2">
                        <h2 class="text-base font-semibold text-slate-900">{{ t('dashboard.dealsByStage') }}</h2>
                        <div v-if="donut.total === 0" class="mt-8 text-sm text-slate-400">
                            {{ t('dashboard.stagesEmpty') }}
                        </div>
                        <div v-else class="mt-4 flex flex-col items-center gap-4 sm:flex-row sm:items-center">
                            <div class="relative h-40 w-40 shrink-0">
                                <svg viewBox="0 0 160 160" class="h-full w-full -rotate-90">
                                    <circle cx="80" cy="80" :r="donut.radius" fill="none" stroke="#eef2f7" stroke-width="16" />
                                    <circle
                                        v-for="slice in donut.slices"
                                        :key="slice.name"
                                        cx="80"
                                        cy="80"
                                        :r="donut.radius"
                                        fill="none"
                                        :stroke="slice.color"
                                        stroke-width="16"
                                        :stroke-dasharray="slice.dash"
                                        :stroke-dashoffset="slice.offset"
                                        stroke-linecap="butt"
                                    />
                                </svg>
                                <div class="absolute inset-0 flex flex-col items-center justify-center">
                                    <p class="text-2xl font-bold text-slate-900">{{ formatNumber(donut.total) }}</p>
                                    <p class="text-xs text-slate-400">{{ t('dashboard.dealsWord') }}</p>
                                </div>
                            </div>
                            <ul class="w-full space-y-2 text-sm">
                                <li v-for="stage in stages" :key="stage.name" class="flex items-center gap-2">
                                    <span class="h-2.5 w-2.5 shrink-0 rounded-full" :style="{ background: stage.color }" />
                                    <span class="min-w-0 flex-1 truncate text-slate-600">{{ stage.name }}</span>
                                    <span class="shrink-0 font-medium text-slate-800">{{ stage.count }}</span>
                                    <span class="w-10 shrink-0 text-right text-slate-400">{{ stage.percent }}%</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>

                <div class="mt-4 grid gap-4 xl:grid-cols-2">
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5">
                        <h2 class="text-base font-semibold text-slate-900">{{ t('dashboard.managerActivity') }}</h2>
                        <p v-if="managers.length === 0" class="mt-6 text-sm text-slate-400">
                            {{ t('dashboard.managersEmpty') }}
                        </p>
                        <table v-else class="mt-3 w-full text-left text-sm">
                            <thead>
                                <tr class="text-xs text-slate-400">
                                    <th class="pb-2 font-medium">{{ t('dashboard.manager') }}</th>
                                    <th class="pb-2 text-right font-medium">{{ t('dashboard.dealsCol') }}</th>
                                    <th class="pb-2 text-right font-medium">{{ t('dashboard.revenueCol') }}</th>
                                    <th class="pb-2 text-right font-medium">{{ t('dashboard.conversionCol') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(manager, index) in managers" :key="manager.name + index" class="border-t border-slate-100">
                                    <td class="py-2.5">
                                        <div class="flex items-center gap-2">
                                            <span
                                                class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white"
                                                :style="{ background: managerColors[index % managerColors.length] }"
                                            >
                                                {{ initial(manager.name) }}
                                            </span>
                                            <span class="truncate font-medium text-slate-800">{{ manager.name }}</span>
                                        </div>
                                    </td>
                                    <td class="py-2.5 text-right text-slate-700">{{ formatNumber(manager.deals) }}</td>
                                    <td class="py-2.5 text-right text-slate-700">{{ formatSom(manager.revenue) }}</td>
                                    <td class="py-2.5 text-right text-slate-700">
                                        {{ manager.conversion === null ? '—' : `${manager.conversion}%` }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </section>

                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5">
                        <div class="flex items-center justify-between gap-3">
                            <h2 class="text-base font-semibold text-slate-900">{{ t('dashboard.recentDeals') }}</h2>
                            <Link
                                v-if="canFunnels"
                                :href="route('funnels.index')"
                                class="text-sm font-semibold text-[#2f6bff] hover:underline"
                            >
                                {{ t('dashboard.allDeals') }}
                            </Link>
                        </div>
                        <p v-if="recent.length === 0" class="mt-6 text-sm text-slate-400">
                            {{ t('dashboard.recentEmpty') }}
                        </p>
                        <ul v-else class="mt-2 divide-y divide-slate-100">
                            <li v-for="(item, index) in recent" :key="index" class="flex items-center gap-3 py-3">
                                <span
                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl"
                                    :class="item.kind === 'sale' ? 'bg-blue-50 text-[#2f6bff]' : 'bg-violet-50 text-violet-600'"
                                >
                                    <svg v-if="item.kind === 'sale'" class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272M6 20.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm12.75 0a.75.75 0 11-1.5 0 .75.75 0 011.5 0z" /></svg>
                                    <svg v-else class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 11-.75 0 .375.375 0 01.75 0zm4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zM21 12c0 4.556-4.03 8.25-9 8.25a9.76 9.76 0 01-2.555-.337L5.41 20.97a4.48 4.48 0 00.978-2.025C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25z" /></svg>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-semibold text-slate-800">{{ recentTitle(item) }}</p>
                                    <p v-if="item.subtitle" class="truncate text-xs text-slate-400">{{ item.subtitle }}</p>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p class="text-sm font-semibold text-slate-800">{{ formatSom(item.amount) }}</p>
                                    <span class="mt-1 inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="statusClass(item.status)">
                                        {{ statusText(item) }}
                                    </span>
                                </div>
                                <p class="hidden w-28 shrink-0 text-right text-xs text-slate-400 sm:block">
                                    {{ formatWhen(item.at) }}
                                </p>
                            </li>
                        </ul>
                    </section>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
