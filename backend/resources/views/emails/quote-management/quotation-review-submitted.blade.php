@php
  $mailKey = 'quotation_review_submitted';
  $resolved = $locale ?? 'vi';
  $loc = in_array($resolved, ['en', 'vi'], true) ? $resolved : 'vi';
  $brand = $brandName ?? config('mail.brand.name', 'Bateco');
  $system = $systemName ?? __('mail.common.system', [], $loc);
  $submitter = $submittedByUsername ?? '—';
@endphp
@extends('emails.layouts.bateco')

@section('title'){{ __('mail.quotation_review_submitted.page_title', ['brand' => $brand], $loc) }}@endsection

@section('preheader'){{ __('mail.quotation_review_submitted.preheader', ['review' => $reviewCode ?? ''], $loc) }}@endsection

@section('content')
  @include('emails.quote-management.partials.html-body', [
    'mailKey' => $mailKey,
    'locale' => $loc,
    'brandName' => $brand,
    'systemName' => $system,
    'listUrl' => $listUrl,
    'actorLineKey' => 'submitted_by',
    'actorParams' => ['submitter' => $submitter],
    'metaRows' => [
      ['label' => __('mail.quote_common.review_code_label', [], $loc), 'value' => $reviewCode ?? '—'],
      ['label' => __('mail.quote_common.request_code_label', [], $loc), 'value' => $requestCode ?? '—'],
    ],
    'codeList' => [],
  ])
@endsection

@section('subfooter'){{ __('mail.common.subfooter', ['system' => $system], $loc) }}@endsection
