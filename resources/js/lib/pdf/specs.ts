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
    items: { description: string; amount: number }[];
}
interface Ten {
    id: string;
    businessName: string;
    category: string;
    email: string;
    joinedDate: string;
}
interface Lse {
    id: string;
    shopId: string;
    shopCode: string;
    complexName: string;
    tenantId: string;
    monthlyRent: number;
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
const months = (n: number) => `${n} month${n === 1 ? '' : 's'}`;
const sinceOf = (t?: Ten) =>
    t ? `${t.category ? t.category + ' · ' : ''}Customer since ${t.joinedDate ? `${t.joinedDate.slice(5, 7)}/${t.joinedDate.slice(0, 4)}` : '-'}` : null;

const paymentsSection = (d: AppData, inv: Inv, m: (n: number) => string): Section => {
    const list = d.receipts
        .filter((r) => r.invoiceId === inv.id)
        .sort((a, b) => a.paidAt.localeCompare(b.paidAt));

    return {
        title: 'Payments on this invoice',
        columns: [['Receipt', 2.2, 'left'], ['Date', 1.7, 'left'], ['Method', 1.8, 'left'], ['Reference', 2, 'left'], ['Amount', 2, 'right'], ['Balance after', 2, 'right']],
        rows: list.map((r) => [r.receiptNumber, fmtDate(r.paidAt), r.paymentMethod, r.referenceId || '-', m(r.amountPaid), m(r.remainingBalance)]),
        total: list.length > 1 ? ['Total paid', '', '', '', m(list.reduce((a, r) => a + r.amountPaid, 0)), ''] : null,
    };
};

const openInvoicesSection = (d: AppData, inv: Inv, m: (n: number) => string): Section => {
    const open = d.invoices
        .filter((i) => i.tenantId === inv.tenantId && i.id !== inv.id && balance(i) > 0)
        .sort((a, b) => a.dueDate.localeCompare(b.dueDate));

    return {
        title: 'Other open invoices of this tenant',
        columns: [['Invoice', 2.2, 'left'], ['Period', 3, 'left'], ['Shop', 1.2, 'left'], ['Due date', 1.8, 'left'], ['Balance', 2, 'right']],
        rows: open.map((i) => [i.invoiceNumber, i.periodLabel, i.shopCode || '-', fmtDate(i.dueDate), m(balance(i))]),
        total: open.length > 1 ? ['Total outstanding', '', '', '', m(open.reduce((a, i) => a + balance(i), 0))] : null,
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
        let rows: string[][] = [[`Rent payment - ${r.periodLabel}`, r.invoiceNumber, m(r.amountPaid)]];
        if (caution > 0 && inv) {
            const rentTotal = inv.amountDue - caution;
            const before = inv.amountDue - r.previousBalance;
            const rentPart = Math.max(0, Math.min(r.amountPaid, rentTotal - before));
            const cautionPart = r.amountPaid - rentPart;
            const cm = lease && lease.monthlyRent > 0 ? Math.round((caution / lease.monthlyRent) * 10) / 10 : 0;
            rows = [
                rentPart > 0 ? [`Rent - ${r.periodLabel}`, r.invoiceNumber, m(rentPart)] : null,
                cautionPart > 0 ? [`Caution deposit (${months(cm)}, refundable)`, r.invoiceNumber, m(cautionPart)] : null,
            ].filter((x): x is string[] => !!x);
        }

        const sections: Section[] = inv ? [paymentsSection(d, inv, m), openInvoicesSection(d, inv, m)] : [];
        const notes: [string, string][] = [
            [
                'Acknowledgement',
                settled
                    ? `We confirm receipt of the payment above. Invoice ${r.invoiceNumber} is now fully settled and no further amount is due for ${r.periodLabel}.`
                    : `We confirm receipt of the payment above. A balance of ${m(r.remainingBalance)} remains on invoice ${r.invoiceNumber} and is still due.`,
            ],
        ];
        if (caution > 0) {
            notes.push(['Caution deposit', 'The caution is refundable: it is returned when the subscription ends and the shop is left in good condition, less the cost of any damage.']);
        }
        notes.push(['Validity', 'This receipt was generated by the management and is valid without a signature. Keep it as proof of payment.']);

        return {
            doc: 'receipt',
            title: 'RECEIPT',
            number: r.receiptNumber,
            badge: settled ? ['PAID IN FULL', 'green'] : ['PARTIAL PAYMENT', 'amber'],
            meta: [
                ['Payment date', fmtDate(r.paidAt, true)],
                ['Invoice', r.invoiceNumber],
                ['Billing period', r.periodLabel],
                ['Method', r.paymentMethod],
            ],
            from: { name: d.company, lines: [`Zone: ${r.complexName}`, `Received by ${r.issuedBy || 'BoutikFlow Auto-Clearing'}`] },
            to: {
                heading: 'Received from',
                name: r.tenantBusinessName,
                lines: [
                    r.tenantContactName ? `Attn: ${r.tenantContactName}` : '',
                    tenant?.email ?? '',
                    r.payerPhone ? `Paid from ${r.payerPhone}` : '',
                    sinceOf(tenant) ?? '',
                ].filter(Boolean),
            },
            facts: [
                ['Shop', `${r.shopCode} - ${r.complexName}`],
                ['Payment method', r.paymentMethod],
                ['Reference', r.referenceId || '-'],
                ['Invoice', r.invoiceNumber],
            ],
            columns: [['Description', 5, 'left'], ['Invoice', 2, 'left'], ['Amount', 2, 'right']],
            rows,
            summary: [
                ['Previous balance', m(r.previousBalance), false],
                ['Amount paid', `- ${m(r.amountPaid)}`, false],
                ['Remaining balance', m(r.remainingBalance), true],
            ],
            sections,
            notes,
            signatures: ['Received by', 'Tenant'],
        } satisfies DocSpec;
    });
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
        title: 'OCCUPANCY',
        number: fmtDate(todayIso),
        badge: [`${rate} % OCCUPIED`, rate >= 80 ? 'green' : rate >= 50 ? 'amber' : 'red'],
        meta: [
            ['Report date', `${fmtDate(todayIso)} ${p2(today.getHours())}:${p2(today.getMinutes())}`],
            ['Scope', scopeName],
            ['Zones', String(zones.length)],
            ['Prepared by', preparedBy],
        ],
        from: { name: d.company, lines: ['Shop occupation statement'] },
        to: { heading: 'Coverage', name: scopeName, lines: [`${tot.shops} shops in ${zones.length} zone${zones.length === 1 ? '' : 's'}`] },
        facts: [['Shops', String(tot.shops)], ['Occupied', String(tot.occupied)], ['Available', String(free)], ['Occupancy', `${rate} %`]],
        columns: [['Zone', 4, 'left'], ['Shops', 1, 'right'], ['Occupied', 1.4, 'right'], ['Available', 1.4, 'right'], ['Rate', 1.1, 'right'], ['Area rented', 2.3, 'right'], ['Rent roll', 2.6, 'right']],
        rows,
        summary: [
            ['Monthly rent roll', m(tot.roll), false],
            ['Potential rent', m(tot.potential), false],
            ['Rent not earned', m(Math.max(0, tot.potential - tot.roll)), true],
        ],
        sections: [
            {
                title: 'Rent collection by zone',
                columns: [['Zone', 4, 'left'], ['Billed', 2.4, 'right'], ['Collected', 2.4, 'right'], ['Outstanding', 2.4, 'right'], ['Rate', 1.4, 'right'], ['Late', 1, 'right']],
                rows: collect,
                total: collect.length > 1 ? ['Total', m(billedAll), m(paidAll), m(Math.max(0, billedAll - paidAll)), billedAll ? `${Math.round((paidAll / billedAll) * 100)} %` : '-', ''] : null,
            },
            {
                title: 'Subscriptions ending within 90 days',
                columns: [['Shop', 1.4, 'left'], ['Tenant', 4, 'left'], ['Zone', 3, 'left'], ['Ends', 1.8, 'left'], ['Days left', 1.4, 'right'], ['Rent', 2.2, 'right']],
                rows: expiring.map((l) => [l.shopCode, d.tenants.find((t) => t.id === l.tenantId)?.businessName ?? '-', l.complexName, fmtDate(l.endDate), String(daysLeft(l.endDate)), m(l.monthlyRent)]),
            },
            {
                title: 'Available shops',
                columns: [['Shop', 1.4, 'left'], ['Zone', 4, 'left'], ['Area', 1.6, 'left'], ['Floor', 2.2, 'left'], ['Monthly rent', 2.4, 'right'], ['Caution', 1.4, 'right']],
                rows: available.map((x) => [x.code, x.complexName, `${x.areaSqm} m2`, x.floor || '-', m(x.monthlyRent), `${x.cautionMonths ?? 2} mo.`]),
            },
        ],
        notes: [
            ['How to read this report', 'A shop counts as occupied while it has an active subscription. The occupancy rate is occupied shops divided by all shops of the zone. The rent roll is the monthly rent of the occupied shops; the potential rent is what the zone would bring if every shop were let.'],
        ],
        signatures: ['Prepared by', 'Approved by'],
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
        title: 'COLLECTIONS',
        number: opts.label,
        badge: [`${pct(t.collected, billed)} COLLECTED`, t.collected >= billed && billed > 0 ? 'green' : 'amber'],
        meta: [['Period', opts.label], ['Zone', opts.zoneName], ['Collectors', String(rows.length)], ['Prepared by', opts.preparedBy]],
        from: { name: opts.company, lines: ['Collections by collector'] },
        to: { heading: 'Scope', name: opts.zoneName, lines: [opts.label] },
        facts: [['Billed', m(billed)], ['Collected', m(t.collected)], ['Outstanding', m(left)], ['Receipts', String(t.receipts)]],
        columns: [['Collector', 3.4, 'left'], ['Cash', 2, 'right'], ['Mobile Money', 2.2, 'right'], ['Bank', 2, 'right'], ['Collected', 2.2, 'right'], ['Share', 1, 'right']],
        rows: rows.length
            ? rows.map((r) => [r.zones.length ? `${r.name} (${r.zones.join(', ')})` : r.name, m(r.cash), m(r.momo), m(r.bank), m(r.collected), pct(r.collected, t.collected)])
            : [['No collections for this period.', '', '', '', '', '']],
        summary: [
            ['Billed in period', m(billed), false],
            ['Collected', `- ${m(t.collected)}`, false],
            ['Outstanding', m(left), true],
        ],
        sections: [
            {
                title: 'Totals by payment method',
                columns: [['Method', 4, 'left'], ['Amount', 3, 'right'], ['Share', 2, 'right']],
                rows: [['Cash', t.cash], ['Mobile Money', t.momo], ['Bank transfer', t.bank]].map(([k, v]) => [String(k), m(Number(v)), t.collected ? `${Math.round((Number(v) / t.collected) * 100)} %` : '0 %']),
                total: ['Total', m(t.collected), t.collected ? '100 %' : '0 %'],
            },
        ],
        notes: [['Reading this report', `Amounts in ${opts.currency}. "Collected" is the money received by each collector over the period; the share is the part of all collected money. Tenants can pay the zone manager or an administrator, so the billed total is a target of the zones, not of one collector.`]],
        signatures: ['Collector', 'Manager'],
    };
};
