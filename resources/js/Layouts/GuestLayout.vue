<script setup>
import BrandLogo from '@/Components/BrandLogo.vue';
import LanguageSwitcher from '@/Components/LanguageSwitcher.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
const page = usePage();
const branding = page.props.branding ?? {};

const channels = ['WhatsApp', 'Telegram', 'Instagram', 'Facebook'];
const previewNav = ['preview.clients', 'preview.deals', 'preview.funnel', 'preview.reports'];
const previewStats = [
    { label: 'welcome.preview.clients', value: '24', accent: false },
    { label: 'welcome.preview.deals', value: '8', accent: false },
    { label: 'welcome.preview.funnel', value: '5', accent: true },
];
</script>

<template>
    <div class="relative min-h-screen overflow-x-hidden bg-[#f3f7fd] font-landing text-[#0e1b33]">
        <div
            class="pointer-events-none absolute -left-24 top-10 h-80 w-80 rounded-full bg-[#d5e4ff] blur-3xl"
        />
        <div
            class="pointer-events-none absolute right-0 top-0 h-[32rem] w-[32rem] rounded-full bg-[#e4eeff] blur-3xl"
        />
        <div
            class="pointer-events-none absolute bottom-0 left-1/4 h-72 w-72 rounded-full bg-[#dce8ff] blur-3xl"
        />

        <header class="relative z-10 mx-auto flex max-w-6xl items-center justify-between px-5 py-5 sm:px-8">
            <Link href="/" class="min-w-0">
                <BrandLogo
                    :name="branding.name ?? 'ErlanPro'"
                    :domain="branding.domain ?? 'crm.erlanpro.kg'"
                    icon-class="h-9 w-9"
                />
            </Link>
            <div class="flex items-center gap-3">
                <Link
                    href="/"
                    class="hidden text-sm font-semibold text-slate-500 transition hover:text-[#2f6bff] sm:inline"
                >
                    {{ t('public.footer.home') }}
                </Link>
                <LanguageSwitcher variant="pill" />
            </div>
        </header>

        <div
            class="relative z-10 mx-auto grid max-w-6xl items-center gap-10 px-5 pb-16 lg:grid-cols-[minmax(0,1.05fr)_minmax(0,0.9fr)] lg:gap-14 lg:px-8"
        >
            <section class="hidden lg:block">
                <h1 class="font-display text-6xl font-semibold tracking-[-0.045em] text-[#10203a] xl:text-7xl">
                    Erlan<span class="text-[#2f6bff]">Pro</span>
                </h1>
                <p class="mt-4 max-w-md text-base leading-relaxed text-slate-500">
                    {{ t('welcome.lead') }}
                </p>
                <div class="mt-5 flex flex-wrap gap-2">
                    <span
                        v-for="channel in channels"
                        :key="channel"
                        class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-slate-600 shadow-sm ring-1 ring-slate-200/80"
                    >
                        {{ channel }}
                    </span>
                </div>

                <div
                    class="mt-8 max-w-lg rounded-[28px] bg-white p-3 shadow-[0_30px_70px_-28px_rgba(47,107,255,0.45)] ring-1 ring-white"
                >
                    <div class="flex gap-3">
                        <aside class="w-32 shrink-0 rounded-2xl bg-[#1b2b4b] p-3 text-white">
                            <p class="px-2 text-xs font-semibold text-white/70">ErlanPro</p>
                            <ul class="mt-3 space-y-1 text-xs">
                                <li
                                    v-for="(key, index) in previewNav"
                                    :key="key"
                                    class="rounded-xl px-2 py-1.5"
                                    :class="index === 0 ? 'bg-white/10 font-semibold' : 'text-white/70'"
                                >
                                    {{ t(`welcome.${key}`) }}
                                </li>
                            </ul>
                        </aside>
                        <div class="min-w-0 flex-1 rounded-2xl bg-[#f7f9fc] p-3">
                            <p class="text-sm font-semibold text-slate-700">
                                {{ t('welcome.preview.panel') }}
                            </p>
                            <div class="mt-3 grid grid-cols-3 gap-2">
                                <div
                                    v-for="item in previewStats"
                                    :key="item.label"
                                    class="rounded-2xl bg-white px-2.5 py-2 shadow-sm"
                                >
                                    <p class="text-[11px] text-slate-400">{{ t(item.label) }}</p>
                                    <p
                                        class="mt-1 text-lg font-bold"
                                        :class="item.accent ? 'text-[#2f6bff]' : 'text-slate-800'"
                                    >
                                        {{ item.value }}
                                    </p>
                                </div>
                            </div>
                            <div class="mt-2 rounded-2xl bg-white px-2 py-1 shadow-sm">
                                <svg viewBox="0 0 320 90" class="h-16 w-full" aria-hidden="true">
                                    <path
                                        d="M8 72 C 50 70, 70 28, 110 36 S 170 78, 210 46 S 270 12, 312 22"
                                        fill="none"
                                        stroke="#2f6bff"
                                        stroke-width="3"
                                        stroke-linecap="round"
                                    />
                                    <path
                                        d="M8 72 C 50 70, 70 28, 110 36 S 170 78, 210 46 S 270 12, 312 22 V 88 H 8 Z"
                                        fill="url(#guestChartFill)"
                                        opacity="0.35"
                                    />
                                    <defs>
                                        <linearGradient id="guestChartFill" x1="0" y1="0" x2="0" y2="1">
                                            <stop offset="0%" stop-color="#2f6bff" />
                                            <stop offset="100%" stop-color="#2f6bff" stop-opacity="0" />
                                        </linearGradient>
                                    </defs>
                                </svg>
                            </div>
                        </div>
                    </div>
                </div>

                <ul class="mt-5 flex flex-wrap gap-x-5 gap-y-2 text-sm font-medium text-slate-600">
                    <li class="inline-flex items-center gap-2">
                        <span class="h-1.5 w-1.5 rounded-full bg-[#2f6bff]" />
                        {{ t('welcome.trust.start') }}
                    </li>
                    <li class="inline-flex items-center gap-2">
                        <span class="h-1.5 w-1.5 rounded-full bg-[#2f6bff]" />
                        {{ t('welcome.trust.window') }}
                    </li>
                    <li class="inline-flex items-center gap-2">
                        <span class="h-1.5 w-1.5 rounded-full bg-[#2f6bff]" />
                        {{ t('welcome.trust.support') }}
                    </li>
                </ul>
            </section>

            <section class="mx-auto w-full max-w-md">
                <div class="mb-6 text-center lg:hidden">
                    <h1 class="font-display text-5xl font-semibold tracking-[-0.045em] text-[#10203a]">
                        Erlan<span class="text-[#2f6bff]">Pro</span>
                    </h1>
                    <p class="mt-3 text-sm leading-relaxed text-slate-500">
                        {{ t('welcome.lead') }}
                    </p>
                </div>
                <div
                    class="rounded-[28px] bg-white px-6 py-8 shadow-[0_30px_70px_-36px_rgba(15,23,42,0.55)] ring-1 ring-slate-200/80 sm:px-8"
                >
                    <slot />
                </div>
            </section>
        </div>
    </div>
</template>
