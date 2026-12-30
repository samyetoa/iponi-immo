import { router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { TODAY } from './shared';
import { users } from './usersData';
import { zones } from './zonesData';

export const CATEGORIES = [
    'Plumbing',
    'Electrical',
    'Security',
    'Cleanliness',
    'Structural',
    'Tenant complaint',
] as const;
export type Category = (typeof CATEGORIES)[number];
export type Severity = 'Low' | 'Medium' | 'High';
export type ReportStatus = 'Open' | 'In progress' | 'Resolved';

export interface ShopReport {
    id: string;
    shopId: string;
    title: string;
    detail: string;
    category: Category;
    severity: Severity;
    status: ReportStatus;
    reportedBy: string; // user id
    at: string;
    resolvedAt?: string;
    /** Photo evidence (compressed data URLs). */
    photos?: string[];
    /** Who is handling it. A new issue goes to an administrator. */
    assignedTo?: string;
    /** Discussion on the issue. */
    comments?: IssueComment[];
}
export interface IssueComment {
    id: string;
    by: string;
    text: string;
    internal: boolean;
    at: string;
}
export interface CollectorStint {
    userId: string;
    from: string;
    to: string | null;
}

const hash = (s: string, salt: number) => {
    let n = salt;
    for (const c of s) n = (n * 31 + c.charCodeAt(0)) >>> 0;
    return n;
};
const shift = (d: string, days: number) => {
    const x = new Date(`${d}T00:00:00`);
    x.setDate(x.getDate() + days);
    return x.toISOString().slice(0, 10);
};

/** Problem reports filed against shops. Filled from the database. */
export const reports = reactive<ShopReport[]>([]);
/** True once the issues come from the database, so changes are saved there and no sample issues are made up. */
let dbBacked = false;
/** Replace the issues with the ones stored in the database. */
export const hydrateReports = (list: ShopReport[]) => {
    dbBacked = true;
    reports.splice(
        0,
        reports.length,
        ...list.map((r) => ({
            ...r,
            resolvedAt: r.resolvedAt ?? undefined,
            assignedTo: r.assignedTo ?? undefined,
        })),
    );
};
const numeric = (id: string) => id.replace(/^iss-/, '');
/** Save to the database; on error the page reloads the stored data. */
const persist = (
    method: 'post' | 'patch',
    url: string,
    data: Record<string, unknown>,
    onError: (m: string) => void = () => {},
) =>
    dbBacked &&
    router[method](url, data as never, {
        preserveScroll: true,
        async: true,
        onError: (e) => {
            onError(Object.values(e)[0] ?? 'Something went wrong');
            router.reload();
        },
    });
/** Save changes made to an issue (status, severity, assignee, details, photos). */
export const saveIssue = (
    id: string,
    patch: Partial<
        Pick<
            ShopReport,
            | 'status'
            | 'severity'
            | 'category'
            | 'title'
            | 'detail'
            | 'assignedTo'
            | 'photos'
        >
    >,
    onError?: (m: string) => void,
) => persist('patch', `/issues/${numeric(id)}`, patch, onError);
export const saveComment = (
    id: string,
    text: string,
    internal: boolean,
    onError?: (m: string) => void,
) =>
    persist(
        'post',
        `/issues/${numeric(id)}/comments`,
        { text, internal },
        onError,
    );
/** A tenant's reply on an issue of their shop. */
export const saveTenantComment = (
    id: string,
    text: string,
    onError?: (m: string) => void,
) =>
    persist(
        'post',
        `/tenant/issues/${numeric(id)}/comments`,
        { text },
        onError,
    );
export const addReport = (
    r: Omit<ShopReport, 'id' | 'at' | 'status'>,
    onError?: (m: string) => void,
) => {
    persist(
        'post',
        '/issues',
        {
            shopId: r.shopId,
            title: r.title,
            detail: r.detail,
            category: r.category,
            severity: r.severity,
            photos: r.photos ?? [],
        },
        onError,
    );
    reports.unshift({
        ...r,
        assignedTo: r.assignedTo ?? r.reportedBy,
        id: `rep-${Date.now()}`,
        at: TODAY,
        status: 'Open',
    });
};

/** Who collected rent in each zone over time. Filled from the database. */
export const collectorLog = reactive<Record<string, CollectorStint[]>>({});
export const collectorsOf = (zoneId: string): CollectorStint[] =>
    collectorLog[zoneId] ?? (collectorLog[zoneId] = []);
/** Replace the collector history with the one stored in the database. */
export const hydrateCollectorLog = (
    log: Record<string, CollectorStint[]>,
) => {
    Object.keys(collectorLog).forEach((k) => delete collectorLog[k]);
    Object.assign(collectorLog, log);
};
export const logCollectorChange = (zoneId: string, newUserId: string) => {
    const log = collectorsOf(zoneId);
    if (log[0]?.userId === newUserId) return;
    if (log[0]) log[0].to = TODAY;
    log.unshift({ userId: newUserId, from: TODAY, to: null });
};
