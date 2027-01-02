import { trans, transChoice } from 'laravel-vue-i18n';
import { tr } from '@/lib/locale';
import type { DocSpec, Section } from './engine';
import { money } from './engine';

/**
 * Document contents for the PDFs the app exports on click. They mirror the server documents (ReceiptPdf,
 * OccupancyPdf, CollectionReportPdf) so a PDF looks and reads the same wherever it is produced.
 */

interface Rec {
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
    paymentMethod: string;
    referenceId: string;
    payerPhone?: string;
    paidAt: string;
    issuedBy: string;
}
interface Inv {
    id: string;
    invoiceNumber: string;
    leaseId: string;
    shopCode: string;
    complexId: string;
    complexName: string;
    tenantId: string;
    periodLabel: string;
    dueDate: string;
    amountDue: number;
    amountPaid: number;
    status: string;
    daysLate: number;
    createdAt?: string;
    items: { description: string; amount: number }[];
}
interface Ten {
    id: string;
    contactName: string;
    category: string;
    email: string;
    phone: string;
    joinedDate: string;
    joinedUnknown?: boolean;
}
interface Lse {
    id: string;
    startUnknown?: boolean;
    shopId: string;
    shopCode: string;
    complexName: string;
    tenantId: string;
    monthlyRent: number;
    billingCycle: string;
    securityDeposit: number;
    activity?: string | null;
    startDate: string;
    endDate: string;
}
interface Shp {
    id: string;
    code: string;
    complexId: string;
    complexName: string;
    floor: string;
    areaSqm: number;
    monthlyRent: number;
    cautionMonths?: number;
    leaseId: string | null;
}

export interface AppData {
    receipts: Rec[];
    invoices: Inv[];
    tenants: Ten[];
    leases: Lse[];
    shops: Shp[];
    company: string;
}

const p2 = (n: number) => String(n).padStart(2, '0');
/** "2026-12-12 21:01" or "2026-12-12" → "12/12/2026 21:01" / "12/12/2026". */
const fmtDate = (s: string, withTime = false) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(s ?? '');
    if (!m) return s ?? '';
    return `${m[3]}/${m[2]}/${m[1]}${withTime && m[4] ? ` ${m[4]}:${m[5]}` : ''}`;
};
const balance = (i: Inv) => Math.max(0, i.amountDue - i.amountPaid);
const sinceOf = (t?: Ten) =>
    t ? `${t.category ? t.category + ' · ' : ''}${t.joinedUnknown ? trans('Before Iponi Immo') : trans('Customer since :date', { date: t.joinedDate ? `${t.joinedDate.slice(5, 7)}/${t.joinedDate.slice(0, 4)}` : '-' })}` : null;

const paymentsSection = (d: AppData, inv: Inv, m: (n: number) => string): Section => {
    const list = d.receipts
        .filter((r) => r.invoiceId === inv.id)
        .sort((a, b) => a.paidAt.localeCompare(b.paidAt));

    return {
        title: trans('Payments on this invoice'),
        columns: [[trans('Receipt'), 2.2, 'left'], [trans('Date'), 1.7, 'left'], [trans('Method'), 1.8, 'left'], [trans('Reference'), 2, 'left'], [trans('Amount'), 2, 'right'], [trans('Balance after'), 2, 'right']],
        rows: list.map((r) => [r.receiptNumber, fmtDate(r.paidAt), r.paymentMethod, r.referenceId || '-', m(r.amountPaid), m(r.remainingBalance)]),
        total: list.length > 1 ? [trans('Total paid'), '', '', '', m(list.reduce((a, r) => a + r.amountPaid, 0)), ''] : null,
    };
};

const openInvoicesSection = (d: AppData, inv: Inv, m: (n: number) => string): Section => {
    const open = d.invoices
        .filter((i) => i.tenantId === inv.tenantId && i.id !== inv.id && balance(i) > 0)
        .sort((a, b) => a.dueDate.localeCompare(b.dueDate));

    return {
        title: trans('Other open invoices of this tenant'),
        columns: [[trans('Invoice'), 2.2, 'left'], [trans('Period'), 3, 'left'], [trans('Shop'), 1.2, 'left'], [trans('Due date'), 1.8, 'left'], [trans('Balance'), 2, 'right']],
        rows: open.map((i) => [i.invoiceNumber, i.periodLabel, i.shopCode || '-', fmtDate(i.dueDate), m(balance(i))]),
        total: open.length > 1 ? [trans('Total outstanding'), '', '', '', m(open.reduce((a, i) => a + balance(i), 0))] : null,
    };
};

