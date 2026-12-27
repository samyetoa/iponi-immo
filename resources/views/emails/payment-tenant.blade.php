<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
@php
    $r = $receipt;
    $money = fn ($n) => number_format($n, 0, ',', ' ').' FCFA';
    $caution = $r->invoice ? $r->invoice->loadMissing('items')->cautionAmount() : 0;
@endphp
<body style="margin:0; padding:24px 12px; background:#ffffff; font-family:'Segoe UI',Arial,sans-serif; color:#1f2937;">
<div style="max-width:520px; margin:0 auto; font-size:15px; line-height:1.7;">
    <p style="margin:0 0 16px;">Hello {{ $r->tenant_contact_name ?: $r->tenant_business_name }},</p>

    <p style="margin:0 0 16px;">
        Thank you, we have received your payment of <strong>{{ $money($r->amount_paid) }}</strong>
        for invoice {{ $r->invoice_number }} (shop {{ $r->shop_code }}).
    </p>

    <p style="margin:0 0 16px;">
        Your receipt <strong>{{ $r->receipt_number }}</strong> is attached to this email as a PDF.
        Please keep it as proof of payment.
    </p>

    @if ($caution > 0)
        <p style="margin:0 0 16px;">This invoice includes your caution of {{ $money($caution) }}. It is refundable when you leave the shop in good condition.</p>
    @endif

    @if ($totalOwed > 0)
        <p style="margin:0 0 16px;">You still have {{ $money($totalOwed) }} to pay in total.</p>
    @else
        <p style="margin:0 0 16px;">You have nothing left to pay.</p>
    @endif

    <p style="margin:24px 0 0;">Kind regards,<br>The BoutikFlow team</p>
</div>
</body>
</html>
