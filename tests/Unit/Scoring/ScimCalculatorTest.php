<?php

namespace Tests\Unit\Scoring;

use App\Enums\Gender;
use App\Enums\ScimVersion;
use App\Scoring\InvalidScimAnswers;
use App\Scoring\ScimCalculator;
use App\Scoring\ScimDefinition;
use App\Scoring\ScimInput;
use Tests\TestCase;

class ScimCalculatorTest extends TestCase
{
    /** Reference profile E from the original site (total 50). */
    private const E = [3, 3, 1, 3, 0, 3, 10, 11, 5, 0, 4, 1, 0, 2, 2, 2, 0, 0, 0];

    private const H = [3, 3, 3, 4, 4, 3, 10, 15, 10, 5, 6, 2, 2, 8, 8, 8, 3, 2, 1];

    /** @param  list<int>  $vector */
    private function answers(array $vector): array
    {
        $out = [];
        foreach ($vector as $i => $v) {
            $out['v'.($i + 1)] = $v;
        }

        return $out;
    }

    private function calc(ScimVersion $version, ScimInput $input)
    {
        return (new ScimCalculator)->calculate($version, $input);
    }

    protected function tearDown(): void
    {
        ScimDefinition::override(ScimVersion::IV, null);
        parent::tearDown();
    }

    public function test_scim_iii_definition_has_19_items_and_section_maximums(): void
    {
        $def = ScimDefinition::for(ScimVersion::III);

        $this->assertCount(19, $def->allowedScores());
        $this->assertSame([0, 3, 6, 9, 11, 13, 15], $def->allowedScores()['v8']); // bladder: all 7 options

        $max = array_map('max', $def->allowedScores());
        $sections = $def->sectionItems();
        $this->assertSame(20, array_sum(array_intersect_key($max, array_flip($sections['self_care']))));
        $this->assertSame(40, array_sum(array_intersect_key($max, array_flip($sections['respiration_sphincter']))));
        $this->assertSame(40, array_sum(array_intersect_key($max, array_flip($sections['mobility']))));
    }

    public function test_scim_iii_sums_and_sci_armi(): void
    {
        $r = $this->calc(ScimVersion::III, new ScimInput($this->answers(self::E), ams: 50, age: 40, gender: Gender::Male));

        $this->assertSame(50, $r->total);
        $this->assertSame(13, $r->selfCare);
        $this->assertSame(26, $r->respirationSphincter);
        $this->assertSame(11, $r->mobility);
        // 100 · 50 / (30.6 + 1.225·50 − 0.00474·50² − 0.126·40 − 1.96·0)
        $this->assertSame(66.7, $r->sciarmiTotal);
        // Sections: plain sums only
        $this->assertNull($r->sciarmiSelfCare);
        $this->assertNull($r->sciarmiRespirationSphincter);
        $this->assertNull($r->sciarmiMobility);
        $this->assertSame('E', $r->grade);
        $this->assertSame('iii-2026.1', $r->calcVersion);
    }

    public function test_female_sex_term_is_applied(): void
    {
        $r = $this->calc(ScimVersion::III, new ScimInput($this->answers(self::E), ams: 50, age: 40, gender: Gender::Female));

        $this->assertSame(68.49, $r->sciarmiTotal);
    }

    public function test_full_independence_scores_100_and_grade_h(): void
    {
        $r = $this->calc(ScimVersion::III, new ScimInput($this->answers(self::H), ams: 100, age: 30, gender: Gender::Male));

        $this->assertSame(100, $r->total);
        $this->assertSame('H', $r->grade);
        $this->assertSame(100, $r->gradeReferenceTotal);
    }

    public function test_each_reference_profile_gets_its_own_grade(): void
    {
        $refs = ScimDefinition::for(ScimVersion::III)->gradeReferences();

        foreach ($refs as $grade => $vector) {
            $r = $this->calc(ScimVersion::III, new ScimInput($this->answers($vector)));
            $this->assertSame($grade, $r->grade, "Profile {$grade}");
        }

        $this->assertSame(82, array_sum($refs['G'])); // corrected typo from the old database (v3 = 34)
    }

