<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();

defineProps({
    showName: {
        type: Boolean,
        default: true,
    },
    showDomain: {
        type: Boolean,
        default: true,
    },
    domain: {
        type: String,
        default: 'crm.erlanpro.kg',
    },
    name: {
        type: String,
        default: 'ErlanPro',
    },
    iconClass: {
        type: String,
        default: 'h-10 w-10',
    },
    light: {
        type: Boolean,
        default: false,
    },
});

const logoUrl = computed(
    () => page.props.branding?.logoUrl ?? '/images/logo.jpeg',
);
</script>

<template>
    <span class="inline-flex min-w-0 items-center gap-3">
        <img
            :src="logoUrl"
            :alt="name"
            class="shrink-0 rounded-xl object-cover"
            :class="iconClass"
        />
        <span v-if="showName || showDomain" class="min-w-0 truncate leading-tight">
            <span
                v-if="showName"
                class="block text-base font-semibold tracking-tight"
                :class="light ? 'text-white' : 'text-slate-900'"
            >
                {{ name }}
            </span>
            <span
                v-if="showDomain"
                class="block text-xs font-medium"
                :class="light ? 'text-slate-400' : 'text-slate-500'"
            >
                {{ domain }}
            </span>
        </span>
    </span>
</template>
