<script setup lang="ts">
import { ChevronLeft, ImagePlus, X } from '@lucide/vue';
import { MAX_PHOTOS } from '../../issuePhotos';
import { CATEGORIES } from '../../shopLogs';
import { useReportProblem } from '../../useReportProblem';
import { closeSheet, vibrate } from '../nav';

// The tenant's "Report a problem": same form as the desktop panel.
const { form, tenantShops, sending, canSend, addPhotos, send } =
    useReportProblem(() => {
        vibrate(30);
        closeSheet();
    });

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
        <header class="sticky top-0 z-10 flex h-14 shrink-0 items-center gap-1 bg-[#f5f5f7] pr-1 pl-1">
            <button
                :aria-label="$t('Close')"
                class="m-ripple grid size-12 shrink-0 place-items-center rounded-full"
                @click="closeSheet"
            >
                <ChevronLeft :size="24" :stroke-width="2" />
            </button>
            <h2 class="min-w-0 flex-1 truncate pl-1 text-[17px] leading-6 font-semibold text-[#171717]">
                {{ $t('Report a problem') }}
            </h2>
        </header>

        <div class="flex-1 space-y-5 px-4 pt-1 pb-4">
            <p class="text-[13px] text-[#737373]">
                {{ $t('The administration is notified and replies here.') }}
            </p>
            <section>
                <label :class="label" for="rp-shop">{{ $t('Shop') }}</label>
                <select id="rp-shop" v-model="form.shopId" :class="field">
                    <option v-for="s in tenantShops" :key="s.id" :value="s.id">
                        {{ s.code }} · {{ s.complexName }}
                    </option>
                </select>
            </section>
            <section>
                <label :class="label" for="rp-title">{{ $t('What is wrong?') }}</label>
                <input
                    id="rp-title"
                    v-model="form.title"
                    maxlength="255"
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
                        :class="pill(form.category === c)"
                        @click="form.category = c"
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
                        :class="pill(form.severity === s)"
                        @click="form.severity = s"
                    >
                        {{ $t(s) }}
                    </button>
                </div>
            </section>
            <section>
                <label :class="label" for="rp-detail">{{ $t('Details') }}</label>
                <textarea id="rp-detail" v-model="form.detail" rows="4" maxlength="2000" :class="field" class="h-auto resize-none py-3" />
            </section>
            <section>
                <p :class="label">{{ $t('Photos') }} · {{ form.photos.length }}/{{ MAX_PHOTOS }}</p>
                <div class="flex flex-wrap gap-2">
                    <div v-for="(ph, n) in form.photos" :key="n" class="relative size-20 overflow-hidden rounded-xl">
                        <img :src="ph" alt="" class="size-full object-cover" />
                        <button
                            type="button"
                            class="absolute top-0.5 right-0.5 grid size-7 place-items-center rounded-full bg-black/60 text-white"
                            :aria-label="$t('Remove photo')"
                            @click="form.photos.splice(n, 1)"
                        >
                            <X :size="14" />
                        </button>
                    </div>
                    <label
                        v-if="form.photos.length < MAX_PHOTOS"
                        class="grid size-20 place-items-center rounded-xl border border-dashed border-black/20 text-[#737373]"
                        :aria-label="$t('Add photos')"
                    >
                        <ImagePlus :size="20" />
                        <input type="file" accept="image/*" multiple class="sr-only" @change="addPhotos" />
                    </label>
                </div>
            </section>
        </div>

        <div class="sticky bottom-0 border-t border-black/5 bg-[#f5f5f7] px-4 pt-3 pb-3">
            <button
                class="m-ripple h-12 w-full rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white disabled:opacity-40"
                :disabled="!canSend"
                @click="send"
            >
                {{ sending ? $t('Sending…') : $t('Send report') }}
            </button>
        </div>
    </div>
</template>
