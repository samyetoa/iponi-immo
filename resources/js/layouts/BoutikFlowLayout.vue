<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import {
    computed,
    defineAsyncComponent,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
    watchEffect,
} from 'vue';
import AddShopModal from '@/components/boutikflow/AddShopModal.vue';
import PaymentDrawer from '@/components/boutikflow/PaymentDrawer.vue';
import ReceiptModal from '@/components/boutikflow/ReceiptModal.vue';
import RentShopDrawer from '@/components/boutikflow/RentShopDrawer.vue';
import {
    hydrateCatalog,
    type CatalogProps,
} from '@/components/boutikflow/hydrateCatalog';
import {
    hydrateAutomation,
    type AutomationProps,
} from '@/components/boutikflow/automation';
import { urlFor } from '@/components/boutikflow/routing';
import ShopDrawer from '@/components/boutikflow/ShopDrawer.vue';
import SideBar from '@/components/boutikflow/SideBar.vue';
import { sidebarFolded } from '@/components/boutikflow/sidebarState';
import ToastStack from '@/components/boutikflow/ToastStack.vue';
import TopNavBar from '@/components/boutikflow/TopNavBar.vue';
import type {
    ManagerTab,
    TenantTab,
    UserRole,
} from '@/components/boutikflow/types';
import { useBoutikFlowStore } from '@/components/boutikflow/useBoutikFlowStore';

// The phone screens are a large download: computers never fetch them.
const MobileApp = defineAsyncComponent(
    () => import('@/components/boutikflow/mobile/MobileApp.vue'),
);

type BoutikFlowProps = {
    role: UserRole;
    tab: string;
    filter?: string | null;
    tenantId?: string;
    shopId?: string;
    receiptId?: string;
    invoiceId?: string;
};

const page = usePage<BoutikFlowProps>();
const {
    role,
    managerTab,
    tenantTab,
    navFilter,
    tenantDetailId,
    activeShopDrawerId,
    activeReceiptId,
    activePaymentInvoiceId,
    runAutoBilling,
    leasesToBill,
    pushToast,
} = useBoutikFlowStore();

watch(
    () => (page.props as unknown as { automation?: AutomationProps | null }).automation,
    hydrateAutomation,
    { immediate: true },
);

// Automatic invoicing: bill every subscription that has no invoice for the current period, now and whenever one appears (new lease, new period).
watch(
    () => (role.value === 'manager' ? leasesToBill().length : 0),
    (n) => {
        if (n) runAutoBilling();
    },
    { immediate: true },
);

// The server (route + controller) is the source of truth for where we are:
// copy it into the store so every existing component keeps working unchanged.
function syncFromPage() {
    const p = page.props;
    role.value = p.role;
    if (p.role === 'manager') managerTab.value = p.tab as ManagerTab;
    else tenantTab.value = p.tab as TenantTab;
    // Detail views (tenant page, shop drawer, receipt, payment) are driven by the URL too
    tenantDetailId.value = p.tenantId ?? null;
    activeShopDrawerId.value = p.shopId ?? null;
    activeReceiptId.value = p.receiptId ?? null;
    activePaymentInvoiceId.value = p.invoiceId ?? null;
    const filter = p.filter ?? null;
    if (filter !== (navFilter.value?.value ?? null)) {
        navFilter.value = filter
            ? { tab: p.tab, value: filter, n: Date.now() }
            : null;
    }
}
syncFromPage();
watch(() => page.url, syncFromPage);

// Every page carries its own database data (the tenant portal: the signed-in tenant's); load it into the store before the screens render,
// and again whenever the server sends fresh data.
function hydrateTenantPortal() {
    const p = page.props as unknown as Partial<CatalogProps>;
    if (p.dbZones && p.dbShops)
        hydrateCatalog(p as CatalogProps);
}
hydrateTenantPortal();
watch(() => page.props, hydrateTenantPortal);

let visitSeq = 0;
// ...and the other way round: components change `managerTab` / `tenantTab` / `role`
// (sidebar, top bar, KPI cards); turn that into a real Inertia visit.
watch(
    [
        role,
        managerTab,
        tenantTab,
        navFilter,
        tenantDetailId,
        activeShopDrawerId,
        activeReceiptId,
        activePaymentInvoiceId,
    ],
    () => {
        const tab =
            role.value === 'manager' ? managerTab.value : tenantTab.value;
        const filter =
            navFilter.value?.tab === tab ? navFilter.value.value : null;
        const target = urlFor(role.value, tab, filter, {
            tenant: tenantDetailId.value,
            shop: activeShopDrawerId.value,
            receipt: activeReceiptId.value,
            invoice: activePaymentInvoiceId.value,
        });
        if (target === page.url) return;
        const seq = ++visitSeq;
        router.visit(target, {
            preserveScroll: true,
            // The sidebar and breadcrumb switch at once, before the server answers. If the page never arrives
            // (slow line, error, cancelled), put them back on the page that is really on screen: otherwise
            // the breadcrumb said "Dashboard" while the old page (e.g. My Profile) stayed.
            onFinish: () => {
                if (seq === visitSeq && page.url !== target) syncFromPage();
            },
        });
    },
);

