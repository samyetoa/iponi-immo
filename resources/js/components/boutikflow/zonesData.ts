import { reactive } from 'vue';

export interface Zone {
    id: string; // matches the shops' complexId
    name: string;
    location: string; // district / neighbourhood
    address: string;
    town: string;
    /** Optional: null when the zone was created without its location. */
    lat: number | null;
    lng: number | null;
    managerId: string; // user responsible for rent collection
}

/** Filled from the server. */
export const zones = reactive<Zone[]>([]);

/** Free OpenStreetMap embed centred on a point (no API key needed). */
export const mapEmbedUrl = (lat: number, lng: number) => {
    const d = 0.004;
    return `https://www.openstreetmap.org/export/embed.html?bbox=${lng - d},${lat - d},${lng + d},${lat + d}&layer=mapnik&marker=${lat},${lng}`;
};
export const mapLink = (lat: number, lng: number) =>
    `https://www.openstreetmap.org/?mlat=${lat}&mlon=${lng}#map=18/${lat}/${lng}`;
