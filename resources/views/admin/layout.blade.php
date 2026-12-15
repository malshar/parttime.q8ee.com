@extends('layouts.app')

@section('nav')
    <a class="btn btn-outline-light btn-sm" href="{{ route('admin.dashboard') }}">{{ __('app.site_name') }}</a>
    <a class="btn btn-outline-light btn-sm" href="{{ route('admin.applications.index') }}">{{ __('app.review.applications') }}</a>
    <a class="btn btn-outline-light btn-sm" href="{{ route('admin.terms.index') }}">{{ __('app.terms.title') }}</a>
    <a class="btn btn-outline-light btn-sm" href="{{ route('admin.sections.index') }}">{{ __('app.sections.title') }}</a>
    <a class="btn btn-outline-light btn-sm" href="{{ route('admin.schedule_names.index') }}">{{ __('app.schedule_names.nav') }}</a>
    <a class="btn btn-outline-light btn-sm" href="{{ route('admin.assignments.index') }}">{{ __('app.assignments.title') }}</a>
    <a class="btn btn-outline-light btn-sm" href="{{ route('admin.attestations.index') }}">{{ __('app.attestations.title') }}</a>
    <a class="btn btn-outline-light btn-sm" href="{{ route('admin.renewals.index') }}">{{ __('app.renewals.title') }}</a>
    <a class="btn btn-outline-light btn-sm" href="{{ route('admin.accounts.index') }}">{{ __('app.accounts.title') }}</a>
    <form method="post" action="{{ route('logout') }}" class="d-inline">
        @csrf
        <button type="submit" class="btn btn-outline-light btn-sm">{{ __('app.auth.logout') }}</button>
    </form>
@endsection

@section('content')
    @yield('content')
@endsection
