<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = defineProps({
    folders: {
        type: Array,
        default: () => [],
    },
    quickReplies: {
        type: Array,
        default: () => [],
    },
});

const showCreateModal = ref(false);
const showEditModal = ref(false);
const showFolderModal = ref(false);
const showMoveModal = ref(false);
const showItemModal = ref(false);
const selectedItem = ref(null);
const viewingItem = ref(null);
const moveItem = ref(null);
const editingFolder = ref(null);
const importInput = ref(null);
const searchQuery = ref('');
/** null = home (folders), 'root' = unfiled, otherwise folder id string */
const currentFolderKey = ref(null);

const createForm = useForm({
    type: 'text',
    title: '',
    body: '',
    attachment: null,
    folder_id: '',
});

const editForm = useForm({
    type: 'text',
    title: '',
    body: '',
    attachment: null,
    folder_id: '',
});

const folderForm = useForm({
    name: '',
});

const moveForm = useForm({
    folder_id: '',
});

const importForm = useForm({
    file: null,
});

const createLinkDraft = ref('');
const editLinkDraft = ref('');

const typeMetaBase = {
    text: {
        badge: 'bg-violet-100 text-violet-700 ring-violet-200',
        iconWrap: 'bg-violet-100 text-violet-600',
        icon: 'M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.087.16 2.185.283 3.293.369V21l4.184-4.183a1.14 1.14 0 01.778-.332 48.294 48.294 0 005.83-.498c1.585-.233 2.708-1.626 2.708-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0012 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018z',
        card: 'from-violet-500/10 to-indigo-500/5 border-violet-100',
        dot: 'bg-violet-500',
        typeKey: 'text',
    },
    audio: {
        badge: 'bg-sky-100 text-sky-700 ring-sky-200',
        iconWrap: 'bg-sky-100 text-sky-600',
        icon: 'M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6a3 3 0 01-3 3z',
        card: 'from-sky-500/10 to-cyan-500/5 border-sky-100',
        dot: 'bg-sky-500',
        typeKey: 'voice',
    },
    image: {
        badge: 'bg-emerald-100 text-emerald-700 ring-emerald-200',
        iconWrap: 'bg-emerald-100 text-emerald-600',
        icon: 'M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5A2.25 2.25 0 0022.5 18.75V5.25A2.25 2.25 0 0020.25 3H3.75A2.25 2.25 0 001.5 5.25v13.5A2.25 2.25 0 003.75 21z',
        card: 'from-emerald-500/10 to-teal-500/5 border-emerald-100',
        dot: 'bg-emerald-500',
        typeKey: 'image',
    },
    file: {
        badge: 'bg-amber-100 text-amber-800 ring-amber-200',
        iconWrap: 'bg-amber-100 text-amber-700',
        icon: 'M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z',
        card: 'from-amber-500/10 to-orange-500/5 border-amber-100',
        dot: 'bg-amber-500',
        typeKey: 'file',
    },
    link: {
        badge: 'bg-sky-100 text-sky-800 ring-sky-200',
        iconWrap: 'bg-sky-100 text-sky-700',
        icon: 'M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244',
        card: 'from-sky-500/10 to-blue-500/5 border-sky-100',
        dot: 'bg-sky-500',
        typeKey: 'link',
    },
};

const typeMeta = computed(() => {
    const result = {};
    for (const [type, meta] of Object.entries(typeMetaBase)) {
        result[type] = {
            ...meta,
            label: t(`quickReplies.type.${meta.typeKey}`),
        };
    }
    return result;
});

const rootCount = computed(() => props.quickReplies.filter((item) => !item.folder_id).length);

const folderCounts = computed(() => {
    const counts = {};
    for (const folder of props.folders) {
        counts[folder.id] = folder.replies_count ?? 0;
    }
    for (const item of props.quickReplies) {
        if (item.folder_id) {
            counts[item.folder_id] = (counts[item.folder_id] || 0);
        }
    }
    // Prefer live count from replies when available
    const live = {};
    for (const item of props.quickReplies) {
        if (item.folder_id) {
            live[item.folder_id] = (live[item.folder_id] || 0) + 1;
        }
    }
    return { ...counts, ...live };
});

const isHomeView = computed(() => currentFolderKey.value === null);

const folderEntries = computed(() => {
    const entries = [
        {
            key: 'root',
            name: t('quickReplies.folders.root'),
            count: rootCount.value,
            kind: 'root',
            folder: null,
        },
    ];

    for (const folder of props.folders) {
        entries.push({
            key: String(folder.id),
            name: folder.name,
            count: folderCounts.value[folder.id] || 0,
            kind: 'folder',
            folder,
        });
    }

    return entries;
});

const visibleFolderEntries = computed(() => {
    const query = searchQuery.value.trim().toLowerCase();
    if (!query || !isHomeView.value) {
        return folderEntries.value;
    }

    return folderEntries.value.filter((entry) => entry.name.toLowerCase().includes(query));
});

const stats = computed(() => {
    const list = isHomeView.value ? props.quickReplies : filteredByFolder.value;
    return {
        total: list.length,
        text: list.filter((item) => item.type === 'text').length,
        audio: list.filter((item) => item.type === 'audio').length,
        image: list.filter((item) => item.type === 'image').length,
        file: list.filter((item) => item.type === 'file').length,
        link: list.filter((item) => item.type === 'link').length,
    };
});

