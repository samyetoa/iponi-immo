<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { MailCheck } from '@lucide/vue';
import TextLink from '@/components/TextLink.vue';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        title: 'Check your inbox',
        description:
            'We just emailed you a verification link. Open it to confirm your address and finish setting up your account.',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head :title="$t('Email verification')" />

    <div
        class="mb-6 grid h-14 w-14 place-items-center rounded-2xl bg-[#0071E3]/10 text-[#0071E3] ring-8 ring-[#0071E3]/5"
    >
        <MailCheck class="h-7 w-7" :stroke-width="1.75" />
    </div>

    <div
        v-if="status === 'verification-link-sent'"
        class="mb-5 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700"
        role="status"
    >
        {{
            $t(
                'A new verification link has been sent to the email address you provided during registration.',
            )
        }}
    </div>

    <Form v-bind="send.form()" class="space-y-5" v-slot="{ processing }">
        <button
            type="submit"
            :disabled="processing"
            class="inline-flex items-center justify-center gap-2"
        >
            <Spinner v-if="processing" />
            {{ $t('Resend verification email') }}
        </button>

        <p class="text-center text-[14px] text-slate-500">
            {{ $t('Wrong account?') }}
            <TextLink
                :href="logout()"
                as="button"
                class="text-slate-900 underline underline-offset-4"
                >{{ $t('Log out') }}</TextLink
            >
        </p>
    </Form>
</template>
