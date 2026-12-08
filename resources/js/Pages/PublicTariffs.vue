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
    tariffs: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const { t } = useI18n();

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
</script>

<template>
    <Head :title="t('tariffs.title')" />

    <div class="relative min-h-screen overflow-x-hidden bg-[#f3f7fd] font-landing text-[#0e1b33]">
        <div
            class="pointer-events-none absolute -left-24 top-16 h-80 w-80 rounded-full bg-[#d5e4ff] blur-3xl"
        />
        <div
            class="pointer-events-none absolute -right-16 top-0 h-[28rem] w-[28rem] rounded-full bg-[#e4eeff] blur-3xl"
        />

        <PublicSiteHeader variant="landing" />

        <main class="relative mx-auto max-w-7xl px-5 py-14">
            <div class="text-center">
                <h1 class="text-3xl font-extrabold tracking-tight text-[#10203a] sm:text-4xl">
                    {{ t('tariffs.title') }}
                </h1>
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
                    <h2 class="text-base font-semibold text-slate-800">
                        {{ tariff.name }}
                    </h2>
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
        </main>

        <PublicSiteFooter variant="landing" />
    </div>
</template>
