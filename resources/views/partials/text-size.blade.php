{{-- Text size switcher: normal / large / larger. $dark = on a dark header. --}}
@php $dark = $dark ?? false; @endphp
<div class="flex items-center gap-0.5 rounded-xl p-0.5 {{ $dark ? 'bg-white/10' : 'bg-slate-100' }} print:hidden" role="group" aria-label="Text size" data-text-size-switcher>
    @foreach (['' => ['text-sm', 'Normal text size'], 'lg' => ['text-base', 'Large text'], 'xl' => ['text-lg', 'Larger text']] as $size => [$class, $label])
        <button type="button" data-text-size-set="{{ $size }}" aria-pressed="false" title="{{ $label }}" aria-label="{{ $label }}"
                class="flex size-9 items-center justify-center rounded-lg font-bold {{ $class }} {{ $dark ? 'text-white/80 hover:bg-white/15 aria-pressed:bg-white aria-pressed:text-slate-900' : 'text-slate-600 hover:bg-white aria-pressed:bg-white aria-pressed:text-brand aria-pressed:shadow-sm' }}">A</button>
    @endforeach
</div>
