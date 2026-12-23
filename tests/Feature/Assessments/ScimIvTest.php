<?php

namespace Tests\Feature\Assessments;

use App\Enums\ScimVersion;
use App\Mail\AssessmentResultMail;
use App\Models\Assessment;
use App\Models\AssessmentDraft;
use App\Models\Patient;
use App\Models\User;
use App\Scoring\ScimDefinition;
use App\Services\Export\AssessmentExporter;
use App\Services\Privacy\DataEraser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ScimIvTest extends TestCase
{
    use RefreshDatabase;

    private const ANSWERS = ['q1' => 3, 'q2A' => 2, 'q2B' => 1, 'q3A' => 4, 'q3B' => 2, 'q4' => 3,
        'q5' => 10, 'q6' => 11, 'q7' => 8, 'q8' => 4,
        'q9' => 4, 'q11' => 2, 'q12' => 2, 'q13' => 1, 'q14' => 0];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
    }

    /** @param  list<int>  $checked  activity indexes 0–8 */
    private function form(array $checked = [0, 1, 4, 5, 6], array $over = []): array
    {
        return array_replace([
            'scim_version' => 'IV',
            'assessed_on' => '2025-06-01',
            'examiner' => 'AB',
            'nli' => 'T4',
            'ais' => 'A',
            'ams' => 50,
            'answers' => self::ANSWERS,
            'transfer_type' => 'wc',
            'transfer_marks' => array_fill_keys($checked, '1'),
            'accept_terms' => '1',
        ], $over);
    }

    /** @return array{0: User, 1: Patient} */
    private function doctorWithPatient(): array
    {
        $user = User::factory()->withProfile()->create();

        return [$user, Patient::factory()->for($user)->create()];
    }

    private function url(Patient $patient, string $suffix = ''): string
    {
        return "/patients/{$patient->public_id}/assessments{$suffix}";
    }

    public function test_scim_iv_assessment_is_scored_on_the_server(): void
    {
        [$user, $patient] = $this->doctorWithPatient();

        $this->actingAs($user)->post($this->url($patient), $this->form())->assertRedirect();

        $a = Assessment::query()->with('result')->sole();
        $this->assertSame('IV', $a->scim_version->value);
        $this->assertSame([15, 33, 12, 60], [$a->result->self_care, $a->result->respiration_sphincter, $a->result->mobility, $a->result->total]);
        $this->assertSame(3, $a->answers['q10']);
        $this->assertSame(['type' => 'wc', 'marks' => [true, true, false, false, true, true, true, false, false]], $a->transfer);
        $this->assertSame('AB', $a->examiner);
        $this->assertNull($a->result->grade);
        $this->assertNotNull($a->result->sciarmi_total);
        $this->assertSame(['91.25', '92.70', '54.65'], [$a->result->sciarmi_self_care, $a->result->sciarmi_respiration_sphincter, $a->result->sciarmi_mobility]);

        // encrypted at rest
        $raw = DB::table('assessments')->where('id', $a->id)->first();
        $this->assertStringNotContainsString('"wc"', $raw->transfer); // base64 has no quotes
        $this->assertNotSame('AB', $raw->examiner);

        $this->get("/assessments/{$a->public_id}")->assertOk()
            ->assertSee('Transfers')->assertSee('91.25')->assertDontSee('91.25%')->assertSee('Patient in WC: Transfer — 5 of 9 activities')->assertSee('Examiner: AB');
    }

    public function test_invalid_or_incomplete_scim_iv_is_rejected(): void
    {
        [$user, $patient] = $this->doctorWithPatient();
        $this->actingAs($user);

        $this->post($this->url($patient), $this->form(over: ['answers' => ['q7' => 7] + self::ANSWERS]))->assertSessionHasErrors('answers.q7');
        $this->post($this->url($patient), $this->form(over: ['answers' => ['q10' => 7] + self::ANSWERS]))->assertSessionHasErrors('answers.q10');
        $this->post($this->url($patient), $this->form(over: ['transfer_type' => null]))->assertSessionHasErrors('answers.q10');
        $this->post($this->url($patient), $this->form(over: ['transfer_type' => 'run']))->assertSessionHasErrors('transfer_type');
        $this->post($this->url($patient), $this->form(over: ['transfer_marks' => [9 => '1']]))->assertSessionHasErrors('transfer_marks');

        $answers = self::ANSWERS;
        unset($answers['q14']);
        $this->post($this->url($patient), $this->form(over: ['answers' => $answers]))->assertSessionHasErrors('answers.q14');

        $this->assertSame(0, Assessment::query()->count());
    }

    public function test_zero_marked_activities_is_a_valid_answer(): void
    {
        [$user, $patient] = $this->doctorWithPatient();

        $this->actingAs($user)->post($this->url($patient), $this->form([], ['transfer_marks' => null]))->assertRedirect();

        $this->assertSame(0, Assessment::query()->sole()->answers['q10']);
    }

    public function test_draft_can_be_saved_incomplete_loaded_and_is_removed_on_completion(): void
    {
        [$user, $patient] = $this->doctorWithPatient();
        $this->actingAs($user);

        $this->post($this->url($patient, '/draft'), [
            'scim_version' => 'IV',
            'examiner' => 'CD',
            'answers' => ['q1' => 2, 'q5' => 3], // 3 is not an allowed respiration score: dropped
            'transfer_type' => 'walk',
            'transfer_marks' => ['2' => '1'],
        ])->assertRedirect($this->url($patient, '/create?version=IV'));

        $draft = AssessmentDraft::query()->sole();
        $this->assertSame(['q1' => 2], $draft->payload['answers']);
        $this->assertSame('walk', $draft->payload['transfer']['type']);
        $this->assertStringNotContainsString('"walk"', DB::table('assessment_drafts')->value('payload'));
        $this->assertSame(0, Assessment::query()->count());

        // Default version comes from the draft; its values are filled in.
        $this->get($this->url($patient, '/create'))->assertOk()
            ->assertSee('Discard draft')->assertSee('value="CD"', false)->assertSee('SCIM IV');

        $this->post($this->url($patient), $this->form())->assertRedirect();
        $this->assertSame(0, AssessmentDraft::query()->count());
    }

    public function test_draft_can_be_discarded_and_is_private_to_its_author(): void
    {
        [$user, $patient] = $this->doctorWithPatient();
        $this->actingAs($user)->post($this->url($patient, '/draft'), ['scim_version' => 'IV']);

        $other = User::factory()->withProfile()->create();
        $this->actingAs($other)->post($this->url($patient, '/draft'), ['scim_version' => 'IV'])->assertNotFound();
        $this->actingAs($other)->delete($this->url($patient, '/draft'))->assertNotFound();
        $this->assertSame(1, AssessmentDraft::query()->count());

        $this->actingAs($user)->delete($this->url($patient, '/draft'))->assertRedirect();
        $this->assertSame(0, AssessmentDraft::query()->count());
    }

    public function test_default_version_is_the_patients_last_screening(): void
    {
        [$user, $patient] = $this->doctorWithPatient();
        $this->actingAs($user);

        $this->get($this->url($patient, '/create'))->assertOk()->assertSee('name="scim_version" value="III"', false);

        $this->post($this->url($patient), $this->form())->assertRedirect();
        $this->get($this->url($patient, '/create'))->assertOk()->assertSee('name="scim_version" value="IV"', false);
        $this->get($this->url($patient, '/create?version=III'))->assertOk()->assertSee('name="scim_version" value="III"', false);
    }

    public function test_transfer_history_shows_up_to_six_latest_screenings_of_the_same_type(): void
    {
        [$user, $patient] = $this->doctorWithPatient();
        $this->actingAs($user);

        for ($month = 1; $month <= 8; $month++) {
            $this->post($this->url($patient), $this->form(range(0, $month), ['assessed_on' => sprintf('2025-%02d-15', $month)]))->assertRedirect();
        }
        $this->post($this->url($patient), $this->form([0], ['assessed_on' => '2025-10-15', 'transfer_type' => 'walk']))->assertRedirect();

        $page = $this->get($this->url($patient, '/create?version=IV'))->assertOk();
        $html = $page->getContent();

        // wc panel: the 6 latest (Mar–Aug), oldest first; Jan and Feb hidden.
        $wc = substr($html, strpos($html, 'data-transfer-panel="wc"'), strpos($html, 'data-transfer-panel="walk"') - strpos($html, 'data-transfer-panel="wc"'));
        $this->assertStringNotContainsString('15 Jan 2025', $wc);
        $this->assertStringNotContainsString('15 Feb 2025', $wc);
        $this->assertStringNotContainsString('15 Oct 2025', $wc);
        $page->assertSeeInOrder(['15 Mar 2025', '15 Apr 2025', '15 May 2025', '15 Jun 2025', '15 Jul 2025', '15 Aug 2025']);
        $this->assertSame(6, substr_count($wc, 'Previous · Score'));
        $this->assertStringContainsString('Previous · Score 7', $wc); // Aug: all 9 activities

        // walk panel: only its own screening.
        $walk = substr($html, strpos($html, 'data-transfer-panel="walk"'));
        $this->assertSame(1, substr_count($walk, 'Previous · Score'));
        $this->assertStringContainsString('15 Oct 2025', $walk);
    }

    public function test_new_patient_sees_only_the_current_column(): void
    {
        [$user, $patient] = $this->doctorWithPatient();

        $this->actingAs($user)->get($this->url($patient, '/create?version=IV'))->assertOk()
            ->assertSee('SCIM IV Scores')
            ->assertSee('Select a patient type to show the transfer activities')
            ->assertSee('Current · Score', false)
            ->assertDontSee('Previous · Score', false)
            ->assertSee('aria-label="Independent: From wheelchair to bed"', false);
    }

    public function test_erasing_the_account_removes_drafts_and_examiner(): void
    {
        [$user, $patient] = $this->doctorWithPatient();
        $this->actingAs($user)->post($this->url($patient), $this->form())->assertRedirect();
        $this->post($this->url($patient, '/draft'), ['scim_version' => 'IV']);

        app(DataEraser::class)->eraseAccount($user, 'test');

        $this->assertSame(0, AssessmentDraft::query()->count());
        $this->assertNull(Assessment::query()->sole()->examiner);
    }

    public function test_export_has_scim_iv_columns(): void
    {
        [$user, $patient] = $this->doctorWithPatient();
        $this->actingAs($user)->post($this->url($patient), $this->form())->assertRedirect();

        $exporter = app(AssessmentExporter::class);
        $a = Assessment::query()->with(['result', 'patient'])->sole();
        $row = array_combine($exporter->header('user'), $exporter->values($a, 'user'));

        $this->assertSame(3, $row['Q10']);
        $this->assertSame(4, $row['Q3A']);
        $this->assertNull($row['V1']);
        $this->assertSame('wc', $row['Q10 patient type']);
        $this->assertSame('110011100', $row['Q10 activities 1–9 (1 = independent)']);
        $this->assertSame(60, $row['SCIM total']);

        // A file holds only the columns of the versions in it.
        $iv = $exporter->header('quick', [ScimVersion::IV]);
        $this->assertContains('Q14', $iv);
        $this->assertNotContains('V1', $iv);
        $this->assertNotContains('Grade', $iv);
        $this->assertCount(count($iv), $exporter->values($a, 'quick', [ScimVersion::IV]));

        $iii = $exporter->header('quick', [ScimVersion::III]);
        $this->assertContains('V19', $iii);
        $this->assertContains('Grade', $iii);
        $this->assertNotContains('Q1', $iii);
        $this->assertNotContains('Q10 patient type', $iii);
    }

    public function test_result_email_has_all_answers_and_the_pdf(): void
    {
        [$user, $patient] = $this->doctorWithPatient();
        $this->actingAs($user)->post($this->url($patient), $this->form())->assertRedirect();
        $a = Assessment::query()->with(['result', 'patient'])->sole();

        $mail = new AssessmentResultMail($a);
        $html = $mail->render();

        $this->assertStringContainsString('Answers', $html);
        $this->assertStringContainsString('10. Transfers', $html);
        $this->assertStringContainsString('Patient in WC: Transfer — 5 of 9 activities', $html);
        $this->assertStringContainsString('Examiner', $html);
        $this->assertStringNotContainsString('SCIM grade', $html); // no A–H grade for SCIM IV
        foreach (ScimDefinition::for($a->scim_version)->allowedScores() as $key => $_) {
            $item = collect(ScimDefinition::for($a->scim_version)->sections())->flatMap(fn ($s) => $s['items'])->firstWhere('key', $key);
            $label = collect($item['options'])->firstWhere('score', $a->answers[$key])['label'];
            $this->assertStringContainsString(e($label), $html, $key);
        }

        $attachments = $mail->attachments();
        $this->assertCount(1, $attachments);
        $this->assertSame('scim-iv-20250601.pdf', $attachments[0]->as);
        $this->assertSame('application/pdf', $attachments[0]->mime);
    }
}