/** One document per receipt, like ReceiptPdf on the server. */
export const receiptSpecs = (d: AppData, receipts: Rec[], currency: string): DocSpec[] => {
    const m = (n: number) => money(n, currency);

    return receipts.map((r) => {
        const inv = d.invoices.find((i) => i.id === r.invoiceId);
        const tenant = d.tenants.find((t) => t.id === r.tenantId);
        const lease = inv ? d.leases.find((l) => l.id === inv.leaseId) : undefined;
        const settled = r.remainingBalance <= 0;
        const caution = inv ? inv.items.filter((i) => i.description.startsWith('Caution deposit')).reduce((a, i) => a + i.amount, 0) : 0;

        // Rent is paid first, then the caution: split this payment over the two.
        let rows: string[][] = [[trans('Rent payment - :period', { period: r.periodLabel }), r.invoiceNumber, m(r.amountPaid)]];
        if (caution > 0 && inv) {
            const rentTotal = inv.amountDue - caution;
            const before = inv.amountDue - r.previousBalance;
            const rentPart = Math.max(0, Math.min(r.amountPaid, rentTotal - before));
            const cautionPart = r.amountPaid - rentPart;
            const cm = lease && lease.monthlyRent > 0 ? Math.round((caution / lease.monthlyRent) * 10) / 10 : 0;
            rows = [
                rentPart > 0 ? [trans('Rent - :period', { period: r.periodLabel }), r.invoiceNumber, m(rentPart)] : null,
                cautionPart > 0 ? [transChoice('Caution deposit (:count month, refundable)|Caution deposit (:count months, refundable)', cm === 1 ? 1 : 2, { count: String(cm) }), r.invoiceNumber, m(cautionPart)] : null,
            ].filter((x): x is string[] => !!x);
        }

        const sections: Section[] = inv ? [paymentsSection(d, inv, m), openInvoicesSection(d, inv, m)] : [];
        const notes: [string, string][] = [
            [
                trans('Acknowledgement'),
                settled
                    ? trans('We confirm receipt of the payment above. Invoice :invoice is now fully settled and no further amount is due for :period.', { invoice: r.invoiceNumber, period: r.periodLabel })
                    : trans('We confirm receipt of the payment above. A balance of :amount remains on invoice :invoice and is still due.', { amount: m(r.remainingBalance), invoice: r.invoiceNumber }),
            ],
        ];
        if (caution > 0) {
            notes.push([trans('Caution deposit'), trans('The caution is refundable: it is returned when the subscription ends and the shop is left in good condition, less the cost of any damage.')]);
        }
        notes.push([trans('Validity'), trans('This receipt was generated by the management and is valid without a signature. Keep it as proof of payment.')]);

        return {
            doc: 'receipt',
            title: trans('RECEIPT'),
            number: r.receiptNumber,
            badge: settled ? [trans('PAID IN FULL'), 'green'] : [trans('PARTIAL PAYMENT'), 'amber'],
            meta: [
                [trans('Payment date'), fmtDate(r.paidAt, true)],
                [trans('Invoice'), r.invoiceNumber],
                [trans('Billing period'), r.periodLabel],
                [trans('Method'), r.paymentMethod],
            ],
            from: { name: d.company, lines: [trans('Zone: :name', { name: r.complexName }), trans('Received by :name', { name: r.issuedBy || trans('BoutikFlow Auto-Clearing') })] },
            to: {
                heading: trans('Received from'),
                name: r.tenantContactName,
                lines: [
                    tenant?.email ?? '',
                    r.payerPhone ? trans('Paid from :phone', { phone: r.payerPhone }) : '',
                    sinceOf(tenant) ?? '',
                ].filter(Boolean),
            },
            facts: [
                [trans('Shop'), `${r.shopCode} - ${r.complexName}`],
                [trans('Payment method'), r.paymentMethod],
                [trans('Reference'), r.referenceId || '-'],
                [trans('Invoice'), r.invoiceNumber],
            ],
            columns: [[trans('Description'), 5, 'left'], [trans('Invoice'), 2, 'left'], [trans('Amount'), 2, 'right']],
            rows,
            summary: [
                [trans('Previous balance'), m(r.previousBalance), false],
                [trans('Amount paid'), `- ${m(r.amountPaid)}`, false],
                [trans('Remaining balance'), m(r.remainingBalance), true],
            ],
            sections,
            notes,
            signatures: [trans('Received by'), trans('Tenant')],
        } satisfies DocSpec;
    });
};

