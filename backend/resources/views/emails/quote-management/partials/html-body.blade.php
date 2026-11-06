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
  // Actor line is one translated sentence "Label: value"; split it so it sits in the record like any other row.
  $actorRow = null;
  if ($actorLineKey) {
      $actorText = (string) __("{$prefix}.{$actorLineKey}", $actorParams, $loc);
      $actorRow = str_contains($actorText, ':')
          ? ['label' => trim(\Illuminate\Support\Str::before($actorText, ':')), 'value' => trim(\Illuminate\Support\Str::after($actorText, ':'))]
          : ['label' => '', 'value' => $actorText];
  }
  $recordRows = array_values(array_filter(array_merge([$actorRow], array_map(
      static fn (array $row): array => ['label' => rtrim((string) $row['label'], ': '), 'value' => $row['value'] ?? '—'],
      $metaRows,
  ))));
  $mono = "Consolas,'SFMono-Regular',Menlo,'Courier New',monospace";
@endphp

<p class="t-gold" style="margin:0 0 10px 0;font-size:12px;font-weight:600;letter-spacing:0.08em;text-transform:uppercase;color:#8a6a12;">
  {{ __("$prefix.kicker", [], $loc) }}
</p>
<h1 class="t-ink" style="margin:0 0 18px 0;font-size:23px;font-weight:600;color:#15233b;line-height:1.3;">
  {{ __("$prefix.heading", $summaryParams, $loc) }}
</h1>
<p class="t-text" style="margin:0 0 6px 0;color:#3b4a5e;">{{ __('mail.common.greeting', [], $loc) }}</p>
<p class="t-text" style="margin:0 0 26px 0;color:#3b4a5e;">{{ __("$prefix.summary", $summaryParams, $loc) }}</p>

@if (count($codeList) > 0 || count($recordRows) > 0)
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" class="b-white" style="margin:0 0 28px 0;border:1px solid #dfe5ec;border-collapse:collapse;background-color:#ffffff;">
    @if (count($codeList) > 0)
      <tr>
        <td colspan="2" class="b-tint" style="padding:14px 18px 12px 18px;background-color:#f4f6fa;border-bottom:1px solid #dfe5ec;border-left:3px solid #c29b2e;">
          <div class="t-muted" style="font-size:12px;color:#6b7a8f;margin:0 0 4px 0;">
            {{ rtrim(__('mail.quote_common.request_codes_label', [], $loc), ': ') }} · {{ count($codeList) }}
          </div>
          @foreach ($codeList as $code)
            <div class="t-navy" style="font-family:{!! $mono !!};font-size:18px;font-weight:700;line-height:1.5;color:#213a66;letter-spacing:0.01em;">{{ $code }}</div>
          @endforeach
        </td>
      </tr>
    @endif
    @foreach ($recordRows as $row)
      <tr>
        <td width="40%" valign="top" class="t-muted" style="padding:11px 18px;font-size:13px;line-height:1.5;color:#6b7a8f;{{ $loop->last ? '' : 'border-bottom:1px solid #edf1f5;' }}">
          {{ $row['label'] }}
        </td>
        <td valign="top" class="t-ink" style="padding:11px 18px 11px 0;font-size:14px;line-height:1.5;color:#15233b;font-weight:600;{{ $loop->last ? '' : 'border-bottom:1px solid #edf1f5;' }}">
          {{ \Illuminate\Support\Str::ucfirst((string) $row['value']) }}
        </td>
      </tr>
    @endforeach
  </table>
@endif

@if (count($steps) > 0)
  <p class="t-ink" style="margin:0 0 10px 0;font-size:13px;font-weight:600;color:#15233b;">
    {{ __('mail.quote_common.action_heading', [], $loc) }}
  </p>
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 28px 0;">
    @foreach ($steps as $step)
      <tr>
        <td width="26" valign="top" class="t-gold" style="padding:0 0 8px 0;font-size:14px;line-height:1.55;font-weight:700;color:#8a6a12;">{{ $loop->iteration }}.</td>
        <td valign="top" class="t-text" style="padding:0 0 8px 0;font-size:14px;line-height:1.55;color:#3b4a5e;">{{ $step }}</td>
      </tr>
    @endforeach
  </table>
@endif

<table role="presentation" cellspacing="0" cellpadding="0" border="0" class="bateco-btn" style="margin:0 0 12px 0;">
  <tr>
    <td class="b-navy" style="border-radius:2px;background-color:#213a66;mso-padding-alt:12px 24px;">
      <a href="{{ $listUrl }}" target="_blank" rel="noopener noreferrer" class="t-white"
         style="display:inline-block;padding:12px 24px;font-family:'Segoe UI',-apple-system,BlinkMacSystemFont,Roboto,Arial,sans-serif;font-size:14px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:2px;">
        {{ __($ctaKey, [], $loc) }}
      </a>
    </td>
  </tr>
</table>
<p class="t-muted" style="margin:0 0 28px 0;font-size:12px;line-height:1.5;color:#6b7a8f;">
  {{ __('mail.quote_common.fallback_title', [], $loc) }}
  <a href="{{ $listUrl }}" target="_blank" rel="noopener noreferrer" class="t-navy" style="color:#213a66;word-break:break-all;">{{ $listUrl }}</a>
</p>

<p class="t-muted" style="margin:0;padding:16px 0 0 0;border-top:1px solid #edf1f5;font-size:13px;line-height:1.55;color:#6b7a8f;">
  {{ __("$prefix.note", ['system' => $system], $loc) }}
</p>