const filteredByFolder = computed(() => {
    const key = currentFolderKey.value;

    if (key === null) {
        return [];
    }

    if (key === 'root') {
        return props.quickReplies.filter((item) => !item.folder_id);
    }

    const folderId = Number(key);
    return props.quickReplies.filter((item) => Number(item.folder_id) === folderId);
});

const filteredQuickReplies = computed(() => {
    const query = searchQuery.value.trim().toLowerCase();
    const list = filteredByFolder.value;

    if (!query) {
        return list;
    }

    return list.filter((item) => {
        const haystack = [
            item.title,
            item.body,
            typeMeta.value[item.type]?.label,
        ]
            .filter(Boolean)
            .join(' ')
            .toLowerCase();

        return haystack.includes(query);
    });
});

const createAttachmentLabel = computed(() => {
    if (createForm.type === 'audio') {
        return t('quickReplies.audioFile');
    }

    if (createForm.type === 'image') {
        return t('quickReplies.imageFile');
    }

    if (createForm.type === 'file') {
        return t('quickReplies.fileLabel');
    }

    return '';
});

const editAttachmentLabel = computed(() => {
    if (editForm.type === 'audio') {
        return t('quickReplies.newAudioOptional');
    }

    if (editForm.type === 'image') {
        return t('quickReplies.newImageOptional');
    }

    if (editForm.type === 'file') {
        return t('quickReplies.newFileOptional');
    }

    return '';
});

const selectedFolderTitle = computed(() => {
    if (currentFolderKey.value === null) {
        return t('quickReplies.folders.title');
    }
    if (currentFolderKey.value === 'root') {
        return t('quickReplies.folders.root');
    }
    const folder = props.folders.find((item) => String(item.id) === String(currentFolderKey.value));
    return folder?.name || t('quickReplies.folders.title');
});

watch(
    () => props.folders,
    (folders) => {
        if (
            currentFolderKey.value !== null
            && currentFolderKey.value !== 'root'
            && !folders.some((folder) => String(folder.id) === String(currentFolderKey.value))
        ) {
            currentFolderKey.value = null;
        }
    },
);

function metaFor(type) {
    return typeMeta.value[type] || typeMeta.value.text;
}

function folderNameFor(folderId) {
    if (!folderId) {
        return t('quickReplies.folders.root');
    }
    return props.folders.find((folder) => Number(folder.id) === Number(folderId))?.name || '';
}

function defaultFolderIdForCreate() {
    if (currentFolderKey.value === null || currentFolderKey.value === 'root') {
        return '';
    }
    return String(currentFolderKey.value);
}

function openFolder(key) {
    currentFolderKey.value = key;
    searchQuery.value = '';
}

function goHome() {
    currentFolderKey.value = null;
    searchQuery.value = '';
}

function openItemModal(item) {
    viewingItem.value = item;
    showItemModal.value = true;
}

function closeItemModal() {
    showItemModal.value = false;
    viewingItem.value = null;
}

function openCreateModal() {
    createForm.reset();
    createForm.clearErrors();
    createForm.type = 'text';
    createForm.folder_id = defaultFolderIdForCreate();
    showCreateModal.value = true;
}

function closeCreateModal() {
    showCreateModal.value = false;
    createForm.reset();
    createForm.clearErrors();
}

function openEditModal(item) {
    selectedItem.value = item;
    editForm.clearErrors();
    editForm.type = item.type || 'text';
    editForm.title = item.title;
    editForm.body = item.body || '';
    editForm.attachment = null;
    editForm.folder_id = item.folder_id ? String(item.folder_id) : '';
    showItemModal.value = false;
    showEditModal.value = true;
}

function closeEditModal() {
    showEditModal.value = false;
    selectedItem.value = null;
    editForm.reset();
    editForm.clearErrors();
}

function openCreateFolderModal() {
    editingFolder.value = null;
    folderForm.reset();
    folderForm.clearErrors();
    showFolderModal.value = true;
}

function openRenameFolderModal(folder) {
    editingFolder.value = folder;
    folderForm.clearErrors();
    folderForm.name = folder.name;
    showFolderModal.value = true;
}

function closeFolderModal() {
    showFolderModal.value = false;
    editingFolder.value = null;
    folderForm.reset();
    folderForm.clearErrors();
}

function submitFolder() {
    if (editingFolder.value) {
        folderForm.put(route('messenger.quick-replies.folders.update', editingFolder.value.id), {
            preserveScroll: true,
            onSuccess: () => closeFolderModal(),
        });
        return;
    }

    folderForm.post(route('messenger.quick-replies.folders.store'), {
        preserveScroll: true,
        onSuccess: () => closeFolderModal(),
    });
}

function deleteFolder(folder) {
    if (!window.confirm(t('quickReplies.folders.confirmDelete', { name: folder.name }))) {
        return;
    }

    useForm({}).delete(route('messenger.quick-replies.folders.destroy', folder.id), {
        preserveScroll: true,
        onSuccess: () => {
            if (String(currentFolderKey.value) === String(folder.id)) {
                currentFolderKey.value = null;
            }
        },
    });
}

