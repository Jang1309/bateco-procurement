@php
  $mailKey = 'quotation_responded_internal';
  $loc = in_array($locale ?? 'vi', ['en', 'vi'], true) ? $locale : 'vi';
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $responder = $respondedByUsername ?? '—';
@endphp
@include('emails.quote-management.partials.plain-body', [
  'mailKey' => $mailKey,
  'locale' => $loc,
  'systemName' => $system,
  'listUrl' => $listUrl,
  'actorLineKey' => 'responded_by',
  'actorParams' => ['responder' => $responder],
  'metaRows' => [
    ['label' => __('mail.quote_common.request_code_label', [], $loc), 'value' => $requestCode ?? '—'],
    ['label' => __('mail.quote_common.quotation_code_label', [], $loc), 'value' => $quotationCode ?? '—'],
  ],
  'codeList' => [],
])
