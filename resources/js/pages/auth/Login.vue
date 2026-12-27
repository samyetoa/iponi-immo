<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { AlertCircle, CheckCircle2, Eye, EyeOff } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import AuthDarkShell from '@/components/auth/AuthDarkShell.vue';
import TextLink from '@/components/TextLink.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Spinner } from '@/components/ui/spinner';
import AuthBareLayout from '@/layouts/auth/AuthBareLayout.vue';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineOptions({ layout: AuthBareLayout });

const props = defineProps<{
    status?: string;
    canResetPassword: boolean;
    captchaSiteKey?: string | null;
}>();

const page = usePage<{ name?: string }>();
const appName = computed(() => page.props.name || 'BoutikFlow');
const showPassword = ref(false);

// Cloudflare Turnstile: only when the server has a site key. The widget adds its token to the form by itself.
type Turnstile = {
    render: (el: HTMLElement, o: Record<string, unknown>) => string;
    reset: (id?: string) => void;
};
const captchaEl = ref<HTMLElement | null>(null);
let widgetId: string | undefined;
const turnstile = () =>
    (window as unknown as { turnstile?: Turnstile }).turnstile;
const renderCaptcha = () => {
    if (!props.captchaSiteKey || !captchaEl.value || !turnstile()) return;
    widgetId = turnstile()!.render(captchaEl.value, {
        sitekey: props.captchaSiteKey,
        theme: 'dark',
        // Full width like the fields, and invisible unless Cloudflare needs a click.
        size: 'flexible',
        appearance: 'interaction-only',
    });
};
onMounted(() => {
    if (!props.captchaSiteKey) return;
    if (turnstile()) return renderCaptcha();
    const script = document.createElement('script');
    script.src =
        'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
    script.async = true;
    script.onload = renderCaptcha;
    document.head.appendChild(script);
});
// A token works once: ask for a new one after every failed attempt.
const resetCaptcha = () => turnstile()?.reset(widgetId);
const errorCount = computed(() => Object.keys(page.props.errors ?? {}).length);
watch(errorCount, (n) => n && resetCaptcha());
</script>