// While the next page loads, fade the current one so nobody mistakes it for the page they clicked.
const loading = ref(false);
let removeStart: (() => void) | undefined;
let removeFinish: (() => void) | undefined;
onMounted(() => {
    removeStart = router.on('start', (e) => {
        const v = e.detail.visit;
        if (v.method === 'get' && !v.only.length) loading.value = true;
    });
    removeFinish = router.on('finish', () => (loading.value = false));
    // A new tenant (lease) or user gets their password by SMS: say whether it went out.
    removeFlash = router.on('flash', (e) => {
        const f = e.detail.flash as {
            reminders?: { sent: number; failed: number };
            statement?: { name: string; channel: 'sms' | 'email' | null };
        };
        if (f.reminders?.sent)
            pushToast(trans(':count reminder(s) sent', { count: String(f.reminders.sent) }), undefined, 'emerald');
        if (f.reminders?.failed)
            pushToast(trans(':count reminder(s) could not be sent', { count: String(f.reminders.failed) }), trans('See the message log in Settings.'), 'amber');
        if (f.statement?.channel)
            pushToast(trans('Statement sent'), trans(f.statement.channel === 'email' ? 'By email to :name' : 'By SMS to :name', { name: f.statement.name }), 'emerald');
        else if (f.statement)
            pushToast(trans('The statement could not be sent'), f.statement.name, 'amber');
        const w = (e.detail.flash as { welcomeSms?: { name: string; phone: string; channel?: 'sms' | 'email'; sent: boolean } }).welcomeSms;
        if (!w) return;
        // A tenant who gave an email gets the password by email, everyone else by SMS.
        const byEmail = w.channel === 'email';
        if (w.sent)
            pushToast(
                trans(byEmail ? 'Password sent by email' : 'Password sent by SMS'),
                trans(byEmail ? ':name will receive their sign-in password at :phone.' : ':name will receive their sign-in password on :phone.', { name: w.name, phone: w.phone }),
                'emerald',
            );
        else
            pushToast(
                trans(byEmail ? 'The password email could not be sent' : 'The password SMS could not be sent'),
                trans(byEmail ? ':name was saved, but the email to :phone failed. To send it again, set a new password for them in Users & User Roles.' : ':name was saved, but the SMS to :phone failed. To send it again, set a new password for them in Users & User Roles.', { name: w.name, phone: w.phone }),
                'amber',
            );
    });
});
let removeFlash: (() => void) | undefined;
onBeforeUnmount(() => {
    removeStart?.();
    removeFinish?.();
    removeFlash?.();
});

// ── Phone UI ──
// Phones (<768px) get the native-style mobile app. On desktop, open any page with ?mobile=1 to preview it
// inside a phone frame (?mobile=0 forces the desktop layout). The override only lives in this tab's sessionStorage:
// it is never persisted across sessions, so a responsive viewer / real phone always gets the phone UI by width.
// The server can't know the screen size, so SSR + hydration render an empty shell; the right UI mounts on the client.
// (Otherwise phones briefly saw the desktop layout before switching.)
const ready = ref(false);
const width = ref(typeof window === 'undefined' ? 1280 : window.innerWidth);
const forced = ref<string | null>(null);
function setMobile(v: '0' | '1') {
    try {
        sessionStorage.setItem('bf-mobile', v);
    } catch {
        /* storage unavailable */
    }
    forced.value = v;
}
const onResize = () => (width.value = window.innerWidth);
const mobileMode = computed<false | 'full' | 'frame'>(() => {
    if (forced.value === '1') return width.value >= 640 ? 'frame' : 'full';
    if (forced.value === '0' && width.value >= 768) return false;
    return width.value < 768 ? 'full' : false;
});

// Apple-style premium theme (tokens live in resources/css/app.css)
onMounted(() => {
    document.documentElement.classList.add('bf-apple');
    const q = new URLSearchParams(window.location.search).get('mobile');
    try {
        localStorage.removeItem('bf-mobile'); // legacy sticky value that pinned the desktop UI on phones
        if (q === '0' || q === '1') sessionStorage.setItem('bf-mobile', q);
        forced.value = sessionStorage.getItem('bf-mobile');
    } catch {
        forced.value = q === '0' || q === '1' ? q : null;
    }
    window.addEventListener('resize', onResize);
    onResize();
    ready.value = true;
});
// Desktop dark mode (Settings › Appearance) is scoped to the desktop UI: the phone UI has its own dark theme.
watchEffect(() => {
    if (typeof document !== 'undefined') document.documentElement.classList.toggle('bf-desk', ready.value && !mobileMode.value);
});
onBeforeUnmount(() => {
    document.documentElement.classList.remove('bf-apple', 'bf-desk');
    window.removeEventListener('resize', onResize);
});
</script>

<template>
    <Head>
        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link
            rel="preconnect"
            href="https://fonts.gstatic.com"
            crossorigin="anonymous"
        />
        <link
            href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap"
            rel="stylesheet"
        />
    </Head>

    <div v-if="!ready" class="min-h-screen bg-bf-canvas" />

    <template v-else-if="mobileMode">
        <MobileApp :frame="mobileMode === 'frame'" />
        <button
            v-if="mobileMode === 'frame'"
            class="fixed top-4 right-4 z-[100] rounded-full bg-black px-4 py-2 text-sm font-semibold text-white shadow-lg"
            @click="setMobile('0')"
        >
            {{ $t('Exit phone preview') }}
        </button>
    </template>

    <div v-else class="min-h-screen bg-bf-canvas text-slate-900">
        <SideBar />
        <div
            class="transition-[padding] duration-200"
            :class="sidebarFolded ? 'pl-16' : 'pl-64'"
        >
            <TopNavBar />
            <main
                class="mx-auto max-w-[1440px] px-4 py-8 transition-opacity duration-150 sm:px-6 lg:px-8"
                :class="loading && 'pointer-events-none opacity-50'"
                :aria-busy="loading"
            >
                <slot />
            </main>
        </div>

        <ShopDrawer />
        <PaymentDrawer v-if="role === 'manager'" />
        <RentShopDrawer />
        <AddShopModal />
        <ReceiptModal />
        <ToastStack />
    </div>
</template>
