<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ChevronLeft, Lock, ShieldCheck, Store } from '@lucide/vue';
import { computed } from 'vue';
import { home } from '@/routes';

const page = usePage<{ name?: string; locale?: string }>();
const appName = computed(() => page.props.name || 'BoutikFlow');

const props = defineProps<{
    title?: string;
    description?: string;
    headerTitle?: string;
    step?: number;
    totalSteps?: number;
    backHref?: InertiaLinkProps['href'];
}>();

const progressPercent = computed(() => {
    if (!props.step || !props.totalSteps || props.totalSteps <= 0) {
        return 0;
    }

    return Math.min(100, Math.max(0, (props.step / props.totalSteps) * 100));
});

const year = new Date().getFullYear();
</script>

<template>
    <Head>
        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link
            rel="preconnect"
            href="https://fonts.gstatic.com"
            crossorigin="anonymous"
        />
        <link
            href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap"
            rel="stylesheet"
        />
    </Head>

    <div
        class="airbnb-auth-shell flex min-h-dvh flex-col bg-[#f5f5f7] text-[#1d1d1f] [color-scheme:light]"
    >
        <!-- Subtle architectural daylight canvas layer -->
        <div
            aria-hidden="true"
            class="pointer-events-none fixed inset-0 overflow-hidden"
        >
            <!-- Soft vertical wash: pale blue fading into the page grey -->
            <div
                class="absolute inset-0 bg-[linear-gradient(180deg,#e6f0ff_0%,#f0f6ff_32%,#f5f5f7_72%)]"
            />
            <!-- Glow behind the logo -->
            <div
                class="absolute inset-x-0 top-0 h-[640px] bg-[radial-gradient(60%_60%_at_50%_8%,rgba(0,113,227,0.20)_0%,rgba(0,113,227,0.07)_45%,rgba(0,113,227,0)_75%)]"
            />
            <!-- Faint accent blobs for depth -->
            <div
                class="absolute top-1/3 -left-40 size-[460px] rounded-full bg-[radial-gradient(closest-side,rgba(88,166,255,0.18),rgba(88,166,255,0))]"
            />
            <div
                class="absolute top-[55%] -right-40 size-[520px] rounded-full bg-[radial-gradient(closest-side,rgba(0,88,185,0.12),rgba(0,88,185,0))]"
            />
            <div class="airbnb-grid-backdrop absolute inset-0" />
        </div>

        <!-- Centered Airbnb elevated card stage -->
        <main
            class="relative z-10 flex flex-1 flex-col items-center justify-center px-4 py-8 sm:px-6 sm:py-12"
        >
            <Link
                :href="home()"
                class="group mb-6 inline-flex items-center gap-2.5 rounded-full py-1 pr-2 transition-opacity hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#0071e3]"
            >
                <span
                    class="grid size-9 place-items-center rounded-[11px] bg-gradient-to-br from-[#0071e3] to-[#0058b9] text-white shadow-[0_4px_12px_rgba(0,113,227,0.28)] transition-transform duration-200 group-hover:scale-[1.03]"
                >
                    <Store class="size-[18px]" :stroke-width="2.1" />
                </span>
                <span
                    class="text-[19px] font-bold tracking-[-0.03em] text-[#1d1d1f]"
                >
                    {{ appName }}
                </span>
            </Link>

            <section
                class="airbnb-card w-full max-w-[540px] overflow-hidden rounded-[20px] border border-[#e8e8ed] bg-white shadow-[0_6px_28px_rgba(0,0,0,0.06),0_1px_3px_rgba(0,0,0,0.04)] sm:rounded-[24px]"
            >
                <!-- Card modal header bar -->
                <div
                    class="relative flex h-[62px] items-center justify-center border-b border-[#e8e8ed] px-6"
                >
                    <Link
                        v-if="props.backHref"
                        :href="props.backHref"
                        :aria-label="$t('Back')"
                        class="absolute left-4 inline-flex size-9 items-center justify-center rounded-full text-[#1d1d1f] transition-colors hover:bg-[#f5f5f7] focus-visible:outline-2 focus-visible:outline-[#0071e3]"
                    >
                        <ChevronLeft class="size-5" :stroke-width="2.2" />
                    </Link>

                    <span
                        class="text-[15px] font-bold tracking-[-0.015em] text-[#1d1d1f]"
                    >
                        {{
                            props.headerTitle
                                ? $t(props.headerTitle)
                                : props.title
                                  ? $t(props.title)
                                  : $t('Log in')
                        }}
                    </span>

                    <span
                        v-if="props.step && props.totalSteps"
                        class="absolute right-5 rounded-full bg-[#f5f5f7] px-2.5 py-1 text-[11.5px] font-semibold text-[#6e6e73] tabular-nums"
                    >
                        {{ props.step }} / {{ props.totalSteps }}
                    </span>

                    <!-- Progress hairline -->
                    <div
                        v-if="progressPercent > 0"
                        class="absolute inset-x-0 bottom-[-1px] h-[2px] bg-transparent"
                        aria-hidden="true"
                    >
                        <div
                            class="h-full bg-gradient-to-r from-[#0071e3] to-[#0058b9] transition-[width] duration-500 ease-out"
                            :style="{ width: `${progressPercent}%` }"
                        />
                    </div>
                </div>

                <!-- Card content body -->
                <div class="auth-form px-6 py-7 sm:px-8 sm:py-8">
                    <div v-if="props.title" class="mb-6">
                        <h1
                            class="text-[22px] leading-[1.25] font-semibold tracking-[-0.025em] text-[#1d1d1f] sm:text-[24px]"
                        >
                            {{ $t(props.title) }}
                        </h1>
                        <p
                            v-if="props.description"
                            class="mt-1.5 text-[14.5px] leading-[1.55] text-[#6e6e73]"
                        >
                            {{ $t(props.description) }}
                        </p>
                    </div>

                    <slot />
                </div>
            </section>

            <!-- Quiet hospitality trust strip -->
            <div
                class="mt-7 flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-[12px] font-medium text-[#6e6e73]"
            >
                <span class="inline-flex items-center gap-1.5">
                    <Lock class="size-3.5 text-[#6e6e73]" :stroke-width="2" />
                    {{ $t('Secure sign-in · Your data stays private') }}
                </span>
                <span
                    class="hidden h-1 w-1 rounded-full bg-[#d2d2d7] sm:inline-block"
                    aria-hidden="true"
                />
                <span class="inline-flex items-center gap-1.5">
                    <ShieldCheck
                        class="size-3.5 text-[#6e6e73]"
                        :stroke-width="2"
                    />
                    {{ $t('SMS-protected sign-in') }}
                </span>
            </div>
        </main>

        <!-- Minimalist Airbnb-style footer -->
        <footer
            class="relative z-10 border-t border-[#e8e8ed] bg-white/80 py-4 text-center text-[12px] text-[#6e6e73]"
        >
            <div
                class="mx-auto flex max-w-[1280px] flex-wrap items-center justify-center gap-x-3 gap-y-1 px-5"
            >
                <span>© {{ year }} {{ appName }}</span>
                <span aria-hidden="true">·</span>
                <span>{{ $t('Commercial rental, simplified') }}</span>
            </div>
        </footer>
    </div>