function openMoveModal(item) {
    moveItem.value = item;
    moveForm.clearErrors();
    moveForm.folder_id = item.folder_id ? String(item.folder_id) : '';
    showItemModal.value = false;
    showMoveModal.value = true;
}

function closeMoveModal() {
    showMoveModal.value = false;
    moveItem.value = null;
    moveForm.reset();
    moveForm.clearErrors();
}

function submitMove() {
    if (!moveItem.value) {
        return;
    }

    moveForm.transform((data) => ({
        folder_id: data.folder_id === '' || data.folder_id === null ? null : Number(data.folder_id),
    })).patch(route('messenger.quick-replies.move', moveItem.value.id), {
        preserveScroll: true,
        onSuccess: () => closeMoveModal(),
    });
}

function onCreateAttachmentChange(event) {
    createForm.attachment = event.target.files?.[0] ?? null;
}

function onEditAttachmentChange(event) {
    editForm.attachment = event.target.files?.[0] ?? null;
}

function submitCreate() {
    createForm.transform((data) => ({
        ...data,
        folder_id: data.folder_id === '' || data.folder_id === null ? null : Number(data.folder_id),
    })).post(route('messenger.quick-replies.store'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => closeCreateModal(),
    });
}

function submitEdit() {
    if (!selectedItem.value) {
        return;
    }

    editForm.transform((data) => ({
        ...data,
        folder_id: data.folder_id === '' || data.folder_id === null ? null : Number(data.folder_id),
        _method: 'put',
    })).post(route('messenger.quick-replies.update', selectedItem.value.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => closeEditModal(),
    });
}

function removeSelected() {
    if (!selectedItem.value || !window.confirm(t('quickReplies.confirmDelete'))) {
        return;
    }

    useForm({}).delete(route('messenger.quick-replies.destroy', selectedItem.value.id), {
        preserveScroll: true,
        onSuccess: () => closeEditModal(),
    });
}

function triggerImport() {
    importInput.value?.click();
}

function onImportChange(event) {
    const file = event.target.files?.[0];
    event.target.value = '';

    if (!file) {
        return;
    }

    importForm.file = file;
    importForm.post(route('messenger.quick-replies.import'), {
        preserveScroll: true,
        forceFormData: true,
        onFinish: () => {
            importForm.reset();
        },
    });
}

function previewText(item) {
    if (item.type === 'text' || item.type === 'link') {
        return item.body;
    }

    if (item.type === 'audio') {
        return item.body || t('quickReplies.voiceTemplate');
    }

    if (item.type === 'file') {
        return item.attachment_name || item.body || t('quickReplies.fileTemplate');
    }

    return item.body || t('quickReplies.imageNoCaption');
}

function acceptFor(type) {
    if (type === 'audio') {
        return 'audio/*';
    }

    if (type === 'image') {
        return 'image/*';
    }

    if (type === 'file') {
        return '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.csv,.txt,.zip,.rar,.7z';
    }

    return '';
}

function insertLink(target) {
    const draft = target === 'edit' ? editLinkDraft.value : createLinkDraft.value;
    const url = String(draft || '').trim();
    if (!url) {
        return;
    }

    const href = /^https?:\/\//i.test(url) ? url : `https://${url}`;
    const form = target === 'edit' ? editForm : createForm;
    form.body = form.body ? `${form.body}\n${href}` : href;

    if (target === 'edit') {
        editLinkDraft.value = '';
        return;
    }

    createLinkDraft.value = '';
}

function deleteItem(item) {
    if (!window.confirm(t('quickReplies.confirmDeleteNamed', { title: item.title }))) {
        return;
    }

    useForm({}).delete(route('messenger.quick-replies.destroy', item.id), {
        preserveScroll: true,
        onSuccess: () => closeItemModal(),
    });
}
</script>

