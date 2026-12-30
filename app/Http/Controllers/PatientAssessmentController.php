<?php

namespace App\Http\Controllers;

use App\Enums\AisGrade;
use App\Enums\NeurologicalLevel;
use App\Enums\ScimVersion;
use App\Http\Requests\AssessmentDraftRequest;
use App\Http\Requests\PatientAssessmentRequest;
use App\Models\Assessment;
use App\Models\AssessmentDraft;
use App\Models\Patient;
use App\Scoring\InvalidScimAnswers;
use App\Scoring\ScimDefinition;
use App\Services\Assessments\AssessmentRecorder;
use App\Support\Security\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PatientAssessmentController extends Controller
{
    public function __construct(
        private readonly AssessmentRecorder $recorder,
        private readonly AuditLogger $audit,
    ) {}

    public function create(Request $request, Patient $patient): View
    {
        Gate::authorize('view', $patient);
        Gate::authorize('create', [Assessment::class, $patient]);

        $draft = $this->draft($request, $patient);
        $last = $patient->assessments()->latest('assessed_on')->latest('id')->first();

        // Explicit choice, else the unfinished draft, else the version of the patient's last screening.
        $version = ScimVersion::tryFrom((string) $request->query('version'))
            ?? $draft?->scim_version ?? $last?->scim_version ?? ScimVersion::III;
        if (! ScimDefinition::isAvailable($version)) {
            $version = ScimVersion::III;
        }
        $definition = ScimDefinition::for($version);

        $prefill = $request->session()->get("assessment.prefill.{$patient->public_id}")
            ?? ['nli' => $last?->nli?->value, 'ais' => $last?->ais?->value, 'ams' => $last?->ams];

        $draftData = $draft !== null && $draft->scim_version === $version ? $draft->payload : null;
        if ($draftData !== null) {
            $prefill = array_merge($prefill, array_filter($draftData, fn ($v) => $v !== null && $v !== []));
        }

        return view('patients.assessment-create', [
            'patient' => $patient,
            'version' => $version,
            'versions' => array_filter(ScimVersion::cases(), fn ($v) => ScimDefinition::isAvailable($v)),
            'definition' => $definition,
            'levels' => NeurologicalLevel::cases(),
            'aisGrades' => AisGrade::cases(),
            'prefill' => $prefill,
            'isFirst' => $last === null,
            'draft' => $draft,
            'draftLoaded' => $draftData !== null,
            'transferHistory' => $definition->transferItem() ? $this->transferHistory($patient, $version) : [],
        ]);
    }

    /**
     * Item 10 history: up to 6 latest screenings of this version per patient type, oldest first.
     * Saved assessments are always completed (drafts live in their own table).
     *
     * @return array<string, list<array{date: CarbonInterface, score: int|null, marks: list<bool>}>>
     */
    private function transferHistory(Patient $patient, ScimVersion $version): array
    {
        return $patient->assessments()
            ->where('scim_version', $version)
            ->orderBy('assessed_on')->orderBy('id')
            ->get()
            ->filter(fn (Assessment $a) => is_array($a->transfer))
            ->groupBy(fn (Assessment $a) => $a->transfer['type'])
            ->map(fn ($group) => $group->slice(-6)->values()->map(fn (Assessment $a) => [
                'date' => $a->assessed_on,
                'score' => $a->answers['q10'] ?? null,
                'marks' => $a->transfer['marks'],
            ])->all())
            ->all();
    }

    private function draft(Request $request, Patient $patient): ?AssessmentDraft
    {
        return AssessmentDraft::query()
            ->where('user_id', $request->user()->id)
            ->where('patient_id', $patient->id)
            ->first();
    }

    public function saveDraft(AssessmentDraftRequest $request, Patient $patient): RedirectResponse
    {
        Gate::authorize('view', $patient);
        Gate::authorize('create', [Assessment::class, $patient]);

        $draft = AssessmentDraft::query()->updateOrCreate(
            ['user_id' => $request->user()->id, 'patient_id' => $patient->id],
            ['scim_version' => $request->version(), 'payload' => $request->payload()],
        );
        $draft->touch();

        $this->audit->log('assessment.draft_saved', $patient, ['version' => $request->version()->value]);

        return redirect()->route('patients.assessments.create', [$patient, 'version' => $request->version()->value])
            ->with('status', __('Draft saved. Complete it later from this page.'));
    }

    public function discardDraft(Request $request, Patient $patient): RedirectResponse
    {
        Gate::authorize('view', $patient);

        $deleted = AssessmentDraft::query()
            ->where('user_id', $request->user()->id)
            ->where('patient_id', $patient->id)
            ->delete();

        if ($deleted > 0) {
            $this->audit->log('assessment.draft_discarded', $patient);
        }

        return redirect()->route('patients.assessments.create', $patient)->with('status', __('Draft discarded.'));
    }

    public function store(PatientAssessmentRequest $request, Patient $patient): RedirectResponse
    {
        Gate::authorize('view', $patient);
        Gate::authorize('create', [Assessment::class, $patient]);

        try {
            $assessment = $this->recorder->recordForPatient(
                $patient,
                $request->version(),
                $request->answers(),
                $request->snapshot($patient),
                $request->assessedOn(),
                $request->user(),
                $request->transfer(),
                $request->examiner(),
            );
        } catch (InvalidScimAnswers $e) {
            return back()->withInput()->withErrors(
                collect($e->errors)->mapWithKeys(fn ($msg, $key) => ['answers.'.($key === 'transfer' ? 'q10' : $key) => $msg])->all()
            );
        }

        $request->session()->forget("assessment.prefill.{$patient->public_id}");

        return redirect()->route('assessments.show', $assessment)->with('status', __('Assessment saved.'));
    }
}
