import { trans } from 'laravel-vue-i18n';
import { actingUser } from '@/components/boutikflow/access';
import { useBoutikFlowStore, visibleComplexes } from '@/components/boutikflow/useBoutikFlowStore';
import { shareFile } from '@/lib/share';
import { buildPdf, openPdf, type DocSpec, type PdfSettings } from './engine';
import { collectionsSpec, invoiceSpec, leaseSpec, occupancySpec, receiptSpecs, type AppData, type CollectorRow } from './specs';

/**
 * PDFs exported on click are drawn here, in the browser (jsPDF + autotable), with the template chosen in
 * Settings > PDF templates. Email attachments are not touched: the server still builds those.
 */

let cached: PdfSettings | null = null;

/** The PDF settings (template, paper, accent, footer...), read fresh each time so a Settings change applies at once. */
const loadSettings = async (): Promise<PdfSettings> => {
    const res = await fetch('/pdf/settings', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (res.ok) {
        cached = (await res.json()) as PdfSettings;
    }
    if (!cached) throw new Error('PDF settings unavailable');

    return cached;
};

const appData = (company: string): AppData => {
    const { state } = useBoutikFlowStore();

    return {
        receipts: state.receipts,
        invoices: state.invoices,
        tenants: state.tenants,
        leases: state.leases,
        shops: state.shops,
        company,
    } as unknown as AppData;
};

const run = async (build: (s: PdfSettings) => Promise<{ specs: DocSpec[]; file: string } | null>, failTitle: string, mode: 'download' | 'share' = 'download') => {
    const { pushToast } = useBoutikFlowStore();
    try {
        const settings = await loadSettings();
        const out = await build(settings);
        if (!out) return;
        const doc = buildPdf(out.specs, settings);
        if (mode === 'share' && (await shareFile(new File([doc.output('blob')], out.file, { type: 'application/pdf' })))) return;
        openPdf(doc, out.file);
    } catch {
        pushToast(failTitle, 'The PDF could not be generated. Try again.', 'amber');
    }
};

/** One receipt, several (by id), or all of them. */
export const exportReceiptsPdf = (ids?: string[], mode: 'download' | 'share' = 'download') =>
    run(async (s) => {
        const { state, pushToast } = useBoutikFlowStore();
        const list = state.receipts
            .filter((r) => !ids?.length || ids.includes(r.id))
            .sort((a, b) => b.paidAt.localeCompare(a.paidAt));
        if (!list.length) {
            pushToast('No receipt to export', 'There is nothing to put in the PDF.', 'amber');

            return null;
        }

        return {
            specs: receiptSpecs(appData(s.app.company), list as never, s.app.currency),
            file: list.length === 1 ? `${list[0].receiptNumber}.pdf` : 'boutikflow-receipts.pdf',
        };
    }, trans('Receipt PDF failed'), mode);

/** One invoice, downloaded or sent to the phone's share menu. */
export const exportInvoicePdf = (id: string, mode: 'download' | 'share' = 'download') =>
    run(async (s) => {
        const d = appData(s.app.company);
        const inv = d.invoices.find((i) => i.id === id);

        return inv ? { specs: [invoiceSpec(d, inv, s.app)], file: `${inv.invoiceNumber}.pdf` } : null;
    }, trans('Invoice PDF failed'), mode);

/** The terms of one subscription (lease). */
export const exportLeasePdf = (leaseId: string) =>
    run(async (s) => {
        const d = appData(s.app.company);
        const lease = d.leases.find((l) => l.id === leaseId);

        return lease ? { specs: [leaseSpec(d, lease, s.app)], file: `subscription-${lease.shopCode}.pdf` } : null;
    }, trans('Subscription PDF failed'));

/** Shop occupation by zone (every zone you can see, or just the given one). */
export const exportOccupancyPdf = (zoneId?: string) =>
    run(async (s) => {
        const zones = visibleComplexes.value.filter((z) => !zoneId || z.id === zoneId).map((z) => ({ id: z.id, name: z.name }));

        return {
            specs: [occupancySpec(appData(s.app.company), zones, zoneId ? (zones[0]?.name ?? trans('Zone')) : trans('All zones'), actingUser.value.name, s.app.currency)],
            file: `occupancy-${new Date().toISOString().slice(0, 10)}.pdf`,
        };
    }, trans('Occupancy PDF failed'));

const monthName = (m: number) => trans(['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'][m - 1] ?? '');

/** Collections by collector for a period ('all', 'YYYY' or 'YYYY-MM'), optionally one zone or collector. */
export const exportCollectionsPdf = (q: { period: string; zone?: string; collector?: string }) =>
    run(async (s) => {
        const params = new URLSearchParams({ period: q.period, format: 'json' });
        if (q.zone) params.set('zone', q.zone);
        if (q.collector) params.set('collector', q.collector);
        const res = await fetch(`/collections/report/pdf?${params}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error('rows');
        const json = (await res.json()) as { rows: CollectorRow[]; billed: number };
        const rows = json.rows;

        const label = q.period === 'all' ? trans('All time') : q.period.length === 4 ? trans('Year :year', { year: q.period }) : `${monthName(Number(q.period.slice(5, 7)))} ${q.period.slice(0, 4)}`;
        const zoneName = q.zone ? (visibleComplexes.value.find((z) => z.id === q.zone)?.name ?? trans('Zone')) : trans('All zones');

        return {
            specs: [collectionsSpec(rows, json.billed ?? 0, { company: s.app.company, currency: s.app.currency, label, zoneName, preparedBy: actingUser.value.name })],
            file: `collections-${q.period}.pdf`,
        };
    }, trans('Collections PDF failed'));