<template>
    <Head :title="$t('Log in')" />

    <AuthDarkShell>
        <!-- Headline -->
        <h1
            class="mt-6 text-center text-[40px] leading-[1.04] font-extrabold tracking-[-0.035em]"
        >
            <span class="block">{{ $t('Welcome') }}</span>
            <span class="block">{{ $t('to') }} {{ appName }}</span>
        </h1>

        <!-- Line-art doodles -->
        <svg
            aria-hidden="true"
            viewBox="0 0 360 170"
            class="doodles my-3 w-[105%] max-w-none text-white"
            fill="none"
            stroke="currentColor"
            stroke-width="5"
            stroke-linecap="round"
            stroke-linejoin="round"
        >
            <path d="M34 14 L56 40" />
            <path d="M2 58 L38 58" />
            <ellipse cx="62" cy="122" rx="44" ry="38" />
            <path d="M100 52 L124 78 M126 50 L102 80" />
            <circle cx="166" cy="62" r="15" />
            <path d="M150 118 L172 122 L162 100 Z" />
            <path d="M206 118 C 214 92, 224 128, 234 88 S 262 58, 290 36" />
            <path d="M276 92 L276 142 M252 104 L300 130 M252 130 L300 104" />
            <circle cx="332" cy="34" r="20" />
            <path d="M332 112 L348 112 L348 132" />
        </svg>

        <!-- Tagline -->
        <p class="text-center text-[16px] leading-[1.7] text-white/90">
            {{ $t('Made for managers.') }}<br />
            {{ $t('Designed for tenants.') }}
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
            v-bind="store.form()"
            :reset-on-success="['password']"
            v-slot="{ errors, processing }"
            class="mt-6 flex w-full flex-col gap-3"
        >
            <!-- Phone -->
            <div>
                <label for="phone" class="sr-only">{{
                    $t('Phone number')
                }}</label>
                <input
                    id="phone"
                    type="tel"
                    name="phone"
                    required
                    v-focus
                    :tabindex="1"
                    autocomplete="tel"
                    inputmode="tel"
                    :placeholder="$t('Phone number')"
                    :aria-invalid="!!errors.phone"
                    class="login-field"
                    :class="{ 'login-field-error': errors.phone }"
                />
            </div>

            <!-- Password -->
            <div class="relative">
                <label for="password" class="sr-only">{{
                    $t('Password')
                }}</label>
                <input
                    id="password"
                    :type="showPassword ? 'text' : 'password'"
                    name="password"
                    required
                    :tabindex="2"
                    autocomplete="current-password"
                    :placeholder="$t('Password')"
                    :aria-invalid="!!errors.password"
                    class="login-field pr-12"
                    :class="{ 'login-field-error': errors.password }"
                />
                <button
                    type="button"
                    tabindex="-1"
                    :aria-label="
                        showPassword ? $t('Hide password') : $t('Show password')
                    "
                    class="absolute top-1/2 right-4 -translate-y-1/2 cursor-pointer text-white/55 transition-colors hover:text-white"
                    @click="showPassword = !showPassword"
                >
                    <EyeOff
                        v-if="showPassword"
                        class="size-5"
                        :stroke-width="1.8"
                    />
                    <Eye v-else class="size-5" :stroke-width="1.8" />
                </button>
            </div>

            <div
                v-if="captchaSiteKey"
                ref="captchaEl"
                class="captcha w-full overflow-hidden rounded-xl empty:hidden"
            />

            <div
                v-if="errors.phone || errors.password || errors.captcha"
                class="flex flex-col gap-1.5 px-2"
                role="alert"
            >
                <p
                    v-for="msg in [errors.phone, errors.password, errors.captcha].filter(
                        Boolean,
                    )"
                    :key="msg"
                    class="flex items-start gap-1.5 text-[13px] leading-[1.4] font-medium text-[#ff8a8a]"
                >
                    <AlertCircle
                        class="mt-px size-4 shrink-0"
                        :stroke-width="2"
                    />
                    <span>{{ msg }}</span>
                </p>
            </div>

            <div class="mt-1 flex items-center justify-between gap-3 px-2">
                <label
                    for="remember"
                    class="group inline-flex cursor-pointer items-center gap-2.5 select-none"
                >
                    <Checkbox
                        id="remember"
                        name="remember"
                        :tabindex="3"
                        class="size-[18px] rounded-[5px] border-white/35 bg-transparent data-[state=checked]:border-white data-[state=checked]:bg-white data-[state=checked]:text-[#1d1d30]"
                    />
                    <span class="text-[13.5px] font-medium text-white/75">
                        {{ $t('Remember me') }}
                    </span>
                </label>

                <TextLink
                    v-if="canResetPassword"
                    :href="request()"
                    :tabindex="5"
                    class="text-[13.5px] font-medium text-white/75 underline decoration-white/30 underline-offset-4 transition-colors hover:text-white hover:decoration-white"
                >
                    {{ $t('Forgot your password?') }}
                </TextLink>
            </div>

            <button
                type="submit"
                :tabindex="4"
                :disabled="processing"
                data-test="login-button"
                class="mt-3 inline-flex h-[52px] w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#f6f5ff] text-[16px] font-semibold text-[#1d1d30] shadow-[0_8px_24px_rgba(0,0,0,0.25)] transition-all hover:bg-white active:scale-[0.985] disabled:cursor-not-allowed disabled:opacity-60"
            >
                <Spinner v-if="processing" class="size-4" />
                <span>{{
                    processing ? $t('Continuing…') : $t('Continue')
                }}</span>
            </button>

            <p
                class="mt-1 px-4 text-center text-[12px] leading-[1.5] text-white/50"
            >
                {{ $t("We'll send a 6-digit SMS code to confirm it's you.") }}
            </p>
        </Form>
    </AuthDarkShell>
</template>

<style scoped>
.doodles {
    opacity: 0.13;
}
</style>
