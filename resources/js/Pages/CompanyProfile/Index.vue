<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = defineProps({
    knowledge: {
        type: Object,
        default: () => ({}),
    },
    companyName: {
        type: String,
        default: '',
    },
    pageTitle: {
        type: String,
        default: '',
    },
});

const form = useForm({
    about: props.knowledge.about || '',
    products: props.knowledge.products || '',
    promotions: props.knowledge.promotions || '',
    services: props.knowledge.services || '',
    notes: props.knowledge.notes || '',
});

const sections = computed(() => [
    { key: 'about', title: t('companyProfile.about'), hint: t('companyProfile.aboutHint'), placeholder: t('companyProfile.aboutPh') },
    { key: 'products', title: t('companyProfile.products'), hint: t('companyProfile.productsHint'), placeholder: t('companyProfile.productsPh') },
    { key: 'promotions', title: t('companyProfile.promotions'), hint: t('companyProfile.promotionsHint'), placeholder: t('companyProfile.promotionsPh') },
    { key: 'services', title: t('companyProfile.services'), hint: t('companyProfile.servicesHint'), placeholder: t('companyProfile.servicesPh') },
    { key: 'notes', title: t('companyProfile.notes'), hint: t('companyProfile.notesHint'), placeholder: t('companyProfile.notesPh') },
]);

function submit() {
    form.put(route('company-profile.update'), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="pageTitle || t('companyProfile.title')" />

    <AuthenticatedLayout>
        <div class="px-4 py-6 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-4xl">
                <div
                    v-if="$page.props.flash?.success"
                    class="mb-5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
                >
                    {{ $page.props.flash.success }}
                </div>

                <div class="mb-6">
                    <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-400">{{ companyName }}</p>
                    <h1 class="mt-1 text-[26px] font-bold tracking-tight text-slate-900">{{ t('companyProfile.title') }}</h1>
                    <p class="mt-2 max-w-2xl text-sm leading-relaxed text-slate-500">{{ t('companyProfile.subtitle') }}</p>
                </div>

                <form class="space-y-4" @submit.prevent="submit">
                    <section
                        v-for="section in sections"
                        :key="section.key"
                        class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6"
                    >
                        <InputLabel :for="`company-${section.key}`" :value="section.title" />
                        <p class="mt-1 text-sm text-slate-500">{{ section.hint }}</p>
                        <textarea
                            :id="`company-${section.key}`"
                            v-model="form[section.key]"
                            rows="5"
                            class="mt-3 block w-full rounded-xl border-slate-300 text-sm leading-relaxed shadow-sm focus:border-[#2f6bff] focus:ring-[#2f6bff]"
                            :placeholder="section.placeholder"
                        />
                        <InputError class="mt-2" :message="form.errors[section.key]" />
                    </section>

                    <div class="flex justify-end">
                        <PrimaryButton :disabled="form.processing">
                            {{ form.processing ? t('common.saving') : t('common.save') }}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
