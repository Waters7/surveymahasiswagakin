@extends('layouts.app')
@section('title', 'Preview penerima beasiswa')
@section('content')
@php
    $amountOf = fn (array $row): int => \App\Services\ImportService::amount($row['amount'] ?? null) ?? (int) $decree->amount_per_student;
    $newStudents = collect($statuses)->filter(fn (string $status): bool => str_starts_with($status, 'Mahasiswa baru'))->count();
    $skipped = collect($statuses)->filter(fn (string $status): bool => str_contains($status, 'dilewati'))->count();
    $checkNim = collect($statuses)->filter(fn (string $status): bool => str_contains($status, 'periksa kembali'))->count();
@endphp
<div class="page-heading" style="flex-wrap:wrap">
    <div><h1>Periksa penerima sebelum disimpan</h1><p>{{$batch->filename}} · {{count($batch->rows)}} baris · Beasiswa {{$decree->scholarship}} {{$decree->periodLabel()}} · SK {{$decree->decree_number}}</p></div>
    <a class="btn" href="{{route('scholarships.show', $decree)}}"><x-icon name="arrow-left" size="16"/>Kembali ke SK</a>
</div>
@if(count($batch->errors))<div class="alert warning">Ada {{count($batch->errors)}} baris bermasalah. Perbaiki berkas sumber lalu unggah ulang.</div>@endif
<div class="result-kpis scholarship-kpis">
    @foreach([
        ['Baris terbaca', count($batch->rows), 'Total dana Rp'.number_format(collect($batch->rows)->sum($amountOf), 0, ',', '.')],
        ['Mahasiswa baru', $newStudents, 'Dibuat dari NIM, nama, dan prodi'],
        ['Sudah tercatat di SK', $skipped, 'Dilewati saat disimpan'],
        ['NIM perlu dicek', $checkNim, 'Panjang NIM berbeda dari umumnya'],
    ] as [$label, $value, $note])
        <div class="card kpi result-kpi"><span class="kpi-top">{{$label}}</span><strong class="kpi-number">{{$value}}</strong><span class="kpi-note">{{$note}}</span></div>
    @endforeach
</div>
<form method="post" action="{{route('scholarships.import.confirm', [$decree, $batch])}}">@csrf
<section class="card"><div class="table-wrap"><table class="scholarship-table"><thead><tr><th>No</th><th>Nama</th><th>NIM</th><th>Prodi</th><th>Nominal</th><th>Keterangan</th><th>Validasi</th></tr></thead><tbody>
@foreach($batch->rows as $i => $row)
    <tr>
        <td class="number">{{$row['sequence'] ?: $row['source_row']}}</td>
        <td><strong>{{$row['name']}}</strong></td>
        <td>{{$row['nim']}}</td>
        <td>{{$row['program']}}</td>
        <td class="number">Rp{{number_format($amountOf($row), 0, ',', '.')}}</td>
        <td>{{$row['notes'] ?: '—'}}</td>
        <td>@if(isset($batch->errors[$i]))<span class="text-warning">{{implode(' ', $batch->errors[$i])}}</span>@else<span style="color:#2b8b69">Valid</span>@endif<small>{{$statuses[$i]}}</small></td>
    </tr>
@endforeach
</tbody></table></div></section>
@if($batch->status === 'preview')
    <div class="sticky-actions"><label class="check-line"><input type="checkbox" name="confirm" value="1" required>Saya telah mencocokkan daftar ini dengan lampiran SK.</label><button class="btn primary" @disabled(count($batch->errors) > 0)>Simpan penerima</button></div>
@else
    <div class="hint">Batch ini sudah disimpan.</div>
@endif
</form>
@endsection
