<script setup lang="ts">
import { useBoutikFlowStore } from './useBoutikFlowStore';

const { toasts } = useBoutikFlowStore();
const tones = {
    emerald: 'bg-bf-accent',
    amber: 'bg-[#FF9500]',
    indigo: 'bg-[#5856D6]',
};
</script>

<template>
    <Teleport to="body">
        <div
            class="pointer-events-none fixed right-4 bottom-4 z-[80] flex w-80 flex-col gap-2"
        >
            <TransitionGroup name="bf-fade">
                <div
                    v-for="t in toasts"
                    :key="t.id"
                    class="pointer-events-auto flex gap-3 rounded-xl border border-slate-200 bg-bf-surface/95 p-3.5 shadow-xl backdrop-blur-md"
                >
                    <span
                        class="mt-1 h-2.5 w-2.5 shrink-0 rounded-full"
                        :class="tones[t.tone]"
                    />
                    <div>
                        <p class="text-sm font-semibold text-slate-900">
                            {{ t.title }}
                        </p>
                        <p v-if="t.description" class="text-xs text-slate-500">
                            {{ $tr(t.description) }}
                        </p>
                    </div>
                </div>
            </TransitionGroup>
        </div>
    </Teleport>
</template>
