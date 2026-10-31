{{--
  Transactional email shell — Bateco Suppliers (enterprise-style, green + zinc).
  Logo: embedded from public/images/email/logo-circle.png
--}}
@php
  if (! empty($logoSrcInline ?? null)) {
      $logoSrc = $logoSrcInline;
  } elseif (! empty($logoCid ?? null)) {
      $logoSrc = 'cid:'.e($logoCid);
  } elseif (isset($message)) {
      $logoSrc = $message->embed(public_path('images/email/logo-circle.png'));
  } else {
      $logoSrc = null;
  }
  $resolved = $locale ?? 'vi';
  $emailLocale = in_array($resolved, ['en', 'vi'], true) ? $resolved : 'vi';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $emailLocale) }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="color-scheme" content="light">
  <meta name="supported-color-schemes" content="light">
  <title>@yield('title', config('app.name'))</title>
  <!--[if mso]>
  <style type="text/css">
    table { border-collapse: collapse; }
    .bateco-btn a { text-decoration: none !important; }
    img { -ms-interpolation-mode: bicubic; }
  </style>
  <![endif]-->
</head>
<body style="margin:0;padding:0;width:100%;background-color:#f4f4f5;-webkit-font-smoothing:antialiased;-moz-osx-font-smoothing:grayscale;">
  <div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:#f4f4f5;">
    @yield('preheader')&#8204;&nbsp;
  </div>
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f4f4f5;">
    <tr>
      <td align="center" style="padding:32px 16px 40px 16px;">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:560px;margin:0 auto;">
          <tr>
            <td style="background-color:#ffffff;border:1px solid #e4e4e7;border-radius:12px;overflow:hidden;box-shadow:0 1px 2px rgba(24,24,27,0.06);">
              {{-- Accent bar --}}
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                <tr>
                  <td style="height:3px;background-color:#16a34a;font-size:0;line-height:0;mso-line-height-rule:exactly;">&nbsp;</td>
                </tr>
              </table>
              {{-- Logo band (centered, restrained size) --}}
              @if(!empty($logoSrc))
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                  <tr>
                    <td align="center" style="padding:22px 28px 18px 28px;background-color:#fafafa;border-bottom:1px solid #f4f4f5;">
                      <img
                        src="{{ $logoSrc }}"
                        alt="{{ $appName ?? config('app.name') }}"
                        width="112"
                        style="display:block;margin:0 auto;max-width:112px;width:112px;height:auto;border:0;outline:none;text-decoration:none;"
                      >
                    </td>
                  </tr>
                </table>
              @endif
              {{-- Main body --}}
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                <tr>
                  <td style="padding:26px 32px 32px 32px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;color:#3f3f46;font-size:15px;line-height:1.65;">
                    @yield('content')
                  </td>
                </tr>
              </table>
              {{-- Footer --}}
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                <tr>
                  <td style="padding:20px 32px 22px 32px;background-color:#fafafa;border-top:1px solid #e4e4e7;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:11px;line-height:1.55;color:#71717a;text-align:center;">
                    <p style="margin:0 0 6px 0;font-weight:600;color:#52525b;letter-spacing:0.02em;">
                      {{ $appName ?? config('app.name') }}
                    </p>
                    <p style="margin:0;">
                      © {{ date('Y') }} {{ $appName ?? config('app.name') }}. {{ __('mail.layout.footer_auto', [], $emailLocale) }}
                    </p>
                  </td>
                </tr>
              </table>
            </td>
          </tr>
          <tr>
            <td style="padding:18px 12px 0 12px;text-align:center;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:11px;line-height:1.55;color:#a1a1aa;">
              @yield('subfooter')
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