/** One invoice, like InvoicePdf on the server. */
export const invoiceSpec = (d: AppData, inv: Inv, app: { currency: string; grace?: number; penalty?: number }): DocSpec => {
    const m = (n: number) => money(n, app.currency);
    const tenant = d.tenants.find((t) => t.id === inv.tenantId);
    const lease = d.leases.find((l) => l.id === inv.leaseId);
    const shop = d.shops.find((s) => s.code === inv.shopCode && s.complexId === inv.complexId);
    const due = balance(inv);

    return {
        doc: 'invoice',
        title: trans('INVOICE'),
        number: inv.invoiceNumber,
        badge: [trans(inv.status).toUpperCase(), inv.status === 'Paid' ? 'green' : inv.status === 'Overdue' ? 'red' : 'amber'],
        meta: [
            ...(inv.createdAt ? [[trans('Issue date'), fmtDate(inv.createdAt)] as [string, string]] : []),
            [trans('Due date'), fmtDate(inv.dueDate)],
            [trans('Billing period'), tr(inv.periodLabel)],
            [trans('Amount due'), m(inv.amountDue)],
        ],
        from: { name: d.company, lines: [trans('Zone: :name', { name: inv.complexName })] },
        to: { heading: trans('Bill to'), name: tenant?.contactName ?? '', lines: [tenant?.email ?? '', tenant?.phone ?? '', sinceOf(tenant) ?? ''].filter(Boolean) },
        facts: [
            [trans('Shop'), inv.shopCode],
            ...(shop ? [[trans('Surface'), `${shop.areaSqm} m2`] as [string, string]] : []),
            ...(lease ? [[trans('Billing cycle'), trans(lease.billingCycle)], [trans('Monthly rent'), m(lease.monthlyRent)]] as [string, string][] : []),
        ],
        columns: [[trans('Description'), 6, 'left'], [trans('Amount'), 2, 'right']],
        rows: inv.items.map((i) => [tr(i.description), m(i.amount)]),
        summary: [
            [trans('Subtotal'), m(inv.amountDue), false],
            ...(inv.amountPaid > 0 ? [[trans('Amount paid'), `- ${m(inv.amountPaid)}`, false] as [string, string, boolean]] : []),
            [due > 0 ? trans('Balance due') : trans('Balance'), m(due), true],
        ],
        sections: [paymentsSection(d, inv, m), openInvoicesSection(d, inv, m)],
        notes: [
            [trans('Payment instructions'), trans('Pay by cash to your zone manager, by Mobile Money or by bank transfer. Quote the invoice number :number as the payment reference. A payment receipt is issued automatically as soon as your payment is recorded.', { number: inv.invoiceNumber })],
            [trans('Late payment'), trans('Invoices are payable by :due. After a grace period of :grace days, a late fee of :penalty% may apply to the outstanding balance. Reminders are sent until the invoice is settled.', { due: fmtDate(inv.dueDate), grace: String(app.grace ?? 0), penalty: String(app.penalty ?? 0) })],
        ],
        signatures: [trans('Issued by'), trans('Received by tenant')],
    };
};

