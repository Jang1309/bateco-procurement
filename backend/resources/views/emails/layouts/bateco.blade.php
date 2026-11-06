{{--
  Transactional email shell — Bateco procurement.
  Layout: navy masthead carrying the white Bateco wordmark, then a light business slip; gold is the one accent.
  Palette: navy #213a66 · gold #c29b2e · ink #15233b · text #3b4a5e · muted #6b7a8f · line #dfe5ec · desk #eef1f5
  Dark mode: Outlook web/new Outlook recolor inline styles and tag them with data-ogsc/data-ogsb;
  the .t-* / .b-* classes below put the light palette back.
  Logo: CID attachment (Graph), $message->embed (Laravel mailer) or data URI.
--}}
@php
  if (! empty($logoSrcInline ?? null)) {
      $logoSrc = $logoSrcInline;
  } elseif (! empty($logoCid ?? null)) {
      $logoSrc = 'cid:'.e($logoCid);
  } elseif (isset($message)) {
      $logoSrc = $message->embed(public_path(\App\Services\MailService::LOGO_PATH));
  } else {
      $logoSrc = null;
  }
  $resolved = $locale ?? 'vi';
  $emailLocale = in_array($resolved, ['en', 'vi'], true) ? $resolved : 'vi';
  $headerSystem = $systemName ?? __('mail.common.system', [], $emailLocale);
  $font = "'Segoe UI',-apple-system,BlinkMacSystemFont,Roboto,'Helvetica Neue',Arial,sans-serif";
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $emailLocale) }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="color-scheme" content="light only">
  <meta name="supported-color-schemes" content="light only">
  <title>@yield('title', config('app.name'))</title>
  <!--[if mso]>
  <style type="text/css">
    table { border-collapse: collapse; }
    .bateco-btn a { text-decoration: none !important; }
    img { -ms-interpolation-mode: bicubic; }
  </style>
  <![endif]-->
  <style type="text/css">
    :root { color-scheme: light only; supported-color-schemes: light only; }
    @media only screen and (max-width: 600px) {
      .bateco-pad { padding-left: 22px !important; padding-right: 22px !important; }
      .bateco-desk { padding: 12px 6px 28px 6px !important; }
    }
    [data-ogsc] .t-ink, .t-ink[data-ogsc] { color: #15233b !important; }
    [data-ogsc] .t-text, .t-text[data-ogsc] { color: #3b4a5e !important; }
    [data-ogsc] .t-muted, .t-muted[data-ogsc] { color: #6b7a8f !important; }
    [data-ogsc] .t-navy, .t-navy[data-ogsc] { color: #213a66 !important; }
    [data-ogsc] .t-white, .t-white[data-ogsc] { color: #ffffff !important; }
    [data-ogsc] .t-gold, .t-gold[data-ogsc] { color: #8a6a12 !important; }
    [data-ogsb] .b-white, .b-white[data-ogsb] { background-color: #ffffff !important; }
    [data-ogsb] .b-desk, .b-desk[data-ogsb] { background-color: #eef1f5 !important; }
    [data-ogsb] .b-tint, .b-tint[data-ogsb] { background-color: #f4f6fa !important; }
    [data-ogsb] .b-navy, .b-navy[data-ogsb] { background-color: #213a66 !important; }
    [data-ogsb] .b-gold, .b-gold[data-ogsb] { background-color: #c29b2e !important; }
  </style>
</head>
<body class="b-desk" style="margin:0;padding:0;width:100%;background-color:#eef1f5;-webkit-font-smoothing:antialiased;">
  <div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:#eef1f5;">
    @yield('preheader')&#8204;&nbsp;
  </div>
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" class="b-desk" style="background-color:#eef1f5;">
    <tr>
      <td align="center" class="bateco-desk" style="padding:28px 12px 36px 12px;">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:600px;margin:0 auto;">
          {{-- Masthead: white wordmark on brand navy, gold rule beneath --}}
          <tr>
            <td class="b-navy bateco-pad" style="background-color:#213a66;padding:22px 36px 20px 36px;border-radius:3px 3px 0 0;">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                <tr>
                  <td valign="middle">
                    @if(!empty($logoSrc))
                      <img src="{{ $logoSrc }}" alt="BATECO" width="120" height="31"
                           style="display:block;width:120px;height:31px;border:0;outline:none;text-decoration:none;">
                    @else
                      <span class="t-white" style="font-family:{!! $font !!};font-size:20px;font-weight:700;letter-spacing:0.12em;color:#ffffff;">BATECO</span>
                    @endif
                  </td>
                  <td valign="middle" align="right" class="t-white" style="font-family:{!! $font !!};font-size:12px;line-height:1.4;color:#ffffff;opacity:0.85;">
                    {{ $headerSystem }}
                  </td>
                </tr>
              </table>
            </td>
          </tr>
          <tr>
            <td class="b-gold" style="height:3px;background-color:#c29b2e;font-size:0;line-height:0;mso-line-height-rule:exactly;">&nbsp;</td>
          </tr>
          {{-- The slip --}}
          <tr>
            <td class="b-white" style="background-color:#ffffff;border:1px solid #dfe5ec;border-top:0;border-radius:0 0 3px 3px;">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                <tr>
                  <td class="bateco-pad t-text" style="padding:32px 36px 34px 36px;font-family:{!! $font !!};color:#3b4a5e;font-size:15px;line-height:1.6;">
                    @yield('content')
                  </td>
                </tr>
              </table>
            </td>
          </tr>
          {{-- Colophon --}}
          <tr>
            <td class="t-muted" style="padding:18px 4px 0 4px;font-family:{!! $font !!};font-size:12px;line-height:1.6;color:#6b7a8f;">
              <p class="t-muted" style="margin:0 0 2px 0;color:#6b7a8f;">@yield('subfooter')</p>
              <p class="t-muted" style="margin:0;color:#6b7a8f;">© {{ date('Y') }} Bateco Group</p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
