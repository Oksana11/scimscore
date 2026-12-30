<?php

use App\Scoring\ScimCalculator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Section SCI-ARMI (customer request 23.12.2026) for assessments saved before it existed.
 * Only derived values are added; answers and totals stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('assessments')
            ->join('assessment_results', 'assessment_results.assessment_id', '=', 'assessments.id')
            ->whereNotNull('assessments.ams')
            ->select('assessments.id', 'assessments.ams', 'assessments.calc_version', 'assessment_results.self_care',
                'assessment_results.respiration_sphincter', 'assessment_results.mobility')
            ->orderBy('assessments.id')
            ->chunk(500, function ($rows) {
                foreach ($rows as $row) {
                    $s = ScimCalculator::sectionSciarmi([
                        'self_care' => (int) $row->self_care,
                        'respiration_sphincter' => (int) $row->respiration_sphincter,
                        'mobility' => (int) $row->mobility,
                    ], (int) $row->ams);

                    DB::table('assessment_results')->where('assessment_id', $row->id)->update([
                        'sciarmi_self_care' => $s['self_care'],
                        'sciarmi_respiration_sphincter' => $s['respiration_sphincter'],
                        'sciarmi_mobility' => $s['mobility'],
                    ]);
                }
            });

        DB::table('assessments')->where('calc_version', 'iii-2026.1')->update(['calc_version' => 'iii-2026.2']);
        DB::table('assessments')->where('calc_version', 'iv-2026.1')->update(['calc_version' => 'iv-2026.2']);
    }

    public function down(): void
    {
        DB::table('assessment_results')->update([
            'sciarmi_self_care' => null, 'sciarmi_respiration_sphincter' => null, 'sciarmi_mobility' => null,
        ]);
        DB::table('assessments')->where('calc_version', 'iii-2026.2')->update(['calc_version' => 'iii-2026.1']);
        DB::table('assessments')->where('calc_version', 'iv-2026.2')->update(['calc_version' => 'iv-2026.1']);
    }
};
