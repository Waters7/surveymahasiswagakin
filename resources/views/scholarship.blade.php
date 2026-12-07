@extends('layouts.app')
@section('title', 'Penerima beasiswa')
@section('content')
@php
    $rupiah = fn (?int $value): string => 'Rp'.number_format($value ?? 0, 0, ',', '.');
    $surveyClass = ['direkomendasikan' => 'success', 'tidak_direkomendasikan' => 'warning', 'perlu_tinjauan' => 'warning'];
    $withoutSurvey = \Illuminate\Support\Arr::except($filters, 'survey');
    $canManage = auth()->user()->can('scholarships.manage');
@endphp
<div class="page-heading" style="flex-wrap:wrap">
    <div><h1>Penerima Beasiswa {{$decree->scholarship}}</h1><p>{{$decree->periodLabel()}} · SK {{$decree->decree_number}} · {{$decree->dateLabel()}}</p></div>
    <div class="heading-actions">
        @if($total['count'])<a class="btn" href="{{route('scholarships.excel', $decree)}}"><x-icon name="download" size="16"/>Unduh Excel</a>@endif
        <a class="btn" href="{{route('scholarships.index')}}"><x-icon name="arrow-left" size="16"/>Semua SK</a>
    </div>
</div>
@if($decree->title)<p class="hint">{{$decree->title}}</p>@endif
<div class="result-kpis scholarship-kpis">
    @foreach([
        ['Penerima', number_format($total['count'], 0, ',', '.'), 'Mahasiswa pada lampiran SK'],
        ['Total dana', $rupiah($total['amount']), $decree->amount_per_student ? $rupiah($decree->amount_per_student).' per mahasiswa' : 'Jumlah nominal seluruh penerima'],
        ['Program studi', $programs->count(), 'Prodi asal penerima'],
        ['Sudah disurvey', number_format($total['surveyed'], 0, ',', '.'), ($total['count'] ? round($total['surveyed'] * 100 / $total['count']) : 0).'% penerima sudah mengirim hasil survey GAKIN'],
    ] as [$label, $value, $note])
        <div class="card kpi result-kpi"><span class="kpi-top">{{$label}}</span><strong class="kpi-number">{{$value}}</strong><span class="kpi-note">{{$note}}</span></div>
    @endforeach
</div>
@if($total['count'])
<nav class="user-summary result-summary" aria-label="Status survey penerima">
    <a class="card user-stat {{empty($filters['survey']) ? 'active' : ''}}" href="{{route('scholarships.show', [$decree] + $withoutSurvey)}}" @if(empty($filters['survey'])) aria-current="true" @endif><span>Semua status survey</span><strong>{{$filteredCount}}</strong></a>
    @foreach(\App\Models\ScholarshipRecipient::SURVEY_LABELS as $key => $label)
        @continue(! $surveyCounts[$key] && ($filters['survey'] ?? '') !== $key)
        <a class="card user-stat {{($filters['survey'] ?? '') === $key ? 'active' : ''}}" href="{{route('scholarships.show', [$decree, 'survey' => $key] + $withoutSurvey)}}" @if(($filters['survey'] ?? '') === $key) aria-current="true" @endif><span>{{$label}}</span><strong>{{$surveyCounts[$key]}}</strong></a>
    @endforeach
</nav>
<form class="filter-bar" method="get" action="{{route('scholarships.show', $decree)}}">
    @if(! empty($filters['survey']))<input type="hidden" name="survey" value="{{$filters['survey']}}">@endif
    <div class="field"><label for="recipient-search">Cari penerima</label><input id="recipient-search" name="q" value="{{$filters['q'] ?? ''}}" placeholder="Nama atau NIM"></div>
    <div class="field"><label for="recipient-program">Prodi</label><select id="recipient-program" name="program"><option value="">Semua prodi</option>@foreach($programs as $program)<option value="{{$program['id']}}" @selected((string) ($filters['program'] ?? '') === (string) $program['id'])>{{$program['name']}}</option>@endforeach</select></div>
    <div class="field"><label for="recipient-notes">Keterangan</label><select id="recipient-notes" name="notes"><option value="">Semua keterangan</option>@foreach($notes as $note)<option @selected(($filters['notes'] ?? '') === $note)>{{$note}}</option>@endforeach</select></div>
    <button class="btn primary">Terapkan</button><a class="btn" href="{{route('scholarships.show', $decree)}}">Reset</a>
