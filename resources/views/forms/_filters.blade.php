<form method="GET" class="card card-pad !py-3 flex flex-wrap items-end gap-2.5">
    <label class="block"><span class="label">Dari</span><input type="date" name="from" value="{{ $from }}" class="input"></label>
    <label class="block"><span class="label">Sampai</span><input type="date" name="to" value="{{ $to }}" class="input"></label>
    <label class="block"><span class="label">Shift</span>
        <select name="shift" class="input">
            <option value="">Semua</option>
            @foreach (array_keys(config('production.karu_shifts')) as $s)<option value="{{ $s }}" @selected(request('shift') == $s)>Shift {{ $s }}</option>@endforeach
        </select>
    </label>
    <label class="block"><span class="label">Area</span>
        <select name="area_id" class="input">
            <option value="">Semua</option>
            @foreach ($areas as $a)<option value="{{ $a->id }}" @selected(request('area_id') == $a->id)>{{ $a->name }}</option>@endforeach
            @isset($machines)<option value="{{ \App\Http\Controllers\ProductionFormController::NO_AREA }}" @selected(request('area_id') === \App\Http\Controllers\ProductionFormController::NO_AREA)>Form semua area</option>@endisset
        </select>
    </label>
    @isset($machines)
        {{-- Form Rekapan: filter mesin & warna DT --}}
        <label class="block"><span class="label">Mesin</span>
            <select name="machine_id" class="input">
                <option value="">Semua</option>
                @foreach ($machines as $m)<option value="{{ $m->id }}" @selected(request('machine_id') == $m->id)>{{ $m->code }}</option>@endforeach
            </select>
        </label>
        <label class="block"><span class="label">DT</span>
            <select name="dt" class="input">
                <option value="">Semua</option>
                @php $lv = config('production.dt_levels'); @endphp
                @foreach (['good' => 'Hijau (0–'.$lv['good_max'].' mnt)', 'warn' => 'Kuning ('.($lv['good_max'] + 1).'–'.($lv['crit_min'] - 1).' mnt)', 'crit' => 'Merah (≥ '.$lv['crit_min'].' mnt)'] as $k => $l)
                    <option value="{{ $k }}" @selected(request('dt') === $k)>{{ $l }}</option>
                @endforeach
            </select>
        </label>
    @endisset
    @if (auth()->user()->role !== 'karu')
        <label class="block"><span class="label">Karu</span>
            <select name="user_id" class="input">
                <option value="">Semua</option>
                @foreach ($karus as $k)<option value="{{ $k->id }}" @selected(request('user_id') == $k->id)>{{ $k->name }}</option>@endforeach
            </select>
        </label>
    @endif
    <button class="btn">Terapkan</button>
    @if (request()->hasAny(['from', 'to', 'shift', 'area_id', 'user_id', 'machine_id', 'dt']))
        <a href="{{ url()->current() }}" class="btn">Reset</a>
    @endif
</form>
