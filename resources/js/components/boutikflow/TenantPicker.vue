<script setup lang="ts">
import { computed, ref, watchEffect } from 'vue';
import type { TenantChoice } from './existingTenantsCsv';

/** Choose a tenant by typing part of their name or phone: matches show from 3 characters, never the whole list. */
const props = defineProps<{ choices: TenantChoice[]; inputClass: string }>();
const model = defineModel<string>();

const MIN = 3;
const MAX = 8;
const text = ref('');
const open = ref(false);
const active = ref(0);
const input = ref<HTMLInputElement | null>(null);

// Accents and case do not matter; phone numbers match with or without spaces.
const norm = (s: string) => s.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
const query = computed(() => norm(text.value.trim()));
const matches = computed(() => {
    if (query.value.length < MIN) return [];
    const digits = /^[\d\s+]+$/.test(query.value) ? query.value.replace(/\D/g, '') : '';
    return props.choices.filter((t) => norm(t.contactName).includes(query.value) || (digits !== '' && t.phone.replace(/\D/g, '').includes(digits))).slice(0, MAX);
});

const type = () => {
    model.value = '';
    open.value = true;
    active.value = 0;
};
const pick = (t: TenantChoice) => {
    model.value = t.id;
    text.value = `${t.contactName} · ${t.phone}`;
    open.value = false;
};
const enter = (event: KeyboardEvent) => {
    const match = open.value ? matches.value[active.value] : undefined;
    if (!match) return;
    event.preventDefault();
    pick(match);
};
const move = (by: number) => {
    if (matches.value.length) active.value = (active.value + by + matches.value.length) % matches.value.length;
};

// Typed text alone is not a choice: the form cannot be sent until a tenant is picked from the list.
watchEffect(() => input.value?.setCustomValidity(model.value ? '' : input.value.dataset.message ?? ''));
</script>

<template>
    <div class="relative">
        <input
            ref="input"
            v-model="text"
            type="text"
            autocomplete="off"
            role="combobox"
            :aria-expanded="open && query.length >= MIN"
            :class="inputClass"
            :data-message="$t('Choose a tenant')"
            :placeholder="$t('Type 3 letters of the name, or the phone')"
            required
            @input="type"
            @focus="open = true"
            @blur="open = false"
            @keydown.down.prevent="move(1)"
            @keydown.up.prevent="move(-1)"
            @keydown.enter="enter"
            @keydown.esc="open = false"
        />
        <ul v-if="open && !model && query.length >= MIN" role="listbox" class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white py-1 shadow-lg">
            <li v-for="(t, i) in matches" :key="t.id" role="option" :aria-selected="i === active" class="cursor-pointer px-3.5 py-2 text-sm" :class="i === active ? 'bg-slate-100' : ''" @mousedown.prevent="pick(t)" @mouseenter="active = i">
                <span class="font-medium text-slate-900">{{ t.contactName }}</span> <span class="text-slate-400">{{ t.phone }}</span>
            </li>
            <li v-if="!matches.length" class="px-3.5 py-2 text-sm text-slate-500">{{ $t('No tenant found') }}</li>
        </ul>
    </div>
</template>
