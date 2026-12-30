<script setup lang="ts">
export type Stat = {
    label: string;
    value: string | number;
    note?: string;
    tone?: string; // tailwind text colour class for the value
    onClick?: () => void;
};

defineProps<{ lead: Stat; items: Stat[] }>();
</script>

<template>
    <!-- Editorial KPI strip, set directly on the page canvas (no cards) -->
    <section class="border-b border-slate-200/70 pt-1 pb-6">
        <div class="flex flex-wrap items-start gap-x-10 gap-y-5">
            <component
                :is="lead.onClick ? 'button' : 'div'"
                type="button"
                class="min-w-[230px] text-left"
                @click="lead.onClick?.()"
            >
                <p class="text-[12px] font-medium text-slate-500">
                    {{ $t(lead.label) }}
                </p>
                <p
                    class="mt-1.5 text-[28px] leading-none font-normal tracking-[-0.03em] tabular-nums"
                    :class="lead.tone ?? 'text-slate-900'"
                >
                    {{ $tr(lead.value) }}
                    <span
                        v-if="lead.note"
                        class="ml-1.5 text-[13px] font-normal tracking-normal text-slate-400"
                        >{{ $t(lead.note) }}</span
                    >
                </p>
            </component>

            <div class="flex flex-1 flex-wrap items-stretch">
                <component
                    :is="s.onClick ? 'button' : 'div'"
                    v-for="s in items"
                    :key="s.label"
                    type="button"
                    class="min-w-[165px] flex-1 border-l border-slate-200 px-6 text-left"
                    @click="s.onClick?.()"
                >
                    <p class="text-[12px] font-medium text-slate-500">
                        {{ $t(s.label) }}
                    </p>
                    <p
                        class="mt-1.5 text-[20px] leading-none font-semibold tracking-[-0.02em] tabular-nums"
                        :class="s.tone ?? 'text-slate-900'"
                    >
                        {{ $tr(s.value) }}
                        <span
                            v-if="s.note"
                            class="ml-1.5 text-[12px] font-normal tracking-normal text-slate-400"
                            >{{ $t(s.note) }}</span
                        >
                    </p>
                </component>
            </div>
        </div>
    </section>
</template>
