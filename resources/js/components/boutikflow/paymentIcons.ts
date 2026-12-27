import { Banknote, Landmark, Smartphone } from '@lucide/vue';
import type { Component } from 'vue';

/** Icon of each payment method. */
export const METHOD_ICON: Record<string, Component> = {
    Cash: Banknote,
    'Mobile Money': Smartphone,
    'Bank Transfer': Landmark,
};
