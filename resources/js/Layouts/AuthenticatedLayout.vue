<script setup>
import BrandLogo from '@/Components/BrandLogo.vue';
import InstallAppButton from '@/Components/InstallAppButton.vue';
import WebPushButton from '@/Components/WebPushButton.vue';
import MobileAppUpdateGate from '@/Components/MobileAppUpdateGate.vue';
import CrmNavIcon from '@/Components/CrmNavIcon.vue';
import CrmSidebarLink from '@/Components/CrmSidebarLink.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import LanguageSwitcher from '@/Components/LanguageSwitcher.vue';
import { bindNativeAppBadgeLifecycle, syncAppBadge } from '@/utils/syncAppBadge';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    fullHeight: {
        type: Boolean,
        default: false,
    },
});

const { t } = useI18n();
const page = usePage();
const branding = page.props.branding ?? {};
const subscription = computed(() => page.props.subscription ?? null);
const pagePermissions = computed(() => page.props.pagePermissions ?? []);
const telegramMiniApp = computed(() => Boolean(page.props.telegramMiniApp));

function canAccessPage(key) {
    const user = page.props.auth?.user;
    if (user?.company_role === 'owner' || user?.is_platform_admin) {
        return true;
    }

    const permissions = pagePermissions.value;
    if (!Array.isArray(permissions) || permissions.length === 0) {
        return false;
    }

    return permissions.includes(key);
}

const subscriptionLine = computed(() => {
    if (!subscription.value?.tariff_name) {
        return '';
    }

    if (!subscription.value.ends_at) {
        return subscription.value.tariff_name;
    }

    if (subscription.value.is_expired) {
        return `${subscription.value.tariff_name} ${t('nav.subscriptionExpired', { date: subscription.value.ends_at })}`;
    }

    return `${subscription.value.tariff_name} ${t('nav.subscriptionUntil', { date: subscription.value.ends_at })}`;
});

const subscriptionTextClass = computed(() => {
    if (!subscription.value) {
        return 'text-slate-600';
    }

    if (subscription.value.is_expired) {
        return 'text-red-700';
    }

    if (subscription.value.expires_soon) {
        return 'text-amber-800';
    }

    return 'text-slate-600';
});

const NAV_MODE_KEY = 'crm-sidebar-mode';

const preferredNavMode = ref('expanded');
const navMode = ref('expanded');
const mobileDrawerOpen = ref(false);

function isMessengerChat() {
    return String(page.component || '') === 'Messenger/Index';
}

let applyingPageNav = false;

function syncNavForPage() {
    applyingPageNav = true;
    if (isMessengerChat()) {
        navMode.value = 'collapsed';
        mobileDrawerOpen.value = false;
    } else {
        navMode.value = preferredNavMode.value;
    }
    applyingPageNav = false;
}

if (isMessengerChat()) {
    navMode.value = 'collapsed';
}
const clearingChats = ref(false);
const canClearChats = computed(() => {
    const user = page.props.auth?.user;

    return user?.company_role === 'owner' || Boolean(user?.is_platform_admin);
});

onMounted(() => {
    const stored = localStorage.getItem(NAV_MODE_KEY);
    if (['expanded', 'collapsed', 'hidden'].includes(stored)) {
        preferredNavMode.value = stored;
    }

    syncNavForPage();
});

watch(() => page.component, () => {
    syncNavForPage();
});

watch(navMode, (value) => {
    if (applyingPageNav || (isMessengerChat() && value === 'collapsed')) {
        return;
    }

    preferredNavMode.value = value;
    localStorage.setItem(NAV_MODE_KEY, value);
}, { flush: 'sync' });

const messengerUnreadTotal = computed(() => Number(page.props.messengerUnread) || 0);
const commentsUnreadTotal = computed(() => Number(page.props.commentsUnread) || 0);
const tasksOpenTotal = computed(() => Number(page.props.tasksOpen) || 0);

const supportUrl = computed(() => {
    const username = String(page.props.publicTelegram?.supportUsername || 'ErlanProtask_bot').replace(/^@/, '');

    return `https://t.me/${username}`;
});

