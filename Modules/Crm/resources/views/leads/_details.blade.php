<dl class="cr-dl">
    <dt>Durum</dt><dd><span class="cr-pill">{{ $lead->isConverted() ? 'Çevrildi' : ($lead->status?->name ?? '—') }}</span></dd>
    <dt>Şirket adı</dt><dd>{{ $lead->company_name ?: '—' }}</dd>
    <dt>E-posta</dt><dd>{{ $lead->email ?: '—' }}</dd>
    <dt>Telefon</dt><dd>{{ $lead->phone ?: '—' }}</dd>
    <dt>Kaynak</dt><dd>{{ $lead->source?->name ?: '—' }}</dd>
    <dt>İlgilenilen</dt><dd>{{ $lead->interest ?: '—' }}</dd>
    <dt>Son iletişim</dt><dd>{{ $lead->last_contact_on?->format('d.m.Y') ?: '—' }}</dd>
    <dt>Sonraki takip</dt><dd @if ($lead->next_follow_up_on && $lead->next_follow_up_on->isPast() && ! $lead->isConverted()) style="color:var(--danger);font-weight:600;" @endif>{{ $lead->next_follow_up_on?->format('d.m.Y') ?: '—' }}</dd>
    <dt>Sorumlu</dt><dd>{{ $lead->owner?->user?->name ?: '—' }}</dd>
    <dt>Etiketler</dt><dd>@forelse ($lead->labels ?? [] as $l)<span class="cr-pill">{{ $l }}</span>@empty — @endforelse</dd>
    <dt>Notlar</dt><dd style="white-space:pre-line;">{{ $lead->notes ?: '—' }}</dd>
    <dt>Oluşturulma</dt><dd>{{ $lead->created_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</dd>
    @if ($lead->isConverted())
        <dt>Çevrilme</dt><dd>{{ $lead->converted_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</dd>
        <dt>Oluşan kayıtlar</dt>
        <dd>
            @if ($convertedContact)<div>Kişi: <a href="{{ route('crm.contacts.show', $convertedContact->id) }}">{{ $convertedContact->fullName() }}</a></div>@endif
            @if ($convertedCompany)<div>Şirket: <a href="{{ route('crm.companies.show', $convertedCompany->id) }}">{{ $convertedCompany->name }}</a></div>@endif
            @if ($convertedOpportunity)<div>Fırsat: <a href="{{ route('crm.opportunities.show', $convertedOpportunity->id) }}">{{ $convertedOpportunity->name }}</a></div>@endif
            @unless ($convertedContact || $convertedCompany || $convertedOpportunity) — @endunless
        </dd>
    @endif
</dl>

@if ($canEdit && ! $lead->isConverted())
    <details style="margin-top:22px;" @if (session('duplicate') || session('error')) open @endif>
        <summary style="cursor:pointer;font-weight:700;color:var(--primary);">Çevir</summary>
        @if (session('duplicate'))<div class="alert" style="background:#fff1e0;color:#b45309;margin-top:10px;">{{ session('duplicate') }}</div>@endif
        <form method="POST" action="{{ route('crm.leads.convert', $lead->id) }}" class="cr-form">
            @csrf
            <label>Kişi
                <select name="contact_mode">
                    <option value="new" @selected(old('contact_mode', 'new') === 'new')>Yeni kişi oluştur</option>
                    <option value="existing" @selected(old('contact_mode') === 'existing')>Mevcut kişiyi kullan</option>
                    <option value="none" @selected(old('contact_mode') === 'none')>Kişi oluşturma</option>
                </select>
            </label>
            <label>Mevcut kişi (yukarıda "Mevcut" seçildiyse)
                <select name="contact_id"><option value="">Seçin</option>@foreach ($contacts as $c)<option value="{{ $c->id }}" @selected((int) old('contact_id') === $c->id)>{{ $c->fullName() }}{{ $c->email ? ' · '.$c->email : '' }}</option>@endforeach</select>
            </label>
            <label>Şirket
                <select name="company_mode">
                    <option value="new" @selected(old('company_mode', $lead->company_name ? 'new' : 'none') === 'new')>Yeni şirket oluştur</option>
                    <option value="existing" @selected(old('company_mode') === 'existing')>Mevcut şirketi kullan</option>
                    <option value="none" @selected(old('company_mode', $lead->company_name ? 'new' : 'none') === 'none')>Şirket oluşturma</option>
                </select>
            </label>
            <label>Yeni şirket adı<input type="text" name="company_name" value="{{ old('company_name', $lead->company_name) }}" maxlength="200"></label>
            <label>Mevcut şirket (yukarıda "Mevcut" seçildiyse)
                <select name="company_id"><option value="">Seçin</option>@foreach ($companies as $c)<option value="{{ $c->id }}" @selected((int) old('company_id') === $c->id)>{{ $c->name }}</option>@endforeach</select>
            </label>
            <label style="margin-top:16px;"><input type="checkbox" name="create_opportunity" value="1" style="width:auto;" @checked(old('create_opportunity'))> Fırsat da oluştur</label>
            <div class="cr-grid2">
                <label>Fırsat adı<input type="text" name="opp_name" value="{{ old('opp_name') }}" maxlength="200"></label>
                <label>Tutar<input type="text" name="amount" value="{{ old('amount') }}" inputmode="decimal"></label>
                <label>Satış hattı
                    <select name="pipeline_id" id="cvPipe">@foreach ($pipelines as $p)<option value="{{ $p->id }}" @selected((int) old('pipeline_id') === $p->id || (! old('pipeline_id') && $p->is_default))>{{ $p->name }}</option>@endforeach</select>
                </label>
                <label>Aşama
                    <select name="stage_id" id="cvStage">@foreach ($pipelines as $p)@foreach ($p->stages as $s)<option value="{{ $s->id }}" data-pipe="{{ $p->id }}" @selected((int) old('stage_id') === $s->id)>{{ $s->name }}</option>@endforeach @endforeach</select>
                </label>
            </div>
            @if (session('duplicate'))<label><input type="checkbox" name="yine_de" value="1" style="width:auto;"> Yine de yeni kayıt oluştur</label>@endif
            <div class="cr-actions"><button type="submit" class="btn accent">Potansiyeli Çevir</button></div>
        </form>
        <script>
            (function () {
                var pipe = document.getElementById('cvPipe'), stage = document.getElementById('cvStage');
                if (!pipe || !stage) return;
                function sync() {
                    var first = null;
                    Array.prototype.forEach.call(stage.options, function (o) { var ok = o.dataset.pipe === pipe.value; o.hidden = !ok; o.disabled = !ok; if (ok && !first) first = o; });
                    if (stage.selectedOptions[0] && stage.selectedOptions[0].disabled && first) stage.value = first.value;
                }
                pipe.addEventListener('change', sync); sync();
            })();
        </script>
    </details>
@endif

@if ($canEdit)
    <div class="cr-actions">
        <a class="btn accent" href="{{ route('crm.leads.edit', $lead->id) }}">Düzenle</a>
        <form method="POST" action="{{ route('crm.leads.archive', $lead->id) }}">@csrf<button class="btn" type="submit">{{ $lead->archived_at ? 'Geri Al' : 'Arşivle' }}</button></form>
        @if ($isAdmin)
            <form method="POST" action="{{ route('crm.leads.destroy', $lead->id) }}" onsubmit="return confirm('Potansiyel kalıcı olarak silinsin mi?')">@csrf @method('DELETE')<button class="btn" type="submit" style="color:var(--danger);">Sil</button></form>
        @endif
    </div>
@endif
@include('crm::partials.timeline', ['relType' => 'lead', 'rel' => $lead])
