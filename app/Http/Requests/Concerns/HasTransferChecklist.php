<?php

namespace App\Http\Requests\Concerns;

/**
 * SCIM IV item 10 fields: transfer_type (wc|walk) and transfer_marks[0..8] (checkboxes, value 1).
 * Only shape is checked here; ScimDefinition::validateTransfer() is the authority.
 */
trait HasTransferChecklist
{
    /**
     * @return array<string, mixed>
     */
    protected function transferRules(): array
    {
        return [
            'transfer_type' => ['nullable', 'string', 'in:wc,walk'],
            'transfer_marks' => ['nullable', 'array:0,1,2,3,4,5,6,7,8'],
            'transfer_marks.*' => ['in:0,1'],
        ];
    }

    /**
     * @return array{type: string|null, marks: list<bool>}
     */
    public function transfer(): array
    {
        $marks = (array) ($this->validated('transfer_marks') ?? []);

        return [
            'type' => $this->validated('transfer_type'),
            'marks' => array_map(fn (int $i) => (string) ($marks[$i] ?? '0') === '1', range(0, 8)),
        ];
    }
}
