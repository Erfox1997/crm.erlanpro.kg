<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps({
    profile: {
        type: Object,
        required: true,
    },
    proposals: {
        type: Array,
        default: () => [],
    },
    openId: {
        type: Number,
        default: null,
    },
    chatGptConnected: {
        type: Boolean,
        default: false,
    },
    managers: {
        type: Array,
        default: () => [],
    },
    defaultManagerId: {
        type: Number,
        default: null,
    },
    today: {
        type: String,
        default: '',
    },
    pageTitle: {
        type: String,
        default: 'Коммерческое предложение',
    },
});

const selectedId = ref(props.openId);
const downloading = ref(false);
const downloadError = ref('');

const profileForm = useForm({
    legal_name: props.profile.legal_name || '',
    phone: props.profile.phone || '',
    email: props.profile.email || '',
    address: props.profile.address || '',
    logo: null,
});
const logoPreview = ref('');
const photoPreview = ref('');
const photoName = ref('');

const generateAdjustmentType = ref('discount');
const generateAdjustmentPercent = ref('');
const detailAdjustmentType = ref('discount');
const detailAdjustmentPercent = ref('');
const detailManagerId = ref('');
const detailIssuedOn = ref('');
const savingDetails = ref(false);

const generateForm = useForm({
    counterparty_name: '',
    photo: null,
    discount_percent: 0,
    adjustment_type: 'discount',
    manager_user_id: props.defaultManagerId || '',
    issued_on: props.today || '',
});

function adjustmentPercent(value, type) {
    const number = Number(value);
    const safe = Number.isFinite(number) ? Math.max(0, number) : 0;
    const max = type === 'markup' ? 500 : 100;

    return Math.min(max, safe);
}

function adjustItems(items, percent, type) {
    const safe = adjustmentPercent(percent, type);
    const factor = type === 'markup' ? (100 + safe) / 100 : (100 - safe) / 100;

    return (items || []).map((item) => {
        const price = Math.round(Number(item.price) * factor * 100) / 100;
        const qty = Number(item.qty) || 0;

        return {
            ...item,
            price,
            sum: Math.round(price * qty * 100) / 100,
        };
    });
}

function formatIsoDate(iso) {
    const parts = String(iso || '').split('-');
    if (parts.length !== 3) {
        return iso || '';
    }

    return `${parts[2]}.${parts[1]}.${parts[0]}`;
}

const selected = computed(() => (
    props.proposals.find((item) => item.id === selectedId.value) || props.proposals[0] || null
));

watch(() => props.openId, (id) => {
    if (id) {
        selectedId.value = id;
    }
});

watch(selected, (proposal) => {
    if (!proposal) {
        return;
    }

    detailAdjustmentType.value = proposal.adjustment_type === 'markup' ? 'markup' : 'discount';
    detailAdjustmentPercent.value = String(Number(proposal.discount_percent) || 0);
    detailManagerId.value = proposal.manager_user_id ? String(proposal.manager_user_id) : '';
    detailIssuedOn.value = proposal.issued_on || '';
}, { immediate: true });

const sheetPercent = computed(() => adjustmentPercent(detailAdjustmentPercent.value, detailAdjustmentType.value));
const sheetItems = computed(() => adjustItems(selected.value?.items || [], sheetPercent.value, detailAdjustmentType.value));
const sheetTotal = computed(() => sheetItems.value.reduce((sum, item) => sum + item.sum, 0));
const sheetManager = computed(() => {
    const found = props.managers.find((manager) => String(manager.id) === String(detailManagerId.value));

    return found?.name || selected.value?.manager_name || '';
});
const sheetDate = computed(() => formatIsoDate(detailIssuedOn.value) || selected.value?.issued_on_label || '');

watch(() => props.profile, (profile) => {
    profileForm.legal_name = profile.legal_name || '';
    profileForm.phone = profile.phone || '';
    profileForm.email = profile.email || '';
    profileForm.address = profile.address || '';
});

