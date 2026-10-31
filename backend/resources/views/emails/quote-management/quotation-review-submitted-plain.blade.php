@php
  $mailKey = 'quotation_review_submitted';
  $resolved = $locale ?? 'vi';
  $loc = in_array($resolved, ['en', 'vi'], true) ? $resolved : 'vi';
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $submitter = $submittedByUsername ?? '—';
@endphp
@include('emails.quote-management.partials.plain-body', [
  'mailKey' => $mailKey,
  'locale' => $loc,
  'systemName' => $system,
  'listUrl' => $listUrl,
  'actorLineKey' => 'submitted_by',
  'actorParams' => ['submitter' => $submitter],
  'metaRows' => [
    ['label' => __('mail.quote_common.review_code_label', [], $loc), 'value' => $reviewCode ?? '—'],
    ['label' => __('mail.quote_common.request_code_label', [], $loc), 'value' => $requestCode ?? '—'],
  ],
  'codeList' => [],
])
