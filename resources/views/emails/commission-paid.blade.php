<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0; padding:24px 12px; background:#ffffff; font-family:'Segoe UI',Arial,sans-serif; color:#1f2937;">
<div style="max-width:520px; margin:0 auto; font-size:15px; line-height:1.7;">
    <p style="margin:0 0 16px;">Hi {{ $data['name'] }},</p>

    <p style="margin:0 0 16px;">
        @if ($data['leftTotal'] === null)
            Good news: a payment of your management commission has just been recorded{{ $data['recordedBy'] ? ' by '.$data['recordedBy'] : '' }}, and it settles the {{ $data['count'] > 1 ? 'months' : 'month' }} below. Here is what you need to know:
        @else
            A <strong>partial payment</strong> of your management commission has just been recorded{{ $data['recordedBy'] ? ' by '.$data['recordedBy'] : '' }}. {{ $data['count'] > 1 ? 'At least one of the months below is' : 'The month below is' }} not fully paid yet. Here is what you need to know:
        @endif
    </p>

    <p style="margin:0 0 16px;">
        <strong>Amount received: {{ $data['total'] }}</strong><br>
        {{ $data['count'] > 1 ? 'References' : 'Reference' }}: <strong>{{ collect($data['lines'])->pluck('ref')->filter()->implode(', ') }}</strong><br>
        Payment date: {{ $data['paidAt'] }}<br>
        {{ $data['count'] > 1 ? 'Months covered' : 'Month covered' }}: {{ $data['count'] }}
    </p>

    @foreach ($data['lines'] as $l)
        <p style="margin:0 0 16px;">
            <strong>{{ $l['month'] }}</strong>{{ $l['ref'] ? ' · '.$l['ref'] : '' }}<br>
            Commission rate: {{ $l['rate'] }}%<br>
            Paid now: <strong>{{ $l['amount'] }}</strong><br>
            @if ($l['settled'])
                This month is now fully paid.
            @else
                Still to pay for this month: {{ $l['left'] }}
            @endif
        </p>
    @endforeach

    @if ($data['leftTotal'] === null)
        <p style="margin:0 0 16px;">With this payment, the months above are fully settled. You have nothing left to receive for them.</p>
    @else
        <p style="margin:0 0 16px;">The balance of <strong>{{ $data['leftTotal'] }}</strong> is still to be paid to you. We will email you again when the next payment is recorded.</p>
    @endif

    <p style="margin:0 0 16px;">Please keep this email, and the reference above, as confirmation. If something does not match what you received, just reply to your manager and we will check it right away.</p>

    <p style="margin:24px 0 0;">Thank you for your work,<br>The BoutikFlow team</p>
</div>
</body>
</html>
