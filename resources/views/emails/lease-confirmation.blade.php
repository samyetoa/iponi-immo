<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0; padding:24px 12px; background:#ffffff; font-family:'Segoe UI',Arial,sans-serif; color:#1f2937;">
<div style="max-width:520px; margin:0 auto; font-size:15px; line-height:1.7;">
    <p style="margin:0 0 16px;">Hi {{ $data['name'] }},</p>

    <p style="margin:0 0 16px;">
        Welcome! Your subscription for shop <strong>{{ $data['shop'] }}</strong> is now registered. Here are the details we recorded:
    </p>

    <p style="margin:0 0 16px;">
        Shop: <strong>{{ $data['shop'] }}</strong> ({{ $data['zone'] }}, {{ $data['area'] }} m²)<br>
        Rent: <strong>{{ $data['rent'] }}</strong> per month, billed {{ $data['cycle'] }}<br>
        Start date: {{ $data['start'] }}<br>
        End date: {{ $data['end'] }}<br>
        @if ($data['caution'] > 0)
            Caution (refundable): <strong>{{ $data['cautionAmount'] }}</strong>, i.e. {{ $data['cautionMonths'] }} {{ $data['cautionMonths'] == 1 ? 'month' : 'months' }} of rent
        @else
            Caution: none
        @endif
    </p>

    <p style="margin:0 0 16px;">
        To get started you have an invoice of <strong>{{ $data['upfront'] }}</strong> ({{ $data['invoice'] }}), due on {{ $data['due'] }}. It covers {{ $data['months'] }} {{ $data['months'] > 1 ? 'months' : 'month' }} of rent ({{ $data['rentAmount'] }})@if ($data['caution'] > 0) plus your caution of {{ $data['cautionAmount'] }}@endif. The invoice is attached as a PDF.@if ($data['caution'] > 0) The caution is given back when you leave, provided the shop is in good condition and nothing is damaged.@endif We will send you your receipt, also as a PDF, as soon as we receive your payment.
    </p>

    <p style="margin:0 0 16px;">Please keep this email: it is a summary of your subscription. If anything looks wrong, contact your manager and we will fix it.</p>

    <p style="margin:24px 0 0;">Thank you for choosing us,<br>The BoutikFlow team</p>
</div>
</body>
</html>
