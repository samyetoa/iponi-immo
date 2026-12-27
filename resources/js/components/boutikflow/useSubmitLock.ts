import { ref } from 'vue';

/**
 * Stops a form from being submitted twice (double click, Enter held down, slow network).
 * `run` executes the action once, then keeps the button locked for `ms` or until `unlock` is called.
 */
export function useSubmitLock(ms = 3000) {
    const locked = ref(false);
    let timer: ReturnType<typeof setTimeout> | undefined;
    const unlock = () => {
        clearTimeout(timer);
        locked.value = false;
    };
    const run = (action: () => void): boolean => {
        if (locked.value) return false;
        locked.value = true;
        timer = setTimeout(unlock, ms);
        action();
        return true;
    };

    return { locked, run, unlock };
}
