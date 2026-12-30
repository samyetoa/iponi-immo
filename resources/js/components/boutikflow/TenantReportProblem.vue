<script setup lang="ts">
import { ImagePlus, X } from '@lucide/vue';
import { watch } from 'vue';
import { MAX_PHOTOS } from './issuePhotos';
import { btnPrimary, inputCls, labelCls } from './shared';
import { CATEGORIES } from './shopLogs';
import SlideOver from './SlideOver.vue';
import { useReportProblem } from './useReportProblem';

const props = defineProps<{ open: boolean }>();
const emit = defineEmits<{ close: [] }>();
const { form, tenantShops, sending, canSend, addPhotos, send, reset } =
    useReportProblem(() => emit('close'));
watch(
    () => props.open,
    (o) => o && !form.title && reset(),
);
</script>

<template>
    <SlideOver
        :open="open"
        :title="$t('Report a problem')"
        :subtitle="$t('The administration is notified and replies here.')"
        @close="emit('close')"
    >
        <form id="report-form" class="space-y-4" @submit.prevent="send">
            <div>
                <label :class="labelCls" for="rp-shop">{{ $t('Shop') }}</label>
                <select id="rp-shop" v-model="form.shopId" required :class="inputCls">
                    <option v-for="s in tenantShops" :key="s.id" :value="s.id">
                        {{ s.code }} · {{ s.complexName }}
                    </option>
                </select>
            </div>
            <div>
                <label :class="labelCls" for="rp-title">{{ $t('What is wrong?') }}</label>
                <input
                    id="rp-title"
                    v-model="form.title"
                    required
                    maxlength="255"
                    :class="inputCls"
                    :placeholder="$t('Water leak under the sink')"
                />
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label :class="labelCls" for="rp-cat">{{ $t('Category') }}</label>
                    <select id="rp-cat" v-model="form.category" :class="inputCls">
                        <option v-for="c in CATEGORIES" :key="c" :value="c">{{ $t(c) }}</option>
                    </select>
                </div>
                <div>
                    <label :class="labelCls" for="rp-sev">{{ $t('Severity') }}</label>
                    <select id="rp-sev" v-model="form.severity" :class="inputCls">
                        <option v-for="s in ['Low', 'Medium', 'High'] as const" :key="s" :value="s">{{ $t(s) }}</option>
                    </select>
                </div>
            </div>
            <div>
                <label :class="labelCls" for="rp-detail">{{ $t('Details') }}</label>
                <textarea id="rp-detail" v-model="form.detail" rows="4" maxlength="2000" :class="inputCls" class="resize-none" />
            </div>
            <div>
                <p :class="labelCls">{{ $t('Photos') }} · {{ form.photos.length }}/{{ MAX_PHOTOS }}</p>
                <div class="flex flex-wrap gap-2">
                    <div v-for="(ph, n) in form.photos" :key="n" class="relative h-20 w-20 overflow-hidden rounded-xl ring-1 ring-slate-200">
                        <img :src="ph" alt="" class="h-full w-full object-cover" />
                        <button
                            type="button"
                            class="absolute top-0.5 right-0.5 grid h-5 w-5 place-items-center rounded-xl bg-black/60 text-white"
                            :aria-label="$t('Remove photo')"
                            @click="form.photos.splice(n, 1)"
                        >
                            <X class="h-3 w-3" />
                        </button>
                    </div>
                    <label
                        v-if="form.photos.length < MAX_PHOTOS"
                        class="grid h-20 w-20 cursor-pointer place-items-center rounded-xl border border-dashed border-slate-300 text-slate-400 transition hover:border-bf-accent hover:text-bf-accent"
                        :aria-label="$t('Add photos')"
                    >
                        <ImagePlus class="h-5 w-5" />
                        <input type="file" accept="image/*" multiple class="sr-only" @change="addPhotos" />
                    </label>
                </div>
            </div>
        </form>
        <template #footer>
            <button type="submit" form="report-form" :class="btnPrimary" class="w-full !rounded-xl" :disabled="!canSend">
                {{ sending ? $t('Sending…') : $t('Send report') }}
            </button>
        </template>
    </SlideOver>
</template>
