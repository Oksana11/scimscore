<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>SCIM assessment</title>
    @include('pdf._style')
</head>
<body>
@php $r = $assessment->result; @endphp
<div class="footer">SCIMSCORE · generated {{ now()->format('d M Y H:i') }} UTC · algorithm {{ $assessment->calc_version }}</div>

<h1>SCIM {{ $assessment->scim_version->value }} assessment</h1>
<p class="muted" style="margin: 0 0 2px;">
    @if ($assessment->patient)
        {{ $assessment->is_first ? 'First assessment' : 'Follow-up assessment' }}
    @else
        Quick assessment
    @endif
</p>
<p class="ident">
    @if ($assessment->patient)
        Patient {{ $assessment->patient->system_id }} · Research ID {{ $assessment->patient->research_id }}
    @else
        Patient code: {{ $assessment->patient_code ?? '—' }}
    @endif
</p>

<table>
    <tr><th>Assessment date</th><td>{{ $assessment->assessed_on->format('d M Y') }}</td>
        <th>Gender / age</th><td>{{ $assessment->gender->label() }}, {{ $assessment->age }} y</td></tr>
    <tr><th>Neurological level</th><td>{{ $assessment->nli?->value ?? '—' }}</td>
        <th>AIS / AMS</th><td>{{ $assessment->ais?->value ?? '—' }} / {{ $assessment->ams ?? '—' }}</td></tr>
    @if ($assessment->examiner)<tr><th>Examiner</th><td colspan="3">{{ $assessment->examiner }}</td></tr>@endif
    @if ($assessment->etiology)<tr><th>Etiology</th><td colspan="3">{{ $assessment->etiology->label() }}</td></tr>@endif
</table>

<h2>Result</h2>
<table>
    <tr><th></th><th class="num">Score</th><th class="num">SCI-ARMI</th></tr>
    <tr><td>Self-Care</td><td class="num">{{ $r->self_care }} / 20</td><td class="num">{{ $r->sciarmi_self_care ?? '—' }}</td></tr>
    <tr><td>Respiration and Sphincter Management</td><td class="num">{{ $r->respiration_sphincter }} / 40</td><td class="num">{{ $r->sciarmi_respiration_sphincter ?? '—' }}</td></tr>
    <tr><td>Mobility</td><td class="num">{{ $r->mobility }} / 40</td><td class="num">{{ $r->sciarmi_mobility ?? '—' }}</td></tr>
    <tr><td class="big">SCIM total</td><td class="num big">{{ $r->total }} / 100</td><td class="num big">{{ $r->sciarmi_total ?? '—' }}</td></tr>
    @if ($definition->gradeReferences() !== null)
        <tr><td class="big">SCIM grade</td><td class="num big" colspan="2">{{ $r->grade ?? '—' }}</td></tr>
    @endif
</table>

<h2>Answers</h2>
<table>
    <tr><th>Item</th><th class="num">Score</th><th>Answer</th></tr>
    @foreach ($definition->sections() as $section)
        <tr><td colspan="3"><strong>{{ $section['title'] }}</strong></td></tr>
        @foreach ($section['items'] as $item)
            @php $score = $assessment->answers[$item['key']] ?? null; @endphp
            <tr>
                <td>{{ $item['number'] }}. {{ isset($item['group']) ? \Illuminate\Support\Str::before($item['group'], ' (').' — ' : '' }}{{ \Illuminate\Support\Str::limit($item['title'], 70) }}</td>
                <td class="num">{{ $score }}</td>
                <td>{{ isset($item['options']) ? (collect($item['options'])->firstWhere('score', $score)['label'] ?? '—') : ($assessment->transferSummary() ?? '—') }}</td>
            </tr>
        @endforeach
    @endforeach
</table>
</body>
</html>
