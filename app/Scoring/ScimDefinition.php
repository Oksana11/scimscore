<?php

namespace App\Scoring;

use App\Enums\ScimVersion;
use RuntimeException;

/**
 * Questionnaire structure (sections, items, allowed scores, labels),
 * loaded from resources/scim/scim-<version>.json.
 */
final class ScimDefinition
{
    /** @var array<string, self> */
    private static array $cache = [];

    /**
     * @param  array<string, mixed>  $data
     */
    private function __construct(public readonly ScimVersion $version, private readonly array $data) {}

    public static function for(ScimVersion $version): self
    {
        return self::$cache[$version->value] ??= self::load($version);
    }

    public static function isAvailable(ScimVersion $version): bool
    {
        return isset(self::$cache[$version->value]) || is_file(self::path($version));
    }

    /**
     * Replace a definition at runtime (tests), or reset with null.
     *
     * @param  array<string, mixed>|null  $data
     */
    public static function override(ScimVersion $version, ?array $data): void
    {
        if ($data === null) {
            unset(self::$cache[$version->value]);

            return;
        }

        self::$cache[$version->value] = new self($version, $data);
    }

    private static function path(ScimVersion $version): string
    {
        return resource_path('scim/scim-'.strtolower($version->value).'.json');
    }

    private static function load(ScimVersion $version): self
    {
        $path = self::path($version);

        if (! is_file($path)) {
            throw new RuntimeException("SCIM {$version->value} questionnaire is not available yet ({$path}).");
        }

        return new self($version, json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR));
    }

    /** @return list<array<string, mixed>> */
    public function sections(): array
    {
        return $this->data['sections'];
    }

    /**
     * @return array<string, list<int>> item key => allowed scores, in questionnaire order
     */
    public function allowedScores(): array
    {
        $out = [];
        foreach ($this->sections() as $section) {
            foreach ($section['items'] as $item) {
                if (! isset($item['options'])) {
                    continue; // computed item (SCIM IV transfers)
                }
                $out[$item['key']] = array_map(fn ($o) => (int) $o['score'], $item['options']);
            }
        }

        return $out;
    }

    /**
     * @return array<string, list<string>> section key => item keys
     */
    public function sectionItems(): array
    {
        $out = [];
        foreach ($this->sections() as $section) {
            $out[$section['key']] = array_map(fn ($i) => $i['key'], $section['items']);
        }

        return $out;
    }

    /**
     * Number of questionnaire items as printed on the form (2A/2B count as one item).
     */
    public function itemCount(): int
    {
        $numbers = [];
        foreach ($this->sections() as $section) {
            foreach ($section['items'] as $item) {
                $numbers[rtrim((string) $item['number'], 'AB')] = true;
            }
        }

        return count($numbers);
    }

    /**
     * Number of answers needed to complete the form (each A/B part, and item 10's patient type).
     */
    public function answerCount(): int
    {
        return count($this->allowedScores()) + ($this->transferItem() !== null ? 1 : 0);
    }

    /**
     * SCIM IV item 10: scored from a checklist of 9 activities, not chosen directly.
     *
     * @return array<string, mixed>|null
     */
    public function transferItem(): ?array
    {
        foreach ($this->sections() as $section) {
            foreach ($section['items'] as $item) {
                if (($item['type'] ?? null) === 'transfer') {
                    return $item;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<mixed>|null  $transfer  ['type' => wc|walk, 'marks' => 9 booleans]
     * @return array{type: string, marks: list<bool>}
     *
     * @throws InvalidScimAnswers
     */
    public function validateTransfer(?array $transfer): array
    {
        $item = $this->transferItem();
        if ($item === null) {
            throw new InvalidScimAnswers(['transfer' => 'not part of this questionnaire']);
        }

        $types = array_column($item['patient_types'], 'key');
        $type = $transfer['type'] ?? null;
        if (! is_string($type) || ! in_array($type, $types, true)) {
            throw new InvalidScimAnswers([$item['key'] => 'choose a patient type']);
        }

        $marks = $transfer['marks'] ?? [];
        if (! is_array($marks) || ! array_is_list($marks) || count($marks) !== count($item['score_map']) - 1
            || array_filter($marks, fn ($m) => ! is_bool($m)) !== []) {
            throw new InvalidScimAnswers([$item['key'] => 'invalid activity marks']);
        }

        return ['type' => $type, 'marks' => $marks];
    }

    /**
     * @return array<string, list<int>>|null grade letter => reference vector (questionnaire order)
     */
    public function gradeReferences(): ?array
    {
        return $this->data['grade_reference']['vectors'] ?? null;
    }

    /**
     * @param  array<mixed>  $answers
     * @return array<string, int> validated answers in questionnaire order
     *
     * @throws InvalidScimAnswers
     */
    public function validate(array $answers): array
    {
        $errors = [];
        $clean = [];

        foreach ($this->allowedScores() as $key => $allowed) {
            $value = $answers[$key] ?? null;

            if ($value === null || $value === '') {
                $errors[$key] = 'required';

                continue;
            }

            if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
                $errors[$key] = 'must be an integer';

                continue;
            }

            $value = (int) $value;

            if (! in_array($value, $allowed, true)) {
                $errors[$key] = 'allowed values: '.implode(', ', $allowed);

                continue;
            }

            $clean[$key] = $value;
        }

        foreach (array_keys($answers) as $key) {
            if (! array_key_exists((string) $key, $this->allowedScores())) {
                $errors[(string) $key] = 'unknown item';
            }
        }

        if ($errors !== []) {
            throw new InvalidScimAnswers($errors);
        }

        return $clean;
    }
}
