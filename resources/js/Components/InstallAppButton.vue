<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

defineProps({
    collapsed: {
        type: Boolean,
        default: false,
    },
});

const { t } = useI18n();
const promptEvent = ref(null);
const visible = ref(false);
const hintOpen = ref(false);

function hiddenByContext() {
    if (window.Capacitor?.isNativePlatform?.()) {
        return true;
    }

    return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
}

function rememberPrompt(event) {
    if (!event || hiddenByContext()) {
        return;
    }

    event.preventDefault?.();
    promptEvent.value = event;
    visible.value = true;
}

function onReady() {
    rememberPrompt(window.__crmInstallPrompt);
}

function onInstalled() {
    promptEvent.value = null;
    window.__crmInstallPrompt = null;
    visible.value = false;
    hintOpen.value = false;
}

onMounted(() => {
    if (hiddenByContext()) {
        return;
    }

    visible.value = true;
    rememberPrompt(window.__crmInstallPrompt);
    window.addEventListener('crm-install-ready', onReady);
    window.addEventListener('appinstalled', onInstalled);
});

onUnmounted(() => {
    window.removeEventListener('crm-install-ready', onReady);
    window.removeEventListener('appinstalled', onInstalled);
});

async function install() {
    const event = promptEvent.value || window.__crmInstallPrompt;
    if (!event) {
        hintOpen.value = !hintOpen.value;
        return;
    }

    hintOpen.value = false;
    event.prompt();
    const choice = await event.userChoice;
    promptEvent.value = null;
    window.__crmInstallPrompt = null;
    if (choice?.outcome === 'accepted') {
        visible.value = false;
    }
}
</script>

<template>
    <div v-if="visible" class="relative">
        <button
            type="button"
            class="group flex w-full items-center gap-2.5 rounded-xl px-3 py-1.5 text-left text-[13.5px] font-medium text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900"
            :class="collapsed ? 'md:justify-center md:px-2' : ''"
            :title="collapsed ? t('nav.installApp') : undefined"
            @click="install"
        >
            <img src="/images/pwa-192.png" alt="" class="h-5 w-5 shrink-0 rounded-md" />
            <span :class="collapsed ? 'md:sr-only' : ''">{{ t('nav.installApp') }}</span>
        </button>

        <div
            v-if="hintOpen"
            class="absolute bottom-full z-30 mb-2 rounded-xl bg-white p-3 text-xs leading-5 text-slate-600 shadow-lg ring-1 ring-slate-900/10"
            :class="collapsed ? 'left-full ml-2 w-64' : 'left-0 w-full'"
        >
            {{ t('nav.installAppHint') }}
        </div>
    </div>
</template>
