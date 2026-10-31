@php
  $mailKey = 'quotation_sent_supplier';
  $loc = in_array($locale ?? 'vi', ['en', 'vi'], true) ? $locale : 'vi';
  $brand = $brandName ?? config('mail.brand.name', 'Bateco');
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $sender = $sentByUsername ?? '—';
@endphp
@extends('emails.layouts.bateco')

@section('title'){{ __('mail.quotation_sent_supplier.page_title', ['brand' => $brand], $loc) }}@endsection

@section('preheader'){{ __('mail.quotation_sent_supplier.preheader', ['request' => $requestCode ?? ''], $loc) }}@endsection

@section('content')
  @include('emails.quote-management.partials.html-body', [
    'mailKey' => $mailKey,
    'locale' => $loc,
    'brandName' => $brand,
    'systemName' => $system,
    'listUrl' => $listUrl,
    'actorLineKey' => 'sent_by',
    'actorParams' => ['sender' => $sender],
    'metaRows' => [
      ['label' => __('mail.quote_common.request_code_label', [], $loc), 'value' => $requestCode ?? '—'],
      ['label' => __('mail.quote_common.quotation_code_label', [], $loc), 'value' => $quotationCode ?? '—'],
    ],
    'codeList' => [],
  ])
@endsection

@section('subfooter'){{ __('mail.common.subfooter', ['system' => $system], $loc) }}@endsection