</form>
@endif
<section class="card">
    <div class="card-header"><div><h2>Daftar penerima</h2><p>{{$recipients->total()}} penerima sesuai filter · urut sesuai nomor pada lampiran SK</p></div></div>
    <div class="table-wrap"><table class="user-table scholarship-table"><thead><tr><th>No</th><th>Mahasiswa</th><th>Prodi</th><th>Keterangan</th><th>Nominal</th><th>Survey GAKIN</th>@if($canManage)<th><span class="sr-only">Aksi</span></th>@endif</tr></thead><tbody>
    @forelse($recipients as $recipient)
        @php($result = $recipient->surveyResult())
        <tr>
            <td class="number">{{$recipient->sequence ?? '—'}}</td>
            <td><strong>{{$recipient->student->name}}</strong><small>{{$recipient->student->nim}}</small></td>
            <td data-label="Prodi">{{$recipient->student->program?->name ?? '—'}}</td>
            <td data-label="Keterangan">{{$recipient->notes ?? '—'}}</td>
            <td data-label="Nominal" class="number">{{$rupiah($recipient->amount)}}</td>
            <td data-label="Survey GAKIN"><span class="badge {{$surveyClass[$result] ?? ''}}">{{\App\Models\ScholarshipRecipient::SURVEY_LABELS[$result]}}</span></td>
            @if($canManage)<td><div class="row-actions"><form method="post" action="{{route('scholarships.recipients.destroy', [$decree, $recipient])}}" onsubmit="return confirm(@js('Hapus '.$recipient->student->name.' dari daftar penerima SK ini?'))">@csrf @method('delete')<button class="btn danger" aria-label="Hapus {{$recipient->student->name}} dari daftar penerima"><x-icon name="trash-2" size="15"/></button></form></div></td>@endif
        </tr>
    @empty
        <tr><td colspan="{{$canManage ? 7 : 6}}" class="empty">@if($total['count'])Tidak ada penerima pada filter ini.@else Belum ada penerima pada SK ini.@if($canManage) Unggah lampiran penerimanya di bawah.@endif @endif</td></tr>
    @endforelse
    </tbody></table></div>
    <div class="pagination">{{$recipients->links()}}</div>
</section>
<div class="grid-two scholarship-bottom">
    <section class="card">
        <div class="card-header"><div><h2>Per program studi</h2><p>Jumlah penerima dan dana per prodi pada SK ini.</p></div></div>
        <div class="table-wrap"><table class="result-breakdown"><thead><tr><th>Prodi</th><th>Penerima</th><th>Total dana</th></tr></thead><tbody>
        @forelse($programs as $program)
            <tr><td><strong>{{$program['name']}}</strong></td><td>{{$program['count']}}</td><td>{{$rupiah($program['amount'])}}</td></tr>
        @empty
            <tr><td colspan="3" class="empty">Belum ada penerima.</td></tr>
        @endforelse
        </tbody></table></div>
    </section>
    @if($canManage)
    <section class="card card-body">
        <h2>Impor penerima</h2>
        <p class="muted">Unggah lampiran SK dalam Excel atau CSV dengan kolom <strong>NO, NAMA, NIM, PROGRAM STUDI, NOMINAL, KETERANGAN</strong>. Baris judul dilewati otomatis. Data ditampilkan untuk diperiksa sebelum disimpan; mahasiswa yang sudah tercatat di SK ini dilewati.</p>
        <form method="post" action="{{route('scholarships.import', $decree)}}" enctype="multipart/form-data">@csrf
            <div class="field"><label for="recipient-file">File .xlsx, .xls, atau .csv (maks. 20 MB)</label><input id="recipient-file" type="file" name="file" accept=".xlsx,.xls,.csv" required></div>
            <button class="btn primary"><x-icon name="file-search" size="16"/>Baca & tampilkan preview</button>
        </form>
    </section>
    @endif
</div>
@endsection
