<script setup lang="ts">
import { Check, ChevronLeft, LoaderCircle, LocateFixed } from '@lucide/vue';
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { closeSheet, vibrate } from '../nav';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';
import { users } from '../../usersData';
import { zones } from '../../zonesData';
import { logCollectorChange } from '../../shopLogs';

// Add zone: same fields as the desktop form (name, district, address, town, coordinates, rent collection manager).
const props = defineProps<{ zoneId?: string }>();
const { pushToast } = useBoutikFlowStore();
const editing = props.zoneId ? zones.find((z) => z.id === props.zoneId) : undefined;
const managers = computed(() => users.filter((u) => u.active));
const f = reactive({
    name: '',
    location: '',
    address: '',
    town: '',
    lat: '',
    lng: '',
    managerId: editing?.managerId ?? managers.value[0]?.id ?? '',
});
if (editing)
    Object.assign(f, {
        name: editing.name,
        location: editing.location,
        address: editing.address,
        town: editing.town,
        lat: editing.lat === null ? '' : String(editing.lat),
        lng: editing.lng === null ? '' : String(editing.lng),
    });

const canSubmit = computed(() => f.name.trim().length > 0);

// Coordinates come from the phone's GPS (no typing).
const locating = ref(false);
const gpsError = ref('');
const accuracy = ref(0);
const hasFix = computed(() => f.lat !== '' && f.lng !== '');
function locate() {
    gpsError.value = '';
    if (!('geolocation' in navigator)) {
        gpsError.value = 'GPS is not available on this device.';
        return;
    }
    locating.value = true;
    navigator.geolocation.getCurrentPosition(
        (p) => {
            f.lat = String(p.coords.latitude);
            f.lng = String(p.coords.longitude);
            accuracy.value = Math.round(p.coords.accuracy);
            locating.value = false;
            vibrate(20);
        },
        (e) => {
            locating.value = false;
            gpsError.value =
                e.code === e.PERMISSION_DENIED
                    ? 'Location permission denied. Allow location access for this site and try again.'
                    : e.code === e.TIMEOUT
                      ? 'Could not get a position in time. Try again outdoors.'
                      : 'Position unavailable. Check that GPS is on.';
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
    );
}

function submit() {
    if (!canSubmit.value)
        return pushToast('Enter a zone name', undefined, 'amber');
    const data = {
        name: f.name.trim(),
        location: f.location.trim(),
        address: f.address.trim(),
        town: f.town.trim(),
        lat: f.lat === '' ? null : Number(f.lat),
        lng: f.lng === '' ? null : Number(f.lng),
        managerId: f.managerId,
    };
    const onError = (e: Record<string, string>) => {
        pushToast('Could not save', Object.values(e)[0] ?? 'Something went wrong', 'amber');
        router.reload();
    };
    if (editing) {
        if (editing.managerId !== data.managerId)
            logCollectorChange(editing.id, data.managerId);
        Object.assign(editing, data);
        router.patch(`/zones/${editing.id}`, data, { preserveScroll: true, onError });
        pushToast('Zone updated', data.name, 'emerald');
    } else {
        zones.push({ id: `zone-${Date.now()}`, ...data });
        router.post('/zones', data, { preserveScroll: true, onError });
        pushToast('Zone added', data.name, 'emerald');
    }
    vibrate(30);
    closeSheet();
}

const field =
    'h-12 w-full rounded-xl bg-[#e9eaee] px-4 text-[16px] outline-none transition-colors focus:bg-[#e1e3e8] placeholder:text-[#5c5f66]';
const label = 'mb-1.5 block text-[13px] font-medium text-[#44474e]';
</script>

<template>
    <div class="flex min-h-full flex-col">
        <!-- Top app bar -->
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
                {{ editing ? $t('Edit zone') : $t('Add zone') }}
            </h2>
        </header>

        <div class="flex-1 space-y-5 px-4 pt-1 pb-4">
            <p class="text-[13px] text-[#737373]">
                {{
                    $t('Where your shops are, and who collects the rent there.')
                }}
            </p>

            <section>
                <label :class="label" for="az-name">{{
                    $t('Zone name')
                }}</label>
                <input
                    id="az-name"
                    v-model="f.name"
                    :class="field"
                    :placeholder="$t('e.g. Central Market Plaza')"
                />
            </section>

            <section>
                <label :class="label" for="az-loc">{{
                    $t('Location / district')
                }}</label>
                <input
                    id="az-loc"
                    v-model="f.location"
                    :class="field"
                    :placeholder="$t('e.g. Bonanjo Commercial District')"
                />
            </section>

            <section>
                <label :class="label" for="az-addr">{{ $t('Address') }}</label>
                <input id="az-addr" v-model="f.address" :class="field" />
            </section>

            <section>
                <label :class="label" for="az-town">{{ $t('Town') }}</label>
                <input id="az-town" v-model="f.town" :class="field" />
            </section>

            <section>
                <p :class="label">{{ $t('Coordinates') }}</p>
                <button
                    type="button"
                    class="m-ripple flex h-12 w-full items-center justify-center gap-2 rounded-xl text-[15px] font-semibold transition disabled:opacity-60"
                    :class="
                        hasFix
                            ? 'bg-[#0071e3]/10 text-[#0071e3] shadow-[inset_0_0_0_1.5px_#0071e3]'
                            : 'bg-white shadow-[0_0_0_1px_rgba(0,0,0,.1)]'
                    "
                    :disabled="locating"
                    @click="locate"
                >
                    <LoaderCircle
                        v-if="locating"
                        :size="18"
                        class="animate-spin"
                    />
                    <Check v-else-if="hasFix" :size="18" :stroke-width="2.5" />
                    <LocateFixed v-else :size="18" class="text-[#0071e3]" />
                    {{
                        locating
                            ? $t('Getting your position…')
                            : hasFix
                              ? $t('Position captured · tap to refresh')
                              : $t('Use my current location (GPS)')
                    }}
                </button>
                <p
                    v-if="hasFix"
                    class="mt-2 text-[12.5px] text-[#737373] tabular-nums"
                >
                    {{ Number(f.lat).toFixed(5) }}, {{ Number(f.lng).toFixed(5)
                    }}<span v-if="accuracy"> · ±{{ accuracy }} m</span>
                </p>
                <p
                    v-if="gpsError"
                    class="mt-2 text-[12.5px] font-medium text-[#ef4444]"
                >
                    {{ gpsError }}
                </p>
                <p v-else-if="!hasFix" class="mt-2 text-[12px] text-[#737373]">
                    {{
                        $t(
                            'Stand at the zone entrance for the most accurate position.',
                        )
                    }}
                </p>
            </section>

            <section>
                <label :class="label" for="az-mgr">{{
                    $t('Rent collection manager')
                }}</label>
                <select id="az-mgr" v-model="f.managerId" :class="field">
                    <option v-for="u in managers" :key="u.id" :value="u.id">
                        {{ u.name }} · {{ $tr(u.role) }}
                    </option>
                </select>
            </section>
        </div>

        <!-- Sticky footer -->
        <div
            class="sticky bottom-0 border-t border-black/5 bg-[#f5f5f7] px-4 pt-3 pb-3"
        >
            <button
                class="m-ripple h-12 w-full rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white disabled:opacity-40"
                :disabled="!canSubmit"
                @click="submit"
            >
                {{ editing ? $t('Save changes') : $t('Add zone') }}
            </button>
        </div>
    </div>
</template>
