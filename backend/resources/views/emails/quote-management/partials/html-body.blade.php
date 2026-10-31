@php
  $resolved = $locale ?? 'vi';
  $loc = in_array($resolved, ['en', 'vi'], true) ? $resolved : 'vi';
  $brand = $brandName ?? config('mail.brand.name', 'Bateco');
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $prefix = "mail.{$mailKey}";
  $metaRows = $metaRows ?? [];
  $codeList = $codeList ?? [];
  $actorLineKey = $actorLineKey ?? null;
  $actorParams = array_merge(['system' => $system], $actorParams ?? []);
  $summaryParams = array_merge(['system' => $system, 'brand' => $brand], $summaryParams ?? []);
  $steps = (array) __("{$prefix}.steps", array_merge(['system' => $system], $summaryParams), $loc);
  $openQuotationMailKeys = [
    'quotation_supplier_new_lines',
    'quotation_returned_to_quoter',
    'quotation_deadline_extended',
    'quotation_cancelled',
    'quotation_line_cancelled',
    'quotation_deadline_reminder_t3',
    'quotation_deadline_reminder_t1',
    'quotation_soft_lock',
    'quotation_line_soft_lock',
    'quotation_rfq_expired_supplier',
  ];
  $openRfqListMailKeys = [
    'quotation_responded_internal',
    'quotation_deadline_reminder_t1_internal',
    'quotation_rfq_expired_internal',
    'quotation_rfq_auto_completed_internal',
  ];
  $openReviewMailKeys = [
    'quotation_review_submitted',
    'quotation_review_pending_level2',
    'quotation_review_approved',
    'quotation_review_rejected',
  ];
  $ctaKey = match (true) {
    in_array($mailKey, $openQuotationMailKeys, true) => 'mail.quote_common.open_quotation_cta',
    in_array($mailKey, $openRfqListMailKeys, true) => 'mail.quote_common.open_rfq_list_cta',
    in_array($mailKey, $openReviewMailKeys, true) => 'mail.quote_common.open_review_cta',
    default => "{$prefix}.cta",
  };
@endphp

<p style="margin:0 0 8px 0;font-size:11px;font-weight:600;letter-spacing:0.08em;text-transform:uppercase;color:#16a34a;">
  {{ __("$prefix.kicker", [], $loc) }}
</p>
<h1 style="margin:0 0 16px 0;font-size:20px;font-weight:600;color:#18181b;line-height:1.3;letter-spacing:-0.02em;">
  {{ __("$prefix.heading", $summaryParams, $loc) }}
</h1>
<p style="margin:0 0 16px 0;color:#3f3f46;font-size:15px;line-height:1.6;">
  {{ __('mail.common.greeting', [], $loc) }}
</p>

<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 18px 0;">
  <tr>
    <td style="padding:14px 16px;background-color:#ecfdf5;border:1px solid #bbf7d0;border-radius:8px;">
      <p style="margin:0;font-size:14px;line-height:1.6;color:#166534;">
        {{ __("$prefix.summary", $summaryParams, $loc) }}
      </p>
    </td>
  </tr>
</table>

@if ($actorLineKey)
  <p style="margin:0 0 16px 0;color:#3f3f46;font-size:14px;line-height:1.6;">
    <strong style="color:#18181b;">{{ __("$prefix.$actorLineKey", $actorParams, $loc) }}</strong>
  </p>
@endif

@if (count($metaRows) > 0 || count($codeList) > 0)
  <p style="margin:0 0 8px 0;font-size:12px;font-weight:600;color:#52525b;letter-spacing:0.04em;text-transform:uppercase;">
    {{ __('mail.quote_common.details_heading', [], $loc) }}
  </p>
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 18px 0;">
    <tr>
      <td style="padding:12px 14px;background:#f4f4f5;border-radius:8px;color:#3f3f46;font-size:14px;line-height:1.55;">
        @foreach ($metaRows as $row)
          <div style="margin:0 0 {{ ! $loop->last || count($codeList) > 0 ? '8px' : '0' }} 0;">
            <strong style="color:#18181b;">{{ $row['label'] }}</strong> {{ $row['value'] ?? '—' }}
          </div>
        @endforeach
        @if (count($codeList) > 0)
          <div style="margin:{{ count($metaRows) > 0 ? '8px 0 6px 0' : '0 0 6px 0' }};">
            <strong style="color:#18181b;">{{ __('mail.quote_common.request_codes_label', [], $loc) }}</strong>
          </div>
          <ul style="margin:0;padding-left:18px;color:#3f3f46;">
            @foreach ($codeList as $code)
              <li style="margin:0 0 4px 0;"><strong>{{ $code }}</strong></li>
            @endforeach
          </ul>
        @endif
      </td>
    </tr>
  </table>
@endif

<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 20px 0;">
  <tr>
    <td style="padding:14px 16px;background-color:#fafafa;border:1px solid #e4e4e7;border-radius:8px;border-left:3px solid #16a34a;">
      <p style="margin:0 0 10px 0;font-size:12px;font-weight:600;color:#18181b;">
        {{ __('mail.quote_common.action_heading', [], $loc) }}
      </p>
      <ol style="margin:0;padding-left:20px;color:#3f3f46;font-size:14px;line-height:1.65;">
        @foreach ($steps as $step)
          <li style="margin:0 0 6px 0;">{{ $step }}</li>
        @endforeach
      </ol>
    </td>
  </tr>
</table>

<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 20px 0;">
  <tr>
    <td align="center" style="padding:0;">
      <table role="presentation" cellspacing="0" cellpadding="0" border="0" class="bateco-btn" style="margin:0 auto;">
        <tr>
          <td style="border-radius:8px;background-color:#16a34a;mso-padding-alt:12px 28px;">
            <a href="{{ $listUrl }}" target="_blank" rel="noopener noreferrer"
               style="display:inline-block;padding:12px 28px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:14px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:8px;">
              {{ __($ctaKey, [], $loc) }}
            </a>
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>

<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 18px 0;">
  <tr>
    <td style="padding:12px 14px;background-color:#fafafa;border:1px solid #e4e4e7;border-radius:8px;">
      <p style="margin:0 0 4px 0;font-size:12px;font-weight:600;color:#52525b;">
        {{ __('mail.quote_common.fallback_title', [], $loc) }}
      </p>
      <p style="margin:0 0 6px 0;font-size:11px;line-height:1.5;color:#71717a;">
        {{ __('mail.quote_common.fallback_hint', [], $loc) }}
      </p>
      <p style="margin:0;font-size:11px;word-break:break-all;color:#3f3f46;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,'Liberation Mono','Courier New',monospace;line-height:1.45;">
        {{ $listUrl }}
      </p>
    </td>
  </tr>
</table>

<p style="margin:0;font-size:13px;color:#71717a;line-height:1.5;">
  {{ __("$prefix.note", ['system' => $system], $loc) }}
</p>
