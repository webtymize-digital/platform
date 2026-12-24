@extends('hrm::layout')

@section('title', $posting ? 'İlanı düzenle' : 'İlan oluştur')

@section('hrm')
    <div class="head"><h1>{{ $posting ? 'İlanı düzenle' : 'İlan oluştur' }}</h1></div>
    @include('hrm::ise_alim.tabs')

    <div class="card" style="max-width: 760px;">
        <form method="POST" action="{{ $posting ? route('hrm.ise_alim.postings.update', ['id' => $posting->id]) : route('hrm.ise_alim.postings.store') }}">
            @csrf
            @if ($posting) @method('PUT') @endif
            @php($v = fn ($k, $d = null) => old($k, $posting?->{$k} ?? $d))
            <label style="display: block; margin-bottom: 12px;">İlan başlığı<br><input type="text" name="title" value="{{ $v('title') }}" required maxlength="150" style="width: 100%;"></label>
            <div style="display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 12px;">
                <label>Departman<br><select name="department_id"><option value="">—</option>@foreach ($departments as $d)<option value="{{ $d->id }}" @selected((int) $v('department_id') === $d->id)>{{ $d->name }}</option>@endforeach</select></label>
                <label>Pozisyon<br><select name="position_id"><option value="">—</option>@foreach ($positions as $p)<option value="{{ $p->id }}" @selected((int) $v('position_id') === $p->id)>{{ $p->name }}</option>@endforeach</select></label>
                <label>Çalışma şekli<br><select name="employment_type"><option value="">—</option>@foreach ($types as $k => $l)<option value="{{ $k }}" @selected($v('employment_type') === $k)>{{ $l }}</option>@endforeach</select></label>
                <label>Çalışma yeri<br><input type="text" name="location" value="{{ $v('location') }}" maxlength="150"></label>
                <label>Açık pozisyon<br><input type="number" name="openings" value="{{ $v('openings', 1) }}" min="1" max="999" style="width: 90px;"></label>
            </div>
            <div style="display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 12px;">
                <label>İlan tarihi<br><input type="date" name="posted_at" value="{{ old('posted_at', $posting?->posted_at?->toDateString()) }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <label>Son başvuru<br><input type="date" name="deadline" value="{{ old('deadline', $posting?->deadline?->toDateString()) }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <label>Durum<br><select name="status">@foreach (\Modules\Hrm\Models\HrmJobPosting::STATUS_LABELS as $k => $l)<option value="{{ $k }}" @selected($v('status', 'draft') === $k)>{{ $l }}</option>@endforeach</select></label>
            </div>
            <label style="display: block; margin-bottom: 12px;">İş tanımı<br><textarea name="description" rows="6" maxlength="10000" style="width: 100%;">{{ $v('description') }}</textarea></label>
            <label style="display: block; margin-bottom: 14px;">Aranan nitelikler<br><textarea name="requirements" rows="5" maxlength="10000" style="width: 100%;">{{ $v('requirements') }}</textarea></label>
            <button type="submit" class="btn accent">Kaydet</button>
            <a href="{{ route('hrm.ise_alim.postings.index') }}" class="btn ghost">Vazgeç</a>
        </form>
    </div>
@endsection
