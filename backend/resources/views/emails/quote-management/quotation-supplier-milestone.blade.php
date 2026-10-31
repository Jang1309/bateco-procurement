@php
  $mailKey = $mailKey ?? 'quotation_supplier_new_lines';
  $loc = in_array($locale ?? 'vi', ['en', 'vi'], true) ? $locale : 'vi';
  $brand = $brandName ?? config('mail.brand.name', 'Bateco');
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $actor = $actorUsername ?? '—';
  $metaRows = [
    ['label' => __("mail.{$mailKey}.request_code_label", [], $loc), 'value' => $requestCode ?? '—'],
    ['label' => __("mail.{$mailKey}.quotation_code_label", [], $loc), 'value' => $quotationCode ?? '—'],
  ];
  if (! empty($expiredDate)) {
    $metaRows[] = ['label' => __("mail.{$mailKey}.expired_date_label", [], $loc), 'value' => $expiredDate];
  }
  if (! empty($cancelReason) && $mailKey === 'quotation_cancelled') {
    $metaRows[] = ['label' => __("mail.{$mailKey}.cancel_reason_label", [], $loc), 'value' => $cancelReason];
  }
  $actorLineKey = match ($mailKey) {
    'quotation_deadline_extended' => 'extended_by',
    'quotation_line_cancelled', 'quotation_cancelled' => 'cancelled_by',
    default => 'sent_by',
  };
  $actorParamKey = match ($mailKey) {
    'quotation_deadline_extended' => 'extender',
    'quotation_line_cancelled', 'quotation_cancelled' => 'canceller',
    default => 'sender',
  };
@endphp
@extends('emails.layouts.bateco')

@section('title'){{ __("mail.{$mailKey}.page_title", ['brand' => $brand], $loc) }}@endsection

@section('preheader'){{ __("mail.{$mailKey}.preheader", ['request' => $requestCode ?? ''], $loc) }}@endsection

@section('content')
  @include('emails.quote-management.partials.html-body', [
    'mailKey' => $mailKey,
    'locale' => $loc,
    'brandName' => $brand,
    'systemName' => $system,
    'listUrl' => $listUrl,
    'actorLineKey' => $actorLineKey,
    'actorParams' => [$actorParamKey => $actor],
    'metaRows' => $metaRows,
    'codeList' => [],
  ])
@endsection

@section('subfooter'){{ __('mail.common.subfooter', ['system' => $system], $loc) }}@endsection
