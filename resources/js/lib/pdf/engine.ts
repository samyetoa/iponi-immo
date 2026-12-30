import { trans } from 'laravel-vue-i18n';
import { jsPDF } from 'jspdf';
import autoTable, { type CellHookData } from 'jspdf-autotable';

/**
 * Browser-side twin of App\Support\DocumentPdf: lays out a business document (invoice, receipt, report...) in the
 * template chosen in Settings > PDF templates (classic, modern or minimal), honouring paper, orientation, accent,
 * logo, signature and footer settings. Coordinates inside this file are PDF-style (origin bottom-left, y going up),
 * exactly like the server layout, and converted to jsPDF's top-left origin only when drawing.
 */

export type Rgb = [number, number, number];
export type Align = 'left' | 'right';

export interface PdfSettings {
    pdf: {
        templates: Record<string, string>;
        paper: string;
        orientation: string;
        accent: string;
        showLogo: boolean;
        showSignature: boolean;
        footer: string | null;
    };
    app: { company: string; currency: string; grace?: number; penalty?: number };
}

export interface Section {
    title: string;
    columns: [string, number, Align][];
    rows: string[][];
    total?: string[] | null;
}

export interface DocSpec {
    doc: string;
    title: string;
    number: string;
    badge?: [string, 'green' | 'amber' | 'red' | 'gray'] | null;
    meta?: [string, string][];
    from: { name: string; lines?: string[] };
    to: { heading?: string; name: string; lines?: string[] };
    facts?: [string, string][];
    columns: [string, number, Align][];
    rows: string[][];
    summary: [string, string, boolean][];
    sections?: Section[];
    notes?: [string, string][];
    signatures?: string[];
}

const TONES: Record<string, Rgb> = {
    green: [0.1, 0.6, 0.33],
    amber: [0.85, 0.52, 0.05],
    red: [0.84, 0.18, 0.18],
    gray: [0.45, 0.45, 0.48],
};
const INK: Rgb = [0.11, 0.11, 0.12];
const MARGIN = 40;

const hexToRgb = (hex: string): Rgb => {
    const m = /^#?([0-9a-f]{6})$/i.exec(hex.trim());
    if (!m) return [0, 0.443, 0.89];
    const n = parseInt(m[1], 16);
    return [(n >> 16) / 255, ((n >> 8) & 255) / 255, (n & 255) / 255];
};

/** Standard PDF fonts only know Latin-1: keep text printable. */
const clean = (s: string) =>
    String(s ?? '')
        .replace(/[   ]/g, ' ')
        .replace(/[‘’]/g, "'")
        .replace(/[“”]/g, '"');

export const money = (n: number, currency: string) =>
    `${Math.round(n)
        .toString()
        .replace(/\B(?=(\d{3})+(?!\d))/g, ' ')} ${currency}`.trim();

class Layout {
    readonly doc: jsPDF;
    readonly W: number;
    readonly H: number;
    private y = 0;
    private accent: Rgb;

    constructor(
        doc: jsPDF,
        private cfg: PdfSettings['pdf'],
        private app: PdfSettings['app'],
        private tpl: string,
    ) {
        this.doc = doc;
        this.W = doc.internal.pageSize.getWidth();
        this.H = doc.internal.pageSize.getHeight();
        this.accent = hexToRgb(cfg.accent);
    }

    // ── drawing primitives (PDF coordinates) ───────────────
    private col(c: Rgb) {
        return c.map((v) => Math.round(v * 255)) as Rgb;
    }
    private tint(t: number): Rgb {
        return this.accent.map((c) => c * t + (1 - t)) as Rgb;
    }
    rect(x: number, yBottom: number, w: number, h: number, c: Rgb) {
        this.doc.setFillColor(...this.col(c));
        this.doc.rect(x, this.H - yBottom - h, w, h, 'F');
    }
    text(
        x: number,
        y: number,
        s: string,
        size = 11,
        bold = false,
        gray = 0,
        rgb?: Rgb,
        align: Align = 'left',
    ) {
        this.doc.setFont('helvetica', bold ? 'bold' : 'normal');
        this.doc.setFontSize(size);
        this.doc.setTextColor(...this.col(rgb ?? [gray, gray, gray]));
        this.doc.text(clean(s), x, this.H - y, { align });
    }
    textRight(x: number, y: number, s: string, size = 11, bold = false, gray = 0, rgb?: Rgb) {
        this.text(x, y, s, size, bold, gray, rgb, 'right');
    }
    width(s: string, size: number, bold = false) {
        this.doc.setFont('helvetica', bold ? 'bold' : 'normal');
        this.doc.setFontSize(size);
        return this.doc.getTextWidth(clean(s));
    }
    /** Cut a text with an ellipsis until it fits the width. */
    fit(s: string, width: number, size: number, bold = false) {
        let t = clean(s);
        while (t !== '' && this.width(t, size, bold) > width) {
            t = t.slice(0, -2) + '…';
            if (t.length < 4) break;
        }
        return t;
    }
    wrap(s: string, width: number, size: number): string[] {
        this.doc.setFont('helvetica', 'normal');
        this.doc.setFontSize(size);
        return String(s)
            .split(/\r?\n/)
            .flatMap((p) => this.doc.splitTextToSize(clean(p), width) as string[]);
    }
    private titleSize(t: string, max: number) {
        return Math.min(max, 300 / Math.max(1, t.length * 0.7));
    }

