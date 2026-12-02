<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light">
    <title>{{ trans('thanks.title', [], $locale) }}</title>
    {!! $thanksScripts !!}
</head>
<body style="margin: 0; padding: 48px 20px; background: #ffffff; color: #111827; font-family: -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; text-align: center; color-scheme: light;">
    <main style="max-width: 520px; margin: 0 auto; padding: 32px 24px; border: 1px solid #e5e7eb; border-radius: 16px;">
        <h1 style="margin: 0 0 16px; font-size: 26px; line-height: 1.25;">{{ trans('thanks.heading', ['name' => e($lead->name ?: trans('thanks.anonymous', [], $locale))], $locale) }}</h1>
        <p style="margin: 0 0 10px; font-size: 16px; line-height: 1.5;">{!! trans('thanks.order', ['id' => (string) $lead->id], $locale) !!}</p>
        <p style="margin: 0; font-size: 16px; line-height: 1.5;">{!! trans('thanks.callback', ['phone' => e($lead->phone)], $locale) !!}</p>
    </main>
</body>
</html>
