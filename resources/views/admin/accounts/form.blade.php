@extends('admin.layout')
@section('title', __($account ? 'app.accounts.edit' : 'app.accounts.create'))
@section('content')
<h1 class="h4 mb-3">{{ __($account ? 'app.accounts.edit' : 'app.accounts.create') }}</h1>
@unless ($account)
    <p class="text-muted">{{ __('app.accounts.create_hint') }}</p>
@endunless
<form method="post" action="{{ $account ? route('admin.accounts.update', $account) : route('admin.accounts.store') }}" class="row g-3" style="max-width: 40rem">
    @csrf
    @if ($account)
        @method('PUT')
    @endif
    <div class="col-12">
        <label for="name" class="form-label">{{ __('app.accounts.name') }}</label>
        <input id="name" name="name" value="{{ old('name', $account?->name) }}" class="form-control @error('name') is-invalid @enderror" maxlength="120" required>
        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-12">
        <label for="email" class="form-label">{{ __('app.accounts.email') }}</label>
        <input id="email" type="email" name="email" value="{{ old('email', $account?->email) }}" class="form-control @error('email') is-invalid @enderror" maxlength="190" dir="ltr" required>
        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-12">
        <label for="role" class="form-label">{{ __('app.accounts.role') }}</label>
        @if ($account)
            <input id="role" class="form-control" value="{{ __('app.accounts.roles.'.$account->role) }}" disabled>
        @else
            <select id="role" name="role" class="form-select @error('role') is-invalid @enderror" required>
                @foreach ([\App\Models\User::ROLE_INSTRUCTOR, \App\Models\User::ROLE_ADMIN] as $role)
                    <option value="{{ $role }}" @selected(old('role', \App\Models\User::ROLE_INSTRUCTOR) === $role)>{{ __('app.accounts.roles.'.$role) }}</option>
                @endforeach
            </select>
            @error('role')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @endif
    </div>
    <div class="col-12">
        <button type="submit" class="btn btn-eet">{{ __('app.common.save') }}</button>
        <a href="{{ route('admin.accounts.index') }}" class="btn btn-link">{{ __('app.common.cancel') }}</a>
    </div>
</form>
@endsection
