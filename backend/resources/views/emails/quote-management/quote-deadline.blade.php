@php
  $mailKey = $mailKey ?? 'quotation_deadline_reminder_t1';
  $loc = in_array($locale ?? 'vi', ['en', 'vi'], true) ? $locale : 'vi';
  $brand = $brandName ?? config('mail.brand.name', 'Bateco');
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
    ['system' => $system, 'brand' => $brand],
    is_array($summaryParams ?? null) ? $summaryParams : [],
  );
@endphp
@extends('emails.layouts.bateco')

@section('title'){{ __("mail.{$mailKey}.page_title", ['brand' => $brand], $loc) }}@endsection

@section('preheader'){{ __("mail.{$mailKey}.preheader", array_merge(['request' => $requestCode ?? '', 'quotation' => $quotationCode ?? ''], $summaryParams), $loc) }}@endsection

@section('content')
  @include('emails.quote-management.partials.html-body', [
    'mailKey' => $mailKey,
    'locale' => $loc,
    'brandName' => $brand,
    'systemName' => $system,
    'listUrl' => $listUrl,
    'actorLineKey' => null,
    'summaryParams' => $summaryParams,
    'metaRows' => $metaRows,
    'codeList' => [],
  ])
@endsection

@section('subfooter'){{ __('mail.common.subfooter', ['system' => $system], $loc) }}@endsection
