<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { AlertCircle, KeyRound, ShieldCheck } from '@lucide/vue';
import { computed, ref, watchEffect } from 'vue';
import AirbnbButton from '@/components/auth/AirbnbButton.vue';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/two-factor/login';
import type { TwoFactorConfigContent } from '@/types';

const showRecoveryInput = ref<boolean>(false);
const code = ref<string>('');
const formRef = ref<{ submit: () => void } | null>(null);

const authConfigContent = computed<TwoFactorConfigContent>(() => {
    if (showRecoveryInput.value) {
        return {
            title: 'Recovery code',
            description:
                'Please confirm access to your account by entering one of your emergency recovery codes.',
            buttonText: 'login using an authentication code',
        };
    }

    return {
        title: 'Authentication code',
        description:
            'Enter the authentication code provided by your authenticator application.',
        buttonText: 'login using a recovery code',
    };
});

watchEffect(() => {
    setLayoutProps({
        headerTitle: 'Two-factor authentication',
        title: authConfigContent.value.title,
        description: authConfigContent.value.description,
        backHref: '/login',
    });
});

const toggleRecoveryMode = (clearErrors: () => void): void => {
    showRecoveryInput.value = !showRecoveryInput.value;
    clearErrors();
    code.value = '';
};

const onComplete = (): void => formRef.value?.submit();
</script>

