<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    collected: number[];
    billed: number[];
    height?: number;
}>();
const W = 320;
const H = computed(() => props.height ?? 120);

const max = computed(
    () => Math.max(1, ...props.collected, ...props.billed) * 1.15,
);
const pts = (s: number[]) =>
    s.map(
        (v, i) =>
            [
                (i / (s.length - 1)) * W,
                H.value - (v / max.value) * H.value,
            ] as const,
    );
const smooth = (s: number[]) => {
    const p = pts(s);
    return p.reduce((d, [x, y], i) => {
        if (i === 0) return `M${x},${y}`;
        const [px, py] = p[i - 1];
        const c = (px + x) / 2;
        return `${d} C${c},${py} ${c},${y} ${x},${y}`;
    }, '');
};
const line = computed(() => smooth(props.collected));
const area = computed(() => `${line.value} L${W},${H.value} L0,${H.value} Z`);
const dash = computed(() => smooth(props.billed));
const last = computed(() => pts(props.collected).at(-1)!);
</script>

<template>
    <svg
        :viewBox="`0 0 ${W} ${H}`"
        class="m-reveal w-full overflow-visible"
        :style="{ height: H + 'px' }"
        preserveAspectRatio="none"
    >
        <defs>
            <linearGradient id="m-area" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#0071e3" stop-opacity=".32" />
                <stop offset="1" stop-color="#0071e3" stop-opacity="0" />
            </linearGradient>
        </defs>
        <line
            v-for="i in 4"
            :key="i"
            x1="0"
            :x2="W"
            :y1="((i - 1) / 3) * H"
            :y2="((i - 1) / 3) * H"
            stroke="rgba(60,60,67,.12)"
        />
        <path
            :d="dash"
            fill="none"
            stroke="#f97316"
            stroke-width="2"
            stroke-dasharray="5 5"
            vector-effect="non-scaling-stroke"
        />
        <path :d="area" fill="url(#m-area)" />
        <path
            :d="line"
            fill="none"
            stroke="#0071e3"
            stroke-width="3"
            stroke-linecap="round"
            vector-effect="non-scaling-stroke"
        />
        <circle
            :cx="last[0]"
            :cy="last[1]"
            r="5"
            fill="#fff"
            stroke="#0071e3"
            stroke-width="3"
        />
    </svg>
</template>

<style scoped>
.m-reveal {
    animation: m-reveal 1.1s cubic-bezier(0.32, 0.72, 0, 1) both;
}
@keyframes m-reveal {
    from {
        clip-path: inset(-10px 100% -10px 0);
    }
    to {
        clip-path: inset(-10px -10px -10px 0);
    }
}
</style>
