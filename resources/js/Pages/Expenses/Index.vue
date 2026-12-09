<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    from: { type: String, required: true },
    to: { type: String, required: true },
    total: { type: Number, default: 0 },
    salesTotal: { type: Number, default: 0 },
    groups: { type: Array, default: () => [] },
    expenses: { type: Array, default: () => [] },
    pageTitle: { type: String, default: 'Расходы' },
});

const rangeFrom = ref(props.from);
const rangeTo = ref(props.to);

const form = useForm({
    title: '',
    amount: '',
    spent_on: props.to,
    note: '',
});

const suggestions = ['Реклама', 'Блогер', 'Доставка'];

function money(value) {
    return new Intl.NumberFormat('ru-RU', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    }).format(Number(value) || 0);
}

function applyRange() {
    router.get(route('expenses.index'), {
        from: rangeFrom.value,
        to: rangeTo.value,
    }, { preserveState: true, replace: true });
}

function submit() {
    form.post(route('expenses.store'), {
        preserveScroll: true,
        onSuccess: () => form.reset('title', 'amount', 'note'),
    });
}

function remove(expense) {
    if (!confirm('Удалить этот расход?')) {
        return;
    }

    router.delete(route('expenses.destroy', expense.id), { preserveScroll: true });
}
</script>

<template>
    <Head :title="pageTitle" />

    <AuthenticatedLayout>
        <div class="px-4 py-5 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-5xl">
                <div
                    v-if="$page.props.flash?.success"
                    class="mb-4 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
                >
                    {{ $page.props.flash.success }}
                </div>

                <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <h1 class="text-[26px] font-bold tracking-tight text-slate-900">Расходы</h1>
                    <form class="flex flex-wrap items-end gap-2" @submit.prevent="applyRange">
                        <label class="text-xs text-slate-500">
                            С
                            <input v-model="rangeFrom" type="date" class="mt-1 block rounded-lg border-slate-200 text-sm text-slate-900" />
                        </label>
                        <label class="text-xs text-slate-500">
                            По
                            <input v-model="rangeTo" type="date" class="mt-1 block rounded-lg border-slate-200 text-sm text-slate-900" />
                        </label>
                        <button type="submit" class="rounded-full bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Показать</button>
                    </form>
                </div>

                <div class="mt-5 grid gap-3 sm:grid-cols-3">
                    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-900/5">
                        <p class="text-xs text-slate-500">Расходы</p>
                        <p class="mt-1 text-2xl font-bold text-slate-900">{{ money(total) }} сом</p>
                    </div>
                    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-900/5">
                        <p class="text-xs text-slate-500">Продажи за эти даты</p>
                        <p class="mt-1 text-2xl font-bold text-slate-900">{{ money(salesTotal) }} сом</p>
                    </div>
                    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-900/5">
                        <p class="text-xs text-slate-500">Расход к продажам</p>
                        <p class="mt-1 text-2xl font-bold text-slate-900">
                            {{ salesTotal > 0 ? `${money((total / salesTotal) * 100)}%` : '—' }}
                        </p>
                    </div>
                </div>

                <div v-if="groups.length" class="mt-4 flex flex-wrap gap-2">
                    <span
                        v-for="group in groups"
                        :key="group.title"
                        class="rounded-full bg-white px-3 py-1 text-sm text-slate-700 ring-1 ring-slate-200"
                    >
                        {{ group.title }} · {{ money(group.amount) }} сом
                    </span>
                </div>

                <div class="mt-5 grid gap-5 lg:grid-cols-[18rem_minmax(0,1fr)]">
                    <form class="h-fit rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5" @submit.prevent="submit">
                        <h2 class="text-base font-bold text-slate-900">Новая запись</h2>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button
                                v-for="title in suggestions"
                                :key="title"
                                type="button"
                                class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-700"
                                @click="form.title = title"
                            >
                                {{ title }}
                            </button>
                        </div>
                        <div class="mt-3 space-y-3">
                            <div>
                                <InputLabel value="На что" />
                                <TextInput v-model="form.title" class="mt-1 block w-full" placeholder="Реклама" />
                                <InputError class="mt-1" :message="form.errors.title" />
                            </div>
                            <div>
                                <InputLabel value="Сумма" />
                                <input v-model="form.amount" type="number" min="0" step="0.01" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" />
                                <InputError class="mt-1" :message="form.errors.amount" />
                            </div>
                            <div>
                                <InputLabel value="Дата" />
                                <input v-model="form.spent_on" type="date" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" />
                                <InputError class="mt-1" :message="form.errors.spent_on" />
                            </div>
                            <div>
                                <InputLabel value="Заметка" />
                                <TextInput v-model="form.note" class="mt-1 block w-full" />
                            </div>
                            <PrimaryButton :disabled="form.processing">Записать</PrimaryButton>
                        </div>
                    </form>

                    <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-900/5">
                        <p v-if="expenses.length === 0" class="px-5 py-12 text-center text-sm text-slate-400">За эти даты записей нет.</p>
                        <ul v-else class="divide-y divide-slate-100">
                            <li
                                v-for="expense in expenses"
                                :key="expense.id"
                                class="flex items-start justify-between gap-3 px-5 py-3"
                            >
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-900">{{ expense.title }}</p>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{ expense.spent_on }}
                                        <span v-if="expense.note"> · {{ expense.note }}</span>
                                    </p>
                                </div>
                                <div class="flex shrink-0 items-center gap-3">
                                    <span class="text-sm font-semibold text-slate-900">{{ money(expense.amount) }} сом</span>
                                    <button type="button" class="text-xs text-slate-400 hover:text-red-600" @click="remove(expense)">Удалить</button>
                                </div>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
