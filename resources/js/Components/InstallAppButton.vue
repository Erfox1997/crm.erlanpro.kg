<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
const promptEvent = ref(null);

function onBeforeInstall(event) {
    if (window.Capacitor?.isNativePlatform?.()) {
        return;
    }
    if (window.matchMedia('(display-mode: standalone)').matches) {
        return;
    }
    event.preventDefault();
    promptEvent.value = event;
}

function onInstalled() {
    promptEvent.value = null;
}

onMounted(() => {
    window.addEventListener('beforeinstallprompt', onBeforeInstall);
    window.addEventListener('appinstalled', onInstalled);
});

onUnmounted(() => {
    window.removeEventListener('beforeinstallprompt', onBeforeInstall);
    window.removeEventListener('appinstalled', onInstalled);
});

async function install() {
    const event = promptEvent.value;
    if (!event) {
        return;
    }
    event.prompt();
    await event.userChoice;
    promptEvent.value = null;
}
</script>

<template>
    <button
        v-if="promptEvent"
        type="button"
        class="inline-flex h-9 items-center gap-2 rounded-full bg-[#0195FE] px-3 text-sm font-semibold text-white hover:bg-[#0178d4]"
        @click="install"
    >
        <img src="/images/pwa-192.png" alt="" class="h-5 w-5 rounded-md" />
        <span>{{ t('nav.installApp') }}</span>
    </button>
</template>
