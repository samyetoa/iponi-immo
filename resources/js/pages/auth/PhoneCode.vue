<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import {
    AlertCircle,
    CheckCircle2,
    Clock,
    RotateCw,
    Smartphone,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AuthDarkShell from '@/components/auth/AuthDarkShell.vue';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Spinner } from '@/components/ui/spinner';
import AuthBareLayout from '@/layouts/auth/AuthBareLayout.vue';
import { login } from '@/routes';
import {
    resend as resendRoute,
    verify as verifyRoute,
} from '@/routes/login/code';

defineOptions({ layout: AuthBareLayout });

const props = defineProps<{
    phone: string;
    length: number;
    status?: string;
}>();

const RESEND_SECONDS = 60;

const code = ref<string>('');
// Codes are case-insensitive: show what is typed in capitals, like in the SMS.
watch(code, (v) => {
    if (v !== v.toUpperCase()) code.value = v.toUpperCase();
});
const formRef = ref<{ submit: () => void } | null>(null);
const resending = ref(false);
const secondsLeft = ref(RESEND_SECONDS);
let timer: ReturnType<typeof setInterval> | undefined;

// One big dark tile per character, in the same glass style as the login fields.
const tile =
    'otp-tile h-[60px] min-w-0 max-w-[58px] flex-1 rounded-2xl border border-white/15 bg-white/[0.07] text-[26px] font-semibold text-white tabular-nums shadow-none transition-all duration-150 first:rounded-2xl first:border last:rounded-2xl aria-invalid:border-[#ff8a8a] aria-invalid:bg-[#ff8a8a]/10 aria-invalid:text-[#ff8a8a] data-[active=true]:z-10 data-[active=true]:border-white/60 data-[active=true]:bg-white/[0.13] data-[active=true]:ring-4 data-[active=true]:ring-white/10 data-[filled=true]:border-white/35 sm:h-[72px] sm:text-[30px]';
const half = computed(() => Math.floor(props.length / 2));
const isComplete = computed(() => code.value.length >= props.length);

const countdown = computed(() => {
    const m = Math.floor(secondsLeft.value / 60);
    const s = String(secondsLeft.value % 60).padStart(2, '0');

    return `${m}:${s}`;
});

// Progress ring circumference for 18px SVG countdown indicator
const RING_RADIUS = 7;
const RING_CIRCUMFERENCE = 2 * Math.PI * RING_RADIUS;
const ringOffset = computed(
    () => RING_CIRCUMFERENCE * (1 - secondsLeft.value / RESEND_SECONDS),
);

const startTimer = (): void => {
    clearInterval(timer);
    secondsLeft.value = RESEND_SECONDS;
    timer = setInterval(() => {
        if (secondsLeft.value > 0) {
            secondsLeft.value--;
        } else {
            clearInterval(timer);
        }
    }, 1000);
};

const resend = (): void => {
    resending.value = true;
    router.post(
        resendRoute.url(),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                code.value = '';
                startTimer();
            },
            onFinish: () => {
                resending.value = false;
            },
        },
    );
};

// Submit automatically as soon as the last character is typed or pasted.
const onComplete = (): void => formRef.value?.submit();

