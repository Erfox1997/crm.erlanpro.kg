<script setup>
import Modal from '@/Components/Modal.vue';
import { localeTag } from '@/i18n';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    show: { type: Boolean, default: false },
    submitUrl: { type: String, required: true },
    sendReceipt: { type: Boolean, default: true },
});

const emit = defineEmits(['close', 'finished', 'update:sendReceipt']);

const { t, locale } = useI18n();

const lines = ref([{ name: '', amount: '' }]);
const paymentCash = ref('');
const paymentCard = ref('');
const error = ref('');
const submitting = ref(false);

const total = computed(() =>
    roundMoney(lines.value.reduce((sum, line) => sum + (Number(line.amount) || 0), 0)),
);

const paid = computed(() =>
    roundMoney((Number(paymentCash.value) || 0) + (Number(paymentCard.value) || 0)),
);

const paymentGap = computed(() => roundMoney(total.value - paid.value));

const paymentOk = computed(() => total.value > 0 && Math.abs(paymentGap.value) <= 0.009);

const canSell = computed(() =>
    lines.value.some((line) => line.name.trim() && Number(line.amount) > 0)
    && paymentOk.value
    && !submitting.value,
);

watch(
    () => props.show,
    (open) => {
        if (!open) {
            return;
        }

        lines.value = [{ name: '', amount: '' }];
        paymentCash.value = '';
        paymentCard.value = '';
        error.value = '';
        submitting.value = false;
    },
);

function roundMoney(value) {
    return Math.round((Number(value) || 0) * 100) / 100;
}

function money(value) {
    return `${Number(value || 0).toLocaleString(localeTag(locale.value), {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    })} ${t('dashboard.som')}`;
}

function useGeneralTotal(line) {
    line.name = t('messenger.sell.generalTotal');
}

function addLine() {
    lines.value.push({ name: '', amount: '' });
}

function removeLine(index) {
    if (lines.value.length === 1) {
        lines.value[0] = { name: '', amount: '' };
        return;
    }

    lines.value.splice(index, 1);
}

function fillRemainder(field) {
    const other = field === 'cash' ? Number(paymentCard.value) || 0 : Number(paymentCash.value) || 0;
    const rest = roundMoney(Math.max(0, total.value - other));

    if (field === 'cash') {
        paymentCash.value = rest ? String(rest) : '';
        return;
    }

    paymentCard.value = rest ? String(rest) : '';
}

function csrfHeaders() {
    const meta = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    const xsrf = decodeURIComponent(
        document.cookie
            .split('; ')
            .find((row) => row.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );

    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(meta ? { 'X-CSRF-TOKEN': meta } : {}),
        ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
    };
}

