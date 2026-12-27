<script setup lang="ts">
import { computed } from 'vue';

interface Props {
    name?: string;
    size?: 'xs' | 'sm' | 'md' | 'lg' | 'xl';
    variant?: 'solid' | 'soft';
    imageUrl?: string;
}

const props = withDefaults(defineProps<Props>(), {
    name: '',
    size: 'md',
    variant: 'solid',
});

// Better initials logic (first + last name)
const getInitials = (name: string): string => {
    if (!name) return '??';

    const parts = name.trim().split(' ').filter(Boolean);

    if (parts.length === 0) return '??';

    if (parts.length === 1) {
        // Single name: take first 2 characters
        return name.substring(0, 2).toUpperCase();
    }

    // Multiple names: first letter of first + first letter of last
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
};

// Consistent color assignment based on name
const getAvatarColor = (name: string): string => {
    const solidColors = [
        'bg-red-500',
        'bg-blue-500',
        'bg-green-500',
        'bg-yellow-500',
        'bg-purple-500',
        'bg-pink-500',
        'bg-indigo-500',
        'bg-teal-500',
        'bg-orange-500',
        'bg-cyan-500',
    ];

    const softColors = [
        'bg-red-100 text-red-700',
        'bg-blue-100 text-blue-700',
        'bg-green-100 text-green-700',
        'bg-yellow-100 text-yellow-700',
        'bg-purple-100 text-purple-700',
        'bg-pink-100 text-pink-700',
        'bg-indigo-100 text-indigo-700',
        'bg-teal-100 text-teal-700',
        'bg-orange-100 text-orange-700',
        'bg-cyan-100 text-cyan-700',
    ];

    const colors = props.variant === 'soft' ? softColors : solidColors;

    // Use first character code for consistent color assignment
    const index = name.charCodeAt(0) % colors.length;
    return colors[index];
};

// Size classes
const sizeClasses = computed(() => {
    const sizes = {
        xs: 'w-6 h-6 text-xs',
        sm: 'w-8 h-8 text-xs',
        md: 'w-10 h-10 text-sm',
        lg: 'w-12 h-12 text-base',
        xl: 'w-16 h-16 text-lg',
    };
    return sizes[props.size];
});

// Computed values
const initials = computed(() => getInitials(props.name));
const avatarColor = computed(() => getAvatarColor(props.name));
const textColor = computed(() =>
    props.variant === 'solid' ? 'text-white' : '',
);
</script>

<template>
    <div
        :class="[
            'flex items-center justify-center rounded-full font-semibold transition-all',
            sizeClasses,
            textColor,
            avatarColor,
        ]"
    >
        <!-- Show image if provided -->
        <img
            v-if="imageUrl"
            :src="imageUrl"
            :alt="name"
            class="h-full w-full rounded-full object-cover"
        />
        <!-- Show initials if no image -->
        <span v-else>{{ initials }}</span>
    </div>
</template>
