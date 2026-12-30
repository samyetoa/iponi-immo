<script setup lang="ts">
import { computed } from 'vue';

// Hero card for report pages: period pill, headline figure with its context line, progress ring, and a facts strip.
// No title here — the app bar already carries it.
const props = defineProps<{
    pill?: string;
    label: string;
    value: string;
    context?: string; // e.g. "of 1 200 000 FCFA billed"
    ring?: number; // 0–100, optional
    facts?: { label: string; value: string | number; tone?: string }[];
}>();
const R = 28;
const C = 2 * Math.PI * R;
const dash = computed(
    () => `${(Math.max(0, Math.min(100, props.ring ?? 0)) / 100) * C} ${C}`,
);
</script>

<template>
    <section class="overflow-hidden rounded-xl border border-black/10">
        <div class="flex items-center gap-3 p-4">
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2">
                    <p class="text-[12.5px] font-semibold text-[#737373]">
                        {{ $tr(label) }}
                    </p>
                    <span
                        v-if="pill"
                        class="rounded-full bg-[#0071e3]/10 px-2 py-0.5 text-[11px] font-semibold text-[#0071e3]"
                        >{{ $tr(pill) }}</span
                    >
                </div>
                <p
                    class="mt-1 text-[28px] leading-9 font-bold tracking-tight break-words tabular-nums"
                >
                    {{ $tr(value) }}
                </p>
                <p
                    v-if="context"
                    class="mt-0.5 text-[12.5px] leading-4 break-words text-[#737373]"
                >
                    {{ $tr(context) }}
                </p>
            </div>
            <div
                v-if="ring !== undefined"
                class="relative size-[72px] shrink-0"
            >
                <svg viewBox="0 0 68 68" class="size-full -rotate-90">
                    <circle
                        cx="34"
                        cy="34"
                        :r="R"
                        fill="none"
                        stroke="rgba(0,113,227,.14)"
                        stroke-width="7"
                    />
                    <circle
                        cx="34"
                        cy="34"
                        :r="R"
                        fill="none"
                        stroke="#0071e3"
                        stroke-width="7"
                        stroke-linecap="round"
                        :stroke-dasharray="dash"
                        class="transition-[stroke-dasharray] duration-700"
                    />
                </svg>
                <span
                    class="absolute inset-0 grid place-items-center text-[15px] font-bold tabular-nums"
                    >{{ $tr(ring) }}%</span
                >
            </div>
        </div>

        <dl
            v-if="facts?.length"
            class="grid divide-x divide-black/10 border-t border-black/10"
            :style="{
                gridTemplateColumns: `repeat(${facts.length}, minmax(0, 1fr))`,
            }"
        >
            <div v-for="f in facts" :key="f.label" class="min-w-0 px-3 py-2.5">
                <dt class="truncate text-[11px] text-[#737373]">
                    {{ $tr(f.label) }}
                </dt>
                <dd
                    class="truncate text-[13.5px] font-bold tabular-nums"
                    :style="f.tone ? { color: f.tone } : {}"
                >
                    {{ $tr(f.value) }}
                </dd>
            </div>
        </dl>
    </section>
</template>
