<?php

namespace App\Scoring;

use App\Enums\Gender;
use App\Enums\ScimVersion;

/**
 * SCIM scoring. Pure calculation, no I/O besides reading the questionnaire definition.
 *
 * SCI-ARMI (customer specification "SCIM", Google Doc — the only formula in use, for SCIM III and IV):
 *   SCI-ARMI = 100 · SCIM / (30.6 + 1.225·AMS − 0.00474·AMS² − 0.126·Age − 1.96·Sex), Sex: male 0, female 1.
 *   Sections (customer request 23.12.2026, formulas of the original scimscore.com, AMS only):
 *     Self-care      100 · SC  / (8.139  − 0.001·AMS² + 0.216·AMS)
 *     Resp/sphincter 100 · RSM / (14.097 − 0.003·AMS² + 0.58·AMS)
 *     Mobility       100 · MOB / (−4.293 − 0.002·AMS² + 0.625·AMS)   (undefined for AMS ≤ 7)
 *
 * SCIM IV item 10 (transfers): score from the number of activities done without assistance,
 * 0 → 0, 1–2 → 1, 3–4 → 2, 5–9 → count − 2 (see transferScore()).
 *
 * Grade A–H (SCIM III only): nearest of 8 reference profiles of the original
 * scimscore.com (sum of absolute item differences).
 *
 * Bump CALC_VERSION whenever a formula changes: it is stored with every assessment.
 */
final class ScimCalculator
{
    public const CALC_VERSION = [
        'III' => 'iii-2026.2',
        'IV' => 'iv-2026.2',
    ];

    public function calculate(ScimVersion $version, ScimInput $input): ScimResult
    {
        $definition = ScimDefinition::for($version);
        $answers = $definition->validate($input->answers);

        $transfer = null;
        if (($item = $definition->transferItem()) !== null) {
            $transfer = $definition->validateTransfer($input->transfer);
            $answers[$item['key']] = self::transferScore(count(array_filter($transfer['marks'])));
        }

        $sums = [];
        foreach ($definition->sectionItems() as $section => $keys) {
            $sums[$section] = array_sum(array_map(fn ($k) => $answers[$k], $keys));
        }
        $total = array_sum($sums);

        $sciarmi = $this->sciarmi($total, $input);
        $sections = self::sectionSciarmi($sums, $input->ams);

        [$grade, $gradeTotal] = $this->grade($definition, $answers);

        return new ScimResult(
            version: $version,
            calcVersion: self::CALC_VERSION[$version->value],
            total: $total,
            selfCare: $sums['self_care'],
            respirationSphincter: $sums['respiration_sphincter'],
            mobility: $sums['mobility'],
            sciarmiTotal: $sciarmi,
            sciarmiSelfCare: $sections['self_care'],
            sciarmiRespirationSphincter: $sections['respiration_sphincter'],
            sciarmiMobility: $sections['mobility'],
            grade: $grade,
            gradeReferenceTotal: $gradeTotal,
            answers: $answers,
            transfer: $transfer,
        );
    }

    /**
     * SCIM IV item 10: number of activities (0–9) performed without assistance → score 0–7.
     */
    public static function transferScore(int $count): int
    {
        if ($count < 0 || $count > 9) {
            throw new \InvalidArgumentException('Transfer activity count must be 0–9.');
        }

        return match (true) {
            $count === 0 => 0,
            $count <= 2 => 1,
            $count <= 4 => 2,
            default => $count - 2,
        };
    }

    private function sciarmi(int $total, ScimInput $input): ?float
    {
        if ($input->ams === null || $input->age === null || $input->gender === null) {
            return null;
        }

        $sex = $input->gender === Gender::Female ? 1 : 0;

        return $this->ratio($total, 30.6 + 1.225 * $input->ams - 0.00474 * $input->ams ** 2 - 0.126 * $input->age - 1.96 * $sex);
    }

    /**
     * SCI-ARMI per section (needs AMS only). Null where AMS is missing or the expected score is ≤ 0.
     *
     * @param  array<string, int>  $sums  self_care, respiration_sphincter, mobility
     * @return array{self_care: float|null, respiration_sphincter: float|null, mobility: float|null}
     */
    public static function sectionSciarmi(array $sums, ?int $ams): array
    {
        $expected = $ams === null ? [] : [
            'self_care' => 8.139 - 0.001 * $ams ** 2 + 0.216 * $ams,
            'respiration_sphincter' => 14.097 - 0.003 * $ams ** 2 + 0.58 * $ams,
            'mobility' => -4.293 - 0.002 * $ams ** 2 + 0.625 * $ams,
        ];

        $out = [];
        foreach (['self_care', 'respiration_sphincter', 'mobility'] as $key) {
            $out[$key] = isset($expected[$key]) && $expected[$key] > 0
                ? round(100 * $sums[$key] / $expected[$key], 2)
                : null;
        }

        return $out;
    }

    /**
     * The expected score can be zero or negative for implausible inputs
     * (e.g. very old age with AMS 0): the index is undefined there.
     */
    private function ratio(int $score, float $denominator): ?float
    {
        return $denominator > 0 ? round(100 * $score / $denominator, 2) : null;
    }

    /**
     * @param  array<string, int>  $answers
     * @return array{0: string|null, 1: int|null}
     */
    private function grade(ScimDefinition $definition, array $answers): array
    {
        $references = $definition->gradeReferences();

        if ($references === null) {
            return [null, null];
        }

        $vector = array_values(array_intersect_key($answers, $definition->allowedScores()));
        $best = null;
        $bestDistance = PHP_INT_MAX;

        foreach ($references as $grade => $reference) {
            $distance = 0;
            foreach ($reference as $i => $value) {
                $distance += abs($vector[$i] - $value);
            }

            // Strictly smaller: on a tie the lower grade wins (same as the original site).
            if ($distance < $bestDistance) {
                $bestDistance = $distance;
                $best = $grade;
            }
        }

        return [$best, $best === null ? null : array_sum($references[$best])];
    }
}
