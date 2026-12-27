<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0; padding:24px 12px; background:#ffffff; font-family:'Segoe UI',Arial,sans-serif; color:#1f2937;">
<div style="max-width:520px; margin:0 auto; font-size:15px; line-height:1.7;">
    <p style="margin:0 0 16px;">Hi {{ $data['name'] }},</p>

    <p style="margin:0 0 16px;">
        Your new invoice is ready. Here is what you need to know:
    </p>

    <p style="margin:0 0 16px;">
        <strong>Invoice {{ $data['invoice'] }}</strong><br>
        Shop {{ $data['shop'] }} · {{ $data['period'] }}<br>
        Amount: <strong>{{ $data['amount'] }}</strong><br>
        Due date: <strong>{{ $data['due'] }}</strong>
    </p>

    @if ($data['total'] !== $data['amount'])
        <p style="margin:0 0 16px;">Counting your other open invoices, you owe {{ $data['total'] }} in total.</p>
    @endif

    <p style="margin:0 0 16px;">
        You can pay by cash, bank transfer or mobile money. Once we receive your payment, we will send you a receipt right away.
    </p>

    <p style="margin:0 0 16px;">If you have any question about this invoice, just reply to your manager. We are happy to help.</p>

    <p style="margin:24px 0 0;">Thank you for being with us,<br>The BoutikFlow team</p>
</div>
</body>
</html>
