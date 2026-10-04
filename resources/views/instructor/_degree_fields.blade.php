{{--
    One row per academic level held: the bachelor row is always required; the master and phd rows
    start with a "held" checkbox that reveals their fields (and are posted only when checked).
    Field names: degrees[<level>][title|country|obtained_on], degrees[<level>][held] for master/phd.
--}}
<div class="card mb-3">
    <div class="card-header">{{ __('app.profile.degrees_title') }}</div>
    <div class="card-body">
        <div class="row g-2 g-md-3 mb-2 mb-md-3">
            <div class="col-12"><strong>{{ __('app.profile.degrees.bachelor') }}</strong></div>
            <div class="col-12 col-md-6"><label class="form-label mb-1">{{ __('app.profile.degree_title_of', ['level' => __('app.profile.degrees.bachelor')]) }}</label>
                <input name="degrees[bachelor][title]" value="{{ old('degrees.bachelor.title', $instructor->degree('bachelor')?->title) }}" class="form-control" required></div>
            <div class="col-6 col-md-3"><label class="form-label mb-1">{{ __('app.profile.degree_country_of', ['level' => __('app.profile.degrees.bachelor')]) }}</label>
                <select name="degrees[bachelor][country]" class="form-select" required>
                    @foreach (__('app.countries') as $code => $name)
                        <option value="{{ $code }}" @selected(old('degrees.bachelor.country', $instructor->degree('bachelor')?->country ?: 'KW') === $code)>{{ $name }}</option>
                    @endforeach
                </select></div>
            <div class="col-6 col-md-3"><label class="form-label mb-1">{{ __('app.profile.degree_obtained_on_of', ['level' => __('app.profile.degrees.bachelor')]) }}</label>
                <input type="date" name="degrees[bachelor][obtained_on]" value="{{ old('degrees.bachelor.obtained_on', optional($instructor->degree('bachelor')?->obtained_on)->format('Y-m-d')) }}" class="form-control" required></div>
        </div>

        @foreach (['master', 'phd'] as $level)
            @php($row = $instructor->degree($level))
            @php($held = session()->hasOldInput() ? old('degrees.'.$level.'.held') : ($row ? '1' : null))
            <div class="row g-2 g-md-3 mb-2">
                <div class="col-12">
                    <div class="form-check">
                        <input type="checkbox" class="form-check-input" id="degrees_{{ $level }}_held" name="degrees[{{ $level }}][held]" value="1" @checked($held)>
                        <label class="form-check-label" for="degrees_{{ $level }}_held">{{ __('app.profile.degrees.'.$level) }} — {{ __('app.profile.holds_degree') }}</label>
                    </div>
                </div>
            </div>
            <div class="row g-2 g-md-3 mb-2 mb-md-3 {{ $held ? '' : 'd-none' }}" id="degree_{{ $level }}_wrap">
                <div class="col-12 col-md-6"><label class="form-label mb-1">{{ __('app.profile.degree_title_of', ['level' => __('app.profile.degrees.'.$level)]) }}</label>
                    <input name="degrees[{{ $level }}][title]" value="{{ old('degrees.'.$level.'.title', $row?->title) }}" class="form-control"></div>
                <div class="col-6 col-md-3"><label class="form-label mb-1">{{ __('app.profile.degree_country_of', ['level' => __('app.profile.degrees.'.$level)]) }}</label>
                    <select name="degrees[{{ $level }}][country]" class="form-select">
                        <option value="">{{ __('app.common.choose') }}</option>
                        @foreach (__('app.countries') as $code => $name)
                            <option value="{{ $code }}" @selected(old('degrees.'.$level.'.country', $row?->country) === $code)>{{ $name }}</option>
                        @endforeach
                    </select></div>
                <div class="col-6 col-md-3"><label class="form-label mb-1">{{ __('app.profile.degree_obtained_on_of', ['level' => __('app.profile.degrees.'.$level)]) }}</label>
                    <input type="date" name="degrees[{{ $level }}][obtained_on]" value="{{ old('degrees.'.$level.'.obtained_on', optional($row?->obtained_on)->format('Y-m-d')) }}" class="form-control"></div>
            </div>
        @endforeach
    </div>
</div>

@push('scripts')
<script>
(function () {
    function toggleWrap(level) {
        var cb = document.getElementById('degrees_' + level + '_held');
        var wrap = document.getElementById('degree_' + level + '_wrap');
        if (cb && wrap) wrap.classList.toggle('d-none', !cb.checked);
    }
    function toggleExperience() {
        var experience = document.getElementById('experience-wrap');
        if (!experience) return;
        var master = document.getElementById('degrees_master_held');
        var phd = document.getElementById('degrees_phd_held');
        var anyHeld = (master && master.checked) || (phd && phd.checked);
        experience.classList.toggle('d-none', anyHeld);
    }
    ['master', 'phd'].forEach(function (level) {
        var cb = document.getElementById('degrees_' + level + '_held');
        if (cb) cb.addEventListener('change', function () { toggleWrap(level); toggleExperience(); });
        toggleWrap(level);
    });
    toggleExperience();
})();
</script>
@endpush
