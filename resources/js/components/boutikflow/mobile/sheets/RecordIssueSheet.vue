<script setup lang="ts">
import { ChevronLeft } from '@lucide/vue';
import { computed, reactive } from 'vue';
import { actingUser } from '../../access';
import { closeSheet, vibrate } from '../nav';
import { CATEGORIES, addReport } from '../../shopLogs';
import type { Category, Severity } from '../../shopLogs';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';
import { zones } from '../../zonesData';
import { users } from '../../usersData';

// Record an issue: same fields as the desktop modal (photos are added on desktop).
const { state, pushToast } = useBoutikFlowStore();
const f = reactive({
    shopId: state.shops[0]?.id ?? '',
    title: '',
    detail: '',
    category: 'Plumbing' as Category,
    severity: 'Medium' as Severity,
});
const canSubmit = computed(() => !!f.shopId && f.title.trim().length > 0);
const shop = computed(() => state.shops.find((s) => s.id === f.shopId));
const manager = computed(() =>
    users.find(
        (u) =>
            u.id ===
            zones.find((z) => z.id === shop.value?.complexId)?.managerId,
    ),
);

function submit() {
    if (!canSubmit.value)
        return pushToast('Enter what is wrong', undefined, 'amber');
    addReport({
        shopId: f.shopId,
        title: f.title.trim(),
        detail: f.detail.trim(),
        category: f.category,
        severity: f.severity,
        photos: [],
        reportedBy: actingUser.value.id,
    });
    pushToast(
        'Issue recorded',
        `${shop.value?.code} · ${f.title.trim()}`,
        'emerald',
    );
    vibrate(30);
    closeSheet();
}

const field =
    'h-12 w-full rounded-xl bg-[#e9eaee] px-4 text-[16px] outline-none transition-colors focus:bg-[#e1e3e8] placeholder:text-[#5c5f66]';
const label = 'mb-1.5 block text-[13px] font-medium text-[#44474e]';
const pill = (on: boolean) =>
    on
        ? 'bg-[#0071e3]/10 text-[#0071e3] shadow-[inset_0_0_0_1.5px_#0071e3]'
        : 'bg-white shadow-[0_0_0_1px_rgba(0,0,0,.08)]';
</script>

<template>
    <div class="flex min-h-full flex-col">
        <header
            class="sticky top-0 z-10 flex h-14 shrink-0 items-center gap-1 bg-[#f5f5f7] pr-1 pl-1"
        >
            <button
                :aria-label="$t('Close')"
                class="m-ripple grid size-12 shrink-0 place-items-center rounded-full"
                @click="closeSheet"
            >
                <ChevronLeft :size="24" :stroke-width="2" />
            </button>
            <h2
                class="min-w-0 flex-1 truncate pl-1 text-[17px] leading-6 font-semibold text-[#171717]"
            >
                {{ $t('Record an issue') }}
            </h2>
        </header>

        <div class="flex-1 space-y-5 px-4 pt-1 pb-4">
            <p class="text-[13px] text-[#737373]">
                {{ $t("It is added to the shop's issue log.") }}
            </p>

            <section>
                <label :class="label" for="is-shop">{{ $t('Shop') }}</label>
                <select id="is-shop" v-model="f.shopId" :class="field">
                    <option v-for="s in state.shops" :key="s.id" :value="s.id">
                        {{ s.code }} · {{ s.complexName }}
                    </option>
                </select>
            </section>

            <section>
                <label :class="label" for="is-title">{{
                    $t('What is wrong?')
                }}</label>
                <input
                    id="is-title"
                    v-model="f.title"
                    :class="field"
                    :placeholder="$t('Water leak under the sink')"
                />
            </section>

            <section>
                <p :class="label">{{ $t('Category') }}</p>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="c in CATEGORIES"
                        :key="c"
                        type="button"
                        class="min-h-10 rounded-xl px-3.5 text-[13.5px] font-semibold transition"
                        :class="pill(f.category === c)"
                        @click="f.category = c"
                    >
                        {{ $t(c) }}
                    </button>
                </div>
            </section>

            <section>
                <p :class="label">{{ $t('Severity') }}</p>
                <div class="grid grid-cols-3 gap-2">
                    <button
                        v-for="s in ['Low', 'Medium', 'High'] as const"
                        :key="s"
                        type="button"
                        class="min-h-11 rounded-xl px-1 text-[13.5px] font-semibold transition"
                        :class="pill(f.severity === s)"
                        @click="f.severity = s"
                    >
                        {{ $t(s) }}
                    </button>
                </div>
            </section>

            <section>
                <label :class="label" for="is-detail">{{
                    $t('Details')
                }}</label>
                <textarea
                    id="is-detail"
                    v-model="f.detail"
                    rows="4"
                    :class="field"
                    class="h-auto resize-none py-3"
                />
            </section>

            <p class="text-[12px] leading-5 text-[#737373]">
                {{ $t('Zone manager in charge') }}:
                <b class="font-semibold text-[#171717]">{{
                    manager?.name ?? '—'
                }}</b
                ><br />{{
                    $t('Reported by :a', { a: String(actingUser.name) })
                }}
            </p>
        </div>

        <div
            class="sticky bottom-0 border-t border-black/5 bg-[#f5f5f7] px-4 pt-3 pb-3"
        >
            <button
                class="m-ripple h-12 w-full rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white disabled:opacity-40"
                :disabled="!canSubmit"
                @click="submit"
            >
                {{ $t('Record issue') }}
            </button>
        </div>
    </div>
</template>
