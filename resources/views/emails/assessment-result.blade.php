@php $r = $assessment->result; @endphp
<!DOCTYPE html>
<html lang="en">
<body style="margin:0;padding:24px;background:#f8fafc;font-family:Arial,Helvetica,sans-serif;color:#0f172a">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px">
    <tr><td style="padding:24px">
        <p style="margin:0 0 4px;font-weight:bold">SCIMSCORE</p>
        <h1 style="margin:0 0 16px;font-size:20px">{{ $tpl->heading }} · SCIM {{ $assessment->scim_version->value }}</h1>
        @if ($assessment->patient_code)
            <p style="margin:0 0 12px;font-size:14px">Patient code: <strong>{{ $assessment->patient_code }}</strong></p>
        @endif
        @if ($assessment->patient)
            <p style="margin:0 0 12px;font-size:14px">
                Patient: <strong>{{ $assessment->patient->system_id }}</strong> · Research ID <strong>{{ $assessment->patient->research_id }}</strong>
            </p>
        @endif
        @php
            $cell = 'padding:6px 0;border-top:1px solid #e2e8f0;vertical-align:top';
            $sections = collect($definition->sections())->keyBy('key');
            $max = fn ($key, $default) => $sections[$key]['max'] ?? $default;
        @endphp
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;border-collapse:collapse">
            <tr><td style="padding:6px 0">Assessment date</td><td align="right" style="padding:6px 0">{{ $assessment->assessed_on->format('d M Y') }}</td></tr>
            <tr><td style="padding:6px 0">Patient</td><td align="right" style="padding:6px 0">{{ $assessment->gender->label() }}, {{ $assessment->age }} y · {{ $assessment->nli?->value }} · AIS {{ $assessment->ais?->value }} · AMS {{ $assessment->ams ?? '—' }}</td></tr>
            @if ($assessment->etiology)
                <tr><td style="padding:6px 0">Etiology</td><td align="right" style="padding:6px 0">{{ $assessment->etiology->label() }}</td></tr>
            @endif
            @if ($assessment->examiner)
                <tr><td style="padding:6px 0">Examiner</td><td align="right" style="padding:6px 0">{{ $assessment->examiner }}</td></tr>
            @endif
            <tr><td style="{{ $cell }}">Self-Care</td><td align="right" style="{{ $cell }}">{{ $r->self_care }} / {{ $max('self_care', 20) }} · SCI-ARMI {{ $r->sciarmi_self_care ?? '—' }}</td></tr>
            <tr><td style="padding:6px 0">Respiration and Sphincter Management</td><td align="right" style="padding:6px 0">{{ $r->respiration_sphincter }} / {{ $max('respiration_sphincter', 40) }} · SCI-ARMI {{ $r->sciarmi_respiration_sphincter ?? '—' }}</td></tr>
            <tr><td style="padding:6px 0">Mobility</td><td align="right" style="padding:6px 0">{{ $r->mobility }} / {{ $max('mobility', 40) }} · SCI-ARMI {{ $r->sciarmi_mobility ?? '—' }}</td></tr>
            <tr><td style="{{ $cell }}"><strong>SCIM total</strong></td><td align="right" style="{{ $cell }}"><strong>{{ $r->total }} / 100</strong></td></tr>
            <tr><td style="padding:6px 0"><strong>SCI-ARMI</strong></td><td align="right" style="padding:6px 0"><strong>{{ $r->sciarmi_total ?? '—' }}</strong></td></tr>
            @if ($definition->gradeReferences() !== null)
                <tr><td style="padding:6px 0"><strong>SCIM grade</strong></td><td align="right" style="padding:6px 0"><strong>{{ $r->grade ?? '—' }}</strong></td></tr>
            @endif
        </table>

        <h2 style="margin:24px 0 8px;font-size:16px">Answers</h2>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:13px;border-collapse:collapse">
            @foreach ($definition->sections() as $section)
                <tr><td colspan="2" style="padding:12px 0 4px;font-weight:bold;color:#1d4ed8">{{ $section['title'] }}</td></tr>
                @foreach ($section['items'] as $item)
                    @php
                        $score = $assessment->answers[$item['key']] ?? null;
                        $label = isset($item['options'])
                            ? (collect($item['options'])->firstWhere('score', $score)['label'] ?? '—')
                            : ($assessment->transferSummary() ?? '—');
                    @endphp
                    <tr>
                        <td style="{{ $cell }};padding-right:12px">
                            <strong>{{ $item['number'] }}. {{ isset($item['group']) ? \Illuminate\Support\Str::before($item['group'], ' (').' — ' : '' }}{{ $item['title'] }}</strong><br>
                            <span style="color:#475569">{{ $label }}</span>
                        </td>
                        <td align="right" style="{{ $cell }};white-space:nowrap;font-weight:bold">{{ $score ?? '—' }}</td>
                    </tr>
                @endforeach
            @endforeach
        </table>
        <p style="margin:16px 0 0;font-size:12px;color:#64748b">The same report is attached as a PDF.</p>
    </td></tr>
</table>
@foreach ($tpl->paragraphs as $p)
    <p style="max-width:600px;margin:12px auto 0;font-size:13px;color:#334155">{{ $p }}</p>
@endforeach
@include('emails._footer', ['width' => 600])
</body>
</html>
