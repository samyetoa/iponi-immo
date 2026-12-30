import { tr } from '@/lib/locale';
import type { ApexOptions } from 'apexcharts';
import { isDark } from './mobile/theme';

export const C = {
    accent: '#0071E3',
    green: '#34C759',
    orange: '#FF9500',
    red: '#FF3B30',
    indigo: '#5856D6',
    grey: '#c7c7cc',
};

/** 1 250 000 → 1.3M · 45 000 → 45k */
export const compact = (v: number) =>
    Math.abs(v) >= 1_000_000
        ? `${+(v / 1_000_000).toFixed(1)}M`
        : Math.abs(v) >= 1_000
          ? `${Math.round(v / 1_000)}k`
          : String(Math.round(v));

const MONTHS = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
];
export const monthLabel = (ym: string) =>
    `${tr(MONTHS[Number(ym.slice(5, 7)) - 1])} ${ym.slice(2, 4)}`;

/** Shared Apple-style chart defaults; pass overrides to merge on top. */
const baseOptionsRaw = (extra: ApexOptions = {}): ApexOptions => ({
    chart: {
        fontFamily: 'inherit',
        toolbar: { show: false },
        background: 'transparent',
        // Month names on date axes, in the language of the page.
        locales: [{ name: 'app', options: { months: MONTHS.map(tr), shortMonths: MONTHS.map(tr) } }],
        defaultLocale: 'app',
        foreColor: isDark.value ? 'rgba(235,235,245,.55)' : '#6e6e73',
        animations: { enabled: true, speed: 500 },
        ...extra.chart,
    },
    grid: {
        borderColor: isDark.value ? 'rgba(255,255,255,.08)' : '#e8e8ed',
        strokeDashArray: 4,
        padding: { left: 6, right: 6 },
        ...extra.grid,
    },
    dataLabels: { enabled: false },
    legend: {
        fontSize: '12px',
        fontWeight: 500,
        markers: { size: 5, shape: 'circle' },
        itemMargin: { horizontal: 10 },
        ...extra.legend,
    },
    tooltip: {
        theme: isDark.value ? 'dark' : 'light',
        ...extra.tooltip,
    },
    stroke: { width: 2, ...extra.stroke },
    ...Object.fromEntries(
        Object.entries(extra).filter(
            ([k]) =>
                !['chart', 'grid', 'legend', 'tooltip', 'stroke'].includes(k),
        ),
    ),
});

/** Mid grey that stays readable on both light and dark cards. */
const LABEL = '#8e8e93';

type AxisLike = { labels?: { style?: { colors?: unknown } } & Record<string, unknown>; title?: { style?: Record<string, unknown> } } & Record<string, unknown>;
const withLabelColor = <T extends AxisLike>(ax: T): T => ({
    ...ax,
    labels: { ...ax.labels, style: { colors: LABEL, ...ax.labels?.style } },
    ...(ax.title ? { title: { ...ax.title, style: { color: LABEL, ...ax.title.style } } } : {}),
});

/**
 * Shared chart defaults. Every axis label, axis title and legend entry gets an
 * explicit colour so the text is always visible, whatever the chart passes in.
 */
export const baseOptions = (extra: ApexOptions = {}): ApexOptions => {
    const o = baseOptionsRaw(extra);
    const x = o.xaxis as AxisLike | undefined;
    const y = o.yaxis as AxisLike | AxisLike[] | undefined;
    return {
        ...o,
        xaxis: withLabelColor(x ?? {}) as ApexOptions['xaxis'],
        yaxis: (Array.isArray(y) ? y.map(withLabelColor) : withLabelColor(y ?? {})) as ApexOptions['yaxis'],
        legend: { ...o.legend, labels: { colors: LABEL, ...o.legend?.labels } },
    };
};
