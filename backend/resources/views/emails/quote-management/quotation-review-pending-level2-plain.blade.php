@php
  $mailKey = 'quotation_review_pending_level2';
  $resolved = $locale ?? 'vi';
  $loc = in_array($resolved, ['en', 'vi'], true) ? $resolved : 'vi';
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $approver = $approvedByUsername ?? '—';
@endphp
@include('emails.quote-management.partials.plain-body', [
  'mailKey' => $mailKey,
  'locale' => $loc,
  'systemName' => $system,
  'listUrl' => $listUrl,
  'actorLineKey' => 'approved_by',
  'actorParams' => ['approver' => $approver],
  'metaRows' => [
    ['label' => __('mail.quote_common.review_code_label', [], $loc), 'value' => $reviewCode ?? '—'],
    ['label' => __('mail.quote_common.request_code_label', [], $loc), 'value' => $requestCode ?? '—'],
  ],
  'codeList' => [],
])
