@php
  $resolved = $locale ?? 'vi';
  $loc = in_array($resolved, ['en', 'vi'], true) ? $resolved : 'vi';
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $prefix = "mail.{$mailKey}";
  $metaRows = $metaRows ?? [];
  $codeList = $codeList ?? [];
  $actorParams = array_merge(['system' => $system], $actorParams ?? []);
  $summaryParams = array_merge(['system' => $system], $summaryParams ?? []);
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
{{ __("$prefix.heading", $summaryParams, $loc) }}

{{ __("$prefix.summary", $summaryParams, $loc) }}

@if ($actorLineKey ?? null)
{{ __("$prefix.$actorLineKey", $actorParams, $loc) }}

@endif
@if (count($metaRows) > 0 || count($codeList) > 0)
{{ __('mail.quote_common.details_heading', [], $loc) }}
@foreach ($metaRows as $row)
{{ $row['label'] }} {{ $row['value'] ?? '—' }}
@endforeach
@if (count($codeList) > 0)
{{ __('mail.quote_common.request_codes_label', [], $loc) }}
@foreach ($codeList as $code)
- {{ $code }}
@endforeach
@endif

@endif
{{ __('mail.quote_common.action_heading', [], $loc) }}
@foreach ($steps as $i => $step)
{{ $loop->iteration }}. {{ $step }}
@endforeach

{{ __($ctaKey, [], $loc) }}:
{{ $listUrl }}

{{ __("$prefix.note", ['system' => $system], $loc) }}