async function submit() {
    error.value = '';

    const items = lines.value
        .map((line) => ({
            name: line.name.trim(),
            amount: roundMoney(line.amount),
        }))
        .filter((line) => line.name || line.amount > 0);

    if (items.length === 0 || items.some((line) => !line.name || line.amount <= 0)) {
        error.value = t('messenger.sell.manualNeedLine');
        return;
    }

    if (Math.abs(paid.value - total.value) > 0.009) {
        error.value = t('messenger.sell.errPay');
        return;
    }

    submitting.value = true;

    try {
        const response = await fetch(props.submitUrl, {
            method: 'POST',
            headers: csrfHeaders(),
            credentials: 'same-origin',
            body: JSON.stringify({
                items,
                payment_cash: roundMoney(paymentCash.value),
                payment_card: roundMoney(paymentCard.value),
                send_receipt: props.sendReceipt !== false,
            }),
        });

        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            error.value = data.message
                || data.errors?.items?.[0]
                || data.errors?.payments?.[0]
                || t('messenger.sell.errServer', { status: response.status });
            return;
        }

        emit('finished', {
            ok: true,
            warning: data.warning || '',
            sendReceipt: typeof data.send_receipt === 'boolean' ? data.send_receipt : props.sendReceipt !== false,
        });
        emit('close');
    } catch {
        error.value = t('common.network');
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <Modal :show="show" max-width="lg" @close="emit('close')">
        <div class="flex max-h-[90vh] flex-col">
            <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                <h3 class="text-base font-semibold text-slate-900">{{ t('messenger.sell.title') }}</h3>
                <button
                    type="button"
                    class="rounded-full p-2 text-slate-500 hover:bg-slate-100"
                    @click="emit('close')"
                >
                    ✕
                </button>
            </div>

            <form class="min-h-0 flex-1 space-y-4 overflow-y-auto px-4 py-4" @submit.prevent="submit">
                <div class="space-y-2">
                    <div
                        v-for="(line, index) in lines"
                        :key="index"
                        class="grid grid-cols-[1fr_8rem_auto] gap-2"
                    >
                        <div class="relative">
                            <input
                                v-model="line.name"
                                type="text"
                                maxlength="255"
                                class="w-full rounded-xl border border-slate-200 bg-[#f7f9fc] py-2 pl-3 pr-10 text-sm text-slate-900 focus:border-[#2f6bff] focus:ring-[#2f6bff]"
                                :placeholder="t('messenger.sell.itemName')"
                            >
                            <button
                                type="button"
                                class="absolute right-1.5 top-1/2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-lg text-[#2f6bff] hover:bg-blue-50"
                                :aria-label="t('messenger.sell.generalTotal')"
                                @click="useGeneralTotal(line)"
                            >
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                </svg>
                            </button>
                        </div>
                        <input
                            v-model="line.amount"
                            type="number"
                            min="0"
                            step="1"
                            inputmode="decimal"
                            class="rounded-xl border border-slate-200 bg-[#f7f9fc] px-3 py-2 text-sm text-slate-900 [appearance:textfield] focus:border-[#2f6bff] focus:ring-[#2f6bff] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
                            :placeholder="t('messenger.sell.itemAmount')"
                        >
                        <button
                            type="button"
                            class="rounded-xl px-2 text-sm text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                            @click="removeLine(index)"
                        >
                            ✕
                        </button>
                    </div>
                    <button
                        type="button"
                        class="text-sm font-semibold text-[#2f6bff] hover:underline"
                        @click="addLine"
                    >
                        {{ t('messenger.sell.addLine') }}
                    </button>
                </div>

                <div class="rounded-2xl bg-slate-50 px-3 py-3">
                    <p class="text-sm text-slate-500">{{ t('messenger.sell.total') }}</p>
                    <p class="text-2xl font-bold text-slate-900">{{ money(total) }}</p>
                </div>

                <div class="grid gap-2 sm:grid-cols-2">
                    <label class="block text-xs font-medium text-slate-500">
                        {{ t('messenger.sell.cash') }}
                        <span class="relative mt-1 block">
                            <input
                                v-model="paymentCash"
                                type="number"
                                min="0"
                                step="1"
                                inputmode="decimal"
                                class="w-full rounded-xl border border-slate-200 bg-white py-2 pl-3 pr-10 text-sm text-slate-900 [appearance:textfield] focus:border-[#2f6bff] focus:ring-[#2f6bff] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
                            >
                            <button
                                type="button"
                                class="absolute right-1.5 top-1/2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-lg text-[#2f6bff] hover:bg-blue-50"
                                @click="fillRemainder('cash')"
                            >
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                </svg>
                            </button>
                        </span>
                    </label>
                    <label class="block text-xs font-medium text-slate-500">
                        {{ t('messenger.sell.card') }}
                        <span class="relative mt-1 block">
                            <input
                                v-model="paymentCard"
                                type="number"
                                min="0"
                                step="1"
                                inputmode="decimal"
                                class="w-full rounded-xl border border-slate-200 bg-white py-2 pl-3 pr-10 text-sm text-slate-900 [appearance:textfield] focus:border-[#2f6bff] focus:ring-[#2f6bff] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
                            >
                            <button
                                type="button"
                                class="absolute right-1.5 top-1/2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-lg text-[#2f6bff] hover:bg-blue-50"
                                @click="fillRemainder('card')"
                            >
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                </svg>
                            </button>
                        </span>
                    </label>
                </div>

                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <input
                        type="checkbox"
                        class="rounded border-slate-300 text-[#2f6bff] focus:ring-[#2f6bff]"
                        :checked="sendReceipt === false"
                        @change="emit('update:sendReceipt', !$event.target.checked)"
                    >
                    {{ t('messenger.sell.skipReceipt') }}
                </label>

                <p v-if="error" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

                <div class="flex justify-end gap-2 border-t border-slate-100 pt-3">
                    <button
                        type="button"
                        class="rounded-full px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100"
                        @click="emit('close')"
                    >
                        {{ t('common.cancel') }}
                    </button>
                    <button
                        type="submit"
                        class="rounded-full bg-[#2f6bff] px-5 py-2 text-sm font-semibold text-white disabled:opacity-50"
                        :disabled="!canSell"
                    >
                        {{ submitting ? t('messenger.sell.selling') : t('messenger.sell.sellBtn') }}
                    </button>
                </div>
            </form>
        </div>
    </Modal>
</template>

<style scoped>
input[type='number'] {
    appearance: textfield;
    -moz-appearance: textfield;
}

input[type='number']::-webkit-outer-spin-button,
input[type='number']::-webkit-inner-spin-button {
    margin: 0;
    -webkit-appearance: none;
    appearance: none;
}
</style>
