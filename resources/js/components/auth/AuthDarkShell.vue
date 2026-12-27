<script setup lang="ts">
import { Store } from '@lucide/vue';
import { onBeforeUnmount, onMounted } from 'vue';
import { chromeOverride } from '@/components/boutikflow/mobile/theme';

// Browser chrome (mobile address / status bar) and overscroll match the page background while it is shown.
let previous: string | null = null;
onMounted(() => {
    previous = chromeOverride.value;
    chromeOverride.value = '#1d1d30';
});
onBeforeUnmount(() => (chromeOverride.value = previous));
</script>

<template>
    <div
        class="login-shell relative flex min-h-dvh flex-col items-center justify-start overflow-hidden bg-[#1d1d30] px-6 pt-[max(2.5rem,env(safe-area-inset-top))] pb-[max(4rem,env(safe-area-inset-bottom))] text-white sm:justify-center sm:py-10"
    >
        <!-- Soft light behind the icon -->
        <div
            aria-hidden="true"
            class="pointer-events-none absolute inset-x-0 top-0 h-[420px] bg-[radial-gradient(55%_60%_at_50%_0%,rgba(0,113,227,0.28)_0%,rgba(0,113,227,0)_70%)]"
        />

        <div
            class="relative z-10 flex w-full max-w-[380px] flex-col items-center"
        >
            <!-- App icon -->
            <div
                class="grid size-[52px] place-items-center rounded-[15px] bg-gradient-to-br from-[#3d9bff] to-[#0058b9] text-white shadow-[0_10px_30px_rgba(0,113,227,0.45),inset_0_1px_0_rgba(255,255,255,0.35)]"
            >
                <Store class="size-6" :stroke-width="2.1" />
            </div>

            <slot />
        </div>
    </div>
</template>

<style scoped>
.login-shell {
    font-family:
        'Instrument Sans', ui-sans-serif, system-ui, -apple-system, 'Segoe UI',
        sans-serif;
    -webkit-font-smoothing: antialiased;
}

.login-shell :deep(.login-field) {
    display: block;
    height: 52px;
    width: 100%;
    border-radius: 0.75rem;
    border: 1px solid rgba(255, 255, 255, 0.12);
    background: rgba(255, 255, 255, 0.07);
    padding: 0 22px;
    font-size: 16px;
    color: #fff;
    outline: none;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease,
        box-shadow 0.15s ease;
}

.login-shell :deep(.login-field::placeholder) {
    color: rgba(255, 255, 255, 0.5);
}

.login-shell :deep(.login-field:focus) {
    border-color: rgba(255, 255, 255, 0.55);
    background: rgba(255, 255, 255, 0.11);
    box-shadow: 0 0 0 4px rgba(255, 255, 255, 0.08);
}

.login-shell :deep(.login-field-error) {
    border-color: #ff8a8a;
}

/* Keep browser autofill from turning the dark fields white */
.login-shell :deep(.login-field:-webkit-autofill) {
    -webkit-text-fill-color: #fff;
    caret-color: #fff;
    box-shadow: 0 0 0 100px #2b2b42 inset;
}
</style>
