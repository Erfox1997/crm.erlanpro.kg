<script setup>
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { canUseWebPush, currentWebPushState, enableInstalledWebPush, syncInstalledWebPush } from '@/webPush';

defineProps({
    collapsed: {
        type: Boolean,
        default: false,
    },
});

const { t } = useI18n();
const visible = ref(false);
const busy = ref(false);
const state = ref('default');

onMounted(async () => {
    if (!canUseWebPush()) {
        return;
    }

    state.value = await currentWebPushState();
    if (state.value === 'granted') {
        try {
            await syncInstalledWebPush();
        } catch (error) {
            console.error(error);
        }
        return;
    }

    visible.value = state.value !== 'unsupported';
});

async function enable() {
    if (busy.value) {
        return;
    }

    busy.value = true;
    try {
        state.value = await enableInstalledWebPush();
        if (state.value === 'granted') {
            visible.value = false;
        }
    } catch (error) {
        console.error(error);
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <button
        v-if="visible"
        type="button"
        class="group flex w-full items-center gap-2.5 rounded-xl px-3 py-1.5 text-left text-[13.5px] font-medium text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900 disabled:opacity-60"
        :class="collapsed ? 'md:justify-center md:px-2' : ''"
        :title="collapsed ? t('nav.enableNotifications') : undefined"
        :disabled="busy"
        @click="enable"
    >
        <span class="flex h-5 w-5 items-center justify-center rounded-md bg-slate-100 text-[11px] font-bold text-slate-700">!</span>
        <span :class="collapsed ? 'md:sr-only' : ''">
            {{ state === 'denied' ? t('nav.notificationsBlocked') : t('nav.enableNotifications') }}
        </span>
    </button>
</template>
