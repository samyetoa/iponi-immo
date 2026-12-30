import { useBoutikFlowStore } from '@/components/boutikflow/useBoutikFlowStore';

const cancelled = (e: unknown) => e instanceof DOMException && e.name === 'AbortError';

/** Open the phone's share menu for a file. False when this browser cannot share files (the caller downloads it). */
export const shareFile = async (file: File): Promise<boolean> => {
    if (!navigator.canShare?.({ files: [file] })) return false;
    try {
        await navigator.share({ files: [file], title: file.name });
        return true;
    } catch (e) {
        return cancelled(e);
    }
};

/** Share a link, or copy it where there is no share menu. */
export const shareLink = async (path: string, title: string) => {
    const { pushToast } = useBoutikFlowStore();
    const url = new URL(path, window.location.origin).href;
    try {
        if (navigator.share) {
            await navigator.share({ title, url });
            return;
        }
        await navigator.clipboard.writeText(url);
        pushToast('Link copied', title, 'indigo');
    } catch (e) {
        if (!cancelled(e)) pushToast('Could not copy the link', url, 'amber');
    }
};
