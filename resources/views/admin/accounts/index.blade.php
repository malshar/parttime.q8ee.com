@extends('admin.layout')
@section('title', __('app.accounts.title'))
@section('content')
<h1 class="h4 mb-2">{{ __('app.accounts.title') }}</h1>
<p class="text-muted">{{ __('app.accounts.hint') }}</p>
@if ($accounts->isEmpty())
    <div class="alert alert-info">{{ __('app.accounts.none') }}</div>
@else
<div class="table-responsive">
    <table class="table table-striped align-middle">
        <thead>
        <tr>
            <th>{{ __('app.accounts.name') }}</th>
            <th>{{ __('app.accounts.email') }}</th>
            <th>{{ __('app.accounts.registered_on') }}</th>
            <th>{{ __('app.accounts.status') }}</th>
            <th>{{ __('app.common.actions') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($accounts as $account)
            <tr>
                <td>
                    @if ($account->instructor)
                        <a href="{{ route('admin.instructors.show', $account->instructor) }}">{{ $account->name }}</a>
                    @else
                        {{ $account->name }}
                    @endif
                </td>
                <td dir="ltr" class="text-end">{{ $account->email }}</td>
                <td>{{ format_date($account->created_at) }}</td>
                <td>
                    <span class="badge {{ $account->hasVerifiedEmail() ? 'bg-success' : 'bg-warning text-dark' }}">
                        {{ $account->hasVerifiedEmail() ? __('app.accounts.active') : __('app.accounts.pending') }}
                    </span>
                </td>
                <td>
                    @unless ($account->hasVerifiedEmail())
                        <form method="post" action="{{ route('admin.accounts.activate', $account) }}" onsubmit="return confirm(@js(__('app.accounts.activate_confirm')))">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-eet">{{ __('app.accounts.activate') }}</button>
                        </form>
                    @endunless
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endif
@endsection
