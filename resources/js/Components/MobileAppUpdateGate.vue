<script setup>
import { usePage } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const page = usePage();
const { t } = useI18n();
const blocked = ref(false);

onMounted(async () => {
    const release = page.props.mobileApp;
    const capacitor = window.Capacitor;
    if (!release?.available || !capacitor?.isNativePlatform?.()) {
        return;
    }

    const app = capacitor.Plugins?.App;
    if (!app?.getInfo) {
        return;
    }

    try {
        const info = await app.getInfo();
        const build = Number.parseInt(String(info?.build ?? '0'), 10) || 0;
        if (build < Number(release.version_code)) {
            blocked.value = true;
        }
    } catch {
        blocked.value = false;
    }
});
</script>

<template>
    <div
        v-if="blocked && page.props.mobileApp?.available"
        class="fixed inset-0 z-[80] flex items-center justify-center bg-[#f3f6fb] px-6"
    >
        <div class="w-full max-w-sm rounded-2xl bg-white p-6 text-center shadow-sm ring-1 ring-slate-900/5">
            <img
                src="/images/app-icon.png"
                alt=""
                class="mx-auto h-16 w-16 rounded-2xl"
            />
            <h2 class="mt-4 text-lg font-bold text-slate-900">
                {{ t('mobileApp.updateTitle') }}
            </h2>
            <p class="mt-2 text-sm text-slate-600">
                {{ t('mobileApp.updateBody', { version: page.props.mobileApp.version_name }) }}
            </p>
            <a
                :href="page.props.mobileApp.download_url"
                class="mt-5 inline-flex rounded-full bg-[#2f6bff] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#2457d6]"
            >
                {{ t('mobileApp.download') }}
            </a>
        </div>
    </div>
</template>
