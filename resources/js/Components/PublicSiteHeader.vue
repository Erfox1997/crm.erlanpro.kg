<script setup>
import BrandLogo from '@/Components/BrandLogo.vue';
import LanguageSwitcher from '@/Components/LanguageSwitcher.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

defineProps({
    variant: {
        type: String,
        default: 'light',
    },
    canLogin: {
        type: Boolean,
        default: true,
    },
    canRegister: {
        type: Boolean,
        default: false,
    },
});

const { t } = useI18n();
const page = usePage();
const branding = page.props.branding ?? {};

const isDark = (variant) => variant === 'dark';

const path = computed(() => (page.url || '/').split('?')[0]);

function isActive(href) {
    return path.value === href;
}

function navClass(href) {
    return isActive(href)
        ? 'bg-white text-[#2f6bff] shadow-sm'
        : 'text-slate-600 hover:bg-white/80 hover:text-slate-900';
}
</script>

<template>
    <header
        v-if="variant === 'landing'"
        class="sticky top-0 z-30 border-b border-slate-200/80 bg-white/90 backdrop-blur-md"
    >
        <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-4 gap-y-2 px-4 py-2.5 sm:px-6">
            <Link href="/" class="order-1 min-w-0 shrink-0">
                <BrandLogo
                    :show-domain="false"
                    :name="branding.name ?? 'ErlanPro'"
                    :domain="branding.domain ?? 'crm.erlanpro.kg'"
                    icon-class="h-9 w-9"
                />
            </Link>

            <nav class="order-3 flex w-full justify-center lg:order-2 lg:w-auto lg:flex-1">
                <div class="inline-flex max-w-full flex-wrap items-center justify-center gap-0.5 rounded-full bg-[#f3f6fb] p-1">
                    <a
                        href="/#top"
                        class="rounded-full px-3 py-1.5 text-[13px] font-semibold transition"
                        :class="navClass('/')"
                    >
                        {{ t('welcome.nav.home') }}
                    </a>
                    <Link
                        href="/pricing"
                        class="rounded-full px-3 py-1.5 text-[13px] font-semibold transition"
                        :class="navClass('/pricing')"
                    >
                        {{ t('welcome.nav.tariffs') }}
                    </Link>
                    <Link
                        href="/legal#contacts"
                        class="rounded-full px-3 py-1.5 text-[13px] font-semibold text-slate-600 transition hover:bg-white/80 hover:text-slate-900"
                    >
                        {{ t('welcome.nav.contacts') }}
                    </Link>
                    <Link
                        href="/terms"
                        class="rounded-full px-3 py-1.5 text-[13px] font-semibold transition"
                        :class="navClass('/terms')"
                    >
                        {{ t('public.footer.terms') }}
                    </Link>
                    <Link
                        href="/privacy"
                        class="rounded-full px-3 py-1.5 text-[13px] font-semibold transition"
                        :class="navClass('/privacy')"
                    >
                        {{ t('public.footer.privacy') }}
                    </Link>
                    <Link
                        href="/legal"
                        class="rounded-full px-3 py-1.5 text-[13px] font-semibold transition"
                        :class="navClass('/legal')"
                    >
                        {{ t('public.footer.legal') }}
                    </Link>
                </div>
            </nav>

            <div class="order-2 ml-auto flex shrink-0 items-center gap-2 lg:order-3">
                <LanguageSwitcher variant="pill" />
                <Link
                    v-if="canLogin && page.props.auth?.user"
                    :href="route('dashboard')"
                    class="inline-flex items-center gap-2 rounded-full bg-[#2f6bff] px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-[#2457d6]"
                >
                    {{ t('public.header.goCrm') }}
                </Link>
                <Link
                    v-else-if="canLogin"
                    :href="route('login')"
                    class="inline-flex items-center gap-2 rounded-full bg-[#2f6bff] px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-[#2457d6]"
                >
                    {{ t('public.header.login') }}
                    <span class="flex h-5 w-5 items-center justify-center rounded-full bg-white/20">
                        <svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor">
                            <path
                                fill-rule="evenodd"
                                d="M3 10a.75.75 0 0 1 .75-.75h10.69l-3.22-3.22a.75.75 0 1 1 1.06-1.06l4.5 4.5a.75.75 0 0 1 0 1.06l-4.5 4.5a.75.75 0 1 1-1.06-1.06l3.22-3.22H3.75A.75.75 0 0 1 3 10Z"
                                clip-rule="evenodd"
                            />
                        </svg>
                    </span>
                </Link>
            </div>
        </div>
    </header>

    <header
        v-else
        :class="
            isDark(variant)
                ? 'flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between'
                : 'border-b border-slate-200 bg-white'
        "
    >
        <div
            :class="
                isDark(variant)
                    ? 'flex w-full items-center justify-between gap-4'
                    : 'mx-auto flex max-w-3xl items-center justify-between gap-4 px-4 py-5 sm:px-6'
            "
        >
            <Link href="/">
                <BrandLogo
                    :light="isDark(variant)"
                    :name="branding.name ?? 'ErlanPro'"
                    :domain="branding.domain ?? 'crm.erlanpro.kg'"
                    :icon-class="isDark(variant) ? undefined : 'h-8 w-8'"
                />
            </Link>

            <nav class="flex flex-wrap items-center justify-end gap-2 sm:gap-3">
                <LanguageSwitcher :variant="isDark(variant) ? 'dark' : 'public'" />

                <Link
                    :href="route('legal')"
                    :class="
                        isDark(variant)
                            ? 'rounded-lg border border-white/20 bg-white/5 px-3 py-2 text-sm font-medium text-slate-100 transition hover:bg-white/10 sm:px-4 sm:py-2.5'
                            : 'rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2 text-sm font-medium text-indigo-700 transition hover:bg-indigo-100'
                    "
                    title="ИП АСАНАЛИЕВ ЭРЛАН МАЛИКОВИЧ"
                >
                    {{ t('public.header.legal') }}
                </Link>

                <template v-if="canLogin">
                    <Link
                        v-if="page.props.auth?.user"
                        :href="route('dashboard')"
                        :class="
                            isDark(variant)
                                ? 'rounded-lg bg-emerald-500 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-400'
                                : 'rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-500'
                        "
                    >
                        {{ t('public.header.goCrm') }}
                    </Link>

                    <template v-else>
                        <Link
                            :href="route('login')"
                            :class="
                                isDark(variant)
                                    ? 'rounded-lg px-3 py-2 text-sm font-medium text-slate-300 transition hover:text-white sm:px-4 sm:py-2.5'
                                    : 'rounded-lg px-3 py-2 text-sm font-medium text-slate-600 transition hover:text-slate-900 sm:px-4 sm:py-2.5'
                            "
                        >
                            {{ t('public.header.login') }}
                        </Link>
                        <Link
                            v-if="canRegister"
                            :href="route('register')"
                            :class="
                                isDark(variant)
                                    ? 'rounded-lg bg-indigo-500 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-indigo-500/25 transition hover:bg-indigo-400'
                                    : 'rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-indigo-500'
                            "
                        >
                            {{ t('public.header.register') }}
                        </Link>
                    </template>
                </template>
            </nav>
        </div>
    </header>
</template>