<template>
    <Head :title="$t('Two-factor authentication')" />

    <div class="flex flex-col">
        <template v-if="!showRecoveryInput">
            <Form
                ref="formRef"
                v-bind="store.form()"
                class="flex flex-col"
                reset-on-error
                @error="code = ''"
                #default="{ errors, processing, clearErrors }"
            >
                <input type="hidden" name="code" :value="code" />

                <div class="mb-2.5 flex items-center justify-between">
                    <label
                        for="otp"
                        data-airbnb-control="label"
                        class="inline-flex items-center gap-1.5 text-[12.5px] font-semibold text-[#1d1d1f]"
                    >
                        <ShieldCheck
                            class="size-3.5 text-[#6e6e73]"
                            :stroke-width="2"
                        />
                        {{ $t('Authentication code') }}
                    </label>
                    <span
                        class="text-[12px] font-medium tabular-nums"
                        :class="
                            code.length >= 6
                                ? 'text-[#248a3d]'
                                : 'text-[#6e6e73]'
                        "
                    >
                        {{ code.length }} / 6
                    </span>
                </div>

                <div
                    class="flex flex-col items-center"
                    :class="{ 'otp-shake': errors.code }"
                >
                    <InputOTP
                        id="otp"
                        v-model="code"
                        :maxlength="6"
                        :disabled="processing"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        pattern="^[0-9]+$"
                        autofocus
                        class="w-full justify-center gap-2 sm:gap-2.5"
                        @complete="onComplete"
                    >
                        <InputOTPGroup class="gap-1.5 sm:gap-2">
                            <InputOTPSlot
                                v-for="index in 3"
                                :key="index"
                                :index="index - 1"
                                :aria-invalid="!!errors.code"
                                :data-filled="code.length >= index"
                                class="h-13 w-11 rounded-[12px] border border-[#d2d2d7] bg-white text-[20px] font-semibold text-[#1d1d1f] tabular-nums shadow-none transition-all duration-150 first:rounded-[12px] first:border last:rounded-[12px] aria-invalid:border-[#d70015] aria-invalid:bg-[#fff5f5] aria-invalid:text-[#d70015] data-[active=true]:z-10 data-[active=true]:border-[#1d1d1f] data-[active=true]:bg-white data-[active=true]:shadow-[0_4px_14px_rgba(0,0,0,0.08)] data-[active=true]:ring-2 data-[active=true]:ring-[#1d1d1f] data-[active=true]:aria-invalid:border-[#d70015] data-[active=true]:aria-invalid:ring-[#d70015] data-[filled=true]:border-[#1d1d1f]/55 data-[filled=true]:bg-[#fbfbfd] sm:h-[60px] sm:w-[56px] sm:text-[23px]"
                            />
                        </InputOTPGroup>

                        <span
                            aria-hidden="true"
                            class="h-[2px] w-3 shrink-0 rounded-full bg-[#d2d2d7]"
                        />

                        <InputOTPGroup class="gap-1.5 sm:gap-2">
                            <InputOTPSlot
                                v-for="index in 3"
                                :key="index + 3"
                                :index="index + 2"
                                :aria-invalid="!!errors.code"
                                :data-filled="code.length >= index + 3"
                                class="h-13 w-11 rounded-[12px] border border-[#d2d2d7] bg-white text-[20px] font-semibold text-[#1d1d1f] tabular-nums shadow-none transition-all duration-150 first:rounded-[12px] first:border last:rounded-[12px] aria-invalid:border-[#d70015] aria-invalid:bg-[#fff5f5] aria-invalid:text-[#d70015] data-[active=true]:z-10 data-[active=true]:border-[#1d1d1f] data-[active=true]:bg-white data-[active=true]:shadow-[0_4px_14px_rgba(0,0,0,0.08)] data-[active=true]:ring-2 data-[active=true]:ring-[#1d1d1f] data-[active=true]:aria-invalid:border-[#d70015] data-[active=true]:aria-invalid:ring-[#d70015] data-[filled=true]:border-[#1d1d1f]/55 data-[filled=true]:bg-[#fbfbfd] sm:h-[60px] sm:w-[56px] sm:text-[23px]"
                            />
                        </InputOTPGroup>
                    </InputOTP>

                    <div
                        v-if="errors.code"
                        class="mt-3 flex items-center gap-1.5 text-[13px] font-medium text-[#d70015]"
                        role="alert"
                    >
                        <AlertCircle
                            class="size-4 shrink-0"
                            :stroke-width="2"
                        />
                        <span>{{ errors.code }}</span>
                    </div>
                </div>

                <AirbnbButton
                    type="submit"
                    class="mt-7"
                    :disabled="processing || code.length < 6"
                >
                    <Spinner v-if="processing" class="size-4 text-white" />
                    <span>{{ $t('Continue') }}</span>
                </AirbnbButton>

                <div
                    class="mt-6 border-t border-[#e8e8ed] pt-5 text-center text-[13.5px] text-[#6e6e73]"
                >
                    <span>{{ $t('or you can') }} </span>
                    <button
                        type="button"
                        class="cursor-pointer rounded-md px-1 py-0.5 font-semibold text-[#1d1d1f] underline underline-offset-4 transition-colors hover:bg-[#f5f5f7]"
                        @click="() => toggleRecoveryMode(clearErrors)"
                    >
                        {{ $t(authConfigContent.buttonText) }}
                    </button>
                </div>
            </Form>
        </template>

        <template v-else>
            <Form
                v-bind="store.form()"
                class="flex flex-col"
                reset-on-error
                #default="{ errors, processing, clearErrors }"
            >
                <div
                    class="relative rounded-[12px] border transition-colors"
                    :class="
                        errors.recovery_code
                            ? 'border-[#d70015] bg-[#fff5f5] focus-within:border-[#d70015] focus-within:bg-white focus-within:ring-1 focus-within:ring-[#d70015]'
                            : 'border-[#d2d2d7] bg-white focus-within:border-[#0071e3] focus-within:ring-1 focus-within:ring-[#0071e3]'
                    "
                >
                    <input
                        id="recovery_code"
                        name="recovery_code"
                        type="text"
                        placeholder=" "
                        v-focus
                        required
                        data-airbnb-control="input"
                        :aria-invalid="!!errors.recovery_code"
                        class="peer block h-[58px] w-full rounded-[11px] bg-transparent px-4 pt-[24px] pb-[8px] font-mono text-[15px] text-[#1d1d1f] outline-none"
                    />
                    <label
                        for="recovery_code"
                        data-airbnb-control="label"
                        class="pointer-events-none absolute top-[10px] left-4 origin-left text-[11.5px] font-medium transition-all duration-150 ease-out peer-placeholder-shown:top-1/2 peer-placeholder-shown:-translate-y-1/2 peer-placeholder-shown:text-[15.5px] peer-placeholder-shown:font-normal peer-focus:top-[10px] peer-focus:translate-y-0 peer-focus:text-[11.5px] peer-focus:font-medium"
                        :class="
                            errors.recovery_code
                                ? 'text-[#d70015]'
                                : 'text-[#6e6e73]'
                        "
                    >
                        {{ $t('Enter recovery code') }}
                    </label>
                    <KeyRound
                        class="pointer-events-none absolute top-1/2 right-4 size-4 -translate-y-1/2 text-[#6e6e73]"
                        :stroke-width="1.9"
                    />
                </div>

                <div
                    v-if="errors.recovery_code"
                    class="mt-2.5 flex items-center gap-1.5 text-[12.5px] font-medium text-[#d70015]"
                    role="alert"
                >
                    <AlertCircle class="size-4 shrink-0" :stroke-width="2" />
                    <span>{{ errors.recovery_code }}</span>
                </div>

                <AirbnbButton type="submit" class="mt-6" :disabled="processing">
                    <Spinner v-if="processing" class="size-4 text-white" />
                    <span>{{ $t('Continue') }}</span>
                </AirbnbButton>

                <div
                    class="mt-6 border-t border-[#e8e8ed] pt-5 text-center text-[13.5px] text-[#6e6e73]"
                >
                    <span>{{ $t('or you can') }} </span>
                    <button
                        type="button"
                        class="cursor-pointer rounded-md px-1 py-0.5 font-semibold text-[#1d1d1f] underline underline-offset-4 transition-colors hover:bg-[#f5f5f7]"
                        @click="() => toggleRecoveryMode(clearErrors)"
                    >
                        {{ $t(authConfigContent.buttonText) }}
                    </button>
                </div>
            </Form>
        </template>
    </div>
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
