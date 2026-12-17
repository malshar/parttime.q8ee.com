@extends('admin.layout')
@section('title', __('app.schedule_names.title'))
@section('content')
<h1 class="h4 mb-2">{{ __('app.schedule_names.title') }}</h1>
<p class="text-muted">{{ __('app.schedule_names.hint') }}</p>
<form method="post" action="{{ route('admin.schedule_names.auto_match') }}" class="mb-3">
    @csrf
    <button type="submit" class="btn btn-eet">{{ __('app.schedule_names.auto_match') }}</button>
</form>
@if ($names->isEmpty())
    <div class="alert alert-info">{{ __('app.schedule_names.none') }}</div>
@else
<div class="table-responsive">
    <table class="table table-striped align-middle">
        <thead>
        <tr>
            <th>{{ __('app.schedule_names.name') }}</th>
            <th>{{ __('app.schedule_names.sections_now') }}</th>
            <th>{{ __('app.schedule_names.kind') }}</th>
            <th>{{ __('app.schedule_names.applicant') }}</th>
            <th>{{ __('app.common.actions') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($names as $n)
            <tr>
                <td>{{ $n->name }}</td>
                <td>{{ $counts[$n->name_key] ?? 0 }}</td>
                <td>
                    @if ($n->kind === \App\Models\ScheduleName::KIND_FACULTY)
                        <span class="badge bg-primary">{{ __('app.schedule_names.faculty') }}</span>
                    @elseif ($n->kind === \App\Models\ScheduleName::KIND_PART_TIME)
                        <span class="badge bg-success">{{ __('app.schedule_names.part_time') }}</span>
                    @else
                        <span class="badge bg-warning text-dark">{{ __('app.schedule_names.unclassified') }}</span>
                    @endif
                </td>
                <td>
                    @if ($n->instructor)
                        <a href="{{ route('admin.instructors.show', $n->instructor) }}">{{ $n->instructor->full_name }}</a>
                        <form method="post" action="{{ route('admin.schedule_names.unlink', $n) }}" class="d-inline">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-link text-danger">{{ __('app.schedule_names.unlink') }}</button>
                        </form>
                    @else
                        @foreach ($candidates[$n->id] as $candidate)
                            <form method="post" action="{{ route('admin.schedule_names.link', $n) }}" class="mb-1">
                                @csrf
                                <input type="hidden" name="instructor_id" value="{{ $candidate->id }}">
                                <span class="badge bg-info">{{ __('app.schedule_names.suggested') }}</span>
                                {{ $candidate->full_name }}
                                <button type="submit" class="btn btn-sm btn-eet">{{ __('app.schedule_names.confirm') }}</button>
                            </form>
                        @endforeach
                        @if ($n->kind !== \App\Models\ScheduleName::KIND_FACULTY && $instructors->isNotEmpty())
                            {{-- no suggestion, or none of them right: pick the account by hand --}}
                            <form method="post" action="{{ route('admin.schedule_names.link', $n) }}" class="d-flex gap-1">
                                @csrf
                                <select name="instructor_id" class="form-select form-select-sm" required aria-label="{{ __('app.schedule_names.choose_applicant') }}">
                                    <option value="">{{ __('app.schedule_names.choose_applicant') }}</option>
                                    @foreach ($instructors as $instructor)
                                        <option value="{{ $instructor->id }}">{{ $instructor->full_name }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-sm btn-outline-secondary">{{ __('app.schedule_names.link') }}</button>
                            </form>
                        @endif
                    @endif
                </td>
                <td>
                    <form method="post" action="{{ route('admin.schedule_names.update', $n) }}" class="d-inline-flex gap-1">
                        @csrf
                        @method('PUT')
                        @foreach (\App\Models\ScheduleName::KINDS as $kind)
                            @if ($n->kind !== $kind)
                                <button type="submit" name="kind" value="{{ $kind }}" class="btn btn-sm {{ $kind === \App\Models\ScheduleName::KIND_FACULTY ? 'btn-outline-primary' : 'btn-outline-success' }}">{{ __('app.schedule_names.'.$kind) }}</button>
                            @endif
                        @endforeach
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endif
@endsection