</template>

<style scoped>
.airbnb-auth-shell {
    --background: #ffffff;
    --foreground: #1d1d1f;
    --card: #ffffff;
    --card-foreground: #1d1d1f;
    --muted: #f5f5f7;
    --muted-foreground: #6e6e73;
    --border: #e8e8ed;
    --input: #d2d2d7;
    --ring: #0071e3;
    --primary: #0071e3;
    --primary-foreground: #ffffff;
    --destructive: #d70015;
    font-family:
        'OPPO Sans', 'OPPO Sans 4.0', 'Manrope', -apple-system,
        BlinkMacSystemFont, 'Segoe UI', sans-serif;
    -webkit-font-smoothing: antialiased;
}

.airbnb-grid-backdrop {
    background-image: radial-gradient(#d2d2d7 1px, transparent 1px);
    background-size: 28px 28px;
    mask-image: radial-gradient(
        ellipse 75% 65% at 50% 35%,
        rgba(0, 0, 0, 0.45) 0%,
        transparent 75%
    );
    -webkit-mask-image: radial-gradient(
        ellipse 75% 65% at 50% 35%,
        rgba(0, 0, 0, 0.45) 0%,
        transparent 75%
    );
}

.airbnb-card {
    animation: airbnb-card-in 0.36s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}

@keyframes airbnb-card-in {
    from {
        opacity: 0;
        transform: translateY(10px) scale(0.992);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

@media (prefers-reduced-motion: reduce) {
    .airbnb-card {
        animation: none;
    }
}

/* Harmonized fallback styling for secondary auth pages (ForgotPassword, ResetPassword, ConfirmPassword, VerifyEmail) */
.auth-form :deep(input[data-slot='input']:not([data-airbnb-control])) {
    height: 52px;
    width: 100%;
    border-radius: 10px;
    border: 1px solid #d2d2d7;
    background: #ffffff;
    padding: 0 14px;
    font-size: 15px;
    color: #1d1d1f;
    box-shadow: none;
    outline: none;
    transition:
        border-color 0.15s ease,
        box-shadow 0.15s ease;
}

.auth-form
    :deep(input[data-slot='input']:not([data-airbnb-control])::placeholder) {
    color: #aeaeb2;
}

.auth-form :deep(input[data-slot='input']:not([data-airbnb-control]):focus),
.auth-form
    :deep(input[data-slot='input']:not([data-airbnb-control]):focus-visible) {
    border-color: #0071e3;
    box-shadow:
        inset 0 0 0 1px #0071e3,
        0 0 0 4px rgba(0, 113, 227, 0.15);
    outline: none;
}

.auth-form :deep([data-slot='label']:not([data-airbnb-control])) {
    margin-bottom: 4px;
    display: block;
    font-size: 13px;
    font-weight: 600;
    color: #1d1d1f;
}

.auth-form :deep(button[type='submit']:not([data-airbnb-control])) {
    height: 48px;
    width: 100%;
    cursor: pointer;
    border-radius: 10px;
    border: 0;
    font-size: 15.5px;
    font-weight: 600;
    color: #ffffff;
    background: var(--color-bf-accent);
    box-shadow:
        0 1px 2px rgba(0, 0, 0, 0.08),
        0 6px 18px -6px rgba(0, 113, 227, 0.45);
    transition:
        transform 0.15s ease,
        box-shadow 0.2s ease,
        filter 0.2s ease;
}

.auth-form
    :deep(
        button[type='submit']:not([data-airbnb-control]):hover:not(:disabled)
    ) {
    background: var(--color-bf-accent-hover);
    box-shadow:
        0 2px 4px rgba(0, 0, 0, 0.1),
        0 10px 24px -6px rgba(0, 113, 227, 0.52);
}

.auth-form
    :deep(
        button[type='submit']:not([data-airbnb-control]):active:not(:disabled)
    ) {
    transform: scale(0.985);
}

.auth-form :deep(button[type='submit']:not([data-airbnb-control]):disabled) {
    opacity: 0.45;
    box-shadow: none;
    cursor: not-allowed;
}
</style>
