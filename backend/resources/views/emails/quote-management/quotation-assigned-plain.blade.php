@php
  $mailKey = 'quotation_assigned';
  $loc = in_array($locale ?? 'vi', ['en', 'vi'], true) ? $locale : 'vi';
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $creator = $createdByUsername ?? '—';
  $codes = array_values(array_filter($requestCodes ?? []));
  $source = $sourceLabel ?? __('mail.pr_document_types.hh', [], $loc);
@endphp
@include('emails.quote-management.partials.plain-body', [
  'mailKey' => $mailKey,
  'locale' => $loc,
  'systemName' => $system,
  'listUrl' => $listUrl,
  'actorLineKey' => 'assigned_by',
  'actorParams' => ['creator' => $creator],
  'summaryParams' => ['count' => count($codes), 'source' => $source],
  'codeList' => $codes,
  'metaRows' => [
    ['label' => __('mail.pr_document_ready.source_label', [], $loc), 'value' => $source],
  ],
])
