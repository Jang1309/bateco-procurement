@php
  $mailKey = 'request_inquiry_ready';
  $loc = in_array($locale ?? 'vi', ['en', 'vi'], true) ? $locale : 'vi';
  $brand = $brandName ?? config('mail.brand.name', 'Bateco');
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $docNo = $docNo ?? '—';
@endphp
@extends('emails.layouts.bateco')

@section('title'){{ __('mail.request_inquiry_ready.page_title', ['brand' => $brand], $loc) }}@endsection

@section('preheader'){{ __('mail.request_inquiry_ready.preheader', ['doc' => $docNo], $loc) }}@endsection

@section('content')
  @include('emails.quote-management.partials.html-body', [
    'mailKey' => $mailKey,
    'locale' => $loc,
    'brandName' => $brand,
    'systemName' => $system,
    'listUrl' => $listUrl,
    'actorLineKey' => null,
    'summaryParams' => [],
    'codeList' => [],
    'metaRows' => [
      ['label' => __('mail.request_inquiry_ready.doc_no_label', [], $loc), 'value' => $docNo],
    ],
  ])
@endsection

@section('subfooter'){{ __('mail.common.subfooter', ['system' => $system], $loc) }}@endsection
