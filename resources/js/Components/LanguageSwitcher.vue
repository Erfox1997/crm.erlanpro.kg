<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { setLocale, SUPPORTED_LOCALES } from '@/i18n';

const props = defineProps({
    variant: {
        type: String,
        default: 'dark',
    },
});

const { locale } = useI18n();

const buttonClass = computed(() => {
    if (props.variant === 'light') {
        return {
            base: 'rounded px-1.5 py-0.5 text-xs font-semibold transition',
            active: 'bg-indigo-600 text-white',
            idle: 'text-slate-500 hover:text-slate-800',
        };
    }

    if (props.variant === 'public') {
        return {
            base: 'rounded-md px-2 py-1 text-xs font-semibold transition',
            active: 'bg-indigo-600 text-white',
            idle: 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
        };
    }

    if (props.variant === 'plain') {
        return {
            base: 'text-xs font-medium uppercase tracking-wide transition',
            active: 'text-slate-950',
            idle: 'text-slate-400 hover:text-slate-700',
        };
    }

    if (props.variant === 'onInk') {
        return {
            base: 'text-xs font-medium uppercase tracking-[0.08em] transition',
            active: 'text-[#f4f0e6]',
            idle: 'text-[#8eabc0] hover:text-white',
        };
    }

    if (props.variant === 'pill') {
        return {
            base: 'text-xs font-semibold uppercase tracking-wide transition',
            active: 'text-[#2f6bff]',
            idle: 'text-slate-400 hover:text-slate-700',
        };
    }

    return {
        base: 'rounded px-1.5 py-0.5 text-xs font-semibold uppercase tracking-wide transition',
        active: 'bg-white/15 text-white',
        idle: 'text-slate-400 hover:text-white',
    };
});

function switchTo(code) {
    setLocale(code);
}
</script>

<template>
    <div
        class="inline-flex items-center"
        :class="
            variant === 'plain' || variant === 'onInk'
                ? 'gap-2'
                : variant === 'pill'
                  ? 'gap-1.5 rounded-full border border-slate-200 bg-white px-2.5 py-1.5 shadow-sm'
                : [
                      'gap-0.5 rounded-lg border p-0.5',
                      variant === 'light' || variant === 'public'
                          ? 'border-slate-200 bg-slate-100'
                          : 'border-white/10 bg-black/20',
                  ]
        "
        role="group"
        :aria-label="$t('common.language')"
    >
        <template v-for="(code, index) in SUPPORTED_LOCALES" :key="code">
            <span
                v-if="(variant === 'plain' || variant === 'onInk' || variant === 'pill') && index > 0"
                :class="variant === 'onInk' ? 'text-white/30' : 'text-slate-300'"
                aria-hidden="true"
            >/</span>
            <button
                type="button"
                :class="[
                    buttonClass.base,
                    locale === code ? buttonClass.active : buttonClass.idle,
                ]"
                :aria-pressed="locale === code"
                @click="switchTo(code)"
            >
                {{ code.toUpperCase() }}
            </button>
        </template>
    </div>
</template>
