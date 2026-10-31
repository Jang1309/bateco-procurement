@php
  $mailKey = 'pr_document_ready';
  $loc = in_array($locale ?? 'vi', ['en', 'vi'], true) ? $locale : 'vi';
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $docNo = $docNo ?? '—';
  $sourceLabel = $sourceLabel ?? __('mail.pr_document_types.hh', [], $loc);
@endphp
@include('emails.quote-management.partials.plain-body', [
  'mailKey' => $mailKey,
  'locale' => $loc,
  'systemName' => $system,
  'listUrl' => $listUrl,
  'summaryParams' => ['source' => $sourceLabel],
  'codeList' => [],
  'metaRows' => [
    ['label' => __('mail.pr_document_ready.doc_no_label', [], $loc), 'value' => $docNo],
    ['label' => __('mail.pr_document_ready.source_label', [], $loc), 'value' => $sourceLabel],
  ],
])
