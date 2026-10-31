@php
  $mailKey = 'pr_document_ready';
  $loc = in_array($locale ?? 'vi', ['en', 'vi'], true) ? $locale : 'vi';
  $brand = $brandName ?? config('mail.brand.name', 'Bateco');
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $docNo = $docNo ?? '—';
  $sourceLabel = $sourceLabel ?? __('mail.pr_document_types.hh', [], $loc);
@endphp
@extends('emails.layouts.bateco')

@section('title'){{ __('mail.pr_document_ready.page_title', ['brand' => $brand, 'source' => $sourceLabel], $loc) }}@endsection

@section('preheader'){{ __('mail.pr_document_ready.preheader', ['doc' => $docNo, 'source' => $sourceLabel], $loc) }}@endsection

@section('content')
  @include('emails.quote-management.partials.html-body', [
    'mailKey' => $mailKey,
    'locale' => $loc,
    'brandName' => $brand,
    'systemName' => $system,
    'listUrl' => $listUrl,
    'actorLineKey' => null,
    'summaryParams' => ['source' => $sourceLabel],
    'codeList' => [],
    'metaRows' => [
      ['label' => __('mail.pr_document_ready.doc_no_label', [], $loc), 'value' => $docNo],
      ['label' => __('mail.pr_document_ready.source_label', [], $loc), 'value' => $sourceLabel],
    ],
  ])
@endsection

@section('subfooter'){{ __('mail.common.subfooter', ['system' => $system], $loc) }}@endsection