const navGroups = computed(() => {
    const groups = [
        {
            label: '',
            items: [
                {
                    page: 'dashboard',
                    label: t('nav.dashboard'),
                    href: route('dashboard'),
                    active: !!route().current('dashboard'),
                    icon: 'home',
                },
                {
                    page: 'messenger',
                    label: t('nav.messenger'),
                    href: route('messenger.index'),
                    active: !!route().current('messenger.*') && !route().current('messenger.quick-replies.*'),
                    icon: 'chat',
                    badge: messengerUnreadTotal.value,
                },
                {
                    page: 'managers-report',
                    label: t('nav.managersReport'),
                    href: route('shop-sales.report'),
                    active: !!route().current('shop-sales.report'),
                    icon: 'chart',
                },
            ],
        },
        {
            label: t('nav.sectionClients'),
            items: [
                {
                    page: 'funnels',
                    label: t('nav.funnels'),
                    href: route('funnels.index'),
                    active: !!(route().current('funnels.*') || route().current('deals.*')),
                    icon: 'funnel',
                },
                {
                    page: 'proposals',
                    label: t('nav.proposals'),
                    href: route('proposals.index'),
                    active: !!route().current('proposals.*'),
                    icon: 'doc',
                },
                {
                    page: 'client-fields',
                    label: t('nav.clientFields'),
                    href: route('client-fields.index'),
                    active: !!route().current('client-fields.*'),
                    icon: 'user',
                },
                {
                    page: 'client-sources',
                    label: t('nav.clientSources'),
                    href: route('client-sources.index'),
                    active: !!route().current('client-sources.*'),
                    icon: 'chart',
                },
            ],
        },
        {
            label: t('nav.sectionComms'),
            items: [
                {
                    page: 'broadcasts',
                    label: t('nav.broadcasts'),
                    href: route('broadcasts.index'),
                    active: !!route().current('broadcasts.*'),
                    icon: 'send',
                },
                {
                    page: 'quick-replies',
                    label: t('nav.quickReplies'),
                    href: route('messenger.quick-replies.index'),
                    active: !!route().current('messenger.quick-replies.*'),
                    icon: 'spark',
                },
                {
                    page: 'comments',
                    label: t('nav.comments'),
                    href: route('comments.index'),
                    active: !!route().current('comments.*'),
                    icon: 'comment',
                    badge: commentsUnreadTotal.value,
                },
                {
                    page: 'tasks',
                    label: t('nav.tasks'),
                    href: route('tasks.index'),
                    active: !!route().current('tasks.*'),
                    icon: 'check',
                    badge: tasksOpenTotal.value,
                },
            ],
        },
        {
            label: t('nav.sectionManage'),
            items: [
                {
                    page: 'expenses',
                    label: t('nav.expenses'),
                    href: route('expenses.index'),
                    active: !!route().current('expenses.*'),
                    icon: 'wallet',
                },
                {
                    page: 'shop-sales',
                    label: t('nav.shopSales'),
                    href: route('shop-sales.index'),
                    active: !!route().current('shop-sales.index'),
                    icon: 'cart',
                },
                {
                    page: 'company-profile',
                    label: t('nav.companyProfile'),
                    href: route('company-profile.index'),
                    active: !!route().current('company-profile.*'),
                    icon: 'building',
                },
                {
                    page: 'integrations',
                    label: t('nav.integrations'),
                    href: route('integrations.index'),
                    active: !!route().current('integrations.*'),
                    icon: 'link',
                },
                {
                    page: 'employees',
                    label: t('nav.employees'),
                    href: route('employees.index'),
                    active: !!route().current('employees.*'),
                    icon: 'users',
                },
                {
                    page: 'positions',
                    label: t('nav.positions'),
                    href: route('positions.index'),
                    active: !!route().current('positions.*'),
                    icon: 'briefcase',
                },
                {
                    page: 'chat-distribution',
                    label: t('nav.chatDistribution'),
                    href: route('chat-distribution.index'),
                    active: !!route().current('chat-distribution.*'),
                    icon: 'arrows',
                },
                {
                    page: 'tariffs',
                    label: t('nav.tariffs'),
                    href: route('tariffs.index'),
                    active: !!route().current('tariffs.*'),
                    icon: 'card',
                },
                {
                    page: 'mobile-app',
                    label: t('nav.mobileApp'),
                    href: route('mobile-app.index'),
                    active: !!route().current('mobile-app.index'),
                    icon: 'device',
                },
            ],
        },
    ];

    return groups
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => canAccessPage(item.page)),
        }))
        .filter((group) => group.items.length > 0);
});

watch(messengerUnreadTotal, (count) => {
    syncAppBadge(count);
}, { immediate: true });