/** The terms of one subscription: who rents which shop, for how much and until when. */
export const leaseSpec = (d: AppData, lease: Lse, app: { currency: string; grace?: number; penalty?: number }): DocSpec => {
    const m = (n: number) => money(n, app.currency);
    const tenant = d.tenants.find((t) => t.id === lease.tenantId);
    const shop = d.shops.find((s) => s.id === lease.shopId);
    const months = lease.billingCycle === 'Yearly' ? 12 : lease.billingCycle === 'Quarterly' ? 3 : 1;

    return {
        doc: 'subscription',
        title: trans('SUBSCRIPTION'),
        number: trans('Shop :a', { a: lease.shopCode }),
        meta: [
            [trans('Start date'), lease.startUnknown ? trans('Before Iponi Immo') : fmtDate(lease.startDate)],
            [trans('End date'), fmtDate(lease.endDate)],
            [trans('Billing cycle'), trans(lease.billingCycle)],
        ],
        from: { name: d.company, lines: [trans('Zone: :name', { name: lease.complexName })] },
        to: { heading: trans('Tenant'), name: tenant?.contactName ?? '', lines: [tenant?.email ?? '', tenant?.phone ?? '', sinceOf(tenant) ?? ''].filter(Boolean) },
        facts: [
            [trans('Shop'), `${lease.shopCode} - ${lease.complexName}`],
            ...(shop ? [[trans('Surface'), `${shop.areaSqm} m2`] as [string, string]] : []),
            ...(lease.activity ? [[trans('Business activity'), lease.activity] as [string, string]] : []),
        ],
        columns: [[trans('Description'), 6, 'left'], [trans('Amount'), 2, 'right']],
        rows: [
            [trans('Monthly rent'), m(lease.monthlyRent)],
            [trans('Security deposit'), m(lease.securityDeposit)],
        ],
        summary: [[trans('Rent per invoice'), m(lease.monthlyRent * months), true]],
        notes: [
            [trans('Late payment'), trans('After a grace period of :grace days, a late fee of :penalty% may apply to the unpaid amount.', { grace: String(app.grace ?? 0), penalty: String(app.penalty ?? 0) })],
            [trans('Caution deposit'), trans('The caution is refundable: it is returned when the subscription ends and the shop is left in good condition, less the cost of any damage.')],
        ],
        signatures: [trans('Landlord'), trans('Tenant')],
    };
};

