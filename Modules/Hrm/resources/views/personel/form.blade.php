@extends('hrm::layout')

@section('title', $e->exists ? 'Personeli Düzenle' : 'Yeni Personel')

@section('hrm')
    <div class="head"><h1>{{ $e->exists ? $e->fullName().' – Düzenle' : 'Yeni Personel' }}</h1></div>

    @if ($errors->any())
        <div class="alert error">@foreach ($errors->all() as $err)<div>{{ $err }}</div>@endforeach</div>
    @endif

    @php
        $v = fn ($field, $date = false) => old($field, $date ? $e->{$field}?->format('Y-m-d') : $e->{$field});
        $opt = fn ($list, $field) => collect($list)->map(fn ($label, $key) => '<option value="'.e($key).'"'.((string) old($field, $e->{$field}) === (string) $key ? ' selected' : '').'>'.e($label).'</option>')->implode('');
    @endphp

    <form method="POST" enctype="multipart/form-data" action="{{ $e->exists ? route('hrm.personel.update', ['employee' => $e->id]) : route('hrm.personel.store') }}">
        @csrf
        @if ($e->exists) @method('PUT') @endif

        <div class="card">
            <h2>Kişisel Bilgiler</h2>
            <div class="hrm-grid2">
                <label>Ad *<br><input type="text" name="first_name" value="{{ $v('first_name') }}" required maxlength="80" style="width: 100%;"></label>
                <label>Soyad *<br><input type="text" name="last_name" value="{{ $v('last_name') }}" required maxlength="80" style="width: 100%;"></label>
                <label>Doğum tarihi<br><input type="date" name="birth_date" value="{{ $v('birth_date', true) }}" style="width: 100%;"></label>
                <label>Cinsiyet<br><select name="gender" style="width: 100%;"><option value="">—</option>{!! $opt(\Modules\Hrm\Models\HrmEmployee::GENDERS, 'gender') !!}</select></label>
                <label>Uyruk<br><input type="text" name="nationality" value="{{ $v('nationality') }}" maxlength="60" style="width: 100%;"></label>
                <label>Medeni durum<br><select name="marital_status" style="width: 100%;"><option value="">—</option>{!! $opt(\Modules\Hrm\Models\HrmEmployee::MARITAL, 'marital_status') !!}</select></label>
                @if ($canId)
                    <label>Kimlik no<br><input type="text" name="national_id" value="{{ $v('national_id') }}" maxlength="30" autocomplete="off" style="width: 100%;"></label>
                @endif
                @if ($photoEnabled)
                    <label>Fotoğraf (JPG, PNG, WEBP – en çok 2 MB)<br><input type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                        @if ($e->photo_file_id)<br><label class="hrm-check" style="padding: 4px 0;"><input type="checkbox" name="remove_photo" value="1"> <span>Mevcut fotoğrafı kaldır</span></label>@endif
                    </label>
                @endif
            </div>
        </div>

        @if ($canContact)
            <div class="card">
                <h2>İletişim Bilgileri</h2>
                <div class="hrm-grid2">
                    <label>Telefon<br><input type="text" name="phone" value="{{ $v('phone') }}" maxlength="30" style="width: 100%;"></label>
                    <label>E-posta<br><input type="email" name="email" value="{{ $v('email') }}" maxlength="191" style="width: 100%;"></label>
                    <label>Acil durum kişisi<br><input type="text" name="emergency_name" value="{{ $v('emergency_name') }}" maxlength="120" style="width: 100%;"></label>
                    <label>Acil durumda aranacak telefon<br><input type="text" name="emergency_phone" value="{{ $v('emergency_phone') }}" maxlength="30" style="width: 100%;"></label>
                </div>
                <label style="display: block; margin-top: 14px;">Adres<br><input type="text" name="address" value="{{ $v('address') }}" maxlength="500" style="width: 100%;"></label>
            </div>
        @endif

        @if ($canJob)
            <div class="card">
                <h2>İş Bilgileri</h2>
                <div class="hrm-grid2">
                    @if ($manualNumber)
                        <label>Personel numarası *<br><input type="text" name="employee_number" value="{{ $v('employee_number') }}" required maxlength="30" style="width: 100%;"></label>
                    @else
                        <div><span class="muted" style="font-size: 14px;">Personel numarası</span><br><strong>{{ $e->exists ? $e->employee_number : 'Kayıtta otomatik verilir' }}</strong></div>
                    @endif
                    <label>İşe giriş tarihi<br><input type="date" name="hire_date" value="{{ $v('hire_date', true) }}" style="width: 100%;"></label>

                    @if ($orgEnabled)
                        <label>Departman<br>
                            <select name="department_id" style="width: 100%;"><option value="">—</option>
                                @foreach ($departments as $d)<option value="{{ $d->id }}" @selected((string) old('department_id', $e->department_id) === (string) $d->id)>{{ str_repeat('— ', $d->depth) }}{{ $d->name }}</option>@endforeach
                            </select>
                        </label>
                        <label>Pozisyon<br>
                            <select name="position_id" style="width: 100%;"><option value="">—</option>
                                @foreach ($positions as $p)<option value="{{ $p->id }}" @selected((string) old('position_id', $e->position_id) === (string) $p->id)>{{ $p->name }}</option>@endforeach
                            </select>
                        </label>
                        <label>İş unvanı<br>
                            <select name="job_title_id" style="width: 100%;"><option value="">—</option>
                                @foreach ($titles as $t)<option value="{{ $t->id }}" @selected((string) old('job_title_id', $e->job_title_id) === (string) $t->id)>{{ $t->name }}</option>@endforeach
                            </select>
                        </label>
                        @if ($branches->isNotEmpty() || $e->branch_id)
                            <label>Şube / lokasyon<br>
                                <select name="branch_id" style="width: 100%;"><option value="">—</option>
                                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected((string) old('branch_id', $e->branch_id) === (string) $b->id)>{{ $b->name }}</option>@endforeach
                                </select>
                            </label>
                        @endif
                    @endif

                    <label>Yönetici<br>
                        <select name="manager_id" style="width: 100%;"><option value="">—</option>
                            @foreach ($managers as $m)<option value="{{ $m->id }}" @selected((string) old('manager_id', $e->manager_id) === (string) $m->id)>{{ $m->fullName() }} ({{ $m->employee_number }})</option>@endforeach
                        </select>
                    </label>
                    <label>Çalışma türü<br><select name="employment_type" style="width: 100%;"><option value="">—</option>{!! $opt(\Modules\Hrm\Models\HrmEmployee::EMPLOYMENT_TYPES, 'employment_type') !!}</select></label>
                    <label>Deneme süresi bitişi<br><input type="date" name="probation_end_date" value="{{ $v('probation_end_date', true) }}" style="width: 100%;"></label>
                    <label>Sözleşme bitişi<br><input type="date" name="contract_end_date" value="{{ $v('contract_end_date', true) }}" style="width: 100%;"></label>
                </div>
                @if ($canDocUpload || $documents->isNotEmpty())
                    <div style="margin-top: 22px; padding-top: 16px; border-top: 1px solid var(--line);">
                        <h3 style="margin: 0 0 10px; font-size: 16px;">Belgeler</h3>
                        @if ($documents->isNotEmpty())
                            <table style="margin-bottom: 14px;"><tbody>
                                @foreach ($documents as $d)
                                    <tr>
                                        <td><strong>{{ $d->title }}</strong></td>
                                        <td class="muted">{{ $d->category?->name }}</td>
                                        <td style="text-align: right; white-space: nowrap;">
                                            <a href="{{ route('hrm.belge.download', ['id' => $d->id]) }}" class="btn small ghost">İndir</a>
                                            @if ($canDocDelete)
                                                <button type="submit" form="belge-sil-{{ $d->id }}" class="btn small danger" onclick="return confirm('Bu belge silinsin mi?')">Sil</button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody></table>
                        @endif
                        @if ($canDocUpload)
                            <div class="hrm-grid2">
                                <label>Belge adı<br><input type="text" name="doc_name" value="{{ old('doc_name') }}" maxlength="150" style="width: 100%;"></label>
                                <label>Kategori<br><input type="text" name="doc_category" value="{{ old('doc_category') }}" maxlength="100" list="belge-kategorileri" placeholder="Örn. Sözleşme, Diploma" style="width: 100%;"></label>
                            </div>
                            <datalist id="belge-kategorileri">@foreach ($docCategories as $c)<option value="{{ $c }}">@endforeach</datalist>
                            <label style="display: block; margin-top: 14px;">Dosya<br><input type="file" name="doc_file"></label>
                            <p class="muted" style="font-size: 13px; margin: 8px 0 0;">Dosyayı seçip sayfanın altındaki Kaydet’e basınca belge yüklenir.</p>
                        @endif
                    </div>
                @endif
                @if ($e->exists)
                    <label style="display: block; margin-top: 14px;">Değişiklik tarihi (departman, pozisyon, yönetici vb. değişirse geçmişe bu tarihle yazılır)<br>
                        <input type="date" name="effective_date" value="{{ old('effective_date', now()->format('Y-m-d')) }}">
                    </label>
                @endif
            </div>

            <div class="card">
                <h2>Kullanıcı Hesabı</h2>
                <p class="muted" style="margin: 0 0 10px; font-size: 14px;">Personel kaydı ile sisteme giriş hesabı birbirinden bağımsızdır. Hesabı olmayan personel de olur; hesap sonradan bağlanabilir ya da kaldırılabilir. Yeni kullanıcı için önce Kullanıcılar sayfasından davet gönderin ve İK erişimi verin.</p>
                <select name="membership_id">
                    <option value="">Hesap bağlı değil</option>
                    @foreach ($memberships as $ms)
                        <option value="{{ $ms->id }}" @selected((string) old('membership_id', $e->membership_id) === (string) $ms->id)>{{ $ms->user->name }} · {{ $ms->user->email }}</option>
                    @endforeach
                    @if ($e->membership_id && ! $memberships->contains('id', $e->membership_id))
                        <option value="{{ $e->membership_id }}" selected>(Bağlı hesap şu an listelenemiyor; değişirse kaldırılır)</option>
                    @endif
                </select>
            </div>
        @endif

        <button type="submit" class="btn accent">Kaydet</button>
        <a href="{{ $e->exists ? route('hrm.personel.show', ['employee' => $e->id]) : route('hrm.personel.index') }}" class="btn ghost">Vazgeç</a>
    </form>
    @if ($e->exists && ($canDocDelete ?? false))
        @foreach ($documents as $d)
            <form id="belge-sil-{{ $d->id }}" method="POST" action="{{ route('hrm.personel.belge.destroy', ['employee' => $e->id, 'document' => $d->id]) }}" style="display: none;">@csrf @method('DELETE')</form>
        @endforeach
    @endif
@endsection
