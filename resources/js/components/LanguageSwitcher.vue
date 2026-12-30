<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { currentLocale, switchLocale } from '@/lib/locale';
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
                currentLocale === l
                    ? 'bg-white text-slate-900 shadow-sm'
                    : 'text-slate-500 hover:text-slate-900'
            "
            :aria-pressed="currentLocale === l"
            @click="switchLocale(l)"
        >
            {{ $tr(l) }}
        </button>
    </div>
</template>
