<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mahasiswa penerima pada sebuah SK beserta nomor urut, nominal, dan keterangan sesuai lampiran SK.
     */
    public function up(): void
    {
        Schema::create('scholarship_recipients', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('scholarship_decree_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained();
            $table->unsignedInteger('sequence')->nullable();
            $table->unsignedBigInteger('amount');
            $table->string('notes')->nullable();
            $table->timestamps();
            $table->unique(['scholarship_decree_id', 'student_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scholarship_recipients');
    }
};
