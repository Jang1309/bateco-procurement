@php
  $mailKey = 'request_inquiry_ready';
  $loc = in_array($locale ?? 'vi', ['en', 'vi'], true) ? $locale : 'vi';
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $docNo = $docNo ?? '—';
@endphp
@include('emails.quote-management.partials.plain-body', [
  'mailKey' => $mailKey,
  'locale' => $loc,
  'systemName' => $system,
  'listUrl' => $listUrl,
  'actorLineKey' => null,
  'summaryParams' => [],
  'codeList' => [],
  'metaRows' => [
    ['label' => __('mail.request_inquiry_ready.doc_no_label', [], $loc), 'value' => $docNo],
  ],
])
