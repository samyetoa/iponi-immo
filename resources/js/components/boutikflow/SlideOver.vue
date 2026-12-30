<script setup lang="ts">
import { X } from '@lucide/vue';

defineProps<{ open: boolean; title: string; subtitle?: string }>();
defineEmits<{ close: [] }>();
</script>

<template>
    <Teleport to="body">
        <Transition name="bf-fade">
            <div
                v-if="open"
                class="fixed inset-0 z-40 bg-black/30 backdrop-blur-[2px]"
                @click="$emit('close')"
            />
        </Transition>
        <Transition name="bf-slide">
            <aside
                v-if="open"
                class="fixed inset-y-0 right-0 z-50 flex w-full max-w-md flex-col border-l border-slate-200 bg-bf-surface/85 text-slate-900 shadow-2xl backdrop-blur-md"
            >
                <header
                    class="flex items-start justify-between border-b border-slate-200/80 px-6 py-5"
                >
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">
                            {{ $tr(title) }}
                        </h2>
                        <p v-if="subtitle" class="text-sm text-slate-500">
                            {{ $tr(subtitle) }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100"
                        @click="$emit('close')"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </header>
                <div class="bf-thin-scroll flex-1 overflow-y-auto px-6 py-5">
                    <slot />
                </div>
                <footer
                    v-if="$slots.footer"
                    class="border-t border-slate-200/80 px-6 py-4"
                >
                    <slot name="footer" />
                </footer>
            </aside>
        </Transition>
    </Teleport>
</template>

<style>
.bf-thin-scroll {
    scrollbar-width: thin;
    scrollbar-color: rgb(203 213 225) transparent;
}
.bf-thin-scroll::-webkit-scrollbar {
    width: 6px;
}
.bf-thin-scroll::-webkit-scrollbar-thumb {
    background: rgb(203 213 225);
    border-radius: 9999px;
}
.bf-thin-scroll::-webkit-scrollbar-track {
    background: transparent;
}
.bf-fade-enter-active,
.bf-fade-leave-active {
    transition: opacity 0.2s;
}
.bf-fade-enter-from,
.bf-fade-leave-to {
    opacity: 0;
}
.bf-slide-enter-active,
.bf-slide-leave-active {
    transition: transform 0.3s cubic-bezier(0.2, 0.8, 0.2, 1);
    will-change: transform;
}
.bf-slide-enter-from,
.bf-slide-leave-to {
    transform: translateX(100%);
}
/* Redrawing a blur on every frame makes panels and modals stutter: blur only once they are in place. */
.bf-fade-enter-active,
.bf-fade-leave-active,
.bf-slide-enter-active,
.bf-slide-leave-active {
    -webkit-backdrop-filter: none !important;
    backdrop-filter: none !important;
}
</style>
