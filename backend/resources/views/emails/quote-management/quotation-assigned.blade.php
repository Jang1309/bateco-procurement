@php
  $mailKey = 'quotation_assigned';
  $loc = in_array($locale ?? 'vi', ['en', 'vi'], true) ? $locale : 'vi';
  $brand = $brandName ?? config('mail.brand.name', 'Bateco');
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $creator = $createdByUsername ?? '—';
  $codes = array_values(array_filter($requestCodes ?? []));
  $source = $sourceLabel ?? __('mail.pr_document_types.hh', [], $loc);
@endphp
@extends('emails.layouts.bateco')

@section('title'){{ __('mail.quotation_assigned.page_title', ['brand' => $brand], $loc) }}@endsection

@section('preheader'){{ __('mail.quotation_assigned.preheader', [], $loc) }}@endsection

@section('content')
  @include('emails.quote-management.partials.html-body', [
    'mailKey' => $mailKey,
    'locale' => $loc,
    'brandName' => $brand,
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
@endsection

@section('subfooter'){{ __('mail.common.subfooter', ['system' => $system], $loc) }}@endsection
