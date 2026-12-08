<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PublicSiteHeader from '@/Components/PublicSiteHeader.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

defineProps({
    release: {
        type: Object,
        required: true,
    },
});

const { t } = useI18n();
const page = usePage();
const authed = computed(() => Boolean(page.props.auth?.user));
</script>

<template>
    <Head :title="t('mobileApp.title')" />

    <component
        :is="authed ? AuthenticatedLayout : 'div'"
        :class="authed ? undefined : 'min-h-svh bg-[#f3f6fb]'"
    >
        <PublicSiteHeader v-if="!authed" variant="landing" />

        <div :class="authed ? 'px-4 py-5 sm:px-6 lg:px-8' : 'mx-auto max-w-lg px-4 py-10'">
            <h1 class="text-[26px] font-bold tracking-tight text-slate-900">
                {{ t('mobileApp.title') }}
            </h1>

            <div class="mt-5 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-900/5" :class="authed ? 'max-w-lg' : ''">
                <div class="flex items-center gap-4">
                    <img
                        src="/images/app-icon.png"
                        alt=""
                        class="h-16 w-16 rounded-2xl"
                    />
                    <div>
                        <p class="text-base font-semibold text-slate-900">ErlanPro Messenger</p>
                        <p v-if="release.available" class="mt-1 text-sm text-slate-500">
                            {{ t('mobileApp.version', { version: release.version_name }) }}
                        </p>
                        <p v-else class="mt-1 text-sm text-slate-500">
                            {{ t('mobileApp.unpublished') }}
                        </p>
                    </div>
                </div>

                <a
                    v-if="release.available"
                    :href="release.download_url"
                    class="mt-6 inline-flex rounded-full bg-[#2f6bff] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#2457d6]"
                >
                    {{ t('mobileApp.download') }}
                </a>
            </div>
        </div>
    </component>
</template>
