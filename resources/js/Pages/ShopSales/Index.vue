<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = defineProps({
    sales: { type: Object, required: true },
    date: { type: String, required: true },
    totals: { type: Object, required: true },
    shopConnected: { type: Boolean, default: false },
    pageTitle: { type: String, default: null },
});

const title = computed(() => props.pageTitle || t('shopSales.title'));

const editing = ref(null);
const editForm = useForm({
    warehouse_id: null,
    client_name: '',
    client_phone: '',
    items: [],
    payments: {},
});

const rows = computed(() => props.sales.data || []);

function onDateChange(event) {
    router.get(route('shop-sales.index'), { date: event.target.value }, {
        preserveState: true,
        replace: true,
    });
}

function openEdit(sale) {
    const payload = sale.payload || {};
    const saleData = payload.sale || {};
    editing.value = sale;
    editForm.warehouse_id = payload.warehouse_id || saleData.warehouse?.id || null;
    editForm.client_name = payload.client_name || '';
    editForm.client_phone = payload.client_phone || '';
    editForm.items = (saleData.items || []).map((item) => ({
        product_id: item.product_id,
        quantity: item.quantity,
        price: item.price,
        unit_type: 'primary',
        name: item.name,
    }));
    const payments = {};
    for (const payment of saleData.payments || []) {
        payments[payment.payment_account_id] = payment.amount;
    }
    editForm.payments = payments;
}

function saveEdit() {
    if (! editing.value) {
        return;
    }

    editForm.put(route('shop-sales.update', editing.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            editing.value = null;
        },
    });
}

function cancelSale(sale) {
    if (! confirm(t('shopSales.confirmCancel'))) {
        return;
    }

    router.delete(route('shop-sales.destroy', sale.id), {
        preserveScroll: true,
    });
}

function money(value) {
    return Number(value || 0).toLocaleString('ru-RU', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    });
}

function statusClass(status) {
    if (status === 'cancelled') {
        return 'bg-red-100 text-red-800';
    }
    if (status === 'updated') {
        return 'bg-amber-100 text-amber-800';
    }

    return 'bg-emerald-100 text-emerald-800';
}
</script>

<template>
    <Head :title="title" />

    <AuthenticatedLayout>
        <div class="px-4 py-5 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-6xl">
                <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <h1 class="text-[26px] font-bold tracking-tight text-slate-900">{{ title }}</h1>
                    <Link
                        :href="route('shop-sales.report')"
                        class="text-sm font-semibold text-[#2f6bff] hover:text-[#2457d6]"
                    >
                        {{ t('shopSales.reportLink') }}
                    </Link>
                </div>
                <div
                    v-if="$page.props.flash?.success"
                    class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
                >
                    {{ $page.props.flash.success }}
                </div>

                <div class="mb-4 flex flex-wrap items-end justify-between gap-4 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-900/5">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">{{ t('common.date') }}</label>
                        <input
                            type="date"
                            class="mt-1 rounded-xl border-slate-200 shadow-sm focus:border-[#2f6bff] focus:ring-[#2f6bff]"
                            :value="date"
                            @change="onDateChange"
                        >
                    </div>
                    <div class="text-right">
                        <p class="text-xs text-slate-500">{{ t('shopSales.dayTotal') }}</p>
                        <p class="mt-1 text-2xl font-semibold text-slate-900">{{ money(totals.total_amount) }}</p>
                    </div>
                </div>

                <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-900/5">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="px-4 py-3">{{ t('shopSales.receipt') }}</th>
                                    <th class="px-4 py-3">{{ t('common.date') }}</th>
                                    <th class="px-4 py-3">{{ t('common.client') }}</th>
                                    <th class="px-4 py-3">{{ t('shopSales.manager') }}</th>
                                    <th class="px-4 py-3">{{ t('common.amount') }}</th>
                                    <th class="px-4 py-3">{{ t('common.status') }}</th>
                                    <th class="px-4 py-3"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="sale in rows" :key="sale.id">
                                    <td class="px-4 py-3 font-medium text-slate-900">#{{ sale.number || sale.shop_document_id || sale.id }}</td>
                                    <td class="px-4 py-3 text-slate-600">{{ sale.created_at }}</td>
                                    <td class="px-4 py-3 text-slate-700">{{ sale.client || '—' }}</td>
                                    <td class="px-4 py-3 text-slate-700">{{ sale.manager || '—' }}</td>
                                    <td class="px-4 py-3 font-medium">{{ money(sale.total_amount) }}</td>
                                    <td class="px-4 py-3">
                                        <span
                                            class="rounded-full px-2 py-0.5 text-xs font-medium"
                                            :class="statusClass(sale.status)"
                                        >
                                            {{ sale.status_label }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <div v-if="sale.can_edit || sale.can_cancel" class="flex justify-end gap-2">
                                            <button
                                                v-if="sale.can_edit"
                                                type="button"
                                                class="text-xs font-medium text-amber-700 hover:underline"
                                                @click="openEdit(sale)"
                                            >
                                                {{ t('common.edit') }}
                                            </button>
                                            <button
                                                v-if="sale.can_cancel"
                                                type="button"
                                                class="text-xs font-medium text-red-600 hover:underline"
                                                @click="cancelSale(sale)"
                                            >
                                                {{ t('common.delete') }}
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="rows.length === 0">
                                    <td colspan="7" class="px-4 py-10 text-center text-slate-500">
                                        {{ t('shopSales.emptyDay') }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div
                    v-if="sales.links?.length > 3"
                    class="mt-4 flex flex-wrap gap-2"
                >
                    <Link
                        v-for="link in sales.links"
                        :key="link.label"
                        :href="link.url || '#'"
                        class="rounded-md border px-3 py-1 text-sm"
                        :class="link.active ? 'border-amber-500 bg-amber-50 text-amber-800' : 'border-slate-200 text-slate-600'"
                        v-html="link.label"
                    />
                </div>
            </div>
        </div>

        <Modal :show="!!editing" max-width="lg" @close="editing = null">
            <div class="p-5" v-if="editing">
                <h3 class="text-lg font-semibold text-slate-900">
                    {{ t('shopSales.editReceipt', { id: editing.number || editing.shop_document_id }) }}
                </h3>
                <div class="mt-4 space-y-3">
                    <div
                        v-for="(item, index) in editForm.items"
                        :key="index"
                        class="grid grid-cols-[1fr_5rem_6rem] gap-2"
                    >
                        <input
                            :value="item.name"
                            type="text"
                            class="rounded-md border-slate-300 text-sm"
                            disabled
                        >
                        <input
                            v-model.number="item.quantity"
                            type="number"
                            min="0.001"
                            step="1"
                            class="rounded-md border-slate-300 text-sm"
                        >
                        <input
                            v-model.number="item.price"
                            type="number"
                            min="0"
                            step="1"
                            class="rounded-md border-slate-300 text-sm"
                        >
                    </div>
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    <SecondaryButton type="button" @click="editing = null">{{ t('common.cancel') }}</SecondaryButton>
                    <PrimaryButton
                        type="button"
                        :disabled="editForm.processing || !editForm.items.length"
                        @click="saveEdit"
                    >
                        {{ t('shopSales.saveResend') }}
                    </PrimaryButton>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
