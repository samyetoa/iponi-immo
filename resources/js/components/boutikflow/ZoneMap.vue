<script setup lang="ts">
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { Zone } from './zonesData';

const props = defineProps<{ zones: Zone[]; selectedId: string }>();
const emit = defineEmits<{ select: [id: string] }>();

const el = ref<HTMLDivElement | null>(null);
let map: L.Map | null = null;
const markers = new Map<string, L.Marker>();

const esc = (t: string) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;');
const icon = (z: Zone) =>
    L.divIcon({
        className: 'zm-icon',
        iconSize: [30, 38],
        iconAnchor: [15, 38],
        html: `<div class="zm-marker${z.id === props.selectedId ? ' is-active' : ''}"><svg viewBox="0 0 24 24" width="30" height="38"><path d="M12 22s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12z" fill="currentColor" stroke="#fff" stroke-width="1.5"/><circle cx="12" cy="10" r="2.6" fill="#fff"/></svg><span class="zm-label">${esc(z.name)}</span></div>`,
    });

/** A zone's map position, or null when its coordinates were never filled in. */
const pos = (z: Zone): [number, number] | null =>
    z.lat == null || z.lng == null || (!z.lat && !z.lng) ? null : [z.lat, z.lng];

const syncMarkers = () => {
    if (!map) return;
    const ids = new Set(props.zones.filter((z) => pos(z)).map((z) => z.id));
    for (const [id, m] of markers)
        if (!ids.has(id)) {
            m.remove();
            markers.delete(id);
        }
    for (const z of props.zones) {
        const at = pos(z);
        if (!at) continue;
        let m = markers.get(z.id);
        if (!m) {
            m = L.marker(at, { icon: icon(z) })
                .addTo(map)
                .on('click', () => emit('select', z.id));
            markers.set(z.id, m);
        } else {
            m.setLatLng(at).setIcon(icon(z));
        }
        m.setZIndexOffset(z.id === props.selectedId ? 1000 : 0);
    }
};

const goToSelected = (animate = true) => {
    const z = props.zones.find((x) => x.id === props.selectedId);
    const at = z ? pos(z) : null;
    if (!map || !at) return;
    if (animate) map.flyTo(at, 16, { duration: 0.8 });
    else map.setView(at, 16);
};

onMounted(() => {
    if (!el.value) return;
    map = L.map(el.value, { zoomControl: true, attributionControl: true });
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution:
            '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map);
    map.setView([4.049, 9.697], 15);
    syncMarkers();
    goToSelected(false);
});

watch(
    () => props.selectedId,
    () => {
        syncMarkers();
        goToSelected();
    },
);
watch(
    () => props.zones.map((z) => `${z.id}${z.name}${z.lat}${z.lng}`).join('|'),
    () => {
        syncMarkers();
        goToSelected(false);
    },
);

onBeforeUnmount(() => {
    map?.remove();
    map = null;
    markers.clear();
});
</script>

<template>
    <div ref="el" class="zone-map h-full min-h-[240px] w-full" />
</template>

<style>
.zone-map {
    z-index: 0;
    font-family: inherit;
}
.zm-icon {
    background: none;
    border: 0;
}
.zm-marker {
    position: relative;
    color: #8e8e93;
    cursor: pointer;
    filter: drop-shadow(0 2px 3px rgb(15 23 42 / 0.35));
    transition: color 0.2s;
}
.zm-marker.is-active {
    color: #0071e3;
}
.zm-marker svg {
    display: block;
}
.zm-label {
    position: absolute;
    bottom: 44px;
    left: 50%;
    transform: translateX(-50%);
    white-space: nowrap;
    background: #fff;
    color: #0f172a;
    font:
        600 11px/1 Manrope,
        system-ui,
        sans-serif;
    padding: 4px 8px;
    border-radius: 999px;
    box-shadow: 0 1px 4px rgb(15 23 42 / 0.2);
    display: none;
}
.zm-marker.is-active .zm-label,
.zm-marker:hover .zm-label {
    display: block;
}
</style>
