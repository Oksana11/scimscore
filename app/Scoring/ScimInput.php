<?php

namespace App\Scoring;

use App\Enums\Gender;

/**
 * Patient data used by the formulas (everything else is for statistics only).
 */
final readonly class ScimInput
{
    /**
     * @param  array<string, int>  $answers  Item key (SCIM III v1..v19, SCIM IV q1..q14) => score
     * @param  int|null  $ams  ASIA motor score 0–100; SCI-ARMI is not calculated without it
     * @param  array{type?: mixed, marks?: mixed}|null  $transfer  SCIM IV item 10 checklist
     */
    public function __construct(
        public array $answers,
        public ?int $ams = null,
        public ?int $age = null,
        public ?Gender $gender = null,
        public ?array $transfer = null,
    ) {}
}
