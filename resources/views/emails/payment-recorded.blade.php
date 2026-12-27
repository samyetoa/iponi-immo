<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
@php
    $r = $receipt;
    $money = fn ($n) => number_format($n, 0, ',', ' ').' FCFA';
@endphp
<body style="margin:0; padding:24px 12px; background:#ffffff; font-family:'Segoe UI',Arial,sans-serif; color:#1f2937;">
<div style="max-width:520px; margin:0 auto; font-size:15px; line-height:1.7;">
    <p style="margin:0 0 16px;">Hello,</p>

    <p style="margin:0 0 16px;">
        A payment of <strong>{{ $money($r->amount_paid) }}</strong> was recorded{{ $recordedBy ? ' by '.$recordedBy : '' }}
        for <strong>{{ $r->tenant_business_name }}</strong> (shop {{ $r->shop_code }}, invoice {{ $r->invoice_number }}).
    </p>

    <p style="margin:0 0 16px;">
        Receipt: {{ $r->receipt_number }}<br>
        Remaining on this invoice: {{ $money($r->remaining_balance) }}
    </p>

    <p style="margin:24px 0 0;">BoutikFlow</p>
</div>
</body>
</html>