    private newPage() {
        this.doc.addPage();
        this.y = this.H - 60;
    }

    // ── tables (autotable) ─────────────────────────────────
    private table(
        columns: [string, number, Align][],
        rows: string[][],
        opts: { fontSize: number; headSize: number; pad: number; total?: boolean; boldFirst: boolean },
    ) {
        const L = MARGIN;
        const R = this.W - MARGIN;
        const tpl = this.tpl;
        const weights = columns.reduce((a, c) => a + c[1], 0);
        const widths = columns.map((c) => ((R - L) * c[1]) / weights);
        const ink = this.col(INK);
        const accent = this.col(this.accent);
        const lastIdx = rows.length - 1;

        autoTable(this.doc, {
            startY: this.H - this.y,
            margin: { left: L, right: this.W - R, top: 60, bottom: 62 },
            tableWidth: R - L,
            theme: 'plain',
            head: [columns.map((c) => clean(c[0]).toUpperCase())],
            body: rows.map((r) => r.map((c) => clean(c))),
            showHead: 'everyPage',
            styles: {
                font: 'helvetica',
                fontSize: opts.fontSize,
                cellPadding: { top: opts.pad, bottom: opts.pad, left: 6, right: 4 },
                textColor: ink,
                lineWidth: 0,
                overflow: 'linebreak',
            },
            headStyles: {
                fontSize: opts.headSize,
                fontStyle: 'bold',
                textColor: tpl === 'modern' ? [255, 255, 255] : ink,
                fillColor: tpl === 'modern' ? accent : tpl === 'classic' ? this.col(this.tint(opts.total ? 0.1 : 0.14)) : false,
            },
            columnStyles: Object.fromEntries(columns.map((c, i) => [i, { cellWidth: widths[i], halign: c[2] }])),
            didParseCell: (d: CellHookData) => {
                if (d.section === 'head') {
                    d.cell.styles.halign = columns[d.column.index][2];
                    return;
                }
                if (d.column.index === 0 && opts.boldFirst) d.cell.styles.fontStyle = 'bold';
                if (tpl === 'modern' && !opts.total && d.row.index % 2 === 1) d.cell.styles.fillColor = [245, 246, 248];
                if (opts.total && d.row.index === lastIdx && this.hasTotal) {
                    d.cell.styles.fontStyle = 'bold';
                    d.cell.styles.fillColor = this.col(this.tint(0.07));
                }
            },
            didDrawCell: (d: CellHookData) => {
                const { x, y, width, height } = d.cell;
                if (d.section === 'body') {
                    this.doc.setDrawColor(230, 230, 235);
                    this.doc.setLineWidth(0.5);
                    this.doc.line(x, y + height, x + width, y + height);
                } else if (d.section === 'head' && tpl === 'minimal') {
                    this.doc.setDrawColor(...accent);
                    this.doc.setLineWidth(1);
                    this.doc.line(x, y + height, x + width, y + height);
                }
            },
        });
        const finalY = (this.doc as unknown as { lastAutoTable: { finalY: number } }).lastAutoTable.finalY;
        this.y = this.H - finalY;
    }
    private hasTotal = false;

