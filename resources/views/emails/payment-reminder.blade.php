<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
@php($level = $data['level'])
<body style="margin:0; padding:24px 12px; background:#ffffff; font-family:'Segoe UI',Arial,sans-serif; color:#1f2937;">
<div style="max-width:520px; margin:0 auto; font-size:15px; line-height:1.7;">
    <p style="margin:0 0 16px;">{{ $level === 'final' ? 'Dear' : 'Hi' }} {{ $data['name'] }},</p>

    @if ($level === 'friendly')
        <p style="margin:0 0 16px;">Just a quick reminder: we have not received payment for your open {{ $data['count'] > 1 ? 'invoices' : 'invoice' }} yet. It may simply have slipped your mind, it happens to everyone.</p>
    @elseif ($level === 'firm')
        <p style="margin:0 0 16px;"><strong>Your payment is {{ $data['days'] }} days late.</strong> Please settle your {{ $data['count'] > 1 ? 'invoices' : 'invoice' }} as soon as possible so your account stays in good standing.</p>
    @else
        <p style="margin:0 0 16px; padding:12px 14px; background:#fef2f2; border-left:4px solid #dc2626; color:#991b1b;">
            <strong>Final notice.</strong> Your payment is {{ $data['days'] }} days overdue.
        </p>
        <p style="margin:0 0 16px;">If we do not receive your payment immediately, we may have to take further action on your lease, which could include suspending your rental of the shop.</p>
    @endif

    <p style="margin:0 0 16px;">
        Amount to pay: <strong>{{ $data['total'] }}</strong><br>
        Unpaid {{ $data['count'] > 1 ? 'invoices' : 'invoice' }}: {{ $data['count'] }}<br>
        Oldest invoice: {{ $data['invoice'] }}, due {{ $data['due'] }}<br>
        Shop: {{ $data['shops'] }}
    </p>

    <p style="margin:0 0 16px;">
        @if ($level === 'final')
            Please pay today. If you have already paid, or you need to talk about a payment plan, contact your manager right away.
        @else
            If you have already paid, please ignore this message and thank you! Otherwise, you can pay by cash, bank transfer or mobile money, and we will send you a receipt.
        @endif
    </p>

    <p style="margin:24px 0 0;">{{ $level === 'final' ? 'Regards' : 'Thank you' }},<br>The BoutikFlow team</p>
</div>
</body>
</html>
