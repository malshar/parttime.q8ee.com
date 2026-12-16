@extends('admin.layout')
@section('title', __('app.attestations.title'))
@section('content')
@php($app = $attestation->application)
@php($i = $app->instructor)
@php($editable = $term->isOpen() && ! $attestation->isExported())

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0">{{ __('app.attestations.title') }} — {{ $i->full_name }} — {{ $attestation->monthTitle() }}</h1>
    <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.attestations.index', ['term' => $term->id, 'month' => $attestation->monthIndex()]) }}">{{ __('app.attestations.back_to_month') }}</a>
</div>

@if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
@endif
@if (session('status'))
    <div class="alert alert-success">{{ session('status') }}</div>
@endif
@if ($attestation->isExported())
    <div class="alert alert-warning">{{ __('app.attestations.locked_notice') }}</div>
@endif

<div class="card mb-3"><div class="card-body">
    <div class="row">
        <div class="col-md-4"><strong>{{ __('app.terms.type') }}:</strong> {{ $term->label() }}</div>
        <div class="col-md-4"><strong>{{ __('app.attestations.decision_number') }}:</strong> {{ $app->assignment_decision_number ?: '—' }}</div>
        <div class="col-md-4"><strong>{{ __('app.attestations.decision_date') }}:</strong> {{ $app->assignment_decision_date?->format('Y/m/d') ?: '—' }}</div>
        <div class="col-md-4" dir="ltr"><strong>{{ __('app.profile.civil_id') }}:</strong> {{ $i->maskedCivilId() }}</div>
        <div class="col-md-4" dir="ltr"><strong>{{ __('app.profile.iban') }}:</strong> {{ $i->maskedIban() }}</div>
        <div class="col-md-4"><strong>{{ __('app.profile.job_title') }}:</strong> {{ $i->job_title }}</div>
        <div class="col-md-4"><strong>{{ __('app.profile.employer') }}:</strong> {{ $i->employer }}</div>
        <div class="col-md-4"><strong>{{ __('app.attestations.weekly_hours') }}:</strong> {{ $app->weeklyHoursLabel() }}</div>
        <div class="col-md-4"><strong>{{ __('app.attestations.status') }}:</strong>
            {{ $attestation->isExported() ? __('app.attestations.status_exported') : __('app.attestations.status_generated') }}
            @if ($attestation->isApproved()) — {{ __('app.attestations.status_approved') }} @endif
            @if ($attestation->instructor_edited_at) — {{ __('app.attestations.edited_by_instructor') }} ({{ $attestation->instructor_edited_at->format('Y-m-d H:i') }}) @endif
            @if ($attestation->exported_at) ({{ $attestation->exported_at->format('Y-m-d H:i') }}) @endif
        </div>
    </div>
</div></div>

@include('attestations._weeks_form', ['action' => route('admin.attestations.update', $attestation)])

<div class="d-flex gap-2 mt-3">
    @if ($editable && $attestation->application->assignments()->exists())
        <form method="post" action="{{ route('admin.attestations.regenerate', $attestation) }}" onsubmit="return confirm(@js(__('app.attestations.regenerate_confirm')))">
            @csrf
            <button type="submit" class="btn btn-outline-danger">{{ __('app.attestations.regenerate') }}</button>
        </form>
    @elseif ($term->isOpen() && $attestation->isExported())
        <form method="post" action="{{ route('admin.attestations.unlock', $attestation) }}">
            @csrf
            <button type="submit" class="btn btn-outline-warning">{{ __('app.attestations.unlock') }}</button>
        </form>
    @endif
    <form method="post" action="{{ route($attestation->isApproved() ? 'admin.attestations.unapprove' : 'admin.attestations.approve', $attestation) }}">
        @csrf
        <button type="submit" class="btn {{ $attestation->isApproved() ? 'btn-outline-warning' : 'btn-success' }}">{{ __($attestation->isApproved() ? 'app.attestations.unapprove' : 'app.attestations.approve') }}</button>
    </form>
    @if ($term->isOpen() && $attestation->application->assignments()->exists())
        <form method="post" action="{{ route('admin.attestations.regenerate_all', $attestation->application_id) }}" onsubmit="return confirm(@js(__('app.attestations.regenerate_all_confirm')))">
            @csrf
            <button type="submit" class="btn btn-outline-danger">{{ __('app.attestations.regenerate_all') }}</button>
        </form>
    @endif
    <a class="btn btn-outline-secondary" href="{{ route('admin.attestations.download', [$attestation, 'format' => 'docx']) }}">{{ __('app.attestations.word') }}</a>
    <a class="btn btn-outline-secondary" href="{{ route('admin.attestations.download', [$attestation, 'format' => 'pdf']) }}">{{ __('app.attestations.pdf') }}</a>
    <a class="btn btn-outline-secondary" href="{{ route('admin.attestations.all_months', [$attestation->application_id, 'format' => 'docx']) }}">{{ __('app.attestations.all_months_word') }}</a>
    <a class="btn btn-outline-secondary" href="{{ route('admin.attestations.all_months', [$attestation->application_id, 'format' => 'pdf']) }}">{{ __('app.attestations.all_months') }}</a>
</div>
@endsection
