<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\ScholarshipDecree;
use App\Models\ScholarshipRecipient;
use App\Models\Student;
use App\Models\StudyProgram;
use App\Models\SurveyAssignment;
use App\Models\User;
use App\Services\SurveyService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ScholarshipRecipientTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-06 09:00:00', 'Asia/Makassar'));
        $this->seed(DatabaseSeeder::class);
        $this->admin = $this->userWithRole('koordinator');
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['active' => true, 'must_change_password' => false]);
        $user->assignRole($role);

        return $user;
    }

    private function upload(ScholarshipDecree $decree, string $csv): ImportBatch
    {
        $this->actingAs($this->admin)
            ->post(route('scholarships.import', $decree), ['file' => UploadedFile::fake()->createWithContent('lampiran-sk.csv', $csv)])
            ->assertRedirect();

        return ImportBatch::latest('id')->firstOrFail();
    }

    public function test_coordinator_records_a_decree_for_a_semester(): void
    {
        $this->actingAs($this->admin)->post(route('scholarships.store'), [
            'scholarship' => 'gakin',
            'decree_number' => 'KH.03.02/F.XXX/3686/2026',
            'decree_date' => '2026-11-30',
            'academic_year' => '2026/2027',
            'semester' => 'ganjil',
            'amount_per_student' => 2000000,
        ])->assertRedirect(route('scholarships.show', ScholarshipDecree::firstOrFail()));

        $decree = ScholarshipDecree::firstOrFail();
        $this->assertSame('GAKIN', $decree->scholarship);
        $this->assertSame('Semester Ganjil TA 2026/2027', $decree->periodLabel());
        $this->get(route('scholarships.index'))->assertOk()->assertSee('KH.03.02/F.XXX/3686/2026')->assertSee('30 November 2026');
    }

    public function test_decree_requires_a_consecutive_academic_year_and_a_unique_number(): void
    {
        $existing = ScholarshipDecree::factory()->create();

        $this->actingAs($this->admin)->post(route('scholarships.store'), [
            'scholarship' => 'GAKIN', 'decree_number' => $existing->decree_number, 'decree_date' => '2026-11-30', 'academic_year' => '2026/2028', 'semester' => 'ganjil',
        ])->assertSessionHasErrors(['decree_number', 'academic_year']);

        $this->assertSame(1, ScholarshipDecree::count());
    }

    public function test_recipients_are_imported_from_the_decree_attachment_without_duplicates(): void
    {
        $decree = ScholarshipDecree::factory()->create(['amount_per_student' => 2000000]);
        $promkes = StudyProgram::where('name', 'Sarter Promkes')->firstOrFail();
        $existing = Student::factory()->create(['nim' => '711333125990', 'study_program_id' => $promkes->id]);
        $csv = "LAMPIRAN KEPUTUSAN DIREKTUR,,,,,\n"
            ."NO,NAMA,NIM,PROGRAM STUDI,TOTAL BANTUAN BEASISWA GAKIN,KET\n"
            ."1,Mahasiswa Baru Satu,711345326990,Diploma Tiga Tek. Laboratorium Medis,\"Rp.2.000.000,-\",Hasil Seleksi Sipenmaru 2026\n"
            ."2,{$existing->name},711333125990,Sarjana Terapan Promosi Kesehatan,\"Rp.2.000.000,-\",Hasil Telaah Jurusan Tahun 2026\n"
            ."3,Nim Pendek,71153012599,Sarjana Terapan Promosi Kesehatan,,Hasil Sipenmaru Tahun 2025\n";

        $batch = $this->upload($decree, $csv);
        $this->assertSame($decree->id, $batch->scholarship_decree_id);
        $this->get(route('scholarships.import.show', [$decree, $batch]))->assertOk()
            ->assertSee('Mahasiswa baru')
            ->assertSee('Sudah terdaftar')
            ->assertSee('NIM 11 digit, periksa kembali')
            ->assertSee('nominal kosong, memakai nominal SK');

        $this->post(route('scholarships.import.confirm', [$decree, $batch]), ['confirm' => 1])
            ->assertRedirect(route('scholarships.show', $decree))
            ->assertSessionHas('status', '3 penerima ditambahkan ke SK ini.');

        $this->assertSame(3, $decree->recipients()->count());
        $this->assertSame(6000000, (int) $decree->recipients()->sum('amount'));
        $this->assertSame($promkes->id, Student::where('nim', '71153012599')->value('study_program_id'));
        $this->assertSame(['Diploma Tiga Teknologi Laboratorium Medis'], Student::where('nim', '711345326990')->with('program')->get()->pluck('program.name')->all());
        $this->assertDatabaseHas('scholarship_recipients', ['student_id' => $existing->id, 'sequence' => 2, 'notes' => 'Hasil Telaah Jurusan Tahun 2026']);

        $again = $this->upload($decree, $csv);
        $this->get(route('scholarships.import.show', [$decree, $again]))->assertSee('Sudah tercatat di SK ini · dilewati');
        $this->post(route('scholarships.import.confirm', [$decree, $again]), ['confirm' => 1])
            ->assertSessionHas('status', '0 penerima ditambahkan ke SK ini. 3 sudah tercatat sehingga dilewati.');
        $this->assertSame(3, ScholarshipRecipient::count());
    }

    public function test_unreadable_amount_blocks_the_import(): void
    {
        $decree = ScholarshipDecree::factory()->create();
        $batch = $this->upload($decree, "NO,NAMA,NIM,PRODI,NOMINAL,KET\n1,Mahasiswa Uji,711345326099,Diploma Tiga Farmasi,dua juta,\n");

        $this->assertSame([0 => ['Nominal tidak terbaca.']], $batch->errors);
        $this->post(route('scholarships.import.confirm', [$decree, $batch]), ['confirm' => 1])->assertSessionHasErrors('import');
        $this->assertSame(0, ScholarshipRecipient::count());
    }

    public function test_recipient_list_shows_the_survey_result_and_filters_by_it(): void
    {
        $decree = ScholarshipDecree::factory()->create();
        $assignment = SurveyAssignment::factory()->create();
        $this->actingAs($assignment->user);
        app(SurveyService::class)->start($assignment)->forceFill(['status' => 'disetujui', 'recommendation' => 'direkomendasikan', 'submitted_at' => now(), 'locked_at' => now()])->save();
        $surveyed = ScholarshipRecipient::factory()->for($decree, 'decree')->create(['student_id' => $assignment->student_id, 'sequence' => 1]);
        $unsurveyed = ScholarshipRecipient::factory()->for($decree, 'decree')->create(['sequence' => 2]);

        $this->actingAs($this->userWithRole('pimpinan'))->get(route('scholarships.show', [$decree, 'survey' => 'direkomendasikan']))->assertOk()
            ->assertSee($surveyed->student->name)
            ->assertDontSee($unsurveyed->student->name)
            ->assertSee('Rp4.000.000')
            ->assertDontSee('Impor penerima');

        $this->get(route('scholarships.show', [$decree, 'survey' => 'belum_disurvey']))
            ->assertSee($unsurveyed->student->name)
            ->assertDontSee($surveyed->student->name);
    }

    public function test_recipients_are_exported_to_excel(): void
    {
        $decree = ScholarshipDecree::factory()->create(['semester' => 'ganjil', 'academic_year' => '2026/2027']);
        ScholarshipRecipient::factory()->for($decree, 'decree')->create();

        $this->actingAs($this->admin)->get(route('scholarships.excel', $decree))
            ->assertOk()
            ->assertDownload('penerima-gakin-ganjil-2026-2027.xlsx');
    }

    public function test_recipient_is_removed_only_through_its_own_decree(): void
    {
        $decree = ScholarshipDecree::factory()->create();
        $recipient = ScholarshipRecipient::factory()->for($decree, 'decree')->create();
        $other = ScholarshipDecree::factory()->create();

        $this->actingAs($this->admin)->delete(route('scholarships.recipients.destroy', [$other, $recipient]))->assertNotFound();
        $this->delete(route('scholarships.recipients.destroy', [$decree, $recipient]))->assertRedirect();

        $this->assertModelMissing($recipient);
        $this->assertModelExists($recipient->student);
    }

    public function test_import_batch_belongs_to_the_decree_it_was_uploaded_for(): void
    {
        $decree = ScholarshipDecree::factory()->create();
        $batch = $this->upload($decree, "NO,NAMA,NIM,PRODI,NOMINAL,KET\n1,Mahasiswa Uji,711345326099,Diploma Tiga Farmasi,2000000,\n");
        $other = ScholarshipDecree::factory()->create();

        $this->get(route('scholarships.import.show', [$other, $batch]))->assertNotFound();
        $this->post(route('scholarships.import.confirm', [$other, $batch]), ['confirm' => 1])->assertNotFound();
        $this->get('/imports/'.$batch->uuid)->assertRedirect(route('scholarships.import.show', [$decree, $batch]));
    }

    public function test_viewers_cannot_manage_and_surveyors_cannot_open_the_menu(): void
    {
        $decree = ScholarshipDecree::factory()->create();

        $this->actingAs($this->userWithRole('verifikator'))->get(route('scholarships.show', $decree))->assertOk();
        $this->post(route('scholarships.import', $decree), ['file' => UploadedFile::fake()->createWithContent('a.csv', "1,A,711345326099,Farmasi,,\n")])->assertForbidden();
        $this->post(route('scholarships.store'), [])->assertForbidden();

        $this->actingAs($this->userWithRole('surveyor'))->get(route('scholarships.index'))->assertForbidden();
    }
}
