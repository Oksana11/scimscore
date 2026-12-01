<?php

namespace App\Services\Assessments;

use App\Enums\AssessmentSource;
use App\Enums\ScimVersion;
use App\Models\Assessment;
use App\Models\AssessmentDraft;
use App\Models\Page;
use App\Models\Patient;
use App\Models\User;
use App\Models\UserConsent;
use App\Scoring\ScimCalculator;
use App\Scoring\ScimInput;
use App\Support\Security\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Calculates and stores an assessment together with its result in one transaction.
 * Saved assessments are never modified afterwards.
 */
final class AssessmentRecorder
{
    public function __construct(
        private readonly ScimCalculator $calculator,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Quick Assessment: no account, no patient. Consent is stored with date and time.
     *
     * @param  array<string, mixed>  $answers
     */
    /**
     * @param  array<string, mixed>  $details  caregiver_* fields, patient_code, etiology
     */
    public function recordQuick(ScimVersion $version, array $answers, PatientSnapshot $patient, CarbonInterface $assessedOn, array $details = [], ?array $transfer = null): Assessment
    {
        return $this->record(AssessmentSource::Quick, $version, $answers, $patient, $assessedOn, null, null, false, $details, $transfer);
    }

    /**
     * Assessment saved to a patient in the user's account. Completing it removes the draft.
     *
     * @param  array<string, mixed>  $answers
     * @param  array<string, mixed>|null  $transfer  SCIM IV item 10: ['type' => …, 'marks' => …]
     */
    public function recordForPatient(Patient $patientModel, ScimVersion $version, array $answers, PatientSnapshot $patient, CarbonInterface $assessedOn, User $user, ?array $transfer = null, ?string $examiner = null): Assessment
    {
        $isFirst = ! $patientModel->assessments()->exists();

        $assessment = $this->record(AssessmentSource::Account, $version, $answers, $patient, $assessedOn, $user, $patientModel, $isFirst, ['examiner' => $examiner], $transfer);

        AssessmentDraft::query()->where('user_id', $user->id)->where('patient_id', $patientModel->id)->delete();

        return $assessment;
    }

    /**
     * @param  array<string, mixed>  $answers
     */
    private function record(
        AssessmentSource $source,
        ScimVersion $version,
        array $answers,
        PatientSnapshot $patient,
        CarbonInterface $assessedOn,
        ?User $user,
        ?Patient $patientModel,
        bool $isFirst,
        array $details = [],
        ?array $transfer = null,
    ): Assessment {
        // Validates answers (throws InvalidScimAnswers) before anything is written.
        // Scores are always recalculated here: nothing calculated by the browser is trusted.
        $result = $this->calculator->calculate($version, new ScimInput($answers, $patient->ams, $patient->age, $patient->gender, $transfer));
        $clean = $result->answers;

        $assessment = DB::transaction(function () use ($source, $version, $clean, $patient, $assessedOn, $user, $patientModel, $isFirst, $result, $details) {
            $consent = UserConsent::query()->create([
                'user_id' => $source === AssessmentSource::Quick ? null : $user?->id,
                'terms_version' => Page::termsVersion(),
                'accepted_at' => now(),
            ]);

            $allowed = ['examiner', 'caregiver_profession_id', 'caregiver_country_code', 'caregiver_institution_id', 'caregiver_title',
                'caregiver_organization', 'caregiver_department', 'patient_code', 'etiology'];

            $assessment = Assessment::query()->create(array_intersect_key($details, array_flip($allowed)) + [
                'source' => $source,
                'user_id' => $source === AssessmentSource::Quick ? null : $user?->id,
                'patient_id' => $patientModel?->id,
                'consent_id' => $consent->id,
                'scim_version' => $version,
                'assessed_on' => $assessedOn->toDateString(),
                'is_first' => $isFirst,
                'gender' => $patient->gender,
                'age' => $patient->age,
                'nli' => $patient->nli,
                'ais' => $patient->ais,
                'ams' => $patient->ams,
                'answers' => $clean,
                'transfer' => $result->transfer,
                'calc_version' => $result->calcVersion,
            ]);

            $assessment->result()->create($result->toResultAttributes());

            return $assessment;
        });

        // Quick assessments are anonymous: no user id in the audit record.
        $this->audit->log(
            $source === AssessmentSource::Quick ? 'assessment.quick_created' : 'assessment.created',
            $assessment,
            ['version' => $version->value],
            anonymous: $source === AssessmentSource::Quick,
        );

        return $assessment->load('result');
    }
}
