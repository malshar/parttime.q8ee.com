{{-- Weekly rows of one attestation. Needs $attestation (weeks loaded), $totals, $editable and $action. --}}
<form method="post" action="{{ $action }}">
    @csrf
    @method('PUT')
    <div class="table-responsive">
        <table class="table table-bordered align-middle">
            <thead>
            <tr>
                <th>{{ __('app.attestations.week') }}</th>
                <th>{{ __('app.attestations.dates') }}</th>
                <th>{{ __('app.attestations.courses') }}</th>
                <th>{{ __('app.attestations.students') }}</th>
                <th>{{ __('app.attestations.theory') }}</th>
                <th>{{ __('app.attestations.practical') }}</th>
                <th>{{ __('app.attestations.field') }}</th>
                <th>{{ __('app.attestations.total') }}</th>
                <th>{{ __('app.attestations.note') }}</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($attestation->weeks as $w)
                @php($n = "weeks[{$w->id}]")
                <tr>
                    <td>{{ $w->week_number }}</td>
                    <td>{{ $w->datesLabel() }}</td>
                    <td>
                        <textarea name="{{ $n }}[courses_text]" class="form-control form-control-sm" rows="2" @disabled(! $editable)>{{ old("weeks.{$w->id}.courses_text", $w->courses_text) }}</textarea>
                        @if ($w->courses_text !== $w->generated_courses_text)<div class="form-text">{{ __('app.attestations.generated_value', ['value' => $w->generated_courses_text]) }}</div>@endif
                    </td>
                    <td>
                        <input type="number" min="0" name="{{ $n }}[student_count]" class="form-control form-control-sm" value="{{ old("weeks.{$w->id}.student_count", $w->student_count) }}" @disabled(! $editable)>
                        @if ((int) $w->student_count !== (int) $w->generated_student_count)<div class="form-text">{{ __('app.attestations.generated_value', ['value' => $w->generated_student_count]) }}</div>@endif
                    </td>
                    @foreach (['theory', 'practical', 'field'] as $type)
                        <td>
                            <input type="text" inputmode="decimal" name="{{ $n }}[{{ $type }}_hours]" class="form-control form-control-sm" value="{{ old("weeks.{$w->id}.{$type}_hours", \App\Models\Section::hoursForForm((int) $w->{$type.'_minutes'})) }}" @disabled(! $editable)>
                            @if ((int) $w->{$type.'_minutes'} !== (int) $w->{'generated_'.$type.'_minutes'})<div class="form-text">{{ __('app.attestations.generated_value', ['value' => \App\Models\Section::hoursForForm((int) $w->{'generated_'.$type.'_minutes'})]) }}</div>@endif
                        </td>
                    @endforeach
                    <td>{{ \App\Models\Section::hoursForForm($w->totalMinutes()) }}</td>
                    <td>
                        <textarea name="{{ $n }}[note_ar]" class="form-control form-control-sm" rows="2" @disabled(! $editable)>{{ old("weeks.{$w->id}.note_ar", $w->note_ar) }}</textarea>
                        @if ($w->note_ar !== $w->generated_note_ar)<div class="form-text">{{ __('app.attestations.generated_value', ['value' => $w->generated_note_ar]) }}</div>@endif
                    </td>
                </tr>
            @endforeach
            <tr class="table-secondary fw-bold">
                <td colspan="3">{{ __('app.attestations.monthly_total') }}</td>
                <td>
                    <input type="number" min="0" max="99999" name="student_total" class="form-control form-control-sm"
                        title="{{ __('app.attestations.student_total') }}" aria-label="{{ __('app.attestations.student_total') }}"
                        value="{{ old('student_total', $totals['student_count']) }}" @disabled(! $editable)>
                    @if ((int) $attestation->student_total !== (int) $attestation->generated_student_total)<div class="form-text">{{ __('app.attestations.generated_value', ['value' => $attestation->generated_student_total]) }}</div>@endif
                </td>
                <td>{{ \App\Models\Section::hoursForForm($totals['theory_minutes']) }}</td>
                <td>{{ \App\Models\Section::hoursForForm($totals['practical_minutes']) }}</td>
                <td>{{ \App\Models\Section::hoursForForm($totals['field_minutes']) }}</td>
                <td>{{ \App\Models\Section::hoursForForm($totals['total_minutes']) }}</td>
                <td></td>
            </tr>
            </tbody>
        </table>
    </div>
    @if ($editable)
        <button type="submit" class="btn btn-eet">{{ __('app.common.save') }}</button>
    @endif
</form>
