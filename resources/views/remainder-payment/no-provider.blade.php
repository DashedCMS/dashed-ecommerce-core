<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Er is momenteel geen betaalprovider beschikbaar') }}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; max-width: 540px; margin: 80px auto; padding: 0 20px; color: #1f2937; text-align: center; }
        h1 { font-size: 22px; margin-bottom: 12px; }
        p { color: #6b7280; line-height: 1.6; }
    </style>
</head>
<body>
    <h1>{{ __('Er is momenteel geen betaalprovider beschikbaar') }}</h1>
    <p>{{ __('Neem contact op met de webshop om deze betaling af te ronden.') }}</p>
</body>
</html>
