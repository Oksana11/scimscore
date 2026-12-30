<?php

namespace App\Http\Requests;

use App\Enums\AisGrade;
use App\Enums\NeurologicalLevel;
use App\Enums\ScimVersion;
use App\Http\Requests\Concerns\HasTransferChecklist;
use App\Scoring\ScimDefinition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Draft of a patient assessment: every field may be empty, but whatever is filled in
 * must have the right shape. Item scores are checked against the questionnaire.
 */
class AssessmentDraftRequest extends FormRequest
{
    use HasTransferChecklist;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $available = array_values(array_map(
            fn (ScimVersion $v) => $v->value,
            array_filter(ScimVersion::cases(), fn (ScimVersion $v) => ScimDefinition::isAvailable($v)),
        ));

        $version = ScimVersion::tryFrom((string) $this->input('scim_version'));
        $keys = $version && ScimDefinition::isAvailable($version) ? array_keys(ScimDefinition::for($version)->allowedScores()) : [];

        return [
            'scim_version' => ['required', Rule::in($available)],
            'assessed_on' => ['nullable', 'date_format:Y-m-d'],
            'examiner' => ['nullable', 'string', 'max:100'],
            'ams' => ['nullable', 'integer', 'between:0,100'],
            'nli' => ['nullable', Rule::enum(NeurologicalLevel::class)],
            'ais' => ['nullable', Rule::enum(AisGrade::class)],
            'answers' => ['nullable', 'array:'.implode(',', $keys)],
            'answers.*' => ['integer', 'between:0,15'],
        ] + $this->transferRules();
    }

    public function version(): ScimVersion
    {
        return ScimVersion::from($this->validated('scim_version'));
    }

    /**
     * Form fields to keep; scores outside an item's allowed values are dropped.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $allowed = ScimDefinition::for($this->version())->allowedScores();
        $answers = [];
        foreach ((array) ($this->validated('answers') ?? []) as $key => $score) {
            if (in_array((int) $score, $allowed[$key] ?? [], true)) {
                $answers[$key] = (int) $score;
            }
        }

        $payload = [
            'assessed_on' => $this->validated('assessed_on'),
            'examiner' => $this->validated('examiner'),
            'ams' => $this->validated('ams') === null ? null : (int) $this->validated('ams'),
            'nli' => $this->validated('nli'),
            'ais' => $this->validated('ais'),
            'answers' => $answers,
        ];

        if (ScimDefinition::for($this->version())->transferItem() !== null) {
            $payload['transfer'] = $this->transfer();
        }

        return $payload;
    }
}
