export type UserRole = 'manager' | 'tenant';

export type ManagerTab =
    | 'overview'
    | 'shops'
    | 'leases'
    | 'billing'
    | 'receipts'
    | 'reports'
    | 'rep-collection'
    | 'rep-aging'
    | 'rep-statement'
    | 'rep-commission'
    | 'stats'
    | 'commissions'
    | 'activity'
    | 'agenda'
    | 'settings'
    | 'commission-rates'
    | 'existing-tenants'
    | 'profile'
    | 'roles'
    | 'tenants'
    | 'zones'
    | 'collections'
    | 'reminders'
    | 'operations'
    | 'issues';

export type TenantTab =
    | 'dashboard'
    | 'my-shops'
    | 'invoices'
    | 'receipts'
    | 'issues'
    | 'subscriptions'
    | 'profile';

export type ComplexId = string;

export type ShopStatus = 'paid' | 'due_soon' | 'overdue' | 'available';

export type BillingCycle = 'Monthly' | 'Quarterly' | 'Yearly';

export type PaymentMethod = 'Cash' | 'Mobile Money' | 'Bank Transfer';

export type InvoiceStatus = 'Paid' | 'Partial' | 'Due Soon' | 'Overdue';

export interface Complex {
    id: Exclude<ComplexId, 'all'>;
    name: string;
    district: string;
    blocks: string[];
}

export interface Tenant {
    id: string;
    /** The company, optional ('' when none). */
    businessName: string;
    /** The tenant's own name: the one shown everywhere. */
    contactName: string;
    phone: string;
    email: string;
    category: string;
    /** Language notifications (SMS, email, in-app) are sent to this tenant in. */
    language: 'en' | 'fr';
    joinedDate: string;
    joinedUnknown?: boolean;
    avatarInitials: string;
    accentColor: string;
    /** Last sign-in of the tenant's account (ISO date-time). */
    lastSeen?: string | null;
    /** Recent sign-ins of the tenant's account. */
    logins?: { at: string; ip: string; device: string; mobile: boolean }[];
    /** Zone the tenant was registered in (managers only see tenants of their zones). */
    zoneId?: string;
}

export interface ShopUnit {
    id: string;
    code: string;
    complexId: Exclude<ComplexId, 'all'>;
    complexName: string;
    block: string;
    floor: string;
    areaSqm: number;
    monthlyRent: number;
    /** Standard term: months of rent to pay before moving in (negotiable per rental). */
    minMonths?: number;
    /** Caution paid on top of the lease fees; returned when the shop is left in good condition. */
    cautionMonths?: number;
    /** Kind of space: room, shop, apartment or building. */
    category?: 'room' | 'shop' | 'apartment' | 'building';
    status: ShopStatus;
    tenantId: string | null;
    leaseId: string | null;
    amenities: string[];
}

export interface Lease {
    id: string;
    shopId: string;
    shopCode: string;
    complexId: Exclude<ComplexId, 'all'>;
    complexName: string;
    tenantId: string;
    monthlyRent: number;
    billingCycle: BillingCycle;
    startDate: string;
    /** From before the app: nobody typed a start date. */
    startUnknown?: boolean;
    endDate: string;
    securityDeposit: number;
    /** Business run in the shop. */
    activity?: string | null;
    status: 'Active' | 'Expiring Soon';
    isNewThisMonth?: boolean;
}

export interface Invoice {
    id: string;
    invoiceNumber: string;
    leaseId: string;
    shopId: string;
    shopCode: string;
    complexId: Exclude<ComplexId, 'all'>;
    complexName: string;
    tenantId: string;
    periodLabel: string;
    dueDate: string;
    amountDue: number;
    amountPaid: number;
    status: InvoiceStatus;
    daysLate: number;
    /** Who issued the invoice and when (absent on sample data). */
    createdBy?: string;
    createdAt?: string;
    items: {
        description: string;
        amount: number;
    }[];
}

export interface Receipt {
    id: string;
    receiptNumber: string;
    invoiceId: string;
    invoiceNumber: string;
    shopCode: string;
    complexName: string;
    tenantId: string;
    tenantBusinessName: string;
    tenantContactName: string;
    periodLabel: string;
    amountPaid: number;
    previousBalance: number;
    remainingBalance: number;
    paymentMethod: PaymentMethod;
    referenceId: string;
    /** Mobile Money only: the phone number the money came from. */
    payerPhone?: string;
    /** Receipts of one payment (several shops paid together) share this. */
    paymentId?: string;
    paidAt: string;
    issuedBy: string;
    /** Staff member who received the money (a tenant can pay the zone manager or an administrator). */
    issuedById?: string;
}

export interface ToastMessage {
    id: number;
    title: string;
    description?: string;
    tone: 'emerald' | 'amber' | 'indigo';
}
