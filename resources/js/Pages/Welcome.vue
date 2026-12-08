<script setup>
import PublicSiteFooter from '@/Components/PublicSiteFooter.vue';
import PublicSiteHeader from '@/Components/PublicSiteHeader.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    canLogin: {
        type: Boolean,
    },
    canRegister: {
        type: Boolean,
    },
    appName: {
        type: String,
        default: 'CRM ErlanPro',
    },
    tariffs: {
        type: Array,
        default: () => [],
    },
    contacts: {
        type: Object,
        default: () => ({}),
    },
});

const page = usePage();
const branding = page.props.branding ?? {};
const { t } = useI18n();

const domain = branding.domain ?? 'crm.erlanpro.kg';

const featuredId = computed(() => {
    const paid = props.tariffs.find((item) => !item.is_free);

    return paid?.id ?? props.tariffs[0]?.id ?? null;
});

function formatPrice(value) {
    return Number(value).toLocaleString('ru-RU');
}

function priceLabel(tariff) {
    if (tariff.is_free) {
        return t('tariffs.free');
    }

    return `${formatPrice(tariff.price)} ${t('welcome.currency')}`;
}

function tariffHref() {
    if (page.props.auth?.user) {
        return route('tariffs.index');
    }

    if (props.canRegister) {
        return route('register');
    }

    return route('login');
}

const previewNav = ['preview.clients', 'preview.deals', 'preview.funnel', 'preview.reports'];
</script>

