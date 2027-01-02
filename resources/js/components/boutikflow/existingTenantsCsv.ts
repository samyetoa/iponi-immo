/**
 * The spreadsheet of existing tenants (Configuration › Existing tenants): one row per shop.
 * Filled in Excel (.xlsx, read by the server) or saved as CSV (";" in French, "," in English). The server checks every value.
 */
export type ExistingRow = {
    shopCode: string;
    tenantId?: string;
    businessName: string;
    contactName: string;
    phone: string;
    email: string;
    language: string;
    activity: string;
    monthlyRent: string;
    billingCycle: string;
    startDate: string;
    paidUpTo: string;
    oldDebt: string;
    debtDueDate: string;
    note: string;
    caution: string;
};

/** Column titles of the template, in order, and the field each fills. */
export const COLUMNS: [string, keyof ExistingRow][] = [
    ['Shop code', 'shopCode'],
    ['Tenant name', 'contactName'],
    ['Company (optional)', 'businessName'],
    ['Phone', 'phone'],
    ['Email', 'email'],
    ['Language (fr/en)', 'language'],
    ['Activity', 'activity'],
    ['Monthly rent', 'monthlyRent'],
    ['Billing cycle', 'billingCycle'],
    ['End of lease (month)', 'paidUpTo'],
    ['Old debt', 'oldDebt'],
    ['Debt due date', 'debtDueDate'],
    ['Note', 'note'],
    ['Caution held', 'caution'],
];

export const emptyRow = (): ExistingRow => ({
    shopCode: '',
    businessName: '',
    contactName: '',
    phone: '',
    email: '',
    language: 'fr',
    activity: '',
    monthlyRent: '',
    billingCycle: 'Monthly',
    startDate: '',
    paidUpTo: '',
    oldDebt: '0',
    debtDueDate: '',
    note: '',
    caution: '0',
});


/** The form's fields filled with what is recorded for an existing tenant, to correct it. */
export const rowOf = (e: Entered): ExistingRow => ({
    shopCode: e.shopCode,
    businessName: e.businessName,
    contactName: e.contactName,
    phone: e.phone,
    email: e.email,
    language: e.language,
    activity: e.activity,
    monthlyRent: String(e.monthlyRent),
    billingCycle: e.billingCycle,
    // Not asked for: left as recorded.
    startDate: '',
    paidUpTo: e.paidUpTo.slice(0, 7),
    oldDebt: String(e.opening?.due ?? 0),
    debtDueDate: e.opening?.dueDate ?? '',
    note: e.note,
    caution: String(e.caution),
});

/** Titles used by templates downloaded earlier. */
const OLD_TITLES: Partial<Record<keyof ExistingRow, string>> = { contactName: 'Contact person', businessName: 'Business name', paidUpTo: 'Paid up to (month)' };

/** Read a CSV file's text into rows. Columns are found by their title, so their order does not matter. */
export function parseCsv(text: string): ExistingRow[] {
    const clean = text.replace(/^\ufeff/, '');
    const firstLine = clean.split(/\r?\n/, 1)[0] ?? '';
    const sep = (firstLine.match(/;/g)?.length ?? 0) >= (firstLine.match(/,/g)?.length ?? 0) ? ';' : ',';
    return parseTable(splitCsv(clean, sep));
}

/** Rows (first = column titles) into tenants. Columns are found by their title, so their order does not matter.
 * Rows with no tenant (a shop left empty in the template) are skipped. */
export function parseTable(cells: string[][]): ExistingRow[] {
    const table = cells.filter((r) => r.some((c) => String(c ?? '').trim() !== ''));
    if (table.length < 2) return [];

    const norm = (s: string) => s.toLowerCase().replace(/[^a-z]/g, '');
    const header = table[0]!.map(norm);
    const index = COLUMNS.map(([title, key]) => {
        const at = header.findIndex((h) => h === norm(title) || h === norm(key) || h === norm(OLD_TITLES[key] ?? title) || (h.length > 3 && norm(title).startsWith(h)));
        return [key, at] as const;
    });

    return table.slice(1).map((r) => {
        const row = emptyRow();
        for (const [key, at] of index) if (at >= 0) (row as Record<string, string>)[key] = (r[at] ?? '').trim();
        return row;
    }).filter((r) => r.businessName || r.phone || r.tenantId || r.contactName);
}

/** Send an Excel file to the server, which reads it (nothing is saved): its rows, first = column titles. */
export async function readXlsx(file: File): Promise<string[][]> {
    const body = new FormData();
    body.append('file', file);
    const token = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
    const res = await fetch('/configuration/existing-tenants/read', {
        method: 'POST',
        body,
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
    });
    const json = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(json.message ?? `HTTP ${res.status}`);
    return json.rows ?? [];
}

/** Read the file the user picked: Excel (.xlsx) or CSV. */
export async function readSpreadsheet(file: File): Promise<ExistingRow[]> {
    if (/\.xlsx$/i.test(file.name)) return parseTable(await readXlsx(file));
    if (/\.csv$/i.test(file.name)) return parseCsv(await file.text());
    throw new Error('unsupported');
}

/** The Excel template, made by the server with one row per free shop. */
export const TEMPLATE_URL = '/configuration/existing-tenants/template';

function splitCsv(text: string, sep: string): string[][] {
    const rows: string[][] = [];
    let row: string[] = [];
    let field = '';
    let quoted = false;
    for (let i = 0; i < text.length; i++) {
        const ch = text[i]!;
        if (quoted) {
            if (ch === '"' && text[i + 1] === '"') {
                field += '"';
                i++;
            } else if (ch === '"') quoted = false;
            else field += ch;
        } else if (ch === '"') quoted = true;
        else if (ch === sep) {
            row.push(field);
            field = '';
        } else if (ch === '\n' || ch === '\r') {
            if (ch === '\r' && text[i + 1] === '\n') i++;
            row.push(field);
            rows.push(row);
            row = [];
            field = '';
        } else field += ch;
    }
    if (field !== '' || row.length) {
        row.push(field);
        rows.push(row);
    }
    return rows;
}

/** Server errors come back as "rows.3.phone": group them per row number. */
export function errorsByRow(errors: Record<string, string>): Record<number, Record<string, string>> {
    const out: Record<number, Record<string, string>> = {};
    for (const [key, message] of Object.entries(errors)) {
        const m = key.match(/^rows\.(\d+)\.(\w+)$/);
        if (!m) continue;
        (out[Number(m[1])] ??= {})[m[2]!] = message;
    }
    return out;
}

/** What the Existing tenants page receives from the server. */
export type Entered = {
    id: number;
    shopCode: string;
    zone: string | null;
    tenantId: string;
    businessName: string;
    contactName: string;
    phone: string;
    email: string;
    category: string;
    language: 'fr' | 'en';
    activity: string;
    note: string;
    monthlyRent: number;
    billingCycle: string;
    startDate: string;
    paidUpTo: string;
    caution: number;
    active: boolean;
    opening: { invoiceId: string; number: string; due: number; paid: number; dueDate: string } | null;
    signInSentAt: string | null;
};
export type FreeShop = { code: string; zone: string | null; monthlyRent: number };
export type TenantChoice = { id: string; contactName: string; phone: string };