<template>
    <Head :title="t('quickReplies.title')" />

    <AuthenticatedLayout>
        <div class="py-5 sm:py-6">
            <div class="mx-auto max-w-6xl space-y-4 px-4 sm:px-6 lg:px-8">
                <div class="flex justify-end">
                    <div class="flex items-stretch overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
                        <div class="flex items-center gap-2 px-4 py-2.5">
                            <div>
                                <p class="text-[10px] font-medium uppercase tracking-wide text-slate-400">{{ t('common.total') }}</p>
                                <p class="text-sm font-bold text-slate-900">{{ stats.total }}</p>
                            </div>
                        </div>
                        <div class="w-px bg-slate-200" />
                        <div class="flex items-center gap-2 px-4 py-2.5">
                            <div>
                                <p class="text-[10px] font-medium uppercase tracking-wide text-violet-500">{{ t('quickReplies.type.text') }}</p>
                                <p class="text-sm font-bold text-slate-900">{{ stats.text }}</p>
                            </div>
                        </div>
                        <div class="w-px bg-slate-200" />
                        <div class="flex items-center gap-2 px-4 py-2.5">
                            <div>
                                <p class="text-[10px] font-medium uppercase tracking-wide text-sky-500">{{ t('quickReplies.type.voice') }}</p>
                                <p class="text-sm font-bold text-slate-900">{{ stats.audio }}</p>
                            </div>
                        </div>
                        <div class="w-px bg-slate-200" />
                        <div class="flex items-center gap-2 px-4 py-2.5">
                            <div>
                                <p class="text-[10px] font-medium uppercase tracking-wide text-emerald-500">{{ t('quickReplies.type.image') }}</p>
                                <p class="text-sm font-bold text-slate-900">{{ stats.image }}</p>
                            </div>
                        </div>
                        <div class="w-px bg-slate-200" />
                        <div class="flex items-center gap-2 px-4 py-2.5">
                            <div>
                                <p class="text-[10px] font-medium uppercase tracking-wide text-amber-600">{{ t('quickReplies.type.file') }}</p>
                                <p class="text-sm font-bold text-slate-900">{{ stats.file }}</p>
                            </div>
                        </div>
                        <div class="w-px bg-slate-200" />
                        <div class="flex items-center gap-2 px-4 py-2.5">
                            <div>
                                <p class="text-[10px] font-medium uppercase tracking-wide text-sky-600">{{ t('quickReplies.type.link') }}</p>
                                <p class="text-sm font-bold text-slate-900">{{ stats.link }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    v-if="$page.props.flash?.success"
                    class="flex items-center gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 shadow-sm"
                >
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
                        ✓
                    </span>
                    {{ $page.props.flash.success }}
                </div>

                <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-4 py-4 sm:px-5">
                        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                            <div class="relative min-w-0 flex-1">
                                <svg
                                    class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    stroke-width="1.8"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                                </svg>
                                <input
                                    v-model="searchQuery"
                                    type="search"
                                    :placeholder="isHomeView ? t('quickReplies.folders.searchFoldersPh') : t('quickReplies.searchPh')"
                                    class="w-full rounded-xl border-slate-200 bg-white py-2 pl-9 pr-4 text-sm text-slate-900 shadow-sm placeholder:text-slate-400 focus:border-violet-400 focus:ring-violet-400"
                                >
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <a
                                    :href="route('messenger.quick-replies.sample')"
                                    class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                                >
                                    {{ t('quickReplies.excelSample') }}
                                </a>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
                                    :disabled="importForm.processing"
                                    @click="triggerImport"
                                >
                                    {{ importForm.processing ? t('quickReplies.importing') : t('quickReplies.import') }}
                                </button>
                                <input
                                    ref="importInput"
                                    type="file"
                                    accept=".xlsx,.xls,.csv"
                                    class="hidden"
                                    @change="onImportChange"
                                >
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1.5 rounded-xl bg-violet-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-violet-500"
                                    @click="openCreateModal"
                                >
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                    </svg>
                                    {{ t('quickReplies.create') }}
                                </button>
                            </div>
                        </div>

                        <InputError class="mt-2" :message="importForm.errors.file" />
                    </div>

                    <div class="min-h-[28rem]">
                        <!-- Home: folders like a file manager -->
                        <div v-if="isHomeView">
                            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3 sm:px-5">
                                <h3 class="text-sm font-semibold text-slate-900">
                                    {{ t('quickReplies.folders.title') }}
                                </h3>
                                <button
                                    type="button"
                                    class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-violet-700 transition hover:bg-violet-50"
                                    @click="openCreateFolderModal"
                                >
                                    + {{ t('quickReplies.folders.create') }}
                                </button>
                            </div>

                            <div
                                v-if="visibleFolderEntries.length === 0"
                                class="px-6 py-14 text-center text-sm text-slate-500"
                            >
                                {{ searchQuery
                                    ? t('quickReplies.noneForQuery', { q: searchQuery })
                                    : t('quickReplies.folders.emptyHome') }}
                            </div>

                            <div
                                v-else
                                class="grid grid-cols-2 gap-3 p-4 sm:grid-cols-3 sm:p-5 md:grid-cols-4"
                            >
                                <div
                                    v-for="entry in visibleFolderEntries"
                                    :key="entry.key"
                                    class="group relative"
                                >
                                    <button
                                        type="button"
                                        class="flex w-full flex-col items-center gap-2 rounded-2xl border border-slate-200 bg-white px-3 py-5 text-center transition hover:border-violet-300 hover:bg-violet-50/40 hover:shadow-sm"
                                        @click="openFolder(entry.key)"
                                    >
                                        <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-amber-100 text-3xl shadow-sm ring-1 ring-amber-200/80">
                                            📁
                                        </span>
                                        <span class="w-full truncate text-sm font-semibold text-slate-800">
                                            {{ entry.name }}
                                        </span>
                                        <span class="text-xs text-slate-400">
                                            {{ t('quickReplies.folders.itemsCount', { count: entry.count }) }}
                                        </span>
                                    </button>

                                    <div
                                        v-if="entry.kind === 'folder'"
                                        class="absolute right-1.5 top-1.5 flex gap-0.5 opacity-100 transition lg:opacity-0 lg:group-hover:opacity-100"
                                    >
                                        <button
                                            type="button"
                                            class="rounded-lg bg-white/90 p-1.5 text-slate-500 shadow-sm ring-1 ring-slate-200 hover:text-slate-800"
                                            :title="t('common.edit')"
                                            @click.stop="openRenameFolderModal(entry.folder)"
                                        >
                                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z" />
                                            </svg>
                                        </button>
                                        <button
                                            type="button"
                                            class="rounded-lg bg-white/90 p-1.5 text-slate-500 shadow-sm ring-1 ring-slate-200 hover:text-red-600"
                                            :title="t('common.delete')"
                                            @click.stop="deleteFolder(entry.folder)"
                                        >
                                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Inside a folder -->
                        <div v-else>
                            <div class="border-b border-slate-100 px-4 py-3 sm:px-5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-sm font-medium text-violet-700 transition hover:bg-violet-50"
                                        @click="goHome"
                                    >
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5" />
                                        </svg>
                                        {{ t('quickReplies.folders.back') }}
                                    </button>
                                    <span class="text-slate-300">/</span>
                                    <h3 class="text-sm font-semibold text-slate-900">
                                        {{ selectedFolderTitle }}
                                    </h3>
                                </div>
                            </div>

                            <div
                                v-if="quickReplies.length === 0"
                                class="px-6 py-16 text-center"
                            >
                                <h3 class="text-lg font-semibold text-slate-900">
                                    {{ t('quickReplies.empty') }}
                                </h3>
                                <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-violet-600 to-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-md shadow-indigo-500/20"
                                        @click="openCreateModal"
                                    >
                                        {{ t('quickReplies.create') }}
                                    </button>
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-medium text-slate-700 shadow-sm"
                                        @click="triggerImport"
                                    >
                                        {{ t('quickReplies.importFromExcel') }}
                                    </button>
                                </div>
                            </div>

                            <div
                                v-else-if="filteredQuickReplies.length === 0"
                                class="px-6 py-14 text-center"
                            >
                                <p class="text-sm text-slate-500">
                                    {{ searchQuery
                                        ? t('quickReplies.noneForQuery', { q: searchQuery })
                                        : t('quickReplies.folders.emptyFolder') }}
                                </p>
                            </div>

                            <div
                                v-else
                                class="divide-y divide-slate-100"
                            >
                                <button
                                    v-for="item in filteredQuickReplies"
                                    :key="item.id"
                                    type="button"
                                    class="flex w-full items-center gap-3 px-4 py-3.5 text-left transition hover:bg-slate-50/80 sm:gap-4 sm:px-5"
                                    @click="openItemModal(item)"
                                >
                                    <span
                                        class="inline-flex shrink-0 items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs font-medium ring-1 ring-inset"
                                        :class="metaFor(item.type).badge"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round" :d="metaFor(item.type).icon" />
                                        </svg>
                                        {{ metaFor(item.type).label }}
                                    </span>

                                    <div class="min-w-0 shrink-0">
                                        <p class="font-mono text-sm font-bold text-slate-900">
                                            /{{ item.title }}
                                        </p>
                                    </div>

                                    <div class="min-w-0 flex-1">
                                        <p
                                            v-if="item.type === 'text' || item.type === 'link' || item.type === 'file'"
                                            class="truncate text-sm text-slate-500"
                                        >
                                            {{ previewText(item) }}
                                        </p>

                                        <div
                                            v-else-if="item.type === 'audio'"
                                            class="flex items-center gap-2"
                                        >
                                            <span class="truncate text-sm text-slate-400">{{ previewText(item) }}</span>
                                        </div>

                                        <div
                                            v-else
                                            class="flex items-center gap-2"
                                        >
                                            <img
                                                v-if="item.attachment_url"
                                                :src="item.attachment_url"
                                                alt=""
                                                class="h-8 w-8 shrink-0 rounded-lg border border-slate-200 object-cover"
                                            >
                                            <p class="truncate text-sm text-slate-500">
                                                {{ previewText(item) }}
                                            </p>
                                        </div>
                                    </div>

                                    <svg class="h-4 w-4 shrink-0 text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <Modal
            :show="showItemModal"
            max-width="lg"
            @close="closeItemModal"
        >
            <div
                v-if="viewingItem"
                class="border-b border-slate-100 bg-slate-50/80 px-6 py-5"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset"
                                :class="metaFor(viewingItem.type).badge"
                            >
                                {{ metaFor(viewingItem.type).label }}
                            </span>
                            <h3 class="truncate font-mono text-lg font-semibold text-slate-900">
                                /{{ viewingItem.title }}
                            </h3>
                        </div>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ folderNameFor(viewingItem.folder_id) }}
                        </p>
                    </div>

                    <div class="flex shrink-0 items-center gap-1">
                        <button
                            type="button"
                            class="rounded-xl p-2.5 text-slate-600 transition hover:bg-white hover:text-violet-700 hover:shadow-sm"
                            :title="t('common.edit')"
                            @click="openEditModal(viewingItem)"
                        >
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z" />
                            </svg>
                        </button>
                        <button
                            type="button"
                            class="rounded-xl p-2.5 text-slate-600 transition hover:bg-white hover:text-sky-700 hover:shadow-sm"
                            :title="t('quickReplies.folders.move')"
                            @click="openMoveModal(viewingItem)"
                        >
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 7.5L7.5 3m0 0L12 7.5M7.5 3v13.5m13.5 0L16.5 21m0 0L12 16.5m4.5 4.5V7.5" />
                            </svg>
                        </button>
                        <button
                            type="button"
                            class="rounded-xl p-2.5 text-slate-600 transition hover:bg-red-50 hover:text-red-600"
                            :title="t('common.delete')"
                            @click="deleteItem(viewingItem)"
                        >
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                            </svg>
                        </button>
                    </div>
                </div>
            </div>

            <div
                v-if="viewingItem"
                class="space-y-4 p-6"
            >
                <div
                    v-if="viewingItem.type === 'text' || viewingItem.type === 'link'"
                    class="max-h-72 overflow-y-auto whitespace-pre-wrap rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700"
                >
                    {{ viewingItem.body }}
                </div>

                <div
                    v-else-if="viewingItem.type === 'file'"
                    class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3"
                >
                    <a
                        v-if="viewingItem.attachment_url"
                        :href="viewingItem.attachment_url"
                        target="_blank"
                        class="text-sm font-semibold text-[#2f6bff] hover:underline"
                    >
                        {{ viewingItem.attachment_name || t('quickReplies.fileTemplate') }}
                    </a>
                    <p v-if="viewingItem.body" class="whitespace-pre-wrap text-sm text-slate-600">{{ viewingItem.body }}</p>
                </div>

                <div
                    v-else-if="viewingItem.type === 'audio'"
                    class="space-y-3"
                >
                    <audio
                        v-if="viewingItem.attachment_url"
                        controls
                        class="w-full"
                        :src="viewingItem.attachment_url"
                    />
                    <p
                        v-if="viewingItem.body"
                        class="text-sm text-slate-600"
                    >
                        {{ viewingItem.body }}
                    </p>
                </div>

                <div
                    v-else
                    class="space-y-3"
                >
                    <img
                        v-if="viewingItem.attachment_url"
                        :src="viewingItem.attachment_url"
                        alt=""
                        class="max-h-72 w-full rounded-xl border border-slate-200 object-contain"
                    >
                    <p
                        v-if="viewingItem.body"
                        class="text-sm text-slate-600"
                    >
                        {{ viewingItem.body }}
                    </p>
                </div>

                <div class="flex justify-end border-t border-slate-100 pt-4">
                    <SecondaryButton
                        type="button"
                        @click="closeItemModal"
                    >
                        {{ t('common.close') }}
                    </SecondaryButton>
                </div>
            </div>
        </Modal>

        <Modal
            :show="showCreateModal"
            max-width="lg"
            @close="closeCreateModal"
        >
            <div class="border-b border-slate-100 bg-slate-50/80 px-6 py-5">
                <h3 class="text-lg font-semibold text-slate-900">
                    {{ t('quickReplies.newTitle') }}
                </h3>
            </div>

            <form
                class="space-y-5 p-6"
                @submit.prevent="submitCreate"
            >
                <div>
                    <InputLabel :value="t('quickReplies.typeLabel')" />
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-5">
                        <button
                            v-for="(meta, type) in typeMeta"
                            :key="type"
                            type="button"
                            class="rounded-xl border px-3 py-3 text-center text-sm font-medium transition"
                            :class="createForm.type === type
                                ? 'border-indigo-300 bg-indigo-50 text-indigo-700 shadow-sm'
                                : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300'"
                            @click="createForm.type = type"
                        >
                            {{ meta.label }}
                        </button>
                    </div>
                </div>

                <div>
                    <InputLabel :value="t('quickReplies.folders.folder')" />
                    <select
                        v-model="createForm.folder_id"
                        class="mt-1 block w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                    >
                        <option value="">
                            {{ t('quickReplies.folders.root') }}
                        </option>
                        <option
                            v-for="folder in folders"
                            :key="folder.id"
                            :value="String(folder.id)"
                        >
                            {{ folder.name }}
                        </option>
                    </select>
                </div>

                <div>
                    <InputLabel
                        for="create-title"
                        :value="t('messenger.qrModal.command')"
                    />
                    <div class="relative mt-1">
                        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 font-mono text-slate-400">/</span>
                        <TextInput
                            id="create-title"
                            v-model="createForm.title"
                            class="block w-full pl-7"
                            :placeholder="t('quickReplies.commandPh')"
                        />
                    </div>
                    <p class="mt-1.5 text-xs text-slate-500">
                        {{ t('quickReplies.availableAs') }}
                        <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-slate-700">/{{ createForm.title || t('messenger.qrModal.namePlaceholder') }}</span>
                    </p>
                    <InputError
                        class="mt-1"
                        :message="createForm.errors.title"
                    />
                </div>

                <div v-if="createForm.type === 'text'">
                    <InputLabel
                        for="create-body"
                        :value="t('quickReplies.body')"
                    />
                    <textarea
                        id="create-body"
                        v-model="createForm.body"
                        rows="6"
                        class="mt-1 block w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                        :placeholder="t('quickReplies.bodyPh')"
                    />
                    <InputError
                        class="mt-1"
                        :message="createForm.errors.body"
                    />
                    <div class="mt-2 flex gap-2">
                        <input
                            v-model="createLinkDraft"
                            type="url"
                            class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                            :placeholder="t('quickReplies.linkPh')"
                        >
                        <button
                            type="button"
                            class="shrink-0 rounded-xl border border-slate-200 px-3 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                            @click="insertLink('create')"
                        >
                            {{ t('quickReplies.insertLink') }}
                        </button>
                    </div>
                </div>

                <div v-else-if="createForm.type === 'link'">
                    <InputLabel
                        for="create-link"
                        :value="t('quickReplies.link')"
                    />
                    <textarea
                        id="create-link"
                        v-model="createForm.body"
                        rows="4"
                        class="mt-1 block w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                        :placeholder="t('quickReplies.linkPh')"
                    ></textarea>
                    <InputError
                        class="mt-1"
                        :message="createForm.errors.body"
                    />
                </div>

                <div v-else>
                    <InputLabel
                        for="create-attachment"
                        :value="createAttachmentLabel"
                    />
                    <label
                        for="create-attachment"
                        class="mt-2 flex cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50 px-4 py-8 text-center transition hover:border-indigo-300 hover:bg-indigo-50/40"
                    >
                        <span class="mt-3 text-sm font-medium text-slate-700">
                            {{ createForm.attachment?.name || t('quickReplies.pickFile') }}
                        </span>
                        <span class="mt-1 text-xs text-slate-500">
                            {{ t('quickReplies.maxSize') }}
                        </span>
                    </label>
                    <input
                        id="create-attachment"
                        type="file"
                        class="hidden"
                        :accept="acceptFor(createForm.type)"
                        @change="onCreateAttachmentChange"
                    >
                    <InputError
                        class="mt-1"
                        :message="createForm.errors.attachment"
                    />

                    <div class="mt-4">
                        <InputLabel
                            for="create-caption"
                            :value="t('quickReplies.caption')"
                        />
                        <textarea
                            id="create-caption"
                            v-model="createForm.body"
                            rows="3"
                            class="mt-1 block w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                        />
                    </div>
                </div>

                <div class="flex justify-end gap-3 border-t border-slate-100 pt-5">
                    <SecondaryButton
                        type="button"
                        @click="closeCreateModal"
                    >
                        {{ t('common.cancel') }}
                    </SecondaryButton>
                    <PrimaryButton :disabled="createForm.processing">
                        {{ t('quickReplies.saveTemplate') }}
                    </PrimaryButton>
                </div>
            </form>
        </Modal>

        <Modal
            :show="showEditModal"
            max-width="lg"
            @close="closeEditModal"
        >
            <div
                v-if="selectedItem"
                class="border-b border-slate-100 bg-slate-50/80 px-6 py-5"
            >
                <div class="flex items-center gap-3">
                    <span
                        class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset"
                        :class="metaFor(selectedItem.type).badge"
                    >
                        {{ metaFor(selectedItem.type).label }}
                    </span>
                    <h3 class="font-mono text-lg font-semibold text-slate-900">
                        /{{ selectedItem.title }}
                    </h3>
                </div>
                <p class="mt-1 text-sm text-slate-500">
                    {{ t('quickReplies.editTitle') }}
                </p>
            </div>

            <form
                v-if="selectedItem"
                class="space-y-5 p-6"
                @submit.prevent="submitEdit"
            >
                <div>
                    <InputLabel :value="t('quickReplies.typeLabel')" />
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-5">
                        <button
                            v-for="(meta, type) in typeMeta"
                            :key="type"
                            type="button"
                            class="rounded-xl border px-3 py-3 text-center text-sm font-medium transition"
                            :class="editForm.type === type
                                ? 'border-indigo-300 bg-indigo-50 text-indigo-700 shadow-sm'
                                : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300'"
                            @click="editForm.type = type"
                        >
                            {{ meta.label }}
                        </button>
                    </div>
                </div>

                <div>
                    <InputLabel :value="t('quickReplies.folders.folder')" />
                    <select
                        v-model="editForm.folder_id"
                        class="mt-1 block w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                    >
                        <option value="">
                            {{ t('quickReplies.folders.root') }}
                        </option>
                        <option
                            v-for="folder in folders"
                            :key="folder.id"
                            :value="String(folder.id)"
                        >
                            {{ folder.name }}
                        </option>
                    </select>
                </div>

                <div>
                    <InputLabel :value="t('messenger.qrModal.command')" />
                    <div class="relative mt-1">
                        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 font-mono text-slate-400">/</span>
                        <TextInput
                            v-model="editForm.title"
                            class="block w-full pl-7"
                        />
                    </div>
                    <InputError
                        class="mt-1"
                        :message="editForm.errors.title"
                    />
                </div>

                <div v-if="editForm.type === 'text'">
                    <InputLabel :value="t('quickReplies.body')" />
                    <textarea
                        v-model="editForm.body"
                        rows="6"
                        class="mt-1 block w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                    />
                    <InputError
                        class="mt-1"
                        :message="editForm.errors.body"
                    />
                    <div class="mt-2 flex gap-2">
                        <input
                            v-model="editLinkDraft"
                            type="url"
                            class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                            :placeholder="t('quickReplies.linkPh')"
                        >
                        <button
                            type="button"
                            class="shrink-0 rounded-xl border border-slate-200 px-3 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                            @click="insertLink('edit')"
                        >
                            {{ t('quickReplies.insertLink') }}
                        </button>
                    </div>
                </div>

                <div v-else-if="editForm.type === 'link'">
                    <InputLabel :value="t('quickReplies.link')" />
                    <textarea
                        v-model="editForm.body"
                        rows="4"
                        class="mt-1 block w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                        :placeholder="t('quickReplies.linkPh')"
                    ></textarea>
                    <InputError
                        class="mt-1"
                        :message="editForm.errors.body"
                    />
                </div>

                <div v-else>
                    <div
                        v-if="selectedItem.attachment_url"
                        class="overflow-hidden rounded-2xl border border-slate-200 bg-slate-50"
                    >
                        <img
                            v-if="selectedItem.type === 'image'"
                            :src="selectedItem.attachment_url"
                            alt=""
                            class="max-h-48 w-full object-cover"
                        >
                        <div
                            v-else-if="selectedItem.type === 'file'"
                            class="px-4 py-3 text-sm font-medium text-slate-700"
                        >
                            {{ selectedItem.attachment_name || t('quickReplies.fileTemplate') }}
                        </div>
                        <div
                            v-else-if="selectedItem.type === 'audio'"
                            class="p-4"
                        >
                            <audio
                                :src="selectedItem.attachment_url"
                                controls
                                class="w-full"
                            />
                        </div>
                    </div>

                    <div class="mt-4">
                        <InputLabel
                            for="edit-attachment"
                            :value="editAttachmentLabel"
                        />
                        <label
                            for="edit-attachment"
                            class="mt-2 flex cursor-pointer items-center justify-center rounded-xl border border-dashed border-slate-200 bg-slate-50 px-4 py-4 text-sm text-slate-600 transition hover:border-indigo-300 hover:bg-indigo-50/40"
                        >
                            {{ editForm.attachment?.name || t('quickReplies.pickNewFile') }}
                        </label>
                        <input
                            id="edit-attachment"
                            type="file"
                            class="hidden"
                            :accept="acceptFor(editForm.type)"
                            @change="onEditAttachmentChange"
                        >
                        <InputError
                            class="mt-1"
                            :message="editForm.errors.attachment"
                        />
                    </div>

                    <div class="mt-4">
                        <InputLabel :value="t('quickReplies.caption')" />
                        <textarea
                            v-model="editForm.body"
                            rows="3"
                            class="mt-1 block w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                        />
                    </div>
                </div>

                <div class="flex items-center justify-between gap-3 border-t border-slate-100 pt-5">
                    <DangerButton
                        type="button"
                        @click="removeSelected"
                    >
                        {{ t('common.delete') }}
                    </DangerButton>
                    <div class="flex gap-3">
                        <SecondaryButton
                            type="button"
                            @click="closeEditModal"
                        >
                            {{ t('common.cancel') }}
                        </SecondaryButton>
                        <PrimaryButton :disabled="editForm.processing">
                            {{ t('common.save') }}
                        </PrimaryButton>
                    </div>
                </div>
            </form>
        </Modal>

        <Modal
            :show="showFolderModal"
            max-width="md"
            @close="closeFolderModal"
        >
            <form
                class="p-6"
                @submit.prevent="submitFolder"
            >
                <h3 class="text-lg font-semibold text-slate-900">
                    {{ editingFolder ? t('quickReplies.folders.rename') : t('quickReplies.folders.create') }}
                </h3>
                <div class="mt-4">
                    <InputLabel
                        for="folder-name"
                        :value="t('quickReplies.folders.name')"
                    />
                    <TextInput
                        id="folder-name"
                        v-model="folderForm.name"
                        class="mt-1 block w-full"
                        :placeholder="t('quickReplies.folders.namePh')"
                    />
                    <InputError
                        class="mt-1"
                        :message="folderForm.errors.name"
                    />
                </div>
                <div class="mt-6 flex justify-end gap-3">
                    <SecondaryButton
                        type="button"
                        @click="closeFolderModal"
                    >
                        {{ t('common.cancel') }}
                    </SecondaryButton>
                    <PrimaryButton :disabled="folderForm.processing">
                        {{ t('common.save') }}
                    </PrimaryButton>
                </div>
            </form>
        </Modal>

        <Modal
            :show="showMoveModal"
            max-width="md"
            @close="closeMoveModal"
        >
            <form
                v-if="moveItem"
                class="p-6"
                @submit.prevent="submitMove"
            >
                <h3 class="text-lg font-semibold text-slate-900">
                    {{ t('quickReplies.folders.moveTitle') }}
                </h3>
                <p class="mt-1 text-sm text-slate-500">
                    /{{ moveItem.title }}
                </p>
                <div class="mt-4">
                    <InputLabel :value="t('quickReplies.folders.folder')" />
                    <select
                        v-model="moveForm.folder_id"
                        class="mt-1 block w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                    >
                        <option value="">
                            {{ t('quickReplies.folders.root') }}
                        </option>
                        <option
                            v-for="folder in folders"
                            :key="folder.id"
                            :value="String(folder.id)"
                        >
                            {{ folder.name }}
                        </option>
                    </select>
                    <InputError
                        class="mt-1"
                        :message="moveForm.errors.folder_id"
                    />
                </div>
                <div class="mt-6 flex justify-end gap-3">
                    <SecondaryButton
                        type="button"
                        @click="closeMoveModal"
                    >
                        {{ t('common.cancel') }}
                    </SecondaryButton>
                    <PrimaryButton :disabled="moveForm.processing">
                        {{ t('quickReplies.folders.move') }}
                    </PrimaryButton>
                </div>
            </form>
        </Modal>
    </AuthenticatedLayout>
</template>
