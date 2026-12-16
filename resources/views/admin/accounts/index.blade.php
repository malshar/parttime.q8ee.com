@extends('admin.layout')
@section('title', __('app.accounts.title'))
@section('content')
<div class="d-flex justify-content-between align-items-center mb-2">
    <h1 class="h4 mb-0">{{ __('app.accounts.title') }}</h1>
    <a href="{{ route('admin.accounts.create') }}" class="btn btn-eet">{{ __('app.accounts.create') }}</a>
</div>
<p class="text-muted">{{ __('app.accounts.hint') }}</p>
@error('account')<div class="alert alert-danger">{{ $message }}</div>@enderror
@if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
<div class="table-responsive">
    <table class="table table-striped align-middle">
        <thead>
        <tr>
            <th>{{ __('app.accounts.name') }}</th>
            <th>{{ __('app.accounts.email') }}</th>
            <th>{{ __('app.accounts.role') }}</th>
            <th>{{ __('app.accounts.registered_on') }}</th>
            <th>{{ __('app.accounts.status') }}</th>
            <th>{{ __('app.common.actions') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($accounts as $account)
            @php($self = $account->is(auth()->user()))
            <tr>
                <td>
                    @if ($account->instructor)
                        <a href="{{ route('admin.instructors.show', $account->instructor) }}">{{ $account->name }}</a>
                    @else
                        {{ $account->name }}
                    @endif
                </td>
                <td dir="ltr" class="text-end">{{ $account->email }}</td>
                <td>{{ __('app.accounts.roles.'.$account->role) }}</td>
                <td>{{ format_date($account->created_at) }}</td>
                <td>
                    @if ($account->isDisabled())
                        <span class="badge bg-secondary">{{ __('app.accounts.disabled') }}</span>
                    @else
                        <span class="badge {{ $account->hasVerifiedEmail() ? 'bg-success' : 'bg-warning text-dark' }}">
                            {{ $account->hasVerifiedEmail() ? __('app.accounts.active') : __('app.accounts.pending') }}
                        </span>
                    @endif
                </td>
                <td>
                    <div class="d-flex flex-wrap gap-1">
                        @if ($account->isInstructor() && ! $account->hasVerifiedEmail())
                            <form method="post" action="{{ route('admin.accounts.activate', $account) }}" onsubmit="return confirm(@js(__('app.accounts.activate_confirm')))">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-eet">{{ __('app.accounts.activate') }}</button>
                            </form>
                        @endif
                        <a href="{{ route('admin.accounts.edit', $account) }}" class="btn btn-sm btn-outline-primary">{{ __('app.accounts.edit_short') }}</a>
                        <form method="post" action="{{ route('admin.accounts.password_link', $account) }}" onsubmit="return confirm(@js(__('app.accounts.link_confirm')))">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-secondary">{{ __('app.accounts.send_link') }}</button>
                        </form>
                        @unless ($self)
                            @if ($account->isDisabled())
                                <form method="post" action="{{ route('admin.accounts.enable', $account) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-success">{{ __('app.accounts.enable') }}</button>
                                </form>
                            @else
                                <form method="post" action="{{ route('admin.accounts.disable', $account) }}" onsubmit="return confirm(@js(__('app.accounts.disable_confirm')))">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-warning">{{ __('app.accounts.disable') }}</button>
                                </form>
                            @endif
                            @unless ($account->hasOfficialRecord())
                                <form method="post" action="{{ route('admin.accounts.destroy', $account) }}" onsubmit="return confirm(@js(__('app.accounts.delete_confirm')))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('app.accounts.delete') }}</button>
                                </form>
                            @endunless
                        @endunless
                    </div>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection
