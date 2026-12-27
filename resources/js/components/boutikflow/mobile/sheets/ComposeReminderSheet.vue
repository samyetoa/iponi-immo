<script setup lang="ts">
import { ChevronLeft } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { closeSheet, vibrate } from '../nav';
import {
    CHANNELS,
    LEVELS,
    balanceOf,
    levelFor,
    reminderSettings,
    renderMessage,
    sendReminders,
} from '../../reminders';
import type { Channel, Level } from '../../reminders';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

// Compose a reminder: same options as the desktop modal (channels, tone, message).
const props = defineProps<{ invoiceIds: string[] }>();
const { state, getTenantById, pushToast } = useBoutikFlowStore();

const targets = computed(() =>
    state.invoices.filter((i) => props.invoiceIds.includes(i.id)),
);
const channels = ref<Channel[]>([...reminderSettings.channels]);
const tone = ref<'auto' | Level>('auto');
const custom = ref('');
const editing = ref(false);

const tenantName = (i: { tenantId: string }) =>
    getTenantById(i.tenantId)?.businessName ?? '—';
const total = computed(() =>
    targets.value.reduce((a, i) => a + balanceOf(i), 0),
);
const preview = computed(() => {
    const i = targets.value[0];
    return i
        ? renderMessage(
              tone.value === 'auto' ? levelFor(i.daysLate) : tone.value,
              i,
              tenantName(i),
          )
        : '';
});
watch(
    preview,
    (p) => {
        if (!editing.value) custom.value = p;
    },
    { immediate: true },
);
const toggleChannel = (c: Channel) => {
    channels.value = channels.value.includes(c)
        ? channels.value.filter((x) => x !== c)
        : [...channels.value, c];
};

const canSend = computed(
    () => targets.value.length > 0 && channels.value.length > 0,
);
function send() {
    if (!channels.value.length)
        return pushToast(
            'Pick a channel',
            'Choose at least one way to reach the tenant',
            'amber',
        );
    const single = targets.value.length === 1 && editing.value;
    const n = sendReminders(targets.value, getTenantById, {
        channels: channels.value,
        level: tone.value,
        message: single ? custom.value : undefined,
    });
    pushToast(
        `${n} reminder${n > 1 ? 's' : ''} logged`,
        `via ${channels.value.join(' + ')}. Delivery is simulated until a gateway is connected.`,
        'emerald',
    );
    vibrate(30);
    closeSheet();
}

const field =
    'w-full rounded-xl bg-[#e9eaee] px-4 text-[16px] outline-none transition-colors focus:bg-[#e1e3e8] placeholder:text-[#5c5f66]';
const label = 'mb-1.5 block text-[13px] font-medium text-[#44474e]';
const pill = (on: boolean) =>
    on
        ? 'bg-[#0071e3]/10 text-[#0071e3] shadow-[inset_0_0_0_1.5px_#0071e3]'
        : 'bg-white shadow-[0_0_0_1px_rgba(0,0,0,.08)]';
</script>

<template>
    <div class="pb-3">
        <div class="flex items-center gap-2 pr-2 pb-1 pl-1.5">
            <button
                :aria-label="$t('Close')"
                class="m-ripple grid size-10 shrink-0 place-items-center rounded-full"
                @click="closeSheet"
            >
                <ChevronLeft :size="24" :stroke-width="2.2" />
            </button>
            <h2 class="min-w-0 flex-1 truncate text-[17px] leading-6 font-bold">
                {{
                    targets.length === 1
                        ? $t('Remind :a', { a: tenantName(targets[0]!) })
                        : $t('Remind :a tenants', { a: String(targets.length) })
                }}
            </h2>
        </div>

        <div class="space-y-4 px-4 pt-2 pb-4">
            <p class="text-[13px] text-[#737373]">
                <b class="text-[15px] font-bold text-[#ef4444] tabular-nums">{{
                    formatFCFA(total)
                }}</b>
                {{ $t('overdue in total') }}
            </p>

            <section>
                <p :class="label">{{ $t('Channels') }}</p>
                <div class="grid grid-cols-3 gap-2">
                    <button
                        v-for="c in CHANNELS"
                        :key="c"
                        type="button"
                        class="min-h-11 rounded-xl px-1.5 text-[13.5px] font-semibold transition"
                        :class="pill(channels.includes(c))"
                        @click="toggleChannel(c)"
                    >
                        {{ c }}
                    </button>
                </div>
            </section>

            <section>
                <p :class="label">{{ $t('Tone') }}</p>
                <div class="grid grid-cols-2 gap-2">
                    <button
                        v-for="t in ['auto', ...LEVELS] as const"
                        :key="t"
                        type="button"
                        class="min-h-11 rounded-xl px-2 text-[13px] font-semibold transition"
                        :class="pill(tone === t)"
                        @click="
                            tone = t;
                            editing = false;
                        "
                    >
                        {{
                            t === 'auto'
                                ? $t('Automatic (by days late)')
                                : $t(t)
                        }}
                    </button>
                </div>
            </section>

            <section>
                <label :class="label" for="rm-msg">{{
                    targets.length > 1
                        ? $t('Message preview (personalised for each tenant)')
                        : $t('Message')
                }}</label>
                <textarea
                    id="rm-msg"
                    v-model="custom"
                    rows="4"
                    :readonly="targets.length > 1"
                    :class="field"
                    class="resize-none py-3 leading-relaxed"
                    @input="editing = true"
                />
            </section>
        </div>

        <div class="px-4">
            <button
                class="m-ripple h-12 w-full rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white disabled:opacity-40"
                :disabled="!canSend"
                @click="send"
            >
                {{ $t('Send') }}
            </button>
        </div>
    </div>
</template>
