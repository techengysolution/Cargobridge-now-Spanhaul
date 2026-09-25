<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ __('Page not found') }} · Spanhaul</title>
<style>
  body{margin:0;min-height:100vh;display:grid;place-items:center;background:#101B21;color:#F2F4F8;font-family:'Inter',system-ui,Segoe UI,sans-serif}
  main{text-align:center;padding:32px}
  svg{display:block;margin:0 auto 20px}
  h1{font-size:28px;margin:0 0 8px;font-family:'Plex',system-ui,sans-serif}
  p{color:#9FB0C3;margin:0 0 24px;max-width:420px}
  a{display:inline-block;padding:12px 22px;border-radius:999px;background:#C08A22;color:#101B21;font-weight:700;text-decoration:none}
  a:hover{background:#FFC761}
  small{display:block;margin-top:18px;color:#6F767D}
</style>
</head>
<body>
<main>
  <svg width="72" height="72" viewBox="0 0 512 512" aria-hidden="true"><rect width="512" height="512" rx="104" fill="#16324F"/><g fill="#C08A22" stroke="#C08A22"><path d="M 100.0,408.0 C 126.6,248.0 385.4,264.0 403.5,155.3" fill="none" stroke-width="72" stroke-linecap="round" stroke-linejoin="round"/><path d="M 412.0,104.0 L 460.7,164.8 L 346.3,145.8 Z"/><rect x="73.0" y="381.0" width="54" height="54" rx="16.2"/></g></svg>
  <h1>{{ __("This route isn't on the manifest") }}</h1>
  <p>{{ __("The page you requested doesn't exist. Track a shipment, or head back to the harbour.") }}</p>
  <a href="{{ config('portals.customer_domain') === 'localhost' ? '/' : 'https://'.config('portals.customer_domain').'/' }}">{{ __('Back to Spanhaul') }}</a>
  <small>{{ __('Error 404') }} · Spanhaul — {{ __('China–Ghana shipment visibility') }}</small>
</main>
</body>
</html>
