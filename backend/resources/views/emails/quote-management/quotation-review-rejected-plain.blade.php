@php
  $mailKey = 'quotation_review_rejected';
  $resolved = $locale ?? 'vi';
  $loc = in_array($resolved, ['en', 'vi'], true) ? $resolved : 'vi';
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $rejecter = $rejectedByUsername ?? '—';
  $reason = trim((string) ($rejectionReason ?? ''));
@endphp
@include('emails.quote-management.partials.plain-body', [
  'mailKey' => $mailKey,
  'locale' => $loc,
  'systemName' => $system,
  'listUrl' => $listUrl,
  'actorLineKey' => 'rejected_by',
  'actorParams' => ['rejecter' => $rejecter],
  'metaRows' => array_values(array_filter([
    ['label' => __('mail.quote_common.review_code_label', [], $loc), 'value' => $reviewCode ?? '—'],
    ['label' => __('mail.quote_common.request_code_label', [], $loc), 'value' => $requestCode ?? '—'],
    $reason !== '' ? ['label' => __('mail.quotation_review_rejected.rejection_reason_label', [], $loc), 'value' => $reason] : null,
  ])),
  'codeList' => [],
])
