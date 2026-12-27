<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { AlertCircle, ArrowLeft, CheckCircle2 } from '@lucide/vue';
import AuthDarkShell from '@/components/auth/AuthDarkShell.vue';
import TextLink from '@/components/TextLink.vue';
import { Spinner } from '@/components/ui/spinner';
import AuthBareLayout from '@/layouts/auth/AuthBareLayout.vue';
import { login } from '@/routes';
import { email } from '@/routes/password';

defineOptions({ layout: AuthBareLayout });

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head :title="$t('Forgot password')" />

    <AuthDarkShell>
        <h1
            class="mt-8 text-center text-[36px] leading-[1.08] font-extrabold tracking-[-0.035em]"
        >
            {{ $t('Forgot password?') }}
        </h1>

        <p class="mt-3 text-center text-[15px] leading-[1.6] text-white/70">
            {{
                $t(
                    "Enter your email and we'll send you a link to reset your password.",
                )
            }}
        </p>

        <div
            v-if="status"
            class="mt-6 flex w-full items-start gap-2.5 rounded-2xl border border-emerald-400/30 bg-emerald-400/10 px-4 py-3 text-[13.5px] font-medium text-emerald-300"
            role="status"
        >
            <CheckCircle2 class="mt-0.5 size-4 shrink-0" :stroke-width="2.1" />
            <span>{{ status }}</span>
        </div>

        <Form
            v-bind="email.form()"
            v-slot="{ errors, processing }"
            class="mt-8 flex w-full flex-col gap-3"
        >
            <div>
                <label for="email" class="sr-only">{{
                    $t('Email address')
                }}</label>
                <input
                    id="email"
                    type="email"
                    name="email"
                    required
                    v-focus
                    autocomplete="email"
                    :placeholder="$t('Email address')"
                    :aria-invalid="!!errors.email"
                    class="login-field"
                    :class="{ 'login-field-error': errors.email }"
                />
            </div>

            <p
                v-if="errors.email"
                class="flex items-start gap-1.5 px-2 text-[13px] leading-[1.4] font-medium text-[#ff8a8a]"
                role="alert"
            >
                <AlertCircle class="mt-px size-4 shrink-0" :stroke-width="2" />
                <span>{{ errors.email }}</span>
            </p>

            <button
                type="submit"
                :disabled="processing"
                data-test="email-password-reset-link-button"
                class="mt-3 inline-flex h-[52px] w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#f6f5ff] text-[16px] font-semibold text-[#1d1d30] shadow-[0_8px_24px_rgba(0,0,0,0.25)] transition-all hover:bg-white active:scale-[0.985] disabled:cursor-not-allowed disabled:opacity-60"
            >
                <Spinner v-if="processing" class="size-4" />
                <span>{{ $t('Email password reset link') }}</span>
            </button>
        </Form>

        <TextLink
            :href="login()"
            class="mt-7 inline-flex items-center gap-1.5 text-[13.5px] font-medium text-white/75 transition-colors hover:text-white"
        >
            <ArrowLeft class="size-4" :stroke-width="2" />
            {{ $t('Back to log in') }}
        </TextLink>
    </AuthDarkShell>
</template>
