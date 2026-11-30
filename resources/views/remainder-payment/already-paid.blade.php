<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Deze factuur is al volledig betaald') }}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; max-width: 540px; margin: 80px auto; padding: 0 20px; color: #1f2937; text-align: center; }
        h1 { font-size: 22px; margin-bottom: 12px; }
        p { color: #6b7280; line-height: 1.6; }
    </style>
</head>
<body>
    <h1>{{ __('Deze factuur is al volledig betaald') }}</h1>
    <p>{{ __('Dank je wel! Er staat geen bedrag meer open op deze factuur.') }}</p>
</body>
</html>