let unbindNativeBadge = null;
onMounted(() => {
    unbindNativeBadge = bindNativeAppBadgeLifecycle(() => messengerUnreadTotal.value);
});
onUnmounted(() => {
    unbindNativeBadge?.();
});

const collapseLabels = computed(
    () => navMode.value === 'collapsed',
);

function toggleCollapse() {
    navMode.value = navMode.value === 'collapsed' ? 'expanded' : 'collapsed';
}

function hideSidebar() {
    navMode.value = 'hidden';
}

function showSidebar() {
    navMode.value = 'expanded';
}

function closeMobileDrawer() {
    mobileDrawerOpen.value = false;
}

function toggleMobileDrawer() {
    mobileDrawerOpen.value = !mobileDrawerOpen.value;
}

function onTopMenu() {
    if (window.matchMedia('(min-width: 768px)').matches) {
        if (navMode.value === 'hidden') {
            showSidebar();
            return;
        }

        toggleCollapse();
        return;
    }

    toggleMobileDrawer();
}

function clearAllChats() {
    if (!confirm(t('nav.clearChatsConfirm'))) {
        return;
    }

    if (!confirm(t('nav.clearChatsFinalConfirm'))) {
        return;
    }

    clearingChats.value = true;
    router.delete(route('messenger.clear'), {
        onSuccess: closeMobileDrawer,
        onFinish: () => {
            clearingChats.value = false;
        },
    });
}

const userInitials = computed(() => {
    const name = page.props.auth.user?.name ?? '';

    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
});

function resetPageScroll() {
    window.scrollTo(0, 0);
    document.documentElement.scrollTop = 0;
    document.body.scrollTop = 0;
}

function syncDocumentScrollLock(locked) {
    document.documentElement.style.overflow = locked ? 'hidden' : '';
    document.body.style.overflow = locked ? 'hidden' : '';
}

watch(
    () => props.fullHeight,
    (locked) => {
        syncDocumentScrollLock(locked);

        if (!locked) {
            resetPageScroll();
        }
    },
    { immediate: true },
);

let removeNavigateListener = null;

onMounted(() => {
    removeNavigateListener = router.on('navigate', () => {
        resetPageScroll();
    });
});

onUnmounted(() => {
    removeNavigateListener?.();
    syncDocumentScrollLock(false);
});
</script>

