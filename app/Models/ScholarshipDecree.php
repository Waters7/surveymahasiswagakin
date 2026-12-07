<?php

namespace App\Models;

use App\Enums\Semester;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScholarshipDecree extends Record
{
    protected function casts(): array
    {
        return ['decree_date' => 'date', 'semester' => Semester::class, 'amount_per_student' => 'integer'];
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(ScholarshipRecipient::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Nama periode seperti tertulis pada SK, misalnya "Semester Ganjil TA 2026/2027".
     */
    public function periodLabel(): string
    {
        return $this->semester->label().' TA '.$this->academic_year;
    }

    /**
     * Tanggal SK dalam bahasa Indonesia, misalnya "30 November 2026".
     */
    public function dateLabel(): string
    {
        return $this->decree_date->locale('id')->translatedFormat('j F Y');
    }
}
