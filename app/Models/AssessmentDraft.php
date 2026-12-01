<?php

namespace App\Models;

use App\Enums\ScimVersion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Unfinished assessment of a patient (one per doctor and patient). The form fields are
 * encrypted at rest; nothing is calculated until the assessment is completed.
 */
#[Fillable(['user_id', 'patient_id', 'scim_version', 'payload'])]
class AssessmentDraft extends Model
{
    protected function casts(): array
    {
        return [
            'scim_version' => ScimVersion::class,
            'payload' => 'encrypted:array',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
