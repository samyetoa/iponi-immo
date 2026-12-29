/**
 * The spreadsheet of existing tenants (Configuration › Existing tenants): one row per shop.
 * Excel saves CSV with ";" in French and "," in English, so both are read. The server checks every value.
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
    ['Business name', 'businessName'],
    ['Contact person', 'contactName'],
    ['Phone', 'phone'],
    ['Email', 'email'],
    ['Language (fr/en)', 'language'],
    ['Activity', 'activity'],
    ['Monthly rent', 'monthlyRent'],
    ['Billing cycle', 'billingCycle'],
    ['Start date', 'startDate'],
    ['Paid up to (month)', 'paidUpTo'],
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

/** A ready-to-fill template with one example row, opened by Excel (";" + BOM for accents). */
export function templateCsv(): string {
    const example = [
        'A-001', 'Boutique Mballa', 'Marie Ngo', '677 98 76 54', '', 'fr', 'Vêtements', '20000', 'Monthly',
        '01/03/2023', '12/2026', '60000', '01/01/2027', 'Loyers août–oct. 2026 impayés', '40000',
    ];
    return '\ufeff' + [COLUMNS.map((c) => c[0]), example].map((r) => r.map(cell).join(';')).join('\r\n') + '\r\n';
}

const cell = (v: string) => (/[;",\n]/.test(v) ? `"${v.replace(/"/g, '""')}"` : v);

/** Read a CSV file's text into rows. Columns are found by their title, so their order does not matter. */
export function parseCsv(text: string): ExistingRow[] {
    const clean = text.replace(/^\ufeff/, '');
    const firstLine = clean.split(/\r?\n/, 1)[0] ?? '';
    const sep = (firstLine.match(/;/g)?.length ?? 0) >= (firstLine.match(/,/g)?.length ?? 0) ? ';' : ',';
    const table = splitCsv(clean, sep).filter((r) => r.some((c) => c.trim() !== ''));
    if (table.length < 2) return [];

    const norm = (s: string) => s.toLowerCase().replace(/[^a-z]/g, '');
    const header = table[0]!.map(norm);
    const index = COLUMNS.map(([title, key]) => {
        const at = header.findIndex((h) => h === norm(title) || h === norm(key) || (h.length > 3 && norm(title).startsWith(h)));
        return [key, at] as const;
    });

    return table.slice(1).map((r) => {
        const row = emptyRow();
        for (const [key, at] of index) if (at >= 0) (row as Record<string, string>)[key] = (r[at] ?? '').trim();
        return row;
    });
}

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
export type TenantChoice = { id: string; businessName: string; phone: string };
