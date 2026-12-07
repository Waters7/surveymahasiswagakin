<?php

namespace App\Http\Controllers;

use App\Enums\Semester;
use App\Exports\SurveyExport;
use App\Models\ImportBatch;
use App\Models\ScholarshipDecree;
use App\Models\ScholarshipRecipient;
use App\Services\Audit;
use App\Services\ImportService;
use App\Services\ScholarshipService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ScholarshipController extends Controller
{
    /**
     * Daftar SK penetapan penerima beasiswa, terbaru di atas.
     */
    public function index(): View
    {
        return view('scholarships', [
            'decrees' => ScholarshipDecree::withCount('recipients')->withSum('recipients', 'amount')
                ->orderByDesc('academic_year')->orderByDesc('semester')->orderByDesc('decree_date')->get(),
            'scholarships' => ScholarshipDecree::distinct()->orderBy('scholarship')->pluck('scholarship')->push('GAKIN')->unique()->values(),
        ]);
    }

    public function store(Request $r, ScholarshipService $service): RedirectResponse
    {
        $data = $r->validate([
            'scholarship' => 'required|string|max:60',
            'decree_number' => 'required|string|max:120|unique:scholarship_decrees,decree_number',
            'decree_date' => 'required|date_format:Y-m-d',
            'academic_year' => ['required', 'regex:/^\d{4}\/\d{4}$/', function (string $attribute, string $value, \Closure $fail): void {
                [$start, $end] = array_map('intval', explode('/', $value));
                if ($end !== $start + 1) {
                    $fail('Tahun akademik ditulis berurutan, misalnya 2026/2027.');
                }
            }],
            'semester' => ['required', Rule::enum(Semester::class)],
            'title' => 'nullable|string|max:2000',
            'amount_per_student' => 'nullable|integer|min:0|max:999999999999',
        ], [], ['decree_number' => 'nomor SK', 'decree_date' => 'tanggal SK', 'academic_year' => 'tahun akademik', 'amount_per_student' => 'nominal per mahasiswa']);
        $data['scholarship'] = Str::upper(trim($data['scholarship']));
        $decree = $service->createDecree($data, $r->user());

        return redirect()->route('scholarships.show', $decree)->with('status', 'SK '.$decree->decree_number.' dicatat. Unggah lampiran penerimanya di bagian Impor penerima.');
    }

    /**
     * Penerima pada satu SK dengan ringkasan dana, rincian prodi, dan status survey mahasiswa.
     */
    public function show(Request $r, ScholarshipDecree $decree): View
    {
        $filters = $r->validate([
            'q' => 'nullable|string|max:100',
            'program' => 'nullable|integer',
            'notes' => 'nullable|string|max:255',
            'survey' => ['nullable', Rule::in(array_keys(ScholarshipRecipient::SURVEY_LABELS))],
        ]);
        $recipients = $this->recipients($decree);
        $filtered = $recipients
            ->when($filters['q'] ?? null, fn (Collection $all, string $q): Collection => $all->filter(fn (ScholarshipRecipient $recipient): bool => Str::contains(Str::lower($recipient->student->name.' '.$recipient->student->nim), Str::lower($q))))
            ->when($filters['program'] ?? null, fn (Collection $all, int $program): Collection => $all->where('student.study_program_id', $program))
            ->when($filters['notes'] ?? null, fn (Collection $all, string $notes): Collection => $all->where('notes', $notes));
        $rows = $filtered->when($filters['survey'] ?? null, fn (Collection $all, string $survey): Collection => $all->filter(fn (ScholarshipRecipient $recipient): bool => $recipient->surveyResult() === $survey))->values();
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('scholarship', [
            'decree' => $decree,
            'recipients' => new LengthAwarePaginator($rows->forPage($page, 50)->values(), $rows->count(), 50, $page, ['path' => $r->url(), 'query' => $r->query()]),
            'filters' => $filters,
            'total' => ['count' => $recipients->count(), 'amount' => $recipients->sum('amount'), 'surveyed' => $recipients->filter(fn (ScholarshipRecipient $recipient): bool => ! in_array($recipient->surveyResult(), ['belum_disurvey', 'belum_selesai'], true))->count()],
            'surveyCounts' => collect(ScholarshipRecipient::SURVEY_LABELS)->map(fn (string $label, string $key): int => $filtered->filter(fn (ScholarshipRecipient $recipient): bool => $recipient->surveyResult() === $key)->count()),
            'filteredCount' => $filtered->count(),
            'programs' => $recipients->groupBy('student.study_program_id')
                ->map(fn (Collection $group): array => ['id' => $group->first()->student->study_program_id, 'name' => $group->first()->student->program?->name ?? 'Tanpa prodi', 'count' => $group->count(), 'amount' => $group->sum('amount')])
                ->sortBy('name')->values(),
            'notes' => $recipients->pluck('notes')->filter()->unique()->sort()->values(),
        ]);
    }

    public function excel(ScholarshipDecree $decree): BinaryFileResponse
    {
        $recipients = $this->recipients($decree);
        abort_if($recipients->isEmpty(), 422, 'Belum ada penerima pada SK ini.');
        $rows = $recipients->values()->map(fn (ScholarshipRecipient $recipient, int $index): array => [
            $recipient->sequence ?? $index + 1, $recipient->student->name, $recipient->student->nim, $recipient->student->program?->name, $recipient->amount, $recipient->notes, ScholarshipRecipient::SURVEY_LABELS[$recipient->surveyResult()],
        ])->all();
        Audit::record('scholarship.exported', $decree, [], ['count' => count($rows)]);
        $filename = Str::slug('penerima '.$decree->scholarship.' '.$decree->semester->value.' '.str_replace('/', '-', $decree->academic_year)).'.xlsx';

        return Excel::download(new SurveyExport($rows, ['No', 'Nama', 'NIM', 'Program studi', 'Nominal (Rp)', 'Keterangan', 'Status survey GAKIN']), $filename, null, ['Cache-Control' => 'private, no-store']);
    }

    public function upload(Request $r, ScholarshipDecree $decree, ScholarshipService $service): RedirectResponse
    {
        $r->validate(['file' => 'required|file|mimes:xlsx,xls,csv,txt|max:20480']);
        $batch = $service->preview($r->file('file')->getRealPath(), $r->file('file')->getClientOriginalName(), $decree, $r->user());

        return redirect()->route('scholarships.import.show', [$decree, $batch]);
    }

    public function importShow(ScholarshipDecree $decree, ImportBatch $batch, ScholarshipService $service): View
    {
        abort_unless($batch->type === 'scholarship' && $batch->scholarship_decree_id === $decree->id, 404);

        return view('scholarship-import', ['decree' => $decree, 'batch' => $batch, 'statuses' => $service->statuses($batch->rows, $decree)]);
    }

    public function importConfirm(Request $r, ScholarshipDecree $decree, ImportBatch $batch, ImportService $service): RedirectResponse
    {
        abort_unless($batch->type === 'scholarship' && $batch->scholarship_decree_id === $decree->id, 404);
        $r->validate(['confirm' => 'accepted']);
        $added = $service->confirm($batch);
        $skipped = count($batch->rows) - $added;

        return redirect()->route('scholarships.show', $decree)->with('status', "$added penerima ditambahkan ke SK ini.".($skipped ? " $skipped sudah tercatat sehingga dilewati." : ''));
    }

    public function destroyRecipient(ScholarshipDecree $decree, ScholarshipRecipient $recipient, ScholarshipService $service): RedirectResponse
    {
        $name = $recipient->student->name;
        $service->remove($recipient);

        return back()->with('status', $name.' dihapus dari daftar penerima SK ini.');
    }

    /**
     * Semua penerima SK berurutan sesuai nomor pada lampiran, beserta penugasan survey mahasiswanya.
     *
     * @return Collection<int, ScholarshipRecipient>
     */
    private function recipients(ScholarshipDecree $decree): Collection
    {
        return $decree->recipients()->with(['student.program', 'student.assignments.survey'])
            ->orderByRaw('sequence is null')->orderBy('sequence')->orderBy('id')->get();
    }
}
