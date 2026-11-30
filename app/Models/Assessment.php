<?php

namespace App\Models;

use App\Enums\AisGrade;
use App\Enums\AssessmentSource;
use App\Enums\Etiology;
use App\Enums\Gender;
use App\Enums\NeurologicalLevel;
use App\Enums\ScimVersion;
use App\Scoring\ScimDefinition;
use Database\Factories\AssessmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One SCIM assessment. Item answers are encrypted at rest; calculated
 * results live in assessment_results (plain numbers, used for statistics).
 */
#[Fillable([
    'source', 'user_id', 'patient_id', 'consent_id', 'scim_version', 'assessed_on', 'is_first',
    'gender', 'age', 'nli', 'ais', 'ams', 'examiner', 'answers', 'transfer', 'calc_version',
    'access_token_hash', 'access_expires_at', 'legacy_ref',
    'caregiver_profession_id', 'caregiver_country_code', 'caregiver_institution_id',
    'caregiver_title', 'caregiver_organization', 'caregiver_department', 'patient_code', 'etiology',
])]
#[Hidden(['access_token_hash', 'legacy_ref'])]
#[RouteKey('public_id')]
class Assessment extends Model
{
    /** @use HasFactory<AssessmentFactory> */
    use HasFactory, HasUlids;

    protected function casts(): array
    {
        return [
            'source' => AssessmentSource::class,
            'scim_version' => ScimVersion::class,
            'assessed_on' => 'date',
            'is_first' => 'boolean',
            'gender' => Gender::class,
            'age' => 'integer',
            'nli' => NeurologicalLevel::class,
            'ais' => AisGrade::class,
            'ams' => 'integer',
            'answers' => 'encrypted:array',
            'transfer' => 'encrypted:array',
            'examiner' => 'encrypted',
            'access_expires_at' => 'datetime',
            'patient_code' => 'encrypted',
            'etiology' => Etiology::class,
        ];
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** @param  Builder<self>  $query */
    public function scopeOwnedBy(Builder $query, User $user): void
    {
        $query->where($this->qualifyColumn('user_id'), $user->id);
    }

    /**
     * SCIM IV item 10 in words, e.g. "Patient in WC: Transfer — 5 of 9 activities".
     */
    public function transferSummary(): ?string
    {
        if ($this->transfer === null) {
            return null;
        }

        $item = ScimDefinition::for($this->scim_version)->transferItem();
        $label = collect($item['patient_types'] ?? [])->firstWhere('key', $this->transfer['type'])['label'] ?? $this->transfer['type'];

        return $label.' — '.count(array_filter($this->transfer['marks'])).' of '.count($this->transfer['marks']).' activities';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<UserConsent, $this> */
    public function consent(): BelongsTo
    {
        return $this->belongsTo(UserConsent::class);
    }

    /** @return HasOne<AssessmentResult, $this> */
    public function result(): HasOne
    {
        return $this->hasOne(AssessmentResult::class);
    }

    /** @return BelongsTo<Profession, $this> */
    public function caregiverProfession(): BelongsTo
    {
        return $this->belongsTo(Profession::class, 'caregiver_profession_id');
    }

    /** @return BelongsTo<Institution, $this> */
    public function caregiverInstitution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'caregiver_institution_id');
    }

    /** @return BelongsTo<Country, $this> */
    public function caregiverCountry(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'caregiver_country_code', 'code');
    }
}
