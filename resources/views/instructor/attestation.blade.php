@extends('instructor.layout')
@section('title', __('app.attestations.title'))
@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0">{{ __('app.attestations.title') }} — {{ $attestation->monthTitle() }}</h1>
    <a class="btn btn-outline-secondary btn-sm" href="{{ route('instructor.home') }}">{{ __('app.common.back') }}</a>
</div>

@if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
@endif
@if (session('status'))
    <div class="alert alert-success">{{ session('status') }}</div>
@endif
@if ($attestation->isApproved())
    <div class="alert alert-success">{{ __('app.attestations.my_approved_notice') }}</div>
@elseif ($editable)
    <div class="alert alert-info">{{ __('app.attestations.my_edit_notice') }}</div>
@else
    <div class="alert alert-warning">{{ __('app.attestations.my_locked_notice') }}</div>
@endif

@include('attestations._weeks_form', ['action' => route('instructor.attestations.update', $attestation)])

@if ($attestation->isApproved())
    <div class="mt-3">
        <a class="btn btn-eet" href="{{ route('instructor.attestations.download', $attestation) }}">{{ __('app.attestations.download_pdf') }}</a>
    </div>
@endif
@endsection