/** Shop occupation by zone, like OccupancyPdf on the server. */
export const occupancySpec = (
    d: AppData,
    zones: { id: string; name: string }[],
    scopeName: string,
    preparedBy: string,
    currency: string,
): DocSpec => {
    const m = (n: number) => money(n, currency);
    const today = new Date();
    const todayIso = `${today.getFullYear()}-${p2(today.getMonth() + 1)}-${p2(today.getDate())}`;
    const shops = d.shops.filter((s) => zones.some((z) => z.id === s.complexId));

    const rows: string[][] = [];
    const tot = { shops: 0, occupied: 0, roll: 0, potential: 0 };
    const collect: string[][] = [];
    let billedAll = 0;
    let paidAll = 0;
    for (const z of zones) {
        const s = shops.filter((x) => x.complexId === z.id);
        const occ = s.filter((x) => x.leaseId !== null);
        const roll = occ.reduce((a, x) => a + x.monthlyRent, 0);
        const area = s.reduce((a, x) => a + x.areaSqm, 0);
        const rented = occ.reduce((a, x) => a + x.areaSqm, 0);
        rows.push([z.name, String(s.length), String(occ.length), String(s.length - occ.length), s.length ? `${Math.round((occ.length / s.length) * 100)} %` : '-', `${rented} / ${area} m2`, m(roll)]);
        tot.shops += s.length;
        tot.occupied += occ.length;
        tot.roll += roll;
        tot.potential += s.reduce((a, x) => a + x.monthlyRent, 0);

        const inv = d.invoices.filter((i) => i.complexId === z.id);
        const billed = inv.reduce((a, i) => a + i.amountDue, 0);
        const paid = inv.reduce((a, i) => a + i.amountPaid, 0);
        const late = inv.filter((i) => balance(i) > 0 && i.dueDate < todayIso).length;
        collect.push([z.name, m(billed), m(paid), m(Math.max(0, billed - paid)), billed ? `${Math.round((paid / billed) * 100)} %` : '-', String(late)]);
        billedAll += billed;
        paidAll += paid;
    }
    const free = tot.shops - tot.occupied;
    const rate = tot.shops ? Math.round((tot.occupied / tot.shops) * 100) : 0;

    const limit = new Date(today.getTime() + 90 * 86_400_000);
    const limitIso = `${limit.getFullYear()}-${p2(limit.getMonth() + 1)}-${p2(limit.getDate())}`;
    const expiring = d.leases
        .filter((l) => shops.some((s) => s.id === l.shopId) && l.endDate <= limitIso)
        .sort((a, b) => a.endDate.localeCompare(b.endDate));
    const daysLeft = (iso: string) => Math.max(0, Math.round((new Date(iso).getTime() - new Date(todayIso).getTime()) / 86_400_000));
    const available = shops.filter((x) => x.leaseId === null).sort((a, b) => a.code.localeCompare(b.code));

    return {
        doc: 'occupancy',
        title: trans('OCCUPANCY'),
        number: fmtDate(todayIso),
        badge: [trans(':rate % OCCUPIED', { rate: String(rate) }), rate >= 80 ? 'green' : rate >= 50 ? 'amber' : 'red'],
        meta: [
            [trans('Report date'), `${fmtDate(todayIso)} ${p2(today.getHours())}:${p2(today.getMinutes())}`],
            [trans('Scope'), scopeName],
            [trans('Zones'), String(zones.length)],
            [trans('Prepared by'), preparedBy],
        ],
        from: { name: d.company, lines: [trans('Shop occupation statement')] },
        to: { heading: trans('Coverage'), name: scopeName, lines: [transChoice(':shops shops in :count zone|:shops shops in :count zones', zones.length, { shops: String(tot.shops) })] },
        facts: [[trans('Shops'), String(tot.shops)], [trans('Occupied'), String(tot.occupied)], [trans('Available'), String(free)], [trans('Occupancy'), `${rate} %`]],
        columns: [[trans('Zone'), 4, 'left'], [trans('Shops'), 1, 'right'], [trans('Occupied'), 1.4, 'right'], [trans('Available'), 1.4, 'right'], [trans('Rate'), 1.1, 'right'], [trans('Area rented'), 2.3, 'right'], [trans('Rent roll'), 2.6, 'right']],
        rows,
        summary: [
            [trans('Monthly rent roll'), m(tot.roll), false],
            [trans('Potential rent'), m(tot.potential), false],
            [trans('Rent not earned'), m(Math.max(0, tot.potential - tot.roll)), true],
        ],
        sections: [
            {
                title: trans('Rent collection by zone'),
                columns: [[trans('Zone'), 4, 'left'], [trans('Billed'), 2.4, 'right'], [trans('Collected'), 2.4, 'right'], [trans('Outstanding'), 2.4, 'right'], [trans('Rate'), 1.4, 'right'], [trans('Late'), 1, 'right']],
                rows: collect,
                total: collect.length > 1 ? [trans('Total'), m(billedAll), m(paidAll), m(Math.max(0, billedAll - paidAll)), billedAll ? `${Math.round((paidAll / billedAll) * 100)} %` : '-', ''] : null,
            },
            {
                title: trans('Subscriptions ending within 90 days'),
                columns: [[trans('Shop'), 1.4, 'left'], [trans('Tenant'), 4, 'left'], [trans('Zone'), 3, 'left'], [trans('Ends'), 1.8, 'left'], [trans('Days left'), 1.4, 'right'], [trans('Rent'), 2.2, 'right']],
                rows: expiring.map((l) => [l.shopCode, d.tenants.find((t) => t.id === l.tenantId)?.contactName ?? '-', l.complexName, fmtDate(l.endDate), String(daysLeft(l.endDate)), m(l.monthlyRent)]),
            },
            {
                title: trans('Available shops'),
                columns: [[trans('Shop'), 1.4, 'left'], [trans('Zone'), 4, 'left'], [trans('Area'), 1.6, 'left'], [trans('Floor'), 2.2, 'left'], [trans('Monthly rent'), 2.4, 'right'], [trans('Caution'), 1.4, 'right']],
                rows: available.map((x) => [x.code, x.complexName, `${x.areaSqm} m2`, x.floor || '-', m(x.monthlyRent), trans(':count mo.', { count: String(x.cautionMonths ?? 2) })]),
            },
        ],
        notes: [
            [trans('How to read this report'), trans('A shop counts as occupied while it has an active subscription. The occupancy rate is occupied shops divided by all shops of the zone. The rent roll is the monthly rent of the occupied shops; the potential rent is what the zone would bring if every shop were let.')],
        ],
        signatures: [trans('Prepared by'), trans('Approved by')],
    };
};