    public function test_sci_armi_is_null_without_required_data_or_with_invalid_denominator(): void
    {
        $answers = $this->answers(self::E);

        $this->assertNull($this->calc(ScimVersion::III, new ScimInput($answers, age: 40, gender: Gender::Male))->sciarmiTotal);
        $this->assertNull($this->calc(ScimVersion::III, new ScimInput($answers, ams: 50, gender: Gender::Male))->sciarmiTotal);
        $this->assertNull($this->calc(ScimVersion::III, new ScimInput($answers, ams: 50, age: 40))->sciarmiTotal);

        // 30.6 − 0.126·250 < 0
        $this->assertNull($this->calc(ScimVersion::III, new ScimInput($answers, ams: 0, age: 250, gender: Gender::Male))->sciarmiTotal);
    }

    public function test_invalid_answers_are_rejected(): void
    {
        $answers = $this->answers(self::E);
        $answers['v8'] = 7;        // not an allowed bladder score
        unset($answers['v19']);    // missing
        $answers['v99'] = 1;       // unknown

        try {
            $this->calc(ScimVersion::III, new ScimInput($answers));
            $this->fail('Invalid answers were accepted');
        } catch (InvalidScimAnswers $e) {
            $this->assertArrayHasKey('v8', $e->errors);
            $this->assertArrayHasKey('v19', $e->errors);
            $this->assertArrayHasKey('v99', $e->errors);
        }
    }

    public function test_string_digits_are_accepted_other_types_are_not(): void
    {
        $answers = array_map('strval', $this->answers(self::E));
        $this->assertSame(50, $this->calc(ScimVersion::III, new ScimInput($answers))->total);

        $answers['v1'] = '1.5';
        $this->expectException(InvalidScimAnswers::class);
        $this->calc(ScimVersion::III, new ScimInput($answers));
    }

    /** SCIM IV example from the specification (29 Nov 2026): 15 / 33 / 12, total 60. */
    private const IV_EXAMPLE = ['q1' => 3, 'q2A' => 2, 'q2B' => 1, 'q3A' => 4, 'q3B' => 2, 'q4' => 3,
        'q5' => 10, 'q6' => 11, 'q7' => 8, 'q8' => 4,
        'q9' => 4, 'q11' => 2, 'q12' => 2, 'q13' => 1, 'q14' => 0];

    private const IV_EXAMPLE_MARKS = [true, true, false, false, true, true, true, false, false];

    /** @return array<string, int> lowest or highest option of every SCIM IV item */
    private function ivExtreme(callable $pick): array
    {
        return array_map(fn (array $scores) => $pick($scores), ScimDefinition::for(ScimVersion::IV)->allowedScores());
    }

    public function test_transfer_score_mapping(): void
    {
        $this->assertSame([0, 1, 1, 2, 2, 3, 4, 5, 6, 7], array_map(ScimCalculator::transferScore(...), range(0, 9)));

        $this->expectException(\InvalidArgumentException::class);
        ScimCalculator::transferScore(10);
    }

    public function test_scim_iv_definition(): void
    {
        $def = ScimDefinition::for(ScimVersion::IV);

        $this->assertSame(14, $def->itemCount());
        $this->assertSame(16, $def->answerCount()); // 15 radio groups + patient type of item 10
        $this->assertSame(['q1', 'q2A', 'q2B', 'q3A', 'q3B', 'q4', 'q5', 'q6', 'q7', 'q8', 'q9', 'q11', 'q12', 'q13', 'q14'], array_keys($def->allowedScores()));
        $this->assertSame([0, 2, 4, 6, 8, 10], $def->allowedScores()['q5']);
        $this->assertSame([0, 5, 8, 10], $def->allowedScores()['q7']);
        $this->assertContains('q10', $def->sectionItems()['mobility']);
        $this->assertSame(['wc', 'walk'], array_column($def->transferItem()['patient_types'], 'key'));
        foreach ($def->transferItem()['patient_types'] as $type) {
            $this->assertCount(9, $type['activities']);
        }
        $this->assertNull($def->gradeReferences());
        $this->assertNull(ScimDefinition::for(ScimVersion::III)->transferItem());
    }

