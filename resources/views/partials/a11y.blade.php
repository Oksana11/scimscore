{{-- Accessibility panel: text size, background, link underlines. Settings stay in this browser. --}}
<div class="fixed bottom-4 left-4 z-50 print:hidden" data-a11y>
    <div id="a11y-panel" class="mb-3 w-80 max-w-[calc(100vw-2rem)] rounded-2xl border border-line bg-white p-5 text-ink shadow-xl" role="dialog" aria-labelledby="a11y-title" hidden data-a11y-panel>
        <div class="flex items-center justify-between">
            <h2 id="a11y-title" class="text-lg font-bold">Accessibility</h2>
            <button type="button" class="rounded-lg px-2 py-1 text-2xl leading-none text-slate-500 hover:bg-slate-100 hover:text-ink" aria-label="Close" data-a11y-close>×</button>
        </div>

        <p class="mt-4 text-sm font-semibold text-slate-700">Text size</p>
        <div class="mt-2 flex items-center gap-2">
            <button type="button" class="btn-secondary w-14 text-lg" aria-label="Smaller text" data-a11y-size="-1">A−</button>
            <span class="flex-1 text-center text-lg font-semibold tabular-nums" aria-live="polite" data-a11y-size-value>100%</span>
            <button type="button" class="btn-secondary w-14 text-lg" aria-label="Larger text" data-a11y-size="1">A+</button>
        </div>

        <p class="mt-5 text-sm font-semibold text-slate-700">Background</p>
        <div class="mt-2 grid grid-cols-2 gap-2">
            @foreach (['' => ['Standard', 'bg-[#eef2f7] text-[#0f172a] border-[#cbd5e1]'], 'white' => ['High contrast', 'bg-[#fff] text-[#000] border-[#000]'], 'cream' => ['Cream', 'bg-[#f3ecd6] text-[#1f1a0e] border-[#d9c99a]'], 'dark' => ['Dark', 'bg-[#000] text-[#ffd60a] border-[#000]']] as $theme => [$label, $swatch])
                <button type="button" aria-pressed="false" data-a11y-theme="{{ $theme }}"
                        class="a11y-swatch flex min-h-12 items-center justify-center rounded-xl border-2 px-2 text-sm font-semibold {{ $swatch }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>

        <label class="mt-5 flex cursor-pointer items-center gap-3 text-sm font-semibold text-slate-700">
            <input type="checkbox" class="size-5 shrink-0 accent-brand" data-a11y-links> Underline links
        </label>
        <label class="mt-3 flex cursor-pointer items-start gap-3 text-sm font-semibold text-slate-700">
            <input type="checkbox" class="mt-0.5 size-5 shrink-0 accent-brand" data-a11y-speech>
            <span>Read aloud<span class="mt-0.5 block font-normal text-slate-500">Click any text to hear it; questionnaire items get a “Read” button. Esc stops.</span></span>
        </label>

        <button type="button" class="btn-link mt-5" data-a11y-reset>Reset all</button>
    </div>

    <button type="button" class="flex size-14 items-center justify-center rounded-full bg-brand text-white shadow-lg ring-4 ring-white hover:bg-brand-dark focus:ring-brand/40 focus:outline-none"
            aria-label="Accessibility settings" aria-expanded="false" aria-controls="a11y-panel" title="Accessibility" data-a11y-toggle>
        <svg aria-hidden="true" viewBox="0 0 24 24" class="size-8" fill="currentColor">
            <circle cx="12" cy="4" r="2"/>
            <path d="M20 8.5c0 .55-.42 1-.96 1.05L15 10v11a1 1 0 1 1-2 0v-5h-2v5a1 1 0 1 1-2 0V10l-4.04-.45A1.05 1.05 0 0 1 5.07 7.46L12 8.2l6.93-.74A1.05 1.05 0 0 1 20 8.5Z"/>
        </svg>
    </button>
</div>
