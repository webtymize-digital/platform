@php $tagOn = request('etiket') !== null && request('etiket') !== ''; @endphp
@unless ($noTag ?? false)<input type="text" name="etiket" value="{{ request('etiket') }}" placeholder="Etiket" style="width:110px;">@endunless
<select name="tarih"><option value="kayit" @selected(request('tarih') !== 'guncelleme')>Kayıt tarihi</option><option value="guncelleme" @selected(request('tarih') === 'guncelleme')>Son güncelleme</option></select>
<input type="date" name="bas" value="{{ request('bas') }}" title="Başlangıç"> <input type="date" name="son" value="{{ request('son') }}" title="Bitiş">