const shownLogo = computed(() => logoPreview.value || props.profile.logo_url || '');

function onLogo(event) {
    const file = event.target.files?.[0] ?? null;
    profileForm.logo = file;
    if (logoPreview.value) {
        URL.revokeObjectURL(logoPreview.value);
    }
    logoPreview.value = file ? URL.createObjectURL(file) : '';
}

function saveProfile() {
    profileForm.transform((data) => {
        if (!data.logo) {
            const copy = { ...data };
            delete copy.logo;
            return copy;
        }

        return data;
    }).put(route('proposals.profile'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            profileForm.logo = null;
            if (logoPreview.value) {
                URL.revokeObjectURL(logoPreview.value);
                logoPreview.value = '';
            }
        },
    });
}

function setPhoto(file) {
    generateForm.photo = file;
    photoName.value = file?.name || 'image.png';
    if (photoPreview.value) {
        URL.revokeObjectURL(photoPreview.value);
    }
    photoPreview.value = file ? URL.createObjectURL(file) : '';
}

function onPhoto(event) {
    setPhoto(event.target.files?.[0] ?? null);
}

function onPaste(event) {
    const items = event.clipboardData?.items;
    if (!items) {
        return;
    }

    for (const item of items) {
        if (!item.type.startsWith('image/')) {
            continue;
        }

        const file = item.getAsFile();
        if (!file) {
            return;
        }

        event.preventDefault();
        const named = file.name && file.name !== 'image.png'
            ? file
            : new File([file], `paste.${file.type.split('/')[1] || 'png'}`, { type: file.type });
        setPhoto(named);
        return;
    }
}

onMounted(() => window.addEventListener('paste', onPaste));
onUnmounted(() => {
    window.removeEventListener('paste', onPaste);
    if (logoPreview.value) {
        URL.revokeObjectURL(logoPreview.value);
    }
    if (photoPreview.value) {
        URL.revokeObjectURL(photoPreview.value);
    }
});

function generate() {
    generateForm.adjustment_type = generateAdjustmentType.value === 'markup' ? 'markup' : 'discount';
    generateForm.discount_percent = adjustmentPercent(generateAdjustmentPercent.value, generateForm.adjustment_type);
    generateForm.post(route('proposals.store'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            generateForm.reset('counterparty_name', 'photo');
            photoName.value = '';
            if (photoPreview.value) {
                URL.revokeObjectURL(photoPreview.value);
                photoPreview.value = '';
            }
        },
    });
}

function saveDetails() {
    if (!selected.value || savingDetails.value) {
        return;
    }

    savingDetails.value = true;
    router.put(route('proposals.update', selected.value.id), {
        discount_percent: sheetPercent.value,
        adjustment_type: detailAdjustmentType.value === 'markup' ? 'markup' : 'discount',
        manager_user_id: detailManagerId.value,
        issued_on: detailIssuedOn.value,
    }, {
        preserveScroll: true,
        onFinish: () => {
            savingDetails.value = false;
        },
    });
}

function money(value) {
    return new Intl.NumberFormat('ru-RU', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(value) || 0);
}

async function downloadPdf() {
    if (!selected.value || downloading.value) {
        return;
    }

    const el = document.getElementById('proposal-sheet');
    if (!el) {
        return;
    }

    downloading.value = true;
    downloadError.value = '';

    try {
        const html2pdf = (await import('html2pdf.js')).default;
        await html2pdf().set({
            margin: [10, 10, 12, 10],
            filename: `${selected.value.number}.pdf`,
            image: { type: 'jpeg', quality: 0.98 },
            html2canvas: { scale: 2, backgroundColor: '#ffffff', useCORS: true },
            jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
            pagebreak: { mode: ['css', 'legacy'] },
        }).from(el).save();
    } catch (error) {
        downloadError.value = 'Не удалось собрать PDF.';
        console.error(error);
    } finally {
        downloading.value = false;
    }
}
</script>

