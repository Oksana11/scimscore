{{-- SCIM questionnaire. Expects: $definition (App\Scoring\ScimDefinition); optional $prefill (draft values), $transferHistory.
     Answers posted as answers[key]; SCIM IV item 10 as transfer_type + transfer_marks[0..8]. --}}
@php $pre = $prefill ?? []; @endphp
<div class="space-y-5" data-scim-form>
    <div class="flex items-baseline justify-between">
        <h2 class="text-xl font-bold">SCIM {{ $definition->version->value }} Scores</h2>
        <span class="text-sm text-slate-500">{{ $definition->itemCount() }} items · {{ count($definition->sections()) }} domains · 0–100</span>
    </div>

    @foreach ($definition->sections() as $section)
        @php
            $max = $section['max'] ?? collect($section['items'])->sum(fn ($i) => max(array_column($i['options'], 'score')));
            $groups = collect($section['items'])->groupBy(fn ($i) => $i['group'] ?? '_'.$i['key']);
        @endphp
        <section class="card" data-scim-section>
            <div class="flex items-center justify-between border-b border-line pb-3">
                <h3 class="section-title">{{ $section['title'] }}</h3>
                <span class="text-sm text-slate-500">Subtotal <strong class="text-ink tabular-nums" data-section-sum>0</strong> / {{ $max }}</span>
            </div>

            <div class="mt-4 space-y-6">
                @foreach ($groups as $groupKey => $items)
                    @php $grouped = ! str_starts_with($groupKey, '_'); @endphp
                    @if (($items->first()['type'] ?? null) === 'transfer')
                        @include('assessments._transfer', ['item' => $items->first()])
                        @continue
                    @endif
                    <div @class(['rounded-2xl border border-line bg-slate-50/70 p-4 sm:p-5' => $grouped]) @if ($grouped) data-scim-group @endif>
                        @if ($grouped)
                            <p class="font-semibold text-brand" data-scim-group-title>{{ rtrim($items->first()['number'], 'AB') }}: {{ $groupKey }}</p>
                            @if (! empty($items->first()['group_description']))
                                <p class="mt-0.5 text-sm text-slate-500 italic">{{ $items->first()['group_description'] }}</p>
                            @endif
                            <div class="mb-3"></div>
                        @endif
                        <div @class(['grid gap-5 md:grid-cols-2' => $grouped, 'space-y-5' => ! $grouped])>
                            @foreach ($items as $item)
                                @php $field = 'answers.'.$item['key']; $value = old($field, $pre['answers'][$item['key']] ?? null); @endphp
                                <fieldset data-scim-item @error($field) aria-invalid="true" @enderror class="scroll-mt-28 rounded-xl aria-[invalid=true]:ring-2 aria-[invalid=true]:ring-red-300 aria-[invalid=true]:ring-offset-4">
                                    <legend class="mb-2 text-base font-semibold text-ink">
                                        {{ $grouped ? substr($item['number'], -1).'. '.$item['title'] : $item['number'].': '.$item['title'] }} <span class="req">*</span>
                                    </legend>
                                    @if (! empty($item['description']))
                                        <p class="-mt-1 mb-2 text-sm text-slate-500 italic">{{ $item['description'] }}</p>
                                    @endif
                                    <div class="space-y-1">
                                        @foreach ($item['options'] as $opt)
                                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-transparent px-3 py-2 text-base text-slate-700 hover:bg-slate-50 has-[:checked]:border-blue-200 has-[:checked]:bg-blue-50">
                                                <input type="radio" class="mt-1 size-4 shrink-0 accent-brand" name="answers[{{ $item['key'] }}]" value="{{ $opt['score'] }}"
                                                       @checked($value !== null && (string) $value === (string) $opt['score']) required>
                                                <span><span class="mr-1 font-mono font-semibold text-ink">{{ $opt['score'] }}:</span>{{ $opt['label'] }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    @error($field) <p class="field-error">{{ $message }}</p> @enderror
                                </fieldset>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach
</div>
