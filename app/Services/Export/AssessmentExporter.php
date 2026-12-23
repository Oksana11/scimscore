<?php

namespace App\Services\Export;

use App\Enums\ScimVersion;
use App\Models\Assessment;
use App\Scoring\ScimDefinition;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Http\Response;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PDF, Excel and CSV exports. Contents are minimised per audience:
 *   MODE_USER  — the doctor's own data: System ID + their own Research ID;
 *   MODE_QUICK — anonymous quick assessment: the caregiver's own patient code only;
 *   MODE_ADMIN — research export: System ID, institution, country, profession; never Research ID or alias.
 * Text is always written as text: in Excel as typed string cells, in CSV with a leading
 * apostrophe for values starting with = + - @ (spreadsheet formula injection).
 */
final class AssessmentExporter
{
    public const MODE_USER = 'user';

    public const MODE_QUICK = 'quick';

    public const MODE_ADMIN = 'admin';

    /** SCIM III item answers (columns V1–V19). */
    private const ITEM_KEYS = ['v1', 'v2', 'v3', 'v4', 'v5', 'v6', 'v7', 'v8', 'v9', 'v10', 'v11', 'v12', 'v13', 'v14', 'v15', 'v16', 'v17', 'v18', 'v19'];

    /** SCIM IV item answers (columns Q1–Q14; Q10 is the computed transfer score). */
    private const IV_KEYS = ['q1', 'q2A', 'q2B', 'q3A', 'q3B', 'q4', 'q5', 'q6', 'q7', 'q8', 'q9', 'q10', 'q11', 'q12', 'q13', 'q14'];

