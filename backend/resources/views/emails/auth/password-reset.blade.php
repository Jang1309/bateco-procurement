@php
  $loc = in_array($locale ?? 'vi', ['en', 'vi'], true) ? $locale : 'vi';
@endphp
@extends('emails.layouts.bateco')

@section('title'){{ __('mail.password_reset.subject', ['app' => $appName], $loc) }}@endsection

@section('preheader')
{{ __('mail.password_reset.preheader', ['app' => $appName], $loc) }}
@endsection

@section('content')
  <p style="margin:0 0 8px 0;font-size:11px;font-weight:600;letter-spacing:0.08em;text-transform:uppercase;color:#16a34a;">
    {{ __('mail.password_reset.kicker', [], $loc) }}
  </p>
  <h1 style="margin:0 0 18px 0;font-size:20px;font-weight:600;color:#18181b;line-height:1.3;letter-spacing:-0.02em;">
    {{ __('mail.password_reset.heading', [], $loc) }}
  </h1>
  <p style="margin:0 0 14px 0;color:#3f3f46;">
    {{ __('mail.common.greeting', [], $loc) }}
  </p>
  <p style="margin:0 0 14px 0;color:#3f3f46;">
    {!! __('mail.password_reset.intro', ['app' => '<strong style="color:#18181b;font-weight:600;">'.e($appName).'</strong>'], $loc) !!}
  </p>
  <p style="margin:0 0 26px 0;color:#52525b;font-size:14px;line-height:1.6;">
    {{ __('mail.password_reset.action_hint', [], $loc) }}
  </p>

  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 26px 0;">
    <tr>
      <td align="center" style="padding:0;">
        <table role="presentation" cellspacing="0" cellpadding="0" border="0" class="bateco-btn" style="margin:0 auto;">
          <tr>
            <td style="border-radius:8px;background-color:#16a34a;mso-padding-alt:12px 28px;">
              <a href="{{ $resetUrl }}" target="_blank" rel="noopener noreferrer"
                 style="display:inline-block;padding:12px 28px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:14px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:8px;">
                {{ __('mail.password_reset.cta', [], $loc) }}
              </a>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>

  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 22px 0;">
    <tr>
      <td style="padding:14px 16px;background-color:#fafafa;border:1px solid #e4e4e7;border-radius:8px;border-left:3px solid #16a34a;">
        <p style="margin:0 0 6px 0;font-size:12px;font-weight:600;color:#52525b;">
          {{ __('mail.quote_common.fallback_title', [], $loc) }}
        </p>
        <p style="margin:0;font-size:11px;line-height:1.5;color:#71717a;">
          {{ __('mail.password_reset.fallback_hint', [], $loc) }}
        </p>
        <p style="margin:8px 0 0 0;font-size:11px;word-break:break-all;color:#3f3f46;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,'Liberation Mono','Courier New',monospace;line-height:1.45;">
          {{ $resetUrl }}
        </p>
      </td>
    </tr>
  </table>

  <p style="margin:0;padding-top:18px;font-size:13px;color:#71717a;line-height:1.55;border-top:1px solid #f4f4f5;">
    {{ __('mail.password_reset.ignore', [], $loc) }}
  </p>
@endsection

@section('subfooter')
  {{ __('mail.password_reset.subfooter', [], $loc) }}
@endsection
