<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { loadLanguageAsync, trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

const page = usePage<{ locale: string }>();
const locale = computed(() => page.props.locale);

const switchTo = async (next: string) => {
    if (next === locale.value) return;
    await loadLanguageAsync(next);
    router.post(
        '/locale',
        { locale: next },
        { preserveScroll: true, preserveState: true },
    );
};
</script>

<template>
    <div
        class="flex items-center gap-0.5 rounded-lg bg-slate-100 p-0.5"
        role="group"
        :aria-label="trans('Language')"
    >
        <button
            v-for="l in ['en', 'fr']"
            :key="l"
            type="button"
            class="rounded-md px-2 py-1 text-xs font-semibold uppercase transition"
            :class="
                locale === l
                    ? 'bg-white text-slate-900 shadow-sm'
                    : 'text-slate-500 hover:text-slate-900'
            "
            @click="switchTo(l)"
        >
            {{ l }}
        </button>
    </div>
</template>
