import { router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { TODAY } from './shared';

export const OP_TYPES = [
    'Repair',
    'Maintenance',
    'Cleaning',
    'Inspection',
    'Move-in',
    'Move-out',
    'Security',
] as const;
export type OpType = (typeof OP_TYPES)[number];
export const PRIORITIES = ['Low', 'Medium', 'High', 'Urgent'] as const;
export type Priority = (typeof PRIORITIES)[number];
export const STATUSES = ['Open', 'Scheduled', 'In progress', 'Done'] as const;
export type OpStatus = (typeof STATUSES)[number];

export interface WorkOrder {
    id: string;
    shopId: string;
    type: OpType;
    title: string;
    notes: string;
    priority: Priority;
    status: OpStatus;
    vendor: string;
    scheduledFor: string; // yyyy-mm-dd
    cost: number;
    createdAt: string;
    completedAt?: string;
    checklist: { label: string; done: boolean }[];
}

const CHECKLISTS: Partial<Record<OpType, string[]>> = {
    'Move-in': [
        'Walk-through with tenant',
        'Record meter readings',
        'Hand over keys and access cards',
        'Photograph condition',
        'Tenant signs the condition report',
    ],
    'Move-out': [
        'Walk-through with tenant',
        'Record meter readings',
        'Collect keys and access cards',
        'List damages and cleaning needed',
        'Settle the security deposit',
    ],
    Inspection: [
        'Electrical and lighting',
        'Plumbing and water points',
        'Shutter, locks and security',
        'Walls, floor and ceiling',
        'Fire safety equipment',
    ],
};

export const workOrders = reactive<WorkOrder[]>([]);
/** The phone screens load the list themselves: they set this to load it again after every save. */
let refresh: (() => void) | null = null;
export const onOrdersSaved = (reload: (() => void) | null) => {
    refresh = reload;
};

/** Replace the list with the work orders from the database. */
export const hydrateOperations = (rows: WorkOrder[]) => {
    workOrders.splice(0, workOrders.length, ...rows);
};

/** Save to the database; on error the page reloads the stored data. */
const persist = (
    method: 'post' | 'patch',
    url: string,
    data: Record<string, unknown>,
    onError: (m: string) => void,
) =>
    router[method](url, data as never, {
        preserveScroll: true,
        async: true,
        onSuccess: () => refresh?.(),
        onError: (e) => {
            onError(Object.values(e)[0] ?? 'Something went wrong');
            router.reload();
            refresh?.();
        },
    });

export const createWorkOrder = (
    p: {
        shopId: string;
        type: OpType;
        title: string;
        notes: string;
        priority: Priority;
        vendor: string;
        scheduledFor: string;
        cost: number;
    },
    onError: (m: string) => void = () => {},
) => {
    const wo: WorkOrder = {
        ...p,
        id: `wo-${Date.now()}`,
        status: p.scheduledFor && p.scheduledFor > TODAY ? 'Scheduled' : 'Open',
        createdAt: TODAY,
        checklist: (CHECKLISTS[p.type] ?? []).map((label) => ({
            label,
            done: false,
        })),
    };
    workOrders.unshift(wo);
    persist(
        'post',
        '/operations',
        {
            shopId: p.shopId,
            type: p.type,
            title: p.title,
            notes: p.notes,
            priority: p.priority,
            vendor: p.vendor,
            scheduledFor: p.scheduledFor || null,
            cost: p.cost,
        },
        onError,
    );
    return wo;
};

/** Edit the details of a work order (shop and type stay as created). */
export const updateWorkOrder = (
    id: string,
    p: {
        title: string;
        notes: string;
        priority: Priority;
        vendor: string;
        scheduledFor: string;
        cost: number;
    },
    onError: (m: string) => void = () => {},
) => {
    const wo = workOrders.find((w) => w.id === id);
    if (!wo) return;
    Object.assign(wo, p);
    persist(
        'patch',
        `/operations/${id.replace('wo-', '')}`,
        { ...p, scheduledFor: p.scheduledFor || null },
        onError,
    );
};

export const setOrderStatus = (
    id: string,
    status: OpStatus,
    onError: (m: string) => void = () => {},
) => {
    const wo = workOrders.find((w) => w.id === id);
    if (!wo) return;
    wo.status = status;
    wo.completedAt = status === 'Done' ? TODAY : undefined;
    if (status === 'Done') wo.checklist.forEach((c) => (c.done = true));
    persist(
        'patch',
        `/operations/${id.replace('wo-', '')}`,
        { status },
        onError,
    );
};

/** Save the ticked checklist items of a work order. */
export const saveChecklist = (
    wo: WorkOrder,
    onError: (m: string) => void = () => {},
) =>
    persist(
        'patch',
        `/operations/${wo.id.replace('wo-', '')}`,
        { checklist: wo.checklist },
        onError,
    );

export const isLate = (w: WorkOrder) =>
    w.status !== 'Done' && !!w.scheduledFor && w.scheduledFor < TODAY;
