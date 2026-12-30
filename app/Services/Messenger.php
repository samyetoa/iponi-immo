<?php

namespace App\Services;

use App\Mail\BillingEmail;
use App\Models\MessagingProvider;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\Mail;

/**
 * How a person is told something: a tenant who gave an email address gets emails only, everyone else (tenants
 * without an email, administrators and other staff) gets SMS only. Nobody gets the same message both ways.
 */
class Messenger
{
    public const EMAIL = 'email';

    public const SMS = 'sms';

    public function __construct(private readonly SmsSender $sms, private readonly MessagingGate $gate) {}

    /** The one channel this person is told on. */
    public static function channelFor(?User $user): string
    {
        return $user && $user->isTenant() && $user->hasRealEmail() ? self::EMAIL : self::SMS;
    }

    /**
     * Send a short message on the person's channel: as the SMS text, or as an email with that subject and text.
     * While PAYMENT_MAIL_TEST_TO is set, emails go to that address instead. Throws when it cannot be sent.
     *
     * @return string the channel used
     */
    public function send(User $user, string $subject, string $text): string
    {
        if (self::channelFor($user) === self::EMAIL) {
            $this->email($user, new BillingEmail($subject, 'emails.notice', ['name' => $user->tenant?->contact_name ?: $user->name, 'text' => $text]));

            return self::EMAIL;
        }

        if (! $user->phone) {
            throw new \RuntimeException("User {$user->id} has no phone number.");
        }
        $this->sms->send($user->phone, $text);

        return self::SMS;
    }

    /** Email a prepared message to a person whose channel is email. Throws when it cannot be sent. */
    public function email(User $user, BillingEmail $mail): void
    {
        $to = config('services.payment_mail_test_to') ?: $user->email;
        $this->gate->send(MessagingProvider::EMAIL, $to, $mail->envelope()->subject, fn () => Mail::to($to)->send($mail));
    }
}
