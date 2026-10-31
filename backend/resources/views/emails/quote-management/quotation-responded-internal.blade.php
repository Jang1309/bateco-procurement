@php
  $mailKey = 'quotation_responded_internal';
  $loc = in_array($locale ?? 'vi', ['en', 'vi'], true) ? $locale : 'vi';
  $brand = $brandName ?? config('mail.brand.name', 'Bateco');
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $responder = $respondedByUsername ?? '—';
@endphp
@extends('emails.layouts.bateco')

@section('title'){{ __('mail.quotation_responded_internal.page_title', ['brand' => $brand], $loc) }}@endsection

@section('preheader'){{ __('mail.quotation_responded_internal.preheader', ['quotation' => $quotationCode ?? ''], $loc) }}@endsection

@section('content')
  @include('emails.quote-management.partials.html-body', [
    'mailKey' => $mailKey,
    'locale' => $loc,
    'brandName' => $brand,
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
@endsection

@section('subfooter'){{ __('mail.common.subfooter', ['system' => $system], $loc) }}@endsection