export interface CollectorRow {
    name: string;
    zones: string[];
    collected: number;
    cash: number;
    momo: number;
    bank: number;
    receipts: number;
}

/** Collections by collector (the numbers come from the server: it knows every receipt). */
export const collectionsSpec = (
    rows: CollectorRow[],
    /** Billed in the period for the zones in scope (a target of the zones, not of any one collector). */
    billed: number,
    opts: { company: string; currency: string; label: string; zoneName: string; preparedBy: string },
): DocSpec => {
    const m = (n: number) => money(n, opts.currency);
    const t = rows.reduce(
        (a, r) => ({ collected: a.collected + r.collected, cash: a.cash + r.cash, momo: a.momo + r.momo, bank: a.bank + r.bank, receipts: a.receipts + r.receipts }),
        { collected: 0, cash: 0, momo: 0, bank: 0, receipts: 0 },
    );
    const pct = (c: number, b: number) => (b ? `${Math.min(100, Math.round((c / b) * 100))} %` : '0 %');
    const left = Math.max(0, billed - t.collected);

    return {
        doc: 'collection',
        title: trans('COLLECTIONS'),
        number: opts.label,
        badge: [trans(':rate COLLECTED', { rate: pct(t.collected, billed) }), t.collected >= billed && billed > 0 ? 'green' : 'amber'],
        meta: [[trans('Period'), opts.label], [trans('Zone'), opts.zoneName], [trans('Collectors'), String(rows.length)], [trans('Prepared by'), opts.preparedBy]],
        from: { name: opts.company, lines: [trans('Collections by collector')] },
        to: { heading: trans('Scope'), name: opts.zoneName, lines: [opts.label] },
        facts: [[trans('Billed'), m(billed)], [trans('Collected'), m(t.collected)], [trans('Outstanding'), m(left)], [trans('Receipts'), String(t.receipts)]],
        columns: [[trans('Collector'), 3.4, 'left'], [trans('Cash'), 2, 'right'], [trans('Mobile Money'), 2.2, 'right'], [trans('Bank'), 2, 'right'], [trans('Collected'), 2.2, 'right'], [trans('Share'), 1, 'right']],
        rows: rows.length
            ? rows.map((r) => [r.zones.length ? `${r.name} (${r.zones.join(', ')})` : r.name, m(r.cash), m(r.momo), m(r.bank), m(r.collected), pct(r.collected, t.collected)])
            : [[trans('No collections for this period.'), '', '', '', '', '']],
        summary: [
            [trans('Billed in period'), m(billed), false],
            [trans('Collected'), `- ${m(t.collected)}`, false],
            [trans('Outstanding'), m(left), true],
        ],
        sections: [
            {
                title: trans('Totals by payment method'),
                columns: [[trans('Method'), 4, 'left'], [trans('Amount'), 3, 'right'], [trans('Share'), 2, 'right']],
                rows: [[trans('Cash'), t.cash], [trans('Mobile Money'), t.momo], [trans('Bank transfer'), t.bank]].map(([k, v]) => [String(k), m(Number(v)), t.collected ? `${Math.round((Number(v) / t.collected) * 100)} %` : '0 %']),
                total: [trans('Total'), m(t.collected), t.collected ? '100 %' : '0 %'],
            },
        ],
        notes: [[trans('Reading this report'), trans('Amounts in :currency. "Collected" is the money received by each collector over the period; the share is the part of all collected money. Tenants can pay the zone manager or an administrator, so the billed total is a target of the zones, not of one collector.', { currency: opts.currency })]],
        signatures: [trans('Collector'), trans('Manager')],
    };
};