    draw(s: DocSpec) {
        const { W, H } = this;
        const L = MARGIN;
        const R = W - MARGIN;
        const tpl = this.tpl;
        const company = this.cfg.showLogo ? this.app.company : '';

        this.doc.addPage();

        // ── Header ─────────────────────────────────────────
        if (tpl === 'modern') {
            this.rect(0, H - 96, W, 96, this.accent);
            this.text(L, H - 46, company, 17, true, 0, [1, 1, 1]);
            this.text(L, H - 62, trans('Property management'), 8.5, false, 0, [1, 1, 1]);
            const ts = this.titleSize(s.title, 22);
            this.text(R, H - 46, s.title, ts, true, 0, [1, 1, 1], 'right');
            this.textRight(R, H - 64, s.number, 11, false, 0, [1, 1, 1]);
            this.y = H - 96 - 26;
        } else {
            const col = tpl === 'minimal' ? INK : this.accent;
            this.text(L, H - 54, company, tpl === 'minimal' ? 14 : 18, true, 0, col);
            this.text(L, H - 68, trans('Property management'), 8.5, false, 0.45);
            if (tpl === 'minimal') {
                this.textRight(R, H - 52, s.title.toUpperCase().split('').join(' '), 9, true, 0.4);
                this.textRight(R, H - 68, s.number, 11, true, 0, INK);
                this.rect(L, H - 80, R - L, 0.6, [0.8, 0.8, 0.82]);
            } else {
                const ts = this.titleSize(s.title, 24);
                this.text(R, H - 54, s.title, ts, true, 0, this.accent, 'right');
                this.textRight(R, H - 70, s.number, 11, true, 0, INK);
                this.rect(L, H - 80, R - L, 2, this.accent);
            }
            this.y = H - 80 - 24;
        }

        // ── Status badge + meta ────────────────────────────
        const top = this.y;
        if (s.badge) {
            const tone = TONES[s.badge[1]] ?? TONES.gray;
            const w = this.width(s.badge[0], 9, true) + 18;
            this.rect(L, top - 4, w, 18, tone.map((c) => c * 0.14 + 0.86) as Rgb);
            this.text(L + 9, top + 1, s.badge[0], 9, true, 0, tone);
        }
        let my = top;
        for (const [k, v] of s.meta ?? []) {
            this.textRight(R - 130, my, k, 8.5, false, 0.45);
            this.textRight(R, my, this.fit(v, 125, 9.5, true), 9.5, true, 0, INK);
            my -= 15;
        }
        this.y = Math.min(top - 22, my - 4) - 8;

        // ── From / Bill to ─────────────────────────────────
        const half = (R - L - 20) / 2;
        const blocks: [string, string, string[]][] = [
            [trans('From'), s.from.name, s.from.lines ?? []],
            [s.to.heading ?? trans('Bill to'), s.to.name, s.to.lines ?? []],
        ];
        const bh = 22 + 14 + Math.max(blocks[0][2].length, blocks[1][2].length) * 12 + 8;
        blocks.forEach(([head, name, lines], i) => {
            const x = L + i * (half + 20);
            const bottom = this.y - bh;
            if (tpl === 'classic') {
                this.rect(x, bottom, half, bh, this.tint(0.07));
            } else if (tpl === 'modern') {
                this.rect(x, bottom, 3, bh, this.accent);
                this.rect(x + 3, bottom, half - 3, bh, [0.965, 0.968, 0.975]);
            }
            const pad = tpl === 'minimal' ? 0 : 12;
            this.text(x + pad, this.y - 16, head.toUpperCase(), 7.5, true, 0, tpl === 'minimal' ? [0.5, 0.5, 0.52] : this.accent);
            this.text(x + pad, this.y - 31, this.fit(name, half - 2 * pad, 11, true), 11, true, 0, INK);
            let ly = this.y - 44;
            for (const line of lines) {
                this.text(x + pad, ly, this.fit(line, half - 2 * pad, 9), 9, false, 0.35);
                ly -= 12;
            }
        });
        this.y -= bh + 18;

        // ── Key facts strip ────────────────────────────────
        if (s.facts?.length) {
            const lens = s.facts.map((f) => Math.max(9, f[1].length));
            const sum = lens.reduce((a, b) => a + b, 0);
            const unit = (R - L) / sum;
            this.rect(L, this.y - 30, R - L, 0.6, [0.85, 0.85, 0.87]);
            s.facts.forEach(([k, v], i) => {
                const cw = lens[i] * unit;
                const x = L + lens.slice(0, i).reduce((a, b) => a + b, 0) * unit;
                this.text(x, this.y - 14, k.toUpperCase(), 7, true, 0.5);
                this.text(x, this.y - 26, this.fit(v, cw - 8, 9.5, true), 9.5, true, 0, INK);
            });
            this.rect(L, this.y + 4, R - L, 0.6, [0.85, 0.85, 0.87]);
            this.y -= 50;
        }

        // ── Line items table ───────────────────────────────
        this.hasTotal = false;
        this.table(s.columns, s.rows, { fontSize: 9.5, headSize: 7.5, pad: 6, boldFirst: true });
        this.y -= 12;

        // ── Summary ────────────────────────────────────────
        const need = s.summary.length * 20 + 30;
        if (this.y < 60 + need + 120) this.newPage();
        const bw = 230;
        const bx = R - bw;
        this.y -= 8;
        for (const [k, v, strong] of s.summary) {
            if (strong) {
                this.y -= 10;
                if (tpl === 'modern') {
                    this.rect(bx, this.y - 8, bw, 26, this.accent);
                } else if (tpl === 'classic') {
                    this.rect(bx, this.y - 8, bw, 26, this.tint(0.14));
                    this.rect(bx, this.y + 18, bw, 1.5, this.accent);
                } else {
                    this.rect(bx, this.y + 18, bw, 1, this.accent);
                }
                const c: Rgb = tpl === 'modern' ? [1, 1, 1] : INK;
                this.text(bx + 10, this.y + 1, k, 11, true, 0, c);
                this.textRight(R - 10, this.y + 1, v, 12, true, 0, c);
                this.y -= 30;
            } else {
                this.text(bx + 10, this.y, k, 9.5, false, 0.4);
                this.textRight(R - 10, this.y, v, 9.5, false, 0, INK);
                this.y -= 18;
            }
        }

        // ── Context tables ─────────────────────────────────
        for (const sec of s.sections ?? []) {
            if (!sec.rows.length) continue;
            this.y -= 14;
            if (this.y < 190) this.newPage();
            this.text(L, this.y, sec.title.toUpperCase(), 7.5, true, 0, tpl === 'minimal' ? [0.5, 0.5, 0.52] : this.accent);
            this.y -= 12;
            const rows = sec.total ? [...sec.rows, sec.total] : sec.rows;
            this.hasTotal = !!sec.total;
            this.table(sec.columns, rows, { fontSize: 8.5, headSize: 7, pad: 4, total: true, boldFirst: true });
            this.hasTotal = false;
            this.y -= 8;
        }

        // ── Notes ──────────────────────────────────────────
        this.y -= 12;
        for (const [h, t] of s.notes ?? []) {
            const lines = this.wrap(t, R - L, 8.5);
            if (this.y - 14 - lines.length * 11 < 130) this.newPage();
            this.text(L, this.y, h.toUpperCase(), 7.5, true, 0, tpl === 'minimal' ? [0.5, 0.5, 0.52] : this.accent);
            this.y -= 13;
            for (const line of lines) {
                this.text(L, this.y, line, 8.5, false, 0.35);
                this.y -= 11;
            }
            this.y -= 8;
        }

        // ── Signature lines ────────────────────────────────
        if (s.signatures?.length && this.cfg.showSignature) {
            const sy = Math.max(80, Math.min(this.y - 30, 120));
            const sw = (R - L - 40 * (s.signatures.length - 1)) / s.signatures.length;
            s.signatures.forEach((label, i) => {
                const x = L + i * (sw + 40);
                this.rect(x, sy, sw, 0.7, [0.55, 0.55, 0.58]);
                this.text(x, sy - 11, label, 8, false, 0.45);
            });
        }
    }

