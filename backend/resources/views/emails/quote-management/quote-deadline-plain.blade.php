@php
  $mailKey = $mailKey ?? 'quotation_deadline_reminder_t1';
  $loc = in_array($locale ?? 'vi', ['en', 'vi'], true) ? $locale : 'vi';
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $metaRows = [];
  if (! empty($requestCode)) {
    $metaRows[] = ['label' => __("mail.{$mailKey}.request_code_label", [], $loc), 'value' => $requestCode];
  }
  if (! empty($quotationCode)) {
    $metaRows[] = ['label' => __("mail.{$mailKey}.quotation_code_label", [], $loc), 'value' => $quotationCode];
  }
  if (! empty($expiredDate)) {
    $metaRows[] = ['label' => __("mail.{$mailKey}.expired_date_label", [], $loc), 'value' => $expiredDate];
  }
  if (! empty($itemCode)) {
    $metaRows[] = ['label' => __("mail.{$mailKey}.item_code_label", [], $loc), 'value' => $itemCode];
  }
  if ($pendingCount !== null && $pendingCount !== '') {
    $metaRows[] = ['label' => __("mail.{$mailKey}.pending_count_label", [], $loc), 'value' => (string) $pendingCount];
  }
  $summaryParams = array_merge(
    ['system' => $system],
    is_array($summaryParams ?? null) ? $summaryParams : [],
  );
@endphp
@include('emails.quote-management.partials.plain-body', [
  'mailKey' => $mailKey,
  'locale' => $loc,
  'systemName' => $system,
  'listUrl' => $listUrl,
  'actorLineKey' => null,
  'summaryParams' => $summaryParams,
  'metaRows' => $metaRows,
  'codeList' => [],
])
