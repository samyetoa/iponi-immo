import { reactive } from 'vue';

/**
 * "Select" mode of a phone list (administrators): while it is on, tapping a card ticks it instead of opening it.
 * Put `@click.capture="sel.tap($event, id)"` and `:class="sel.cls(id)"` on each card.
 */
export function useSelectMode() {
    const sel = reactive({
        on: false,
        ids: new Set<string>(),
        start() {
            sel.on = true;
            sel.ids = new Set();
        },
        stop() {
            sel.on = false;
            sel.ids = new Set();
        },
        toggle(id: string) {
            const next = new Set(sel.ids);
            if (next.has(id)) next.delete(id);
            else next.add(id);
            sel.ids = next;
        },
        /** Toggle every id shown, or untick them all when they are all ticked. */
        all(ids: string[]) {
            sel.ids = ids.every((id) => sel.ids.has(id))
                ? new Set()
                : new Set(ids);
        },
        tap(event: Event, id: string) {
            if (!sel.on) return;
            event.preventDefault();
            // Also stops the card's own click handler when the card itself is the button.
            event.stopImmediatePropagation();
            sel.toggle(id);
        },
        cls(id: string) {
            if (!sel.on) return '';
            return sel.ids.has(id)
                ? 'ring-2 ring-[#ef4444] bg-[#fef2f2]'
                : 'opacity-90';
        },
    });

    return sel;
}

export type SelectMode = ReturnType<typeof useSelectMode>;
