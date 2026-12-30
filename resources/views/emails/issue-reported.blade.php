<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0; padding:24px 12px; background:#ffffff; font-family:'Segoe UI',Arial,sans-serif; color:#1f2937;">
<div style="max-width:520px; margin:0 auto; font-size:15px; line-height:1.7;">
    <p style="margin:0 0 16px;">{{ __('Hello :name,', ['name' => $data['name']]) }}</p>

    <p style="margin:0 0 16px;">{{ __(':tenant reported a problem in shop :shop.', ['tenant' => $data['tenant'], 'shop' => $data['shop']]) }}</p>

    <p style="margin:0 0 16px;">
        <strong>{{ $data['title'] }}</strong><br>
        {{ __('Category') }}: {{ __($data['category']) }}<br>
        @if ($data['phone']){{ __('Phone') }}: {{ $data['phone'] }}<br>@endif
        {{ __('Photos') }}: {{ $data['photos'] }}
    </p>

    @if ($data['detail'])
        <p style="margin:0 0 16px; white-space:pre-line;">{{ $data['detail'] }}</p>
    @endif

    <p style="margin:0;"><a href="{{ route('issues.index') }}" style="color:#0071e3;">{{ __('Open shop issues') }}</a></p>
</div>
</body>
</html>
