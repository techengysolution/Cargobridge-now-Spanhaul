<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $company ?: 'Shipment update' }}</title>
</head>
<!--
    A transactional email, not a newsletter. It has to survive Outlook, Gmail
    and a phone preview pane, so: one column, inline styles, system fonts with
    a plain fallback, no images to be blocked, and the link written out in full
    underneath the button for anyone whose client will not render a button.
-->
<body style="margin:0;padding:0;background:#F4F1EA;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4F1EA;padding:24px 12px;">
  <tr>
    <td align="center">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#FFFFFF;border:1px solid #DCD4C6;border-radius:6px;overflow:hidden;">
        <tr>
          <td style="padding:20px 24px 16px;border-bottom:1px solid #E4DDD1;">
            <div style="font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:15px;font-weight:700;color:#101B21;letter-spacing:-0.01em;">
              {{ $company ?: 'Shipment update' }}
            </div>
            @if ($reference)
              <div style="font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;color:#6F767D;margin-top:3px;">
                {{ $reference }}{{ $tracking && $tracking !== $reference ? ' · '.$tracking : '' }}
              </div>
            @endif
          </td>
        </tr>
        <tr>
          <td style="padding:22px 24px;">
            <p style="margin:0;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:15px;line-height:1.65;color:#16212A;">
              {{-- $message is taken: Blade shares the Illuminate\Mail\Message object under
                   that name, so the sentence itself travels as $body. --}}
              {{ $body }}
            </p>
          </td>
        </tr>
        <tr>
          <td style="padding:0 24px 24px;">
            <a href="{{ $link }}" style="display:inline-block;background:#16324F;color:#FFFFFF;text-decoration:none;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:14px;font-weight:600;padding:11px 18px;border-radius:4px;">
              {{ __('View your shipment') }}
            </a>
            <p style="margin:12px 0 0;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:11.5px;line-height:1.6;color:#6F767D;word-break:break-all;">
              {{ $link }}
            </p>
          </td>
        </tr>
        <tr>
          <td style="padding:16px 24px 20px;border-top:1px solid #E4DDD1;background:#FAF8F4;">
            <p style="margin:0;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:11.5px;line-height:1.7;color:#6F767D;">
              {{ __('You are receiving this because your shipping company sends shipment updates to this address.') }}
              @if ($supportPhone)
                {{ __('Questions: :phone', ['phone' => $supportPhone]) }}
              @endif
              @if ($supportEmail)
                {{ $supportPhone ? '·' : 'Questions:' }} <a href="mailto:{{ $supportEmail }}" style="color:#16324F;">{{ $supportEmail }}</a>
              @endif
            </p>
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>
