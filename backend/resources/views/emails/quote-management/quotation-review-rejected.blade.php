@php
  $mailKey = 'quotation_review_rejected';
  $resolved = $locale ?? 'vi';
  $loc = in_array($resolved, ['en', 'vi'], true) ? $resolved : 'vi';
  $brand = $brandName ?? config('mail.brand.name', 'Bateco');
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $rejecter = $rejectedByUsername ?? '—';
  $reason = trim((string) ($rejectionReason ?? ''));
@endphp
@extends('emails.layouts.bateco')

@section('title'){{ __('mail.quotation_review_rejected.page_title', ['brand' => $brand], $loc) }}@endsection

@section('preheader'){{ __('mail.quotation_review_rejected.preheader', ['review' => $reviewCode ?? ''], $loc) }}@endsection

@section('content')
  @include('emails.quote-management.partials.html-body', [
    'mailKey' => $mailKey,
    'locale' => $loc,
    'brandName' => $brand,
    'systemName' => $system,
    'listUrl' => $listUrl,
    'actorLineKey' => 'rejected_by',
    'actorParams' => ['rejecter' => $rejecter],
    'metaRows' => array_values(array_filter([
      ['label' => __('mail.quote_common.review_code_label', [], $loc), 'value' => $reviewCode ?? '—'],
      ['label' => __('mail.quote_common.request_code_label', [], $loc), 'value' => $requestCode ?? '—'],
      $reason !== '' ? ['label' => __('mail.quotation_review_rejected.rejection_reason_label', [], $loc), 'value' => $reason] : null,
    ])),
    'codeList' => [],
  ])
@endsection

@section('subfooter'){{ __('mail.common.subfooter', ['system' => $system], $loc) }}@endsection