    /** Footer on every page: footer text, generation stamp, page x of y. */
    footers() {
        const n = this.doc.getNumberOfPages();
        const L = MARGIN;
        const R = this.W - MARGIN;
        const d = new Date();
        const p = (x: number) => String(x).padStart(2, '0');
        const stamp = `${p(d.getDate())}/${p(d.getMonth() + 1)}/${d.getFullYear()} ${p(d.getHours())}:${p(d.getMinutes())}`;
        for (let i = 1; i <= n; i++) {
            this.doc.setPage(i);
            this.rect(L, 46, R - L, 0.6, [0.86, 0.86, 0.88]);
            if (this.cfg.footer) this.text(L, 32, this.cfg.footer, 8.5, false, 0.35);
            this.text(L, 20, trans('Generated by :company on :date', { company: this.app.company, date: stamp }), 7, false, 0.55);
            this.textRight(R, 32, trans('Page :page of :pages', { page: String(i), pages: String(n) }), 8.5, false, 0.35);
        }
    }
}

/** Build the PDF of one or several documents (each starts on a new page). */
export const buildPdf = (specs: DocSpec[], settings: PdfSettings): jsPDF => {
    const { pdf: cfg, app } = settings;
    const doc = new jsPDF({
        unit: 'pt',
        format: (cfg.paper || 'A4').toLowerCase(),
        orientation: cfg.orientation === 'landscape' ? 'landscape' : 'portrait',
    });
    // jsPDF starts with one empty page: every document adds its own, so drop it afterwards.
    let layout: Layout | null = null;
    for (const spec of specs) {
        layout = new Layout(doc, cfg, app, cfg.templates[spec.doc] ?? 'classic');
        layout.draw(spec);
    }
    doc.deletePage(1);
    layout?.footers();

    return doc;
};

export const openPdf = (doc: jsPDF, filename: string, mode: 'download' | 'open' = 'download') => {
    if (mode === 'open') {
        const url = URL.createObjectURL(doc.output('blob'));
        window.open(url, '_blank');
        setTimeout(() => URL.revokeObjectURL(url), 60_000);
    } else {
        doc.save(filename);
    }
};
