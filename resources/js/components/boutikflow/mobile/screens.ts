import type { Component } from 'vue';
import MInvoices from './screens/MInvoices.vue';
import MPayments from './screens/MPayments.vue';
import MHome from './screens/MHome.vue';
import MInvoiceDetail from './screens/MInvoiceDetail.vue';
import MAgenda from './screens/MAgenda.vue';
import MAgendaDetail from './screens/MAgendaDetail.vue';
import MActivity from './screens/MActivity.vue';
import MZones from './screens/MZones.vue';
import MOperations from './screens/MOperations.vue';
import MReminders from './screens/MReminders.vue';
import MReports from './screens/MReports.vue';
import MCollections from './screens/MCollections.vue';
import MCollectorDetail from './screens/MCollectorDetail.vue';
import MIssues from './screens/MIssues.vue';
import MIssueDetail from './screens/MIssueDetail.vue';
import MUsers from './screens/MUsers.vue';
import MProfile from './screens/MProfile.vue';
import ProfileFilterSheet from './sheets/ProfileFilterSheet.vue';
import IssueFilterSheet from './sheets/IssueFilterSheet.vue';
import UserFilterSheet from './sheets/UserFilterSheet.vue';
import RecordIssueSheet from './sheets/RecordIssueSheet.vue';
import ReportProblemSheet from './sheets/ReportProblemSheet.vue';
import MCommissions from './screens/MCommissions.vue';
import MCommissionDetail from './screens/MCommissionDetail.vue';
import MCommissionRates from './screens/MCommissionRates.vue';
import MExistingTenants from './screens/MExistingTenants.vue';
import MCommissionReport from './screens/MCommissionReport.vue';
import MCommissionReportDetail from './screens/MCommissionReportDetail.vue';
import MStats from './screens/MStats.vue';
import CommissionPaySheet from './sheets/CommissionPaySheet.vue';
import CommissionRateSheet from './sheets/CommissionRateSheet.vue';
import MList from './screens/MList.vue';
import MMore from './screens/MMore.vue';
import MReceiptDetail from './screens/MReceiptDetail.vue';
import MShopDetail from './screens/MShopDetail.vue';
import MSubscriptionDetail from './screens/MSubscriptionDetail.vue';
import MShops from './screens/MShops.vue';
import MSubscriptions from './screens/MSubscriptions.vue';
import MTenantDetail from './screens/MTenantDetail.vue';
import MTenants from './screens/MTenants.vue';
import TIssueDetail from './screens/TIssueDetail.vue';
import MSettings from './screens/MSettings.vue';
import TIssues from './screens/TIssues.vue';
import TMore from './screens/TMore.vue';
import TProfile from './screens/TProfile.vue';
import TSubscriptions from './screens/TSubscriptions.vue';
import THome from './screens/THome.vue';
import TInvoices from './screens/TInvoices.vue';
import TReceipts from './screens/TReceipts.vue';
import TShops from './screens/TShops.vue';
import AddShopSheet from './sheets/AddShopSheet.vue';
import AddZoneSheet from './sheets/AddZoneSheet.vue';
import NewWorkOrderSheet from './sheets/NewWorkOrderSheet.vue';
import ComposeReminderSheet from './sheets/ComposeReminderSheet.vue';
import ReminderFilterSheet from './sheets/ReminderFilterSheet.vue';
import CollectionFilterSheet from './sheets/CollectionFilterSheet.vue';
import OperationFilterSheet from './sheets/OperationFilterSheet.vue';
import MoreSheet from './sheets/MoreSheet.vue';
import NotificationsSheet from './sheets/NotificationsSheet.vue';
import ActionSheet from './sheets/ActionSheet.vue';
import PaymentSheet from './sheets/PaymentSheet.vue';
import PaymentFilterSheet from './sheets/PaymentFilterSheet.vue';
import RecordPaymentSheet from './sheets/RecordPaymentSheet.vue';
import ShopFilterSheet from './sheets/ShopFilterSheet.vue';
import ActivityFilterSheet from './sheets/ActivityFilterSheet.vue';
import TenantFilterSheet from './sheets/TenantFilterSheet.vue';
import SubscriptionFilterSheet from './sheets/SubscriptionFilterSheet.vue';
import SubscriptionSheet from './sheets/SubscriptionSheet.vue';
import PaySheet from './sheets/PaySheet.vue';
import RentSheet from './sheets/RentSheet.vue';

export const SCREENS: Record<string, Component> = {
    MHome,
    MShops,
    MShopDetail,
    MPayments,
    MInvoices,
    MSubscriptions,
    MSubscriptionDetail,
    MInvoiceDetail,
    MReceiptDetail,
    MTenants,
    MTenantDetail,
    MSettings,
    TIssues,
    TIssueDetail,
    MMore,
    MList,
    MAgenda,
    MAgendaDetail,
    MActivity,
    MZones,
    MOperations,
    MReminders,
    MReports,
    MCollections,
    MCollectorDetail,
    MIssues,
    MIssueDetail,
    MUsers,
    MProfile,
    MCommissions,
    MCommissionDetail,
    MCommissionRates,
    MExistingTenants,
    MCommissionReport,
    MCommissionReportDetail,
    MStats,
    THome,
    TShops,
    TInvoices,
    TReceipts,
    TMore,
    TProfile,
    TSubscriptions,
};

export const SHEETS: Record<string, Component> = {
    MoreSheet,
    NotificationsSheet,
    PaymentSheet,
    PaymentFilterSheet,
    RecordPaymentSheet,
    TenantFilterSheet,
    ShopFilterSheet,
    ActivityFilterSheet,
    SubscriptionSheet,
    SubscriptionFilterSheet,
    PaySheet,
    AddShopSheet,
    AddZoneSheet,
    NewWorkOrderSheet,
    ComposeReminderSheet,
    ReminderFilterSheet,
    CollectionFilterSheet,
    IssueFilterSheet,
    UserFilterSheet,
    ProfileFilterSheet,
    RecordIssueSheet,
    ReportProblemSheet,
    OperationFilterSheet,
    RentSheet,
    CommissionPaySheet,
    CommissionRateSheet,
    ActionSheet,
};
