<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = defineProps({
    currentSubscription: {
        type: Object,
        required: true,
    },
    tariffs: {
        type: Array,
        default: () => [],
    },
    payment: {
        type: Object,
        default: () => ({}),
    },
});

const selectedTariffId = ref(null);
const paymentSection = ref(null);

const selectedTariff = computed(() =>
    props.tariffs.find((item) => item.id === selectedTariffId.value),
);

const whatsappLink = computed(() => {
    if (!props.payment.whatsapp_url || !selectedTariff.value) {
        return props.payment.whatsapp_url;
    }

    const message = t('tariffs.whatsappPayMessage', {
        name: selectedTariff.value.name,
    });

    const digits = props.payment.whatsapp.replace(/\D+/g, '');
    if (!digits) {
        return null;
    }

    return `https://wa.me/${digits}?text=${encodeURIComponent(message)}`;
});

function formatPrice(value) {
    return Number(value).toLocaleString('ru-RU');
}

function priceLabel(tariff) {
    if (tariff.is_free) {
        return t('tariffs.free');
    }

    return `${formatPrice(tariff.price)} KGS`;
}

function selectTariff(tariff) {
    if (tariff.is_current) {
        return;
    }

    selectedTariffId.value = tariff.id;
    paymentSection.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function tariffFeatures(tariff) {
    const items = [
        t('tariffs.featureFull'),
        t('tariffs.featureDuration', { days: tariff.duration_days }),
        tariff.max_employees
            ? t('tariffs.featureEmployees', { n: tariff.max_employees })
            : t('tariffs.featureEmployeesUnlimited'),
        tariff.message_retention_days
            ? t('tariffs.featureMessages', { n: tariff.message_retention_days })
            : t('tariffs.featureMessagesUnlimited'),
    ];

    if (!tariff.is_free) {
        items.push(t('tariffs.featureSupport'));
    }

    return items;
}
</script>

<template>
    <Head :title="t('tariffs.title')" />

    <AuthenticatedLayout>
        <div class="px-4 py-5 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-6xl">
                <h1 class="mb-6 text-[26px] font-bold tracking-tight text-slate-900">
                    {{ t('tariffs.title') }}
                </h1>

                <div
                    class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3"
                >
                    <article
                        v-for="tariff in tariffs"
                        :key="tariff.id"
                        class="group flex flex-col overflow-hidden rounded-2xl border bg-white shadow-sm ring-1 ring-slate-900/5 transition hover:-translate-y-0.5 hover:shadow-lg"
                        :class="
                            tariff.is_current
                                ? 'border-[#2f6bff] ring-2 ring-blue-100'
                                : 'border-slate-200'
                        "
                    >
                        <div
                            v-if="tariff.is_current"
                            class="bg-[#2f6bff] px-4 py-2 text-center text-xs font-semibold text-white"
                        >
                            {{ t('tariffs.yourPlan') }}
                        </div>

                        <div class="flex flex-1 flex-col p-6">
                            <h2 class="text-xl font-bold text-slate-900">
                                {{ tariff.name }}
                            </h2>
                            <p
                                v-if="tariff.description"
                                class="mt-2 min-h-[2.5rem] text-sm text-slate-500"
                            >
                                {{ tariff.description }}
                            </p>

                            <div class="mt-5">
                                <p class="text-3xl font-bold text-slate-900">
                                    <span
                                        v-if="
                                            tariff.original_price &&
                                            tariff.original_price > tariff.price
                                        "
                                        class="mr-2 text-lg font-normal text-slate-400 line-through"
                                    >
                                        {{ formatPrice(tariff.original_price) }}
                                    </span>
                                    {{ priceLabel(tariff) }}
                                </p>
                                <p class="mt-1 text-sm text-slate-500">
                                    {{ t('tariffs.perDays', { days: tariff.duration_days }) }}
                                </p>
                            </div>

                            <ul class="mt-6 space-y-3 text-sm text-slate-600">
                                <li
                                    v-for="feature in tariffFeatures(tariff)"
                                    :key="feature"
                                    class="flex items-start gap-2"
                                >
                                    <span
                                        class="mt-0.5 text-teal-600"
                                        aria-hidden="true"
                                    >
                                        ✓
                                    </span>
                                    <span>{{ feature }}</span>
                                </li>
                            </ul>

                            <button
                                type="button"
                                class="mt-8 w-full rounded-xl px-4 py-3 text-sm font-semibold transition"
                                :class="
                                    tariff.is_current
                                        ? 'cursor-default bg-gradient-to-r from-teal-600 to-emerald-500 text-white'
                                        : 'bg-slate-900 text-white hover:from-indigo-600 hover:to-teal-600 hover:bg-gradient-to-r'
                                "
                                :disabled="tariff.is_current"
                                @click="selectTariff(tariff)"
                            >
                                {{
                                    tariff.is_current
                                        ? t('tariffs.yourPlan')
                                        : t('tariffs.select')
                                }}
                            </button>
                        </div>
                    </article>
                </div>

                <section
                    ref="paymentSection"
                    class="mt-12 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8"
                >
                    <div class="grid gap-8 lg:grid-cols-[1fr_auto]">
                        <div>
                            <p
                                class="text-xs font-semibold uppercase tracking-wide text-slate-500"
                            >
                                {{ t('tariffs.paymentDetails') }}
                            </p>
                            <div
                                v-if="payment.text"
                                class="mt-4 whitespace-pre-wrap text-sm leading-relaxed text-slate-700"
                            >
                                {{ payment.text }}
                            </div>
                            <p
                                v-else
                                class="mt-4 text-sm text-slate-500"
                            >
                                {{ t('tariffs.noRequisites') }}
                            </p>

                            <div
                                v-if="payment.whatsapp"
                                class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-4 text-sm text-emerald-900"
                            >
                                <p class="font-medium">
                                    WhatsApp: {{ payment.whatsapp }}
                                </p>
                                <p class="mt-2 text-emerald-800">
                                    {{ t('tariffs.afterPayHint') }}
                                </p>
                                <a
                                    v-if="whatsappLink"
                                    :href="whatsappLink"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="mt-4 inline-flex rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-500"
                                >
                                    {{ t('tariffs.writeWhatsapp') }}
                                </a>
                            </div>
                        </div>

                        <div v-if="payment.qr_url" class="text-center">
                            <p
                                class="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-500"
                            >
                                {{ t('tariffs.qrLabel') }}
                            </p>
                            <img
                                :src="payment.qr_url"
                                :alt="t('tariffs.qrAlt')"
                                class="mx-auto max-h-56 rounded-xl border border-slate-200"
                            />
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
