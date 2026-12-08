<script setup>
import { Link } from '@inertiajs/vue3';

const emit = defineEmits(['navigate']);

defineProps({
    href: String,
    active: Boolean,
    badge: {
        type: [Number, String],
        default: null,
    },
    collapsed: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: '',
    },
});
</script>

<template>
    <Link
        :href="href"
        :title="collapsed && title ? title : undefined"
        class="group relative flex items-center gap-2.5 rounded-xl px-3 py-1.5 text-[13.5px] font-medium transition-colors duration-150"
        :class="[
            active
                ? 'bg-[#2f6bff] text-white shadow-sm shadow-blue-500/25'
                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
            collapsed ? 'justify-center md:justify-center md:px-2' : '',
        ]"
        @click="emit('navigate')"
    >
        <span
            v-if="$slots.icon"
            class="inline-flex h-5 w-5 shrink-0 items-center justify-center"
            aria-hidden="true"
        >
            <slot name="icon" />
        </span>
        <span :class="['truncate', collapsed ? 'md:sr-only' : '']">
            <slot />
        </span>
        <span
            v-if="badge && Number(badge) > 0"
            class="inline-flex min-h-[18px] min-w-[18px] shrink-0 items-center justify-center rounded-full bg-[#ff3b30] px-1 text-[10px] font-bold leading-none text-white"
            :class="collapsed ? 'absolute -right-0.5 -top-0.5 md:relative md:right-auto md:top-auto md:ml-0' : 'ml-auto'"
        >
            {{ Number(badge) > 99 ? '99+' : badge }}
        </span>
    </Link>
</template>