<template>
    <Head :title="pageTitle" />

    <AuthenticatedLayout>
        <div class="px-4 py-5 sm:px-6 lg:px-8">
            <div class="mx-auto grid max-w-6xl gap-5 lg:grid-cols-[20rem_minmax(0,1fr)]">
                <div class="space-y-5">
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5">
                        <h1 class="text-lg font-bold text-slate-900">Данные организации</h1>
                        <form class="mt-4 space-y-3" @submit.prevent="saveProfile">
                            <div>
                                <InputLabel value="Название" />
                                <TextInput v-model="profileForm.legal_name" class="mt-1 block w-full" />
                            </div>
                            <div>
                                <InputLabel value="Телефон" />
                                <TextInput v-model="profileForm.phone" class="mt-1 block w-full" />
                            </div>
                            <div>
                                <InputLabel value="Почта" />
                                <TextInput v-model="profileForm.email" type="email" class="mt-1 block w-full" />
                            </div>
                            <div>
                                <InputLabel value="Адрес" />
                                <TextInput v-model="profileForm.address" class="mt-1 block w-full" />
                            </div>
                            <div>
                                <InputLabel value="Логотип" />
                                <div class="mt-1 flex items-center gap-3">
                                    <img
                                        v-if="shownLogo"
                                        :src="shownLogo"
                                        alt=""
                                        class="h-14 w-14 rounded-lg border border-slate-200 bg-white object-contain"
                                    >
                                    <input
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp,image/gif"
                                        class="block w-full text-sm text-slate-600"
                                        @change="onLogo"
                                    >
                                </div>
                                <InputError class="mt-2" :message="profileForm.errors.logo" />
                            </div>
                            <PrimaryButton :disabled="profileForm.processing">Сохранить</PrimaryButton>
                        </form>
                    </section>

                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5">
                        <h2 class="text-lg font-bold text-slate-900">Новое предложение</h2>
                        <p v-if="!chatGptConnected" class="mt-2 text-sm text-amber-700">
                            Подключите ChatGPT в
                            <Link :href="route('integrations.index')" class="underline">интеграциях</Link>.
                        </p>
                        <form class="mt-4 space-y-3" @submit.prevent="generate">
                            <div>
                                <InputLabel value="Контрагент" />
                                <TextInput
                                    v-model="generateForm.counterparty_name"
                                    class="mt-1 block w-full"
                                    placeholder="Можно оставить пустым"
                                />
                            </div>
                            <div>
                                <InputLabel value="Скидка или надбавка" />
                                <div class="mt-1 grid grid-cols-[minmax(0,1fr)_6.5rem] gap-2">
                                    <select
                                        v-model="generateAdjustmentType"
                                        class="block w-full rounded-md border-slate-300 text-sm shadow-sm"
                                    >
                                        <option value="discount">Скидка</option>
                                        <option value="markup">Надбавка</option>
                                    </select>
                                    <input
                                        v-model="generateAdjustmentPercent"
                                        type="number"
                                        min="0"
                                        :max="generateAdjustmentType === 'markup' ? 500 : 100"
                                        step="0.01"
                                        class="block w-full rounded-md border-slate-300 text-sm shadow-sm"
                                        placeholder="%"
                                    >
                                </div>
                                <InputError class="mt-2" :message="generateForm.errors.discount_percent || generateForm.errors.adjustment_type" />
                            </div>
                            <div>
                                <InputLabel value="Менеджер" />
                                <select
                                    v-model="generateForm.manager_user_id"
                                    class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm"
                                >
                                    <option v-for="manager in managers" :key="manager.id" :value="manager.id">
                                        {{ manager.name }}
                                    </option>
                                </select>
                                <InputError class="mt-2" :message="generateForm.errors.manager_user_id" />
                            </div>
                            <div>
                                <InputLabel value="Дата" />
                                <input
                                    v-model="generateForm.issued_on"
                                    type="date"
                                    class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm"
                                >
                                <InputError class="mt-2" :message="generateForm.errors.issued_on" />
                            </div>
                            <div>
                                <InputLabel value="Фото списка товаров" />
                                <input
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp,image/gif"
                                    class="mt-1 block w-full text-sm text-slate-600"
                                    @change="onPhoto"
                                />
                                <p class="mt-1 text-xs text-slate-500">Можно вставить скопированное фото: Ctrl+V</p>
                                <img
                                    v-if="photoPreview"
                                    :src="photoPreview"
                                    alt=""
                                    class="mt-2 max-h-28 rounded-lg border border-slate-200 object-contain"
                                >
                                <InputError class="mt-2" :message="generateForm.errors.photo" />
                            </div>
                            <PrimaryButton :disabled="generateForm.processing || !chatGptConnected || !generateForm.photo">
                                {{ generateForm.processing ? 'Составляем…' : 'Составить' }}
                            </PrimaryButton>
                        </form>
                    </section>

                    <section class="rounded-2xl bg-white shadow-sm ring-1 ring-slate-900/5">
                        <p class="border-b border-slate-100 px-5 py-3 text-sm font-semibold text-slate-900">Сохранённые</p>
                        <p v-if="proposals.length === 0" class="px-5 py-6 text-sm text-slate-400">Пока нет.</p>
                        <ul v-else class="divide-y divide-slate-100">
                            <li v-for="proposal in proposals" :key="proposal.id">
                                <button
                                    type="button"
                                    class="flex w-full items-center justify-between gap-3 px-5 py-3 text-left hover:bg-slate-50"
                                    :class="selected?.id === proposal.id ? 'bg-blue-50' : ''"
                                    @click="selectedId = proposal.id"
                                >
                                    <span class="min-w-0">
                                        <span class="block truncate text-sm font-medium text-slate-900">
                                            {{ proposal.counterparty_name || 'Без названия' }}
                                        </span>
                                        <span class="block text-xs text-slate-500">{{ proposal.number }} · {{ proposal.issued_on_label || proposal.created_at }}</span>
                                    </span>
                                    <span class="shrink-0 text-sm font-semibold text-slate-800">{{ money(proposal.total_amount) }}</span>
                                </button>
                            </li>
                        </ul>
                    </section>
                </div>

                <section class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-900/5 sm:p-6">
                    <div v-if="!selected" class="flex min-h-80 items-center justify-center text-sm text-slate-400">
                        Загрузите фото списка товаров.
                    </div>
                    <template v-else>
                        <div class="mb-4 grid gap-3 sm:grid-cols-5">
                            <label class="text-xs text-slate-500 sm:col-span-2">
                                Скидка или надбавка
                                <div class="mt-1 grid grid-cols-[minmax(0,1fr)_6.5rem] gap-2">
                                    <select
                                        v-model="detailAdjustmentType"
                                        class="block w-full rounded-lg border-slate-200 text-sm text-slate-900"
                                    >
                                        <option value="discount">Скидка</option>
                                        <option value="markup">Надбавка</option>
                                    </select>
                                    <input
                                        v-model="detailAdjustmentPercent"
                                        type="number"
                                        min="0"
                                        :max="detailAdjustmentType === 'markup' ? 500 : 100"
                                        step="0.01"
                                        class="block w-full rounded-lg border-slate-200 text-sm text-slate-900"
                                        placeholder="%"
                                    >
                                </div>
                            </label>
                            <label class="text-xs text-slate-500">
                                Менеджер
                                <select
                                    v-model="detailManagerId"
                                    class="mt-1 block w-full rounded-lg border-slate-200 text-sm text-slate-900"
                                >
                                    <option v-for="manager in managers" :key="manager.id" :value="String(manager.id)">
                                        {{ manager.name }}
                                    </option>
                                </select>
                            </label>
                            <label class="text-xs text-slate-500">
                                Дата
                                <input
                                    v-model="detailIssuedOn"
                                    type="date"
                                    class="mt-1 block w-full rounded-lg border-slate-200 text-sm text-slate-900"
                                >
                            </label>
                            <div class="flex items-end">
                                <button
                                    type="button"
                                    class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-60"
                                    :disabled="savingDetails"
                                    @click="saveDetails"
                                >
                                    {{ savingDetails ? 'Сохраняем…' : 'Сохранить' }}
                                </button>
                            </div>
                        </div>
                        <div class="mb-4 flex justify-end">
                            <button
                                type="button"
                                class="rounded-full bg-[#2f6bff] px-4 py-2 text-sm font-semibold text-white disabled:opacity-60"
                                :disabled="downloading"
                                @click="downloadPdf"
                            >
                                {{ downloading ? 'Готовим PDF…' : 'Скачать PDF' }}
                            </button>
                        </div>
                        <p v-if="downloadError" class="mb-3 text-sm text-red-600">{{ downloadError }}</p>
                        <div id="proposal-sheet" class="bg-white px-6 py-8 text-slate-900">
                            <div class="flex items-start gap-4">
                                <img
                                    v-if="shownLogo"
                                    :src="shownLogo"
                                    alt=""
                                    class="h-16 w-16 shrink-0 object-contain"
                                >
                                <div>
                                    <p class="text-xl font-bold">{{ profileForm.legal_name || 'Организация' }}</p>
                                    <p class="mt-1 text-sm text-slate-600">
                                        {{ [profileForm.address, profileForm.phone, profileForm.email].filter(Boolean).join(' · ') }}
                                    </p>
                                </div>
                            </div>
                            <h2 class="mt-8 text-center text-2xl font-bold tracking-wide">КОММЕРЧЕСКОЕ ПРЕДЛОЖЕНИЕ</h2>
                            <p class="mt-2 text-center text-sm text-slate-600">{{ selected.number }} от {{ sheetDate }}</p>
                            <p v-if="sheetManager" class="mt-1 text-center text-sm text-slate-600">Менеджер: {{ sheetManager }}</p>
                            <p v-if="selected.counterparty_name" class="mt-6 text-sm">
                                Для: <span class="font-semibold">{{ selected.counterparty_name }}</span>
                            </p>
                            <table class="mt-4 w-full border-collapse text-sm">
                                <thead>
                                    <tr class="bg-slate-100 text-left">
                                        <th class="border border-slate-300 px-2 py-1.5 w-10">№</th>
                                        <th class="border border-slate-300 px-2 py-1.5">Наименование</th>
                                        <th class="border border-slate-300 px-2 py-1.5 w-16">Ед.</th>
                                        <th class="border border-slate-300 px-2 py-1.5 w-16 text-right">Кол-во</th>
                                        <th class="border border-slate-300 px-2 py-1.5 w-24 text-right">Цена</th>
                                        <th class="border border-slate-300 px-2 py-1.5 w-28 text-right">Сумма</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(item, index) in sheetItems" :key="index">
                                        <td class="border border-slate-300 px-2 py-1.5">{{ index + 1 }}</td>
                                        <td class="border border-slate-300 px-2 py-1.5">{{ item.name }}</td>
                                        <td class="border border-slate-300 px-2 py-1.5">{{ item.unit }}</td>
                                        <td class="border border-slate-300 px-2 py-1.5 text-right">{{ money(item.qty) }}</td>
                                        <td class="border border-slate-300 px-2 py-1.5 text-right">{{ money(item.price) }}</td>
                                        <td class="border border-slate-300 px-2 py-1.5 text-right">{{ money(item.sum) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                            <p class="mt-4 text-right text-base font-bold">Итого: {{ money(sheetTotal) }} сом</p>
                        </div>
                    </template>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