<template>
    <Head :title="t('welcome.headTitle', { domain })" />

    <div class="relative min-h-screen overflow-x-hidden bg-[#f3f7fd] font-landing text-[#0e1b33]">
        <div
            class="pointer-events-none absolute -left-24 top-16 h-80 w-80 rounded-full bg-[#d5e4ff] blur-3xl"
        />
        <div
            class="pointer-events-none absolute -right-16 top-0 h-[28rem] w-[28rem] rounded-full bg-[#e4eeff] blur-3xl"
        />
        <div
            class="pointer-events-none absolute bottom-24 left-1/3 h-72 w-72 rounded-full bg-[#dce8ff] blur-3xl"
        />

        <PublicSiteHeader
            variant="landing"
            :can-login="canLogin"
            :can-register="canRegister"
        />

        <main class="relative">
            <section
                id="top"
                class="mx-auto grid max-w-7xl items-center gap-12 px-5 pb-8 pt-10 scroll-mt-24 lg:grid-cols-[minmax(0,0.92fr)_minmax(0,1.08fr)] lg:gap-8 lg:pb-16 lg:pt-16"
            >
                <div>
                    <h1 class="font-display text-6xl font-semibold tracking-[-0.045em] text-[#10203a] sm:text-7xl lg:text-8xl">
                        Erlan<span class="text-[#2f6bff]">Pro</span>
                    </h1>
                    <p class="mt-5 max-w-md text-base leading-relaxed text-slate-500 sm:text-lg">
                        {{ t('welcome.lead') }}
                    </p>

                    <div
                        v-if="canLogin && !$page.props.auth.user"
                        class="mt-8 flex flex-wrap items-center gap-3"
                    >
                        <Link
                            v-if="canRegister"
                            :href="route('register')"
                            class="inline-flex items-center gap-2 rounded-full bg-[#2f6bff] px-5 py-3 text-sm font-semibold text-white shadow-[0_10px_24px_-12px_rgba(47,107,255,0.9)] transition hover:bg-[#2457d6]"
                        >
                            {{ t('welcome.ctaStart') }}
                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                <path
                                    fill-rule="evenodd"
                                    d="M3 10a.75.75 0 0 1 .75-.75h10.69l-3.22-3.22a.75.75 0 1 1 1.06-1.06l4.5 4.5a.75.75 0 0 1 0 1.06l-4.5 4.5a.75.75 0 1 1-1.06-1.06l3.22-3.22H3.75A.75.75 0 0 1 3 10Z"
                                    clip-rule="evenodd"
                                />
                            </svg>
                        </Link>
                        <a
                            href="#tariffs"
                            class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700 shadow-sm transition hover:border-[#2f6bff] hover:text-[#2f6bff]"
                        >
                            {{ t('welcome.learnMore') }}
                        </a>
                    </div>
                    <div v-else-if="$page.props.auth.user" class="mt-8">
                        <Link
                            :href="route('dashboard')"
                            class="inline-flex items-center gap-2 rounded-full bg-[#2f6bff] px-5 py-3 text-sm font-semibold text-white shadow-[0_10px_24px_-12px_rgba(47,107,255,0.9)] transition hover:bg-[#2457d6]"
                        >
                            {{ t('public.header.goCrm') }}
                        </Link>
                    </div>

                    <ul class="mt-8 flex flex-wrap gap-x-6 gap-y-3 text-sm font-medium text-slate-600">
                        <li class="inline-flex items-center gap-2">
                            <span class="flex h-7 w-7 items-center justify-center rounded-full bg-[#e8f0ff] text-[#2f6bff]">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor">
                                    <path d="M11.2 2.4a.75.75 0 0 0-1.4.2L8.7 7H4.75a.75.75 0 0 0-.6 1.2l6.5 8.6a.75.75 0 0 0 1.3-.5L13.1 12h3.15a.75.75 0 0 0 .6-1.2l-5.65-8.4Z" />
                                </svg>
                            </span>
                            {{ t('welcome.trust.start') }}
                        </li>
                        <li class="inline-flex items-center gap-2">
                            <span class="flex h-7 w-7 items-center justify-center rounded-full bg-[#e8f0ff] text-[#2f6bff]">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M10 1.5a5.5 5.5 0 0 0-2.2 10.55c.2.1.33.3.33.52V14a1 1 0 0 0 1 1h1.74a1 1 0 0 0 1-1v-1.43c0-.22.13-.42.33-.52A5.5 5.5 0 0 0 10 1.5Zm-1.1 15a.6.6 0 0 0 .6.6h1a.6.6 0 0 0 .6-.6v-.4h-2.2v.4Z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            {{ t('welcome.trust.window') }}
                        </li>
                        <li class="inline-flex items-center gap-2">
                            <span class="flex h-7 w-7 items-center justify-center rounded-full bg-[#e8f0ff] text-[#2f6bff]">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor">
                                    <path d="M2.5 5.75A2.25 2.25 0 0 1 4.75 3.5h10.5a2.25 2.25 0 0 1 2.25 2.25v6.5a2.25 2.25 0 0 1-2.25 2.25H8.2L4.7 17.4a.75.75 0 0 1-1.2-.6V5.75Z" />
                                </svg>
                            </span>
                            {{ t('welcome.trust.support') }}
                        </li>
                    </ul>
                </div>

                <div id="features" class="relative scroll-mt-24 lg:pr-4">
                    <div
                        class="rounded-[28px] bg-white p-3 shadow-[0_30px_70px_-28px_rgba(47,107,255,0.55)] ring-1 ring-white sm:p-4"
                    >
                        <div class="flex gap-3">
                            <aside class="hidden w-36 shrink-0 rounded-2xl bg-[#1b2b4b] p-3 text-white sm:block">
                                <p class="px-2 text-xs font-semibold text-white/70">ErlanPro</p>
                                <ul class="mt-4 space-y-1 text-sm">
                                    <li
                                        v-for="(key, index) in previewNav"
                                        :key="key"
                                        class="rounded-xl px-2.5 py-2"
                                        :class="index === 0 ? 'bg-white/10 font-semibold' : 'text-white/70'"
                                    >
                                        {{ t(`welcome.${key}`) }}
                                    </li>
                                </ul>
                            </aside>
                            <div class="min-w-0 flex-1 rounded-2xl bg-[#f7f9fc] p-3 sm:p-4">
                                <p class="text-sm font-semibold text-slate-700">
                                    {{ t('welcome.preview.panel') }}
                                </p>
                                <div class="mt-3 grid grid-cols-3 gap-2">
                                    <div class="rounded-2xl bg-white p-3 shadow-sm">
                                        <p class="text-[11px] text-slate-400">{{ t('welcome.preview.clients') }}</p>
                                        <p class="mt-1 text-lg font-bold text-slate-800">24</p>
                                    </div>
                                    <div class="rounded-2xl bg-white p-3 shadow-sm">
                                        <p class="text-[11px] text-slate-400">{{ t('welcome.preview.deals') }}</p>
                                        <p class="mt-1 text-lg font-bold text-slate-800">8</p>
                                    </div>
                                    <div class="rounded-2xl bg-white p-3 shadow-sm">
                                        <p class="text-[11px] text-slate-400">{{ t('welcome.preview.funnel') }}</p>
                                        <p class="mt-1 text-lg font-bold text-[#2f6bff]">5</p>
                                    </div>
                                </div>
                                <div class="mt-3 rounded-2xl bg-white p-3 shadow-sm">
                                    <svg viewBox="0 0 320 110" class="h-24 w-full" aria-hidden="true">
                                        <path
                                            d="M8 88 C 50 86, 70 40, 110 48 S 170 92, 210 58 S 270 18, 312 28"
                                            fill="none"
                                            stroke="#2f6bff"
                                            stroke-width="3"
                                            stroke-linecap="round"
                                        />
                                        <path
                                            d="M8 88 C 50 86, 70 40, 110 48 S 170 92, 210 58 S 270 18, 312 28 V 108 H 8 Z"
                                            fill="url(#chartFill)"
                                            opacity="0.35"
                                        />
                                        <defs>
                                            <linearGradient id="chartFill" x1="0" y1="0" x2="0" y2="1">
                                                <stop offset="0%" stop-color="#2f6bff" />
                                                <stop offset="100%" stop-color="#2f6bff" stop-opacity="0" />
                                            </linearGradient>
                                        </defs>
                                    </svg>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4 grid gap-3 sm:grid-cols-3 lg:absolute lg:right-0 lg:top-6 lg:mt-0 lg:w-52 lg:grid-cols-1">
                        <article class="rounded-2xl bg-white p-4 shadow-[0_16px_40px_-24px_rgba(15,23,42,0.45)] ring-1 ring-slate-100">
                            <p class="text-sm font-semibold text-slate-800">{{ t('welcome.preview.auto') }}</p>
                            <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ t('welcome.preview.autoDesc') }}</p>
                        </article>
                        <article class="rounded-2xl bg-white p-4 shadow-[0_16px_40px_-24px_rgba(15,23,42,0.45)] ring-1 ring-slate-100">
                            <p class="text-sm font-semibold text-slate-800">{{ t('welcome.preview.analytics') }}</p>
                            <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ t('welcome.preview.analyticsDesc') }}</p>
                        </article>
                        <article class="rounded-2xl bg-white p-4 shadow-[0_16px_40px_-24px_rgba(15,23,42,0.45)] ring-1 ring-slate-100">
                            <p class="text-sm font-semibold text-slate-800">{{ t('welcome.preview.messages') }}</p>
                            <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ t('welcome.preview.messagesDesc') }}</p>
                        </article>
                    </div>
                </div>
            </section>

            <section
                id="tariffs"
                class="mx-auto max-w-7xl scroll-mt-24 px-5 pb-20 pt-8"
            >
                <div class="text-center">
                    <h2 class="text-3xl font-extrabold tracking-tight text-[#10203a] sm:text-4xl">
                        {{ t('tariffs.title') }}
                    </h2>
                    <p class="mt-2 text-sm text-slate-500 sm:text-base">
                        {{ t('welcome.plansHint') }}
                    </p>
                </div>

                <div
                    v-if="tariffs.length"
                    class="mt-10 grid gap-4 sm:grid-cols-2 xl:grid-cols-5"
                >
                    <article
                        v-for="tariff in tariffs"
                        :key="tariff.id"
                        class="relative flex flex-col rounded-3xl bg-white px-5 pb-5 pt-6 shadow-[0_18px_40px_-28px_rgba(15,23,42,0.35)] ring-1 ring-slate-200/80"
                        :class="tariff.id === featuredId ? 'ring-2 ring-[#2f6bff]' : ''"
                    >
                        <span
                            v-if="tariff.id === featuredId"
                            class="absolute -top-3 left-1/2 -translate-x-1/2 rounded-full bg-[#2f6bff] px-3 py-1 text-xs font-semibold text-white"
                        >
                            {{ t('welcome.popular') }}
                        </span>
                        <h3 class="text-base font-semibold text-slate-800">
                            {{ tariff.name }}
                        </h3>
                        <p class="mt-4 text-3xl font-extrabold tracking-tight text-[#10203a]">
                            {{ priceLabel(tariff) }}
                        </p>
                        <p
                            v-if="tariff.original_price && tariff.original_price > tariff.price"
                            class="mt-1 text-sm text-slate-400 line-through"
                        >
                            {{ formatPrice(tariff.original_price) }} {{ t('welcome.currency') }}
                        </p>
                        <p class="mt-2 text-sm text-slate-500">
                            {{ t('tariffs.perDays', { days: tariff.duration_days }) }}
                        </p>
                        <p class="mt-1 text-sm text-slate-500">
                            {{
                                tariff.max_employees
                                    ? t('tariffs.featureEmployees', { n: tariff.max_employees })
                                    : t('tariffs.featureEmployeesUnlimited')
                            }}
                        </p>
                        <Link
                            :href="tariffHref()"
                            class="mt-6 inline-flex justify-center rounded-xl px-4 py-3 text-sm font-semibold transition"
                            :class="
                                tariff.id === featuredId
                                    ? 'bg-[#2f6bff] text-white hover:bg-[#2457d6]'
                                    : 'border border-slate-200 bg-white text-slate-700 hover:border-[#2f6bff] hover:text-[#2f6bff]'
                            "
                        >
                            {{
                                tariff.is_free
                                    ? t('welcome.ctaStart')
                                    : t('tariffs.select')
                            }}
                        </Link>
                    </article>
                </div>
            </section>

            <section
                id="contacts"
                class="mx-auto max-w-7xl scroll-mt-24 px-5 pb-16 text-center"
            >
                <h2 class="text-3xl font-extrabold tracking-tight text-[#10203a]">
                    {{ t('welcome.nav.contacts') }}
                </h2>
                <p class="mt-4 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-sm text-slate-600">
                    <a
                        v-if="contacts.email"
                        :href="`mailto:${contacts.email}`"
                        class="font-semibold text-[#2f6bff] hover:underline"
                    >
                        {{ contacts.email }}
                    </a>
                    <a
                        v-if="contacts.phone"
                        :href="`tel:${contacts.phone}`"
                        class="font-semibold text-slate-700 hover:text-[#2f6bff]"
                    >
                        {{ contacts.phone }}
                    </a>
                </p>
            </section>
        </main>

        <PublicSiteFooter variant="landing" />
    </div>
</template>
