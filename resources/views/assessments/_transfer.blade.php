{{-- SCIM IV item 10: patient type + checklist of 9 activities, with previous screenings (read only).
     Expects: $item; optional $pre (draft values), $transferHistory (type => list of {date, score, marks}). --}}
@php
    $history = $transferHistory ?? [];
    $type = old('transfer_type', $pre['transfer']['type'] ?? null);
    $hasOld = old('scim_version') !== null;
    $oldMarks = (array) old('transfer_marks', []);
    $marks = $hasOld
        ? array_map(fn ($i) => (string) ($oldMarks[$i] ?? '0') === '1', range(0, 8))
        : ($pre['transfer']['marks'] ?? array_fill(0, 9, false));
    $currentDate = \Illuminate\Support\Carbon::make(old('assessed_on', $pre['assessed_on'] ?? now()->toDateString()))?->format('j M Y');
@endphp
<fieldset data-scim-item data-transfer data-score-map="{{ json_encode($item['score_map']) }}" @error('answers.q10') aria-invalid="true" @enderror
          class="scroll-mt-28 rounded-xl aria-[invalid=true]:ring-2 aria-[invalid=true]:ring-red-300 aria-[invalid=true]:ring-offset-4">
    <legend class="sr-only">{{ $item['number'] }}: {{ $item['title'] }}</legend>
    <div class="flex items-start justify-between gap-3">
        <p class="text-[15px] font-semibold text-ink" aria-hidden="true">{{ $item['number'] }}: {{ $item['title'] }} <span class="req">*</span></p>
        <span class="max-w-[45%] rounded-xl bg-amber-50 px-3 py-1 text-right text-xs font-medium text-amber-800" data-transfer-badge @if ($type) hidden @endif>Select a patient type to show the transfer activities</span>
    </div>
    <p class="mt-1 mb-3 text-sm text-slate-500 italic">{{ $item['description'] }}</p>

    <div class="flex flex-wrap gap-2">
        @foreach ($item['patient_types'] as $pt)
            <label class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-xl border border-line px-4 py-2 text-[15px] font-medium text-slate-700 hover:bg-slate-50 has-[:checked]:border-blue-200 has-[:checked]:bg-blue-50 has-[:checked]:text-ink">
                <input type="radio" class="size-4 shrink-0 accent-brand" name="transfer_type" value="{{ $pt['key'] }}" data-transfer-type @checked($type === $pt['key']) required>
                {{ $pt['label'] }}
            </label>
        @endforeach
    </div>
    <p class="mt-2 text-sm text-slate-500">{{ $item['instruction'] }}</p>

    @foreach ($item['patient_types'] as $pt)
        @php $active = $type === $pt['key']; $prev = $history[$pt['key']] ?? []; @endphp
        <div class="mt-4" data-transfer-panel="{{ $pt['key'] }}" @unless ($active) hidden @endunless>
            <div class="overflow-x-auto rounded-xl border border-line">
                <table class="w-full min-w-max text-sm">
                    <thead class="bg-slate-50 text-left">
                        <tr>
                            <th class="px-4 py-2.5 font-semibold text-ink">Activity</th>
                            @foreach ($prev as $h)
                                <th class="px-3 py-2.5 text-center font-normal whitespace-nowrap text-slate-500">
                                    <span class="block font-semibold text-slate-600">{{ $h['date']->format('j M Y') }}</span>
                                    Previous · Score {{ $h['score'] }}
                                </th>
                            @endforeach
                            <th class="px-3 py-2.5 text-center font-normal whitespace-nowrap text-brand">
                                <span class="block font-semibold" data-transfer-date>{{ $currentDate }}</span>
                                Current · Score <span data-transfer-score>0</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($pt['activities'] as $i => $activity)
                            <tr class="has-[:checked]:bg-blue-50">
                                <td class="px-4 py-1.5 text-slate-700">{{ $activity }}</td>
                                @foreach ($prev as $h)
                                    <td class="px-3 py-1.5 text-center">
                                        @if ($h['marks'][$i] ?? false)
                                            <span class="font-bold text-brand" aria-label="Independent">✓</span>
                                        @else
                                            <span class="text-slate-400" aria-label="Not independent">—</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="p-0 text-center">
                                    <label class="flex min-h-10 min-w-11 cursor-pointer items-center justify-center">
                                        <input type="checkbox" class="size-5 shrink-0 accent-brand" name="transfer_marks[{{ $i }}]" value="1" data-transfer-mark
                                               aria-label="Independent: {{ $activity }}" @checked($active && ($marks[$i] ?? false)) @disabled(! $active)>
                                    </label>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-slate-500">{{ $item['score_note'] }}</p>
            <p class="mt-1 font-bold text-ink">Score: <span data-transfer-score>0</span></p>
        </div>
    @endforeach
    @error('answers.q10') <p class="field-error">{{ $message }}</p> @enderror
</fieldset>
