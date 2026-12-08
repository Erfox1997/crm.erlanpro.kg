<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    release: {
        type: Object,
        required: true,
    },
});

const { t } = useI18n();

const form = useForm({
    version_name: props.release.version_name || '',
    version_code: props.release.version_code || '',
    apk: null,
});

function submit() {
    form
        .transform((data) => ({
            version_name: data.version_name,
            version_code: data.version_code,
            ...(data.apk ? { apk: data.apk } : {}),
        }))
        .post(route('admin.mobile-app.update'), {
            forceFormData: true,
            preserveScroll: true,
        });
}

function formatSize(bytes) {
    if (!bytes) {
        return '';
    }

    const mb = bytes / (1024 * 1024);

    return `${mb.toFixed(1)} МБ`;
}
</script>

<template>
    <Head :title="t('admin.mobileApp.title')" />

    <AdminLayout>
        <template #header>
            <h1 class="text-2xl font-bold text-slate-900">
                {{ t('admin.mobileApp.title') }}
            </h1>
        </template>

        <form
            class="max-w-xl space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
            @submit.prevent="submit"
        >
            <p v-if="release.has_file" class="text-sm text-slate-600">
                {{ t('admin.mobileApp.current', { version: release.version_name, code: release.version_code }) }}
                <span v-if="release.size"> · {{ formatSize(release.size) }}</span>
            </p>
            <p v-else class="text-sm text-slate-600">
                {{ t('admin.mobileApp.empty') }}
            </p>

            <div>
                <InputLabel for="version_name" :value="t('admin.mobileApp.versionName')" />
                <TextInput
                    id="version_name"
                    v-model="form.version_name"
                    class="mt-1 block w-full"
                    placeholder="1.0.2"
                    required
                />
                <InputError class="mt-2" :message="form.errors.version_name" />
            </div>

            <div>
                <InputLabel for="version_code" :value="t('admin.mobileApp.versionCode')" />
                <TextInput
                    id="version_code"
                    v-model="form.version_code"
                    type="number"
                    min="1"
                    class="mt-1 block w-full"
                    required
                />
                <p class="mt-2 text-sm text-slate-500">
                    {{ t('admin.mobileApp.versionCodeHint') }}
                </p>
                <InputError class="mt-2" :message="form.errors.version_code" />
            </div>

            <div>
                <InputLabel for="apk" :value="t('admin.mobileApp.file')" />
                <input
                    id="apk"
                    type="file"
                    accept=".apk,application/vnd.android.package-archive"
                    class="mt-1 block w-full text-sm text-slate-600"
                    @input="form.apk = $event.target.files[0]"
                />
                <InputError class="mt-2" :message="form.errors.apk" />
            </div>

            <PrimaryButton :disabled="form.processing">
                {{ t('common.save') }}
            </PrimaryButton>
        </form>
    </AdminLayout>
</template>
