@extends('layouts.app')
@section('title', 'Penerima beasiswa')
@section('content')
@php($rupiah = fn (?int $value): string => 'Rp'.number_format($value ?? 0, 0, ',', '.'))
<div class="page-heading" style="flex-wrap:wrap">
    <div><h1>Penerima beasiswa</h1><p>Penerima dicatat per SK penetapan, sesuai jenis beasiswa, semester, dan tahun akademik pada surat.</p></div>
</div>
<section class="card">
    <div class="card-header"><div><h2>SK penetapan</h2><p>{{$decrees->count()}} SK · {{number_format($decrees->sum('recipients_count'), 0, ',', '.')}} penerima tercatat</p></div></div>
    <div class="table-wrap"><table class="user-table scholarship-table"><thead><tr><th>Beasiswa & periode</th><th>Nomor SK</th><th>Penerima</th><th>Total dana</th><th><span class="sr-only">Aksi</span></th></tr></thead><tbody>
    @forelse($decrees as $decree)
        <tr>
            <td><strong>Beasiswa {{$decree->scholarship}}</strong><small>{{$decree->periodLabel()}}</small></td>
            <td data-label="Nomor SK">{{$decree->decree_number}}<small>{{$decree->dateLabel()}}</small></td>
            <td data-label="Penerima" class="number">{{number_format($decree->recipients_count, 0, ',', '.')}}</td>
            <td data-label="Total dana" class="number">{{$rupiah((int) $decree->recipients_sum_amount)}}</td>
            <td><div class="row-actions"><a class="btn" href="{{route('scholarships.show', $decree)}}">Lihat penerima<x-icon name="arrow-right" size="14"/></a></div></td>
        </tr>
    @empty
        <tr><td colspan="5" class="empty">Belum ada SK penerima beasiswa yang dicatat.</td></tr>
    @endforelse
    </tbody></table></div>
</section>
@can('scholarships.manage')
<section class="card card-body scholarship-form">
    <h2>Catat SK baru</h2>
    <p class="muted">Setelah SK dicatat, unggah lampiran daftar penerimanya pada halaman SK tersebut.</p>
    <form method="post" action="{{route('scholarships.store')}}">@csrf
        <div class="form-grid">
            <div class="field"><label for="decree-scholarship">Jenis beasiswa</label><input id="decree-scholarship" name="scholarship" value="{{old('scholarship', 'GAKIN')}}" list="scholarship-types" maxlength="60" required><datalist id="scholarship-types">@foreach($scholarships as $scholarship)<option value="{{$scholarship}}">@endforeach</datalist></div>
            <div class="field"><label for="decree-number">Nomor SK</label><input id="decree-number" name="decree_number" value="{{old('decree_number')}}" maxlength="120" placeholder="KH.03.02/F.XXX/…/2026" required></div>
            <div class="field"><label for="decree-date">Tanggal SK</label><input id="decree-date" type="date" name="decree_date" value="{{old('decree_date')}}" required></div>
            <div class="field"><label for="decree-semester">Semester</label><select id="decree-semester" name="semester">@foreach(\App\Enums\Semester::cases() as $semester)<option value="{{$semester->value}}" @selected(old('semester') === $semester->value)>{{$semester->label()}}</option>@endforeach</select></div>
            <div class="field"><label for="decree-year">Tahun akademik</label><input id="decree-year" name="academic_year" value="{{old('academic_year')}}" placeholder="2026/2027" pattern="\d{4}/\d{4}" required></div>
            <div class="field"><label for="decree-amount">Nominal per mahasiswa (Rp, opsional)</label><input id="decree-amount" type="number" name="amount_per_student" value="{{old('amount_per_student')}}" min="0" step="1" placeholder="2000000"><small class="muted">Dipakai bila kolom nominal pada lampiran kosong.</small></div>
        </div>
        <div class="field"><label for="decree-title">Perihal SK (opsional)</label><textarea id="decree-title" name="title" maxlength="2000" placeholder="Penetapan nama-nama mahasiswa kategori tidak mampu yang menerima beasiswa …">{{old('title')}}</textarea></div>
        <button class="btn primary"><x-icon name="plus" size="16"/>Simpan SK</button>
    </form>
</section>
@endcan
@endsection