    public function test_scim_iv_specification_example(): void
    {
        $r = $this->calc(ScimVersion::IV, new ScimInput(self::IV_EXAMPLE, transfer: ['type' => 'wc', 'marks' => self::IV_EXAMPLE_MARKS]));

        $this->assertSame(15, $r->selfCare);
        $this->assertSame(33, $r->respirationSphincter);
        $this->assertSame(12, $r->mobility);
        $this->assertSame(60, $r->total);
        $this->assertSame(3, $r->answers['q10']);
        $this->assertSame(['type' => 'wc', 'marks' => self::IV_EXAMPLE_MARKS], $r->transfer);
        $this->assertNull($r->grade);
        $this->assertSame('iv-2026.1', $r->calcVersion);
    }

    public function test_scim_iv_maximum_and_minimum(): void
    {
        $max = $this->calc(ScimVersion::IV, new ScimInput($this->ivExtreme('max'), transfer: ['type' => 'walk', 'marks' => array_fill(0, 9, true)]));
        $this->assertSame([20, 40, 40, 100], [$max->selfCare, $max->respirationSphincter, $max->mobility, $max->total]);

        $min = $this->calc(ScimVersion::IV, new ScimInput($this->ivExtreme('min'), transfer: ['type' => 'wc', 'marks' => array_fill(0, 9, false)]));
        $this->assertSame([0, 0, 0, 0], [$min->selfCare, $min->respirationSphincter, $min->mobility, $min->total]);
    }

    public function test_scim_iv_sci_armi_uses_the_same_formula(): void
    {
        $male = $this->calc(ScimVersion::IV, new ScimInput(self::IV_EXAMPLE, ams: 50, age: 40, gender: Gender::Male, transfer: ['type' => 'wc', 'marks' => self::IV_EXAMPLE_MARKS]));

        // 100 · 60 / (30.6 + 1.225·50 − 0.00474·50² − 0.126·40)
        $this->assertSame(80.04, $male->sciarmiTotal);
        $this->assertNull($male->sciarmiSelfCare);
    }

    public function test_scim_iv_rejects_invalid_scores_and_transfer_data(): void
    {
        $transfer = ['type' => 'wc', 'marks' => self::IV_EXAMPLE_MARKS];

        $cases = [
            'q7' => [['q7' => 7] + self::IV_EXAMPLE, $transfer],            // not an allowed bowel score
            'q10' => [['q10' => 7] + self::IV_EXAMPLE, $transfer],          // item 10 is computed, never sent
        ];
        foreach ($cases as $key => [$answers, $t]) {
            try {
                $this->calc(ScimVersion::IV, new ScimInput($answers, transfer: $t));
                $this->fail("{$key} was accepted");
            } catch (InvalidScimAnswers $e) {
                $this->assertArrayHasKey($key, $e->errors);
            }
        }

        $badTransfers = [
            null,                                                   // no patient type
            ['type' => 'run', 'marks' => self::IV_EXAMPLE_MARKS],   // unknown type
            ['type' => 'wc', 'marks' => [true, false]],             // wrong number of marks
            ['type' => 'wc', 'marks' => array_fill(0, 9, 1)],       // not booleans
        ];
        foreach ($badTransfers as $i => $t) {
            try {
                $this->calc(ScimVersion::IV, new ScimInput(self::IV_EXAMPLE, transfer: $t));
                $this->fail("Transfer case {$i} was accepted");
            } catch (InvalidScimAnswers $e) {
                $this->assertArrayHasKey('q10', $e->errors);
            }
        }
    }
}
