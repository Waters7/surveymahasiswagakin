<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SK penetapan penerima beasiswa. Satu SK berlaku untuk satu jenis beasiswa pada satu semester tahun akademik.
     */
    public function up(): void
    {
        Schema::create('scholarship_decrees', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('scholarship', 60)->default('GAKIN');
            $table->string('decree_number', 120)->unique();
            $table->date('decree_date');
            $table->string('academic_year', 9);
            $table->string('semester', 10);
            $table->text('title')->nullable();
            $table->unsignedBigInteger('amount_per_student')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['scholarship', 'academic_year', 'semester']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scholarship_decrees');
    }
};