onMounted(startTimer);
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <Head :title="$t('Verification code')" />

    <AuthDarkShell>
        <h1 class="mt-6 text-center text-[34px] leading-[1.08] font-extrabold tracking-[-0.03em]">
            {{ $t('Check your phone') }}
        </h1>
        <p class="mt-3 text-center text-[15px] leading-[1.6] text-white/80">
            {{ $t('We sent a 6-character code to') }}
        </p>
        <span class="mt-2 inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/[0.07] px-3.5 py-1 text-[14px] font-semibold tracking-wide text-white tabular-nums">
            <Smartphone class="size-3.5 text-white/60" :stroke-width="2" />
            {{ props.phone }}
        </span>

        <div
            v-if="status"
            class="mt-6 flex w-full items-start gap-2.5 rounded-2xl border border-emerald-400/30 bg-emerald-400/10 px-4 py-3 text-[13.5px] font-medium text-emerald-300"
            role="status"
        >
            <CheckCircle2 class="mt-0.5 size-4 shrink-0" :stroke-width="2.1" />
            <span>{{ status }}</span>
        </div>

        <Form
            ref="formRef"
            :action="verifyRoute.url()"
            method="post"
            class="mt-7 flex w-full flex-col"
            @error="code = ''"
            #default="{ errors, processing }"
        >
            <input type="hidden" name="code" :value="code" />

            <div class="mb-3 flex items-center justify-between px-1">
                <label for="otp" class="text-[13px] font-semibold text-white/85">{{ $t('Verification code') }}</label>
                <span class="text-[12.5px] font-medium tabular-nums transition-colors" :class="isComplete ? 'text-emerald-300' : 'text-white/55'">
                    {{ code.length }} / {{ props.length }}
                </span>
            </div>

            <div class="flex flex-col items-center" :class="{ 'otp-shake': errors.code }">
                <InputOTP
                    id="otp"
                    v-model="code"
                    :maxlength="props.length"
                    :disabled="processing"
                    inputmode="text"
                    autocapitalize="characters"
                    autocomplete="one-time-code"
                    spellcheck="false"
                    pattern="^[A-Za-z0-9]+$"
                    autofocus
                    class="w-full justify-center gap-2"
                    @complete="onComplete"
                >
                    <InputOTPGroup class="w-full flex-1 gap-1.5 sm:gap-2">
                        <InputOTPSlot
                            v-for="i in half"
                            :key="i"
                            :index="i - 1"
                            :aria-invalid="!!errors.code"
                            :data-filled="code.length >= i"
                            :class="tile"
                        />
                    </InputOTPGroup>

                    <span aria-hidden="true" class="h-[2px] w-3 shrink-0 rounded-full bg-white/30" />

                    <InputOTPGroup class="w-full flex-1 gap-1.5 sm:gap-2">
                        <InputOTPSlot
                            v-for="i in props.length - half"
                            :key="i"
                            :index="half + i - 1"
                            :aria-invalid="!!errors.code"
                            :data-filled="code.length >= half + i"
                            :class="tile"
                        />
                    </InputOTPGroup>
                </InputOTP>

                <div v-if="errors.code" class="mt-4 flex w-full items-center justify-center gap-1.5 text-[13px] font-medium text-[#ff8a8a]" role="alert">
                    <AlertCircle class="size-4 shrink-0" :stroke-width="2" />
                    <span>{{ errors.code }}</span>
                </div>
            </div>

            <button
                type="submit"
                :disabled="processing || !isComplete"
                data-test="verify-otp-button"
                class="mt-7 inline-flex h-[52px] w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#f6f5ff] text-[16px] font-semibold text-[#1d1d30] shadow-[0_8px_24px_rgba(0,0,0,0.25)] transition-all hover:bg-white active:scale-[0.985] disabled:cursor-not-allowed disabled:opacity-60"
            >
                <Spinner v-if="processing" class="size-4" />
                <span>{{ processing ? $t('Verifying…') : $t('Verify and sign in') }}</span>
            </button>
        </Form>

        <div class="mt-7 flex w-full flex-col gap-3.5 border-t border-white/12 pt-6 text-[13.5px]">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div v-if="secondsLeft > 0" class="inline-flex items-center gap-2 text-white/65">
                    <svg class="size-[18px] -rotate-90" viewBox="0 0 18 18" aria-hidden="true">
                        <circle cx="9" cy="9" :r="RING_RADIUS" fill="none" stroke="rgba(255,255,255,0.15)" stroke-width="2" />
                        <circle cx="9" cy="9" :r="RING_RADIUS" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" :stroke-dasharray="RING_CIRCUMFERENCE" :stroke-dashoffset="ringOffset" class="transition-[stroke-dashoffset] duration-1000 ease-linear" />
                    </svg>
                    <span>{{ $t('Resend code in') }} <span class="font-semibold text-white tabular-nums">{{ countdown }}</span></span>
                </div>
                <div v-else class="flex items-center gap-1.5 text-white/65">
                    <span>{{ $t("Didn't get the code?") }}</span>
                    <button
                        type="button"
                        :disabled="resending"
                        class="inline-flex cursor-pointer items-center gap-1 rounded-md px-1.5 py-0.5 font-semibold text-white underline underline-offset-4 transition-colors hover:bg-white/10 disabled:pointer-events-none disabled:opacity-50"
                        @click="resend"
                    >
                        <RotateCw class="size-3.5" :class="{ 'animate-spin': resending }" :stroke-width="2.2" />
                        {{ $t('Resend code') }}
                    </button>
                </div>

                <Link :href="login()" class="rounded-md px-1.5 py-0.5 font-semibold text-white/85 underline decoration-white/30 underline-offset-4 transition-colors hover:text-white hover:decoration-white">
                    {{ $t('Wrong number? Go back') }}
                </Link>
            </div>

            <p class="inline-flex items-center gap-1.5 text-[12px] text-white/50">
                <Clock class="size-3.5 shrink-0" :stroke-width="2" />
                <span>{{ $t('The code expires in 10 minutes.') }}</span>
            </p>
        </div>
    </AuthDarkShell>
</template>

<style scoped>
.otp-shake {
    animation: otp-shake 0.42s cubic-bezier(0.36, 0.07, 0.19, 0.97) both;
}

@keyframes otp-shake {
    0%,
    100% {
        transform: translateX(0);
    }
    18%,
    54% {
        transform: translateX(-6px);
    }
    36%,
    72% {
        transform: translateX(6px);
    }
    88% {
        transform: translateX(-2px);
    }
}

@media (prefers-reduced-motion: reduce) {
    .otp-shake {
        animation: none;
    }
}
</style>
