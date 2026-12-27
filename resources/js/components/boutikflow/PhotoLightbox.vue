<script setup lang="ts">
import { X } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps<{ list: string[]; start?: number }>();
const emit = defineEmits<{ close: [] }>();
const i = ref(props.start ?? 0);
const step = (d: number) => {
    i.value = (i.value + d + props.list.length) % props.list.length;
};
const onKey = (e: KeyboardEvent) => {
    if (e.key === 'Escape') emit('close');
    else if (e.key === 'ArrowLeft') step(-1);
    else if (e.key === 'ArrowRight') step(1);
};
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
</script>

<template>
    <Teleport to="body">
        <div
            class="fixed inset-0 z-[70] grid place-items-center bg-black/80 p-6"
            @click.self="emit('close')"
        >
            <button
                class="absolute top-5 right-5 grid h-10 w-10 place-items-center rounded-full bg-white/10 text-white transition hover:bg-white/20"
                :aria-label="$t('Close')"
                @click="emit('close')"
            >
                <X class="h-5 w-5" />
            </button>
            <button
                v-if="list.length > 1"
                class="absolute left-5 grid h-10 w-10 place-items-center rounded-full bg-white/10 text-xl text-white transition hover:bg-white/20"
                :aria-label="$t('Previous')"
                @click="step(-1)"
            >
                ‹
            </button>
            <img
                :src="list[i]"
                alt=""
                class="max-h-[88vh] max-w-[92vw] rounded-xl object-contain shadow-2xl"
            />
            <button
                v-if="list.length > 1"
                class="absolute right-5 grid h-10 w-10 place-items-center rounded-full bg-white/10 text-xl text-white transition hover:bg-white/20"
                :aria-label="$t('Next')"
                @click="step(1)"
            >
                ›
            </button>
            <p class="absolute bottom-5 text-[12px] text-white/70 tabular-nums">
                {{ i + 1 }} / {{ list.length }}
            </p>
        </div>
    </Teleport>
</template>
