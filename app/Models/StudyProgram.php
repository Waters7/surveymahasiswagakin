<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class StudyProgram extends Record
{
    /** @var array<string, string> Singkatan yang lazim di daftar kampus, ditulis lengkap sebelum dicocokkan. */
    private const ABBREVIATIONS = [
        '/\bsarter\b/' => 'sarjana terapan',
        '/\bs\.\s?tr\.?(?=\s)/' => 'sarjana terapan',
        '/\bd-?(3|iii)\b/' => 'diploma tiga',
        '/\bpromkes\b/' => 'promosi kesehatan',
        '/\btek\.\s*/' => 'teknologi ',
    ];

    protected function casts(): array
    {
        return [];
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    /**
     * Prodi dicocokkan tanpa membedakan huruf besar-kecil dan singkatan umum (Sarter, D3, Promkes, Tek.)
     * agar penulisan yang berbeda di tiap daftar tidak membuat prodi ganda.
     */
    public static function findOrCreateByName(string $name): self
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        $key = self::matchKey($name);

        return self::all()->first(fn (self $program): bool => self::matchKey($program->name) === $key)
            ?? self::create(['name' => Str::title(Str::lower($name))]);
    }

    private static function matchKey(string $name): string
    {
        $key = preg_replace(array_keys(self::ABBREVIATIONS), array_values(self::ABBREVIATIONS), Str::lower(trim($name)));

        return trim(preg_replace('/\s+/', ' ', $key));
    }
}
