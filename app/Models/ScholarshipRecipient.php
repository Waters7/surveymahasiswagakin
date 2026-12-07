<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScholarshipRecipient extends Record
{
    /** @var array<string, string> Hasil survey GAKIN mahasiswa penerima, mengikuti kategori hasil penugasan. */
    public const SURVEY_LABELS = [
        'direkomendasikan' => 'Direkomendasikan',
        'perlu_tinjauan' => 'Perlu tinjauan',
        'tidak_direkomendasikan' => 'Tidak direkomendasikan',
        'dalam_verifikasi' => 'Dalam verifikasi',
        'belum_selesai' => 'Ditugaskan, belum selesai',
        'belum_disurvey' => 'Belum ditugaskan survey',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'sequence' => 'integer'];
    }

    public function decree(): BelongsTo
    {
        return $this->belongsTo(ScholarshipDecree::class, 'scholarship_decree_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * Hasil survey dari penugasan terbaru mahasiswa; muat student.assignments.survey sekaligus untuk daftar.
     */
    public function surveyResult(): string
    {
        $assignment = $this->student?->assignments
            ->sortByDesc(fn (SurveyAssignment $a): string => sprintf('%010d-%010d', $a->survey_period_id, $a->id))
            ->first();

        return $assignment?->resultCategory() ?? 'belum_disurvey';
    }
}
