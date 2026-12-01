<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Correction (customer, 30 Nov 2026): the questionnaire used so far — and by the original
 * scimscore.com — is SCIM III (17 items, 19 answers). SCIM IV is a different 14-item form.
 * Undo the 26 Nov relabel: every assessment stored until now is SCIM III.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('assessments')->where('scim_version', 'IV')->update(['scim_version' => 'III']);
        DB::table('assessments')->where('calc_version', 'iv-2026.1')->update(['calc_version' => 'iii-2026.1']);
    }

    public function down(): void
    {
        // Not reversible: after this point SCIM IV assessments are real SCIM IV.
    }
};
