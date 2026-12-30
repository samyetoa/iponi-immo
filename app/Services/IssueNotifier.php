<?php

namespace App\Services;

use App\Enums\IssueStatus;
use App\Enums\LeaseStatus;
use App\Models\Issue;
use App\Models\IssueComment;
use App\Models\Lease;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\BillingEvent;
use App\Services\Sms\SmsSender;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tells the other side what happens to a shop issue. Issues are between the administrators and the tenant of the
 * shop: zone managers and other staff are never told.
 *
 * - Opened by the administration: the tenant gets the bell and a message (email if they gave one, else SMS).
 * - Reported by the tenant: every administrator gets the bell and an SMS (administrators get no emails).
 * - Closed (Resolved): the tenant gets the bell and a message. In progress or reopened: the bell only.
 * - Reply: the bell only, on the other side. Internal notes are never announced.
 *
 * Never fails the caller: an SMS or email that cannot be sent is reported.
 */
class IssueNotifier
{
    public function __construct(private readonly SmsSender $sms, private readonly Messenger $messenger) {}

    public function opened(Issue $issue): void
    {
        $this->tellTenant($issue, fn () => [
            __('Issue opened · shop :shop', ['shop' => $issue->shop->code]), $issue->title, 'orange',
            __('Iponi Immo: an issue was opened for your shop :shop: ":title". Sign in to follow it and reply.', $this->about($issue)),
        ]);
    }

    public function statusChanged(Issue $issue): void
    {
        $this->tellTenant($issue, fn () => match ($issue->status) {
            IssueStatus::Resolved => [
                __('Issue resolved · shop :shop', ['shop' => $issue->shop->code]), $issue->title, 'green',
                __('Iponi Immo: the issue ":title" for your shop :shop is resolved and closed.', $this->about($issue)),
            ],
            IssueStatus::InProgress => [__('Issue in progress · shop :shop', ['shop' => $issue->shop->code]), $issue->title, 'orange', null],
            IssueStatus::Open => [__('Issue reopened · shop :shop', ['shop' => $issue->shop->code]), $issue->title, 'orange', null],
        });
    }

    public function reported(Issue $issue, Tenant $tenant): void
    {
        $title = __('Problem reported · :tenant', ['tenant' => $tenant->displayName()]);
        $text = __('Iponi Immo: :tenant reported a problem in shop :shop: ":title".', [...$this->about($issue), 'tenant' => Str::limit($tenant->displayName(), 40)]);

        foreach ($this->administrators() as $admin) {
            $this->bell($admin, $title, $this->detail($issue, $issue->title), 'red');
            // The hidden emergency account is not a person on duty, and an administrator can turn SMS alerts off: bell only.
            if ($admin->is_super_admin || ! $admin->sms_alerts) {
                continue;
            }
            $this->text($admin, $text);
        }
    }

    public function replied(IssueComment $comment, bool $fromTenant): void
    {
        if ($comment->internal) {
            return;
        }

        $issue = $comment->issue;
        $reply = Str::limit($comment->text, 120);

        if (! $fromTenant) {
            $this->tellTenant($issue, fn () => [__('New reply · :title', ['title' => $issue->title]), $this->detail($issue, $reply), 'orange', null]);

            return;
        }

        foreach ($this->administrators() as $admin) {
            $this->bell($admin, __('Tenant replied · :title', ['title' => $issue->title]), $this->detail($issue, $reply), 'orange');
        }
    }

    /**
     * The tenant in the shop now, if they can see the issue: they only see those opened since they moved in.
     *
     * @param  Closure(): array{string, string, string, ?string}  $message  title, detail, tone and message text (null: bell only), in the tenant's language
     */
    private function tellTenant(Issue $issue, Closure $message): void
    {
        $tenant = Lease::with('tenant.user')->where('shop_id', $issue->shop_id)->where('status', LeaseStatus::Active->value)
            ->whereDate('start_date', '<=', $issue->created_at->toDateString())->latest('id')->first()?->tenant;
        if (! $tenant?->user) {
            return;
        }

        $previous = App::getLocale();
        App::setLocale($tenant->language ?: config('app.locale'));
        try {
            [$title, $detail, $tone, $sms] = $message();
            $this->bell($tenant->user, $title, $detail, $tone);
            if ($sms !== null) {
                $user = $tenant->user;
                $this->quietly(fn () => $this->messenger->send($user, $title, $sms));
            }
        } finally {
            App::setLocale($previous);
        }
    }

    /** @return Collection<int, User> */
    private function administrators(): Collection
    {
        return User::where('active', true)->whereHas('role', fn ($q) => $q->where('name', 'Administrator'))->get();
    }

    /** @return array{shop: string, title: string} */
    private function about(Issue $issue): array
    {
        return ['shop' => $issue->shop->code, 'title' => Str::limit($issue->title, 60)];
    }

    private function detail(Issue $issue, string $text): string
    {
        return __('Shop :a', ['a' => $issue->shop->code]).' · '.$text;
    }

    private function bell(User $user, string $title, string $detail, string $tone): void
    {
        $this->quietly(fn () => $user->notify(new BillingEvent('issue', $title, $detail, $tone)));
    }

    private function text(User $user, string $message): void
    {
        if ($user->phone) {
            $this->quietly(fn () => $this->sms->send($user->phone, $message));
        }
    }

    private function quietly(Closure $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