<template>
    <div
        class="flex flex-col bg-[#f3f6fb] font-landing antialiased md:flex-row"
        :class="fullHeight
            ? (telegramMiniApp ? 'h-full min-h-0 overflow-hidden' : 'h-svh overflow-hidden')
            : 'min-h-svh'"
    >
        <MobileAppUpdateGate />
        <!-- Мобильная подложка -->
        <div
            v-show="mobileDrawerOpen && !telegramMiniApp"
            class="fixed inset-0 z-40 bg-slate-900/50 md:hidden"
            aria-hidden="true"
            @click="closeMobileDrawer"
        />

        <!-- Кнопка вернуть меню (десктоп, полностью скрыто) -->
        <button
            v-if="navMode === 'hidden' && !telegramMiniApp"
            type="button"
            class="fixed left-0 top-1/2 z-30 hidden -translate-y-1/2 rounded-r-xl border border-slate-200 border-l-0 bg-white px-1.5 py-8 text-slate-500 shadow-md hover:text-[#2f6bff] md:block"
            :title="t('nav.showMenu')"
            @click="showSidebar"
        >
            <svg
                class="h-5 w-5"
                xmlns="http://www.w3.org/2000/svg"
                fill="none"
                viewBox="0 0 24 24"
                stroke-width="1.5"
                stroke="currentColor"
            >
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    d="M8.25 4.5l7.5 7.5-7.5 7.5"
                />
            </svg>
        </button>

        <aside
            v-if="!telegramMiniApp"
            :class="[
                'shrink-0 flex-col overflow-hidden border-slate-200 bg-white text-slate-700',
                mobileDrawerOpen
                    ? 'fixed inset-y-0 left-0 z-50 flex h-full w-[min(16.5rem,calc(100vw-3rem))] max-w-[16.5rem] translate-x-0 border-e shadow-xl'
                    : 'max-md:hidden',
                'md:sticky md:top-0 md:z-0 md:flex md:h-svh md:max-h-svh md:w-[15.5rem] md:max-w-none md:translate-x-0 md:border-e md:shadow-none',
                navMode === 'hidden' ? 'md:hidden' : '',
                navMode === 'collapsed' ? 'md:w-[4.5rem] md:min-w-[4.5rem]' : 'md:w-[15.5rem]',
            ]"
        >
            <div
                class="flex items-center gap-2 px-3 pb-1 pt-4"
                :class="collapseLabels ? 'md:justify-center md:px-2' : 'justify-between'"
            >
                <Link
                    :href="route('dashboard')"
                    class="flex min-w-0 items-center gap-2"
                    @click="closeMobileDrawer"
                >
                    <BrandLogo
                        :show-name="!collapseLabels"
                        :show-domain="!collapseLabels"
                        :name="branding.name ?? 'ErlanPro'"
                        :domain="t('nav.crmSystem')"
                        icon-class="h-9 w-9 rounded-xl"
                    />
                </Link>
                <div class="flex shrink-0 items-center gap-1">
                    <button
                        type="button"
                        class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 md:hidden"
                        :aria-label="t('nav.closeMenu')"
                        @click="closeMobileDrawer"
                    >
                        <svg
                            class="h-6 w-6"
                            xmlns="http://www.w3.org/2000/svg"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="1.5"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M6 18L18 6M6 6l12 12"
                            />
                        </svg>
                    </button>
                </div>
            </div>

            <nav class="relative flex flex-1 flex-col gap-0.5 overflow-y-auto px-3 py-2">
                <template v-for="(group, groupIndex) in navGroups" :key="group.label || groupIndex">
                    <p
                        v-if="group.label && !collapseLabels"
                        class="mb-1 mt-3 px-3 text-[11px] font-semibold text-slate-400"
                    >
                        {{ group.label }}
                    </p>
                    <CrmSidebarLink
                        v-for="item in group.items"
                        :key="item.href"
                        :href="item.href"
                        :title="item.label"
                        :active="item.active"
                        :badge="item.badge || null"
                        :collapsed="collapseLabels"
                        @navigate="closeMobileDrawer"
                    >
                        <template #icon>
                            <CrmNavIcon :name="item.icon" />
                        </template>
                        {{ item.label }}
                    </CrmSidebarLink>
                </template>

                <div class="mt-auto pt-4">
                    <CrmSidebarLink
                        :href="route('profile.edit')"
                        :title="t('nav.settings')"
                        :active="!!route().current('profile.*')"
                        :collapsed="collapseLabels"
                        @navigate="closeMobileDrawer"
                    >
                        <template #icon>
                            <CrmNavIcon name="settings" />
                        </template>
                        {{ t('nav.settings') }}
                    </CrmSidebarLink>
                </div>
            </nav>

            <div
                class="relative mt-auto shrink-0 border-t border-slate-100 p-3"
                :class="collapseLabels ? 'md:px-2' : ''"
            >
                <div
                    v-if="page.props.company"
                    class="mb-2 flex items-center gap-2.5 rounded-xl bg-slate-50 px-3 py-2.5"
                    :class="collapseLabels ? 'md:justify-center md:px-2' : ''"
                >
                    <img
                        v-if="page.props.company.logo_url"
                        :src="page.props.company.logo_url"
                        alt=""
                        class="h-8 w-8 shrink-0 rounded-lg bg-white object-contain"
                    >
                    <div v-show="!collapseLabels" class="min-w-0">
                        <p class="truncate text-sm font-semibold text-slate-800">
                            {{ page.props.company.name }}
                        </p>
                        <p
                            v-if="subscriptionLine"
                            class="mt-0.5 truncate text-xs"
                            :class="subscriptionTextClass"
                        >
                            {{ subscriptionLine }}
                        </p>
                        <p
                            v-else-if="page.props.company?.tariff"
                            class="mt-0.5 text-xs text-slate-500"
                        >
                            {{ page.props.company.tariff.name }}
                        </p>
                    </div>
                </div>
                <InstallAppButton class="mb-2" :collapsed="collapseLabels" />
                <WebPushButton class="mb-2" :collapsed="collapseLabels" />
                <button
                    v-if="canClearChats"
                    type="button"
                    class="group mb-3 flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left text-sm text-rose-600 transition hover:bg-rose-50 disabled:cursor-wait disabled:opacity-60"
                    :class="collapseLabels ? 'md:justify-center md:px-2' : ''"
                    :title="t('nav.clearChats')"
                    :disabled="clearingChats"
                    @click="clearAllChats"
                >
                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke-width="1.5"
                        stroke="currentColor"
                        class="h-5 w-5 shrink-0"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673A2.25 2.25 0 0115.916 21H8.084a2.25 2.25 0 01-2.244-1.327L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"
                        />
                    </svg>
                    <span :class="collapseLabels ? 'md:sr-only' : ''">
                        {{ clearingChats ? t('nav.clearingChats') : t('nav.clearChats') }}
                    </span>
                </button>

            </div>
        </aside>

        <div
            class="flex min-h-0 min-w-0 w-full flex-1 flex-col"
            :class="fullHeight ? 'overflow-hidden' : ''"
        >
            <header
                v-if="!telegramMiniApp"
                class="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-slate-200/80 bg-white px-3 sm:px-5"
            >
                <button
                    type="button"
                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                    :aria-label="t('nav.openMenu')"
                    @click="onTopMenu"
                >
                    <svg
                        class="h-5 w-5"
                        xmlns="http://www.w3.org/2000/svg"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke-width="1.8"
                        stroke="currentColor"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"
                        />
                    </svg>
                </button>

                <div class="ml-auto flex items-center gap-1.5">
                    <Link
                        v-if="canAccessPage('messenger')"
                        :href="route('messenger.index')"
                        class="relative inline-flex h-9 w-9 items-center justify-center rounded-full text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                        :title="t('nav.notifications')"
                    >
                        <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                        </svg>
                        <span
                            v-if="messengerUnreadTotal > 0"
                            class="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-[#ff3b30] ring-2 ring-white"
                        />
                    </Link>
                    <a
                        :href="supportUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-full text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                        :title="t('nav.help')"
                    >
                        <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9 5.25h.008v.008H12v-.008z" />
                        </svg>
                    </a>

                <Dropdown align="right" width="48">
                    <template #trigger>
                        <span class="inline-flex rounded-full">
                            <button
                                type="button"
                                class="inline-flex items-center gap-2 rounded-full py-1 pl-1 pr-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                            >
                                <img
                                    v-if="page.props.company?.logo_url"
                                    :src="page.props.company.logo_url"
                                    alt=""
                                    class="h-8 w-8 shrink-0 rounded-full bg-white object-contain ring-1 ring-slate-200"
                                >
                                <span
                                    v-else
                                    class="flex h-8 w-8 items-center justify-center rounded-full bg-[#2f6bff] text-xs font-bold text-white"
                                >
                                    {{ userInitials || 'U' }}
                                </span>
                                <span class="hidden max-w-[10rem] truncate sm:inline">
                                    {{ $page.props.auth.user?.name }}
                                </span>
                                <svg
                                    class="h-4 w-4 text-slate-400"
                                    xmlns="http://www.w3.org/2000/svg"
                                    viewBox="0 0 20 20"
                                    fill="currentColor"
                                >
                                    <path
                                        fill-rule="evenodd"
                                        d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                        clip-rule="evenodd"
                                    />
                                </svg>
                            </button>
                        </span>
                    </template>
                    <template #content>
                        <div class="border-b border-slate-100 px-4 py-2">
                            <LanguageSwitcher variant="light" />
                        </div>
                        <DropdownLink :href="route('profile.edit')">
                            {{ t('nav.profile') }}
                        </DropdownLink>
                        <DropdownLink
                            :href="route('logout')"
                            method="post"
                            as="button"
                        >
                            {{ t('nav.logout') }}
                        </DropdownLink>
                    </template>
                </Dropdown>
                </div>
            </header>

            <div
                v-if="page.props.flash?.success && !String(page.component || '').startsWith('Messenger/')"
                class="border-b border-green-100 bg-green-50 px-4 py-3 text-sm text-green-800"
            >
                {{ page.props.flash.success }}
            </div>

            <header
                v-if="$slots.header"
                class="shrink-0"
            >
                <div class="mx-auto max-w-7xl px-4 py-4 sm:px-6 sm:py-5 lg:px-8">
                    <slot name="header" />
                </div>
            </header>

            <main
                :class="fullHeight
                    ? 'flex min-h-0 flex-1 flex-col overflow-hidden'
                    : 'flex-1 pb-6 sm:pb-8'"
            >
                <slot />
            </main>
        </div>
    </div>
</template>
