<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

const props = withDefaults(
    defineProps<{
        type?: 'button' | 'submit' | 'reset';
        disabled?: boolean;
        class?: HTMLAttributes['class'];
    }>(),
    {
        type: 'submit',
        disabled: false,
    },
);
</script>

<template>
    <!-- Same look as the portal's primary buttons (bg-bf-accent / hover:bg-bf-accent-hover) -->
    <button
        :type="props.type"
        :disabled="props.disabled"
        data-airbnb-control="button"
        :class="
            cn(
                'relative inline-flex h-[48px] w-full cursor-pointer items-center justify-center gap-2.5 rounded-xl bg-bf-accent px-6 text-[15.5px] font-semibold tracking-[-0.01em] text-white shadow-sm shadow-blue-900/20 transition-[background-color,transform,opacity] duration-150 ease-out select-none hover:bg-bf-accent-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-bf-accent active:scale-[0.985] disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-45',
                props.class,
            )
        "
    >
        <span class="inline-flex items-center justify-center gap-2">
            <slot />
        </span>
    </button>
</template>
