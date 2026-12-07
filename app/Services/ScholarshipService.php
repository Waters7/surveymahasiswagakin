<?php

namespace App\Services;

use App\Models\ImportBatch;
use App\Models\ScholarshipDecree;
use App\Models\ScholarshipRecipient;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Pencatatan SK penerima beasiswa dan impor daftar penerimanya dari lampiran SK.
 */
class ScholarshipService
{
    /**
     * @param  array{scholarship: string, decree_number: string, decree_date: string, academic_year: string, semester: string, title?: ?string, amount_per_student?: ?int}  $data
     */
    public function createDecree(array $data, User $user): ScholarshipDecree
    {
        $decree = ScholarshipDecree::create($data + ['created_by' => $user->id]);
        Audit::record('scholarship.decree_created', $decree, [], $decree->only(['scholarship', 'decree_number', 'decree_date', 'academic_year', 'semester']));

        return $decree;
    }

    /**
     * Membaca berkas lampiran menjadi batch pratinjau yang terikat ke SK; data baru disimpan setelah dikonfirmasi.
     */
    public function preview(string $path, string $filename, ScholarshipDecree $decree, User $user): ImportBatch
    {
        return DB::transaction(function () use ($path, $filename, $decree, $user): ImportBatch {
            $batch = app(ImportService::class)->preview($path, 'scholarship', $filename);
            $batch->update(['scholarship_decree_id' => $decree->id, 'user_id' => $user->id]);

            return $batch;
        });
    }

    /**
     * Keterangan tiap baris terhadap data yang sudah ada, untuk ditinjau sebelum konfirmasi.
     *
     * @param  list<array{nim: string, amount?: ?string}>  $rows
     * @return array<int, string>
     */
    public function statuses(array $rows, ScholarshipDecree $decree): array
    {
        $usualLength = collect($rows)->countBy(fn (array $row): int => strlen($row['nim']))->sortDesc()->keys()->first();
        $students = Student::withTrashed()->whereIn('nim', array_column($rows, 'nim'))->pluck('id', 'nim');
        $recorded = $decree->recipients()->whereIn('student_id', $students->values())->pluck('student_id')->flip();

        return collect($rows)->map(function (array $row) use ($students, $recorded, $usualLength): string {
            $studentId = $students->get($row['nim']);
            $status = match (true) {
                $studentId === null => 'Mahasiswa baru',
                $recorded->has($studentId) => 'Sudah tercatat di SK ini · dilewati',
                default => 'Sudah terdaftar',
            };
            if (strlen($row['nim']) !== $usualLength) {
                $status .= ' · NIM '.strlen($row['nim']).' digit, periksa kembali';
            }

            return $status.(blank($row['amount'] ?? null) ? ' · nominal kosong, memakai nominal SK' : '');
        })->all();
    }

    /**
     * Mencatat penerima pada SK; mahasiswa baru dibuat dari NIM, yang sudah tercatat di SK ini dilewati.
     *
     * @param  list<array{sequence?: ?string, name: string, nim: string, program: string, amount?: ?string, notes?: ?string}>  $rows
     * @return array{added: int, skipped: int}
     */
    public function import(array $rows, ScholarshipDecree $decree): array
    {
        $added = 0;
        $skipped = 0;
        foreach ($rows as $row) {
            $amount = ImportService::amount($row['amount'] ?? null) ?? $decree->amount_per_student;
            abort_if($amount === null, 422, 'Nominal penerima '.$row['name'].' kosong dan SK belum memiliki nominal per mahasiswa.');
            $student = Student::findOrCreateByNim($row['nim'], $row['name'], $row['program']);
            $recipient = ScholarshipRecipient::firstOrNew(['scholarship_decree_id' => $decree->id, 'student_id' => $student->id]);
            if ($recipient->exists) {
                $skipped++;

                continue;
            }
            $sequence = trim((string) ($row['sequence'] ?? ''));
            $recipient->fill([
                'sequence' => ctype_digit($sequence) ? (int) $sequence : null,
                'amount' => $amount,
                'notes' => filled($row['notes'] ?? null) ? trim(preg_replace('/\s+/', ' ', $row['notes'])) : null,
            ])->save();
            $added++;
        }

        return ['added' => $added, 'skipped' => $skipped];
    }

    public function remove(ScholarshipRecipient $recipient): void
    {
        $recipient->delete();
        Audit::record('scholarship.recipient_removed', $recipient->decree, $recipient->only(['student_id', 'sequence', 'amount', 'notes']));
    }
}