    /**
     * @param  iterable<Assessment>  $assessments  with result (+ patient; + user.profile relations for admin)
     */
    public function xlsx(iterable $assessments, string $filename, string $mode = self::MODE_USER, ?array $versions = null): StreamedResponse
    {
        $versions = $this->versions($versions);

        return response()->streamDownload(function () use ($assessments, $mode, $versions) {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $writer->getCurrentSheet()->setName('Assessments');
            $writer->addRow(Row::fromValues($this->header($mode, $versions), (new Style)->setFontBold()));

            foreach ($assessments as $a) {
                $writer->addRow(new Row(array_map(
                    fn ($v) => is_int($v) || is_float($v) ? new NumericCell($v, null) : new StringCell((string) $v, null),
                    $this->values($a, $mode, $versions),
                )));
            }

            $writer->close();
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * @param  iterable<Assessment>  $assessments
     */
    public function csv(iterable $assessments, string $filename, string $mode = self::MODE_ADMIN, ?array $versions = null): StreamedResponse
    {
        $versions = $this->versions($versions);

        return CsvWriter::download($filename, $this->header($mode, $versions), (function () use ($assessments, $mode, $versions) {
            foreach ($assessments as $a) {
                yield $this->values($a, $mode, $versions);
            }
        })());
    }

    public function pdf(Assessment $assessment, string $filename): Response
    {
        return $this->assessmentPdf($assessment)->download($filename);
    }

    /**
     * PDF of one assessment as bytes (email attachment).
     */
    public function pdfContent(Assessment $assessment): string
    {
        return $this->assessmentPdf($assessment)->output();
    }

    private function assessmentPdf(Assessment $assessment): DomPdf
    {
        return Pdf::loadView('pdf.assessment', [
            'assessment' => $assessment,
            'definition' => ScimDefinition::for($assessment->scim_version),
        ])->setPaper('a4');
    }

    /**
     * @param  iterable<Assessment>  $assessments
     * @param  array<string, mixed>  $filters
     */
    public function pdfList(iterable $assessments, array $filters, string $filename): Response
    {
        return Pdf::loadView('pdf.assessments', ['assessments' => $assessments, 'filters' => $filters])
            ->setPaper('a4', 'landscape')
            ->download($filename);
    }

    /**
     * Versions whose item columns go into the file: only those present in it
     * (SCIM III: V1–V19 and Grade; SCIM IV: Q1–Q14 and item 10 details). Null = all.
     *
     * @param  iterable<ScimVersion|string>|null  $versions
     * @return list<ScimVersion>
     */
    public function versions(?iterable $versions): array
    {
        if ($versions === null) {
            return ScimVersion::cases();
        }

        $out = [];
        foreach ($versions as $v) {
            $v = $v instanceof ScimVersion ? $v : ScimVersion::tryFrom((string) $v);
            if ($v !== null) {
                $out[$v->value] = $v;
            }
        }

        return array_values($out) ?: ScimVersion::cases();
    }

    /**
     * @param  list<ScimVersion>|null  $versions
     * @return list<string>
     */
    public function header(string $mode, ?array $versions = null): array
    {
        $versions = $this->versions($versions);
        $iii = in_array(ScimVersion::III, $versions, true);
        $iv = in_array(ScimVersion::IV, $versions, true);

        return array_merge(
            match ($mode) {
                self::MODE_USER => ['System ID', 'Research ID'],
                self::MODE_ADMIN => ['System ID', 'Source', 'Institution', 'ROR ID', 'Country', 'Profession'],
                default => ['Patient code'],
            },
            ['Assessment date', 'SCIM version', 'Type', 'Gender', 'Year of birth', 'Age', 'Neurological level', 'AIS', 'AMS', 'Etiology'],
            $iii ? array_map('strtoupper', self::ITEM_KEYS) : [],
            $iv ? array_map('strtoupper', self::IV_KEYS) : [],
            $iv ? ['Q10 patient type', 'Q10 activities 1–9 (1 = independent)'] : [],
            ['Self-care', 'Respiration & sphincter', 'Mobility', 'SCIM total', 'SCI-ARMI',
                'SCI-ARMI self-care', 'SCI-ARMI respiration & sphincter', 'SCI-ARMI mobility'],
            $iii ? ['Grade'] : [],
            ['Algorithm'],
        );
    }

    /**
     * @param  list<ScimVersion>|null  $versions  same as for header()
     * @return list<int|float|string|null>
     */
    public function values(Assessment $a, string $mode, ?array $versions = null): array
    {
        $versions = $this->versions($versions);
        $iii = in_array(ScimVersion::III, $versions, true);
        $iv = in_array(ScimVersion::IV, $versions, true);

        $r = $a->result;
        $profile = $mode === self::MODE_ADMIN ? $a->user?->profile : null;
        // Account assessments: the doctor's profile; quick assessments: caregiver details given in step 1.
        $institution = $mode === self::MODE_ADMIN ? ($a->patient?->institution ?? $profile?->institution ?? $a->caregiverInstitution) : null;

        $prefix = match ($mode) {
            self::MODE_USER => [$a->patient?->system_id, $a->patient?->research_id],
            self::MODE_ADMIN => [
                $a->patient?->system_id,
                $a->source->value,
                $institution?->name,
                $institution?->ror_id,
                $profile?->country_code ?? $a->caregiver_country_code,
                $profile?->profession?->name ?? $a->caregiverProfession?->name,
            ],
            default => [$a->patient_code],
        };

        $keys = [...($iii ? self::ITEM_KEYS : []), ...($iv ? self::IV_KEYS : [])];
        $items = array_map(fn ($k) => isset($a->answers[$k]) ? (int) $a->answers[$k] : null, $keys);
        $transfer = ! $iv ? [] : (is_array($a->transfer)
            ? [$a->transfer['type'], implode('', array_map(fn ($m) => $m ? '1' : '0', $a->transfer['marks']))]
            : [null, null]);

        return array_merge($prefix, [
            $a->assessed_on->toDateString(),
            $a->scim_version->value,
            $a->patient_id === null ? ucfirst($a->source->value) : ($a->is_first ? 'First' : 'Follow-up'),
            $a->gender->label(),
            $a->patient?->birth_year,
            $a->age,
            $a->nli?->value,
            $a->ais?->value,
            $a->ams,
            $a->etiology?->label(),
        ], $items, $transfer, [
            $r->self_care,
            $r->respiration_sphincter,
            $r->mobility,
            $r->total,
            $r->sciarmi_total === null ? null : (float) $r->sciarmi_total,
            $r->sciarmi_self_care === null ? null : (float) $r->sciarmi_self_care,
            $r->sciarmi_respiration_sphincter === null ? null : (float) $r->sciarmi_respiration_sphincter,
            $r->sciarmi_mobility === null ? null : (float) $r->sciarmi_mobility,
        ], $iii ? [$r->grade] : [], [
            $a->calc_version,
        ]);
    }
}
