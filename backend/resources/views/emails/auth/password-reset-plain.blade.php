@php
  $loc = in_array($locale ?? 'vi', ['en', 'vi'], true) ? $locale : 'vi';
@endphp
{{ __('mail.password_reset.subject', ['app' => $appName], $loc) }}

{{ __('mail.password_reset.plain_intro', [], $loc) }}

{{ __('mail.password_reset.plain_open_hint', [], $loc) }}

{{ $resetUrl }}

{{ __('mail.password_reset.plain_ignore', [], $loc) }}

© {{ date('Y') }} {{ $appName }}
