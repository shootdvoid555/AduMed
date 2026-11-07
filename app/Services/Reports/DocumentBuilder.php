<?php

namespace App\Services\Reports;

use App\Models\AcademicTerm;
use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Services\Reports\Definitions\OutbreakMonitoring;
use App\Support\AcademicYear;
use App\Support\Rbac\Role;
use App\Support\Reports\ReportRange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class DocumentBuilder
{
    public const PDF_ROW_CAP = 2000;

    public const XLSX_ROW_CAP = 10000;

    /** Owner decision: only the Director and doctors (physician, dentist) can approve. */
    public const APPROVER_ROLES = [Role::DIRECTOR, Role::PHYSICIAN, Role::DENTIST];

    /**
     * @param  list<array{title: string, columns: array, rows: array, note?: string, position?: 'before'|'after', sheet?: bool}>  $sections
     */
    public function build(ReportDefinition $def, array $filters, ?ReportRange $range, ?ReportRange $compareRange, ?int $clinicId, ?int $approverId, bool $showApproved, int $rowCap, array $sections = []): ReportDocument
    {
        $table = $this->tableData($def, $filters, $range, $compareRange, $clinicId);
        $rows = array_slice($table['rows'], 0, $rowCap);
        $totalRows = count($table['rows']);
        $user = auth()->user();
        $staff = $user?->clinicStaff;

        $filterLines = $this->filterLines($filters);
        $filterLines = array_merge($filterLines, $table['notes']);

        return new ReportDocument(
            title: $def->title(),
            schoolYearLine: $range ? $this->schoolYearLine($range) : '',
            rangeLine: trim(($range ? $range->label() : 'As of '.now()->format('M j, Y')).'  |  '.$this->branchLabel($clinicId)),
            compareLine: $table['compareLine'],
            filterLines: $filterLines,
            columns: $table['columns'],
            rows: $rows,
            totals: $table['totals'],
            generatedAt: CarbonImmutable::now(config('app.timezone')),
            generatedBy: $user?->name ?? 'Unknown',
            generatedByRole: Role::LABELS[$staff?->role ?? ''] ?? '',
            approvedBy: $showApproved ? $this->approver($approverId, $clinicId) : null,
            totalRows: $totalRows,
            truncated: $totalRows > $rowCap,
            sections: $sections,
        );
    }

    /**
     * The single source of truth for a report's main table: the normal
     * columns()/rows()/totals() shape, or the Current/Compared/Change/Change %
     * comparison shape when a compare range applies to this definition's main
     * table. Used by both build() (export) and ReportController (screen), so
     * all three outputs always agree.
     *
     * @return array{columns: array, rows: array, totals: ?array, compareLine: ?string, notes: list<string>}
     */
    public function tableData(ReportDefinition $def, array $filters, ?ReportRange $range, ?ReportRange $compareRange, ?int $clinicId): array
    {
        // Some definitions (e.g. FootTraffic) take the filters to vary their
        // column set; PHP allows the extra argument even for definitions
        // whose columns() does not declare it.
        $columns = $def->columns($filters);

        if (! $compareRange || ! $def->supportsCompare() || ! $def->comparesMainTable()) {
            $rows = $def->rows($filters, $range, $clinicId)->values();

            return [
                'columns' => $columns,
                'rows' => $rows->all(),
                'totals' => $this->totals($columns, $rows),
                'compareLine' => null,
                'notes' => [],
            ];
        }

        $current = $def->compareRows($filters, $range, $clinicId);
        $compared = $def->compareRows($filters, $compareRange, $clinicId);
        $table = $this->compareTable($current, $compared, $def->compareKey(), $columns[0]['label'], $def->compareValue());

        // Outbreak Monitoring's status column shows the current period's
        // status only, passed through rather than merged.
        if ($def instanceof OutbreakMonitoring) {
            $statusByKey = $current->keyBy($def->compareKey())->map(fn ($r) => $r['status'] ?? 'Not tracked');
            $table['columns'][] = ['key' => 'status', 'label' => 'Status', 'align' => 'center'];
            $table['rows'] = collect($table['rows'])->map(function ($row) use ($statusByKey, $def) {
                $row['status'] = $statusByKey[$row[$def->compareKey()]] ?? 'Not tracked';

                return $row;
            })->all();
        }

        return [
            'columns' => $table['columns'],
            'rows' => $table['rows'],
            'totals' => $table['totals'],
            'compareLine' => 'Compared with '.$compareRange->label(),
            'notes' => array_merge(
                $this->compareNotes($range, $compareRange),
                // Explains an all-zero Compared column: the numbers come from
                // the same live records, so zero means nothing was recorded.
                $compared->isEmpty() || (float) $compared->sum($def->compareValue()) === 0.0
                    ? ['No records were found in the compared period.']
                    : [],
            ),
        ];
    }

    /**
     * Shapes two row sets into the Current/Compared/Change/Change % table:
     * merges them via ComparisonMerger, then adds the column set and a
     * "Total recorded" totals row. Reused for a definition's main table
     * (tableData() above) and for a section compared on its own, such as
     * Provider Utilization's by-staff table.
     *
     * @return array{columns: array, rows: array, totals: ?array}
     */
    public function compareTable(Collection $current, Collection $compared, string $key, string $keyLabel, string $value): array
    {
        $merged = ComparisonMerger::merge($current, $compared, $key, $value);

        $columns = [
            ['key' => $key, 'label' => $keyLabel],
            ['key' => 'current', 'label' => 'Current', 'align' => 'right'],
            ['key' => 'compared', 'label' => 'Compared', 'align' => 'right'],
            ['key' => 'change', 'label' => 'Change', 'align' => 'right'],
            ['key' => 'change_pct', 'label' => 'Change %', 'align' => 'right'],
        ];

        $totalCurrent = (int) $merged->sum('current');
        $totalCompared = (int) $merged->sum('compared');
        $totals = $merged->isEmpty() ? null : [
            $key => 'Total recorded',
            'current' => $totalCurrent,
            'compared' => $totalCompared,
            'change' => $totalCurrent - $totalCompared,
            'change_pct' => $totalCompared === 0
                ? ($totalCurrent === 0 ? '0.0%' : 'New')
                : sprintf('%+.1f%%', ($totalCurrent - $totalCompared) / $totalCompared * 100),
        ];

        return [
            'columns' => $columns,
            'rows' => $merged->values()->all(),
            'totals' => $totals,
        ];
    }

    /** @return list<string> */
    private function compareNotes(?ReportRange $range, ?ReportRange $compareRange): array
    {
        if (! $range || ! $compareRange) {
            return [];
        }

        $notes = [];

        if ($range->overlaps($compareRange)) {
            $notes[] = 'The compared period overlaps the current period.';
        }

        if ($range->days() !== $compareRange->days()) {
            $notes[] = "The compared period has a different length ({$range->days()} days vs {$compareRange->days()} days).";
        }

        return $notes;
    }

    /**
     * Header and signature fields only, for the on-screen preview
     * (ReportCanvas). Deliberately does not call $def->rows(): the preview
     * does not need the row data twice (DataTable already has it from the
     * page's own rows prop), so this skips re-running the definition's query.
     *
     * @return array{schoolYearLine: string, rangeLine: string, compareLine: ?string, filterLines: list<string>, generatedAt: string, generatedBy: string, generatedByRole: string, approvedBy: array{name: string, role: string}|null}
     */
    public function meta(array $filters, ?ReportRange $range, ?ReportRange $compareRange, ?int $clinicId, ?int $approverId, bool $showApproved): array
    {
        $user = auth()->user();
        $staff = $user?->clinicStaff;

        $filterLines = $this->filterLines($filters);
        $compareLine = null;

        if ($compareRange) {
            $compareLine = 'Compared with '.$compareRange->label();
            $filterLines = array_merge($filterLines, $this->compareNotes($range, $compareRange));
        }

        return [
            'schoolYearLine' => $range ? $this->schoolYearLine($range) : '',
            'rangeLine' => trim(($range ? $range->label() : 'As of '.now()->format('M j, Y')).'  |  '.$this->branchLabel($clinicId)),
            'compareLine' => $compareLine,
            'filterLines' => $filterLines,
            'generatedAt' => CarbonImmutable::now(config('app.timezone'))->toIso8601String(),
            'generatedBy' => $user?->name ?? 'Unknown',
            'generatedByRole' => Role::LABELS[$staff?->role ?? ''] ?? '',
            'approvedBy' => $showApproved ? $this->approver($approverId, $clinicId) : null,
        ];
    }

    /**
     * Builds a ReportDocument from rows already prepared elsewhere (the
     * drill-through export), skipping the ReportDefinition entirely. Same
     * header and signature logic as build(), so the two exports match.
     */
    public function fromRows(
        string $title,
        ReportRange $range,
        array $columns,
        array $rows,
        int $totalRows,
        array $filterLines,
        ?int $approverId,
        bool $showApproved,
        ?string $branchLabel = null,
    ): ReportDocument {
        $user = auth()->user();
        $staff = $user?->clinicStaff;

        return new ReportDocument(
            title: $title,
            schoolYearLine: $this->schoolYearLine($range),
            rangeLine: trim($range->label().'  |  '.($branchLabel ?? 'All Branches')),
            compareLine: null,
            filterLines: $filterLines,
            columns: $columns,
            rows: $rows,
            totals: null,
            generatedAt: CarbonImmutable::now(config('app.timezone')),
            generatedBy: $user?->name ?? 'Unknown',
            generatedByRole: Role::LABELS[$staff?->role ?? ''] ?? '',
            approvedBy: $showApproved ? $this->approver($approverId) : null,
            totalRows: $totalRows,
            truncated: count($rows) < $totalRows,
        );
    }

    /** Server lookup by id. The client never sends a name. */
    private function approver(?int $id, ?int $clinicId = null): ?array
    {
        $q = ClinicStaff::query()->with('user:id,name')->where('is_active', true)
            ->whereIn('role', self::APPROVER_ROLES);   // an id outside these roles is ignored
        if ($clinicId !== null) {
            $q->where(fn ($q) => $q->where('clinic_id', $clinicId)->orWhereNull('clinic_id'));
        }
        $staff = ($id ? (clone $q)->find($id) : null) ?? (clone $q)->where('role', Role::DIRECTOR)->first();

        return $staff?->user ? ['name' => $staff->user->name, 'role' => Role::LABELS[$staff->role] ?? ''] : null;
    }

    /** Eligible staff for the dropdown, Director first as the default. */
    public static function approvers(?int $clinicId = null): array
    {
        $q = ClinicStaff::query()->with('user:id,name')->where('is_active', true)
            ->whereIn('role', self::APPROVER_ROLES);
        if ($clinicId !== null) {
            $q->where(fn ($q) => $q->where('clinic_id', $clinicId)->orWhereNull('clinic_id'));
        }
        $list = $q->get()
            ->filter(fn ($s) => $s->user)
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->user->name, 'role' => $s->role, 'role_label' => Role::LABELS[$s->role] ?? ucfirst((string) $s->role)])
            ->sortBy(fn ($a) => [$a['role'] === Role::DIRECTOR ? 0 : 1, $a['name']])
            ->values();

        return ['list' => $list->all(), 'default_id' => $list->firstWhere('role', Role::DIRECTOR)['id'] ?? null];
    }

    private function schoolYearLine(ReportRange $r): string
    {
        $term = AcademicTerm::query()->whereDate('start_date', '<=', $r->start)->whereDate('end_date', '>=', $r->end)->first();

        return $term
            ? "S.Y. {$term->school_year}, {$term->semester}"
            : 'S.Y. '.AcademicYear::forDate($r->start);
    }

    // Owner decision: when no single branch is selected the label is "All Branches" on every report
    // (including the 'selectable' scope reports: disease-trend, outbreak-monitoring).
    private function branchLabel(?int $clinicId): string
    {
        return $clinicId ? (Clinic::whereKey($clinicId)->value('name') ?? 'Selected branch') : 'All Branches';
    }

    private function filterLines(array $f): array
    {
        $lines = [];
        foreach (['category' => 'Category', 'stock_status' => 'Stock', 'college' => 'College or office', 'compliance_status' => 'Status', 'academic_year' => 'Academic year'] as $k => $label) {
            if (! empty($f[$k]) && $f[$k] !== 'all') {
                $lines[] = "{$label}: ".ucfirst(str_replace('_', ' ', (string) $f[$k]));
            }
        }

        // Exact wording to match Foot Traffic's on-screen source toggle subtitle.
        $sourceLabel = match ($f['source'] ?? null) {
            'online' => 'Online appointments only',
            'walk_in' => 'Walk-ins only',
            default => null,
        };
        if ($sourceLabel) {
            $lines[] = $sourceLabel;
        }

        if (! empty($f['expiry_window']) && ! empty($f['expiry_from']) && ! empty($f['expiry_to'])) {
            $windowLabel = match ($f['expiry_window']) {
                'next_week' => 'Next week',
                'next_month' => 'Next month',
                '3_months' => '3 months',
                '6_months' => '6 months',
                '12_months' => '12 months',
                'custom' => 'Custom range',
                default => $f['expiry_window'],
            };
            $from = CarbonImmutable::parse($f['expiry_from'])->format('M j, Y');
            $to = CarbonImmutable::parse($f['expiry_to'])->format('M j, Y');
            $lines[] = "Expiring from {$from} to {$to} ({$windowLabel})";
        }

        return $lines;
    }

    private function totals(array $columns, $rows): ?array
    {
        $sum = array_filter($columns, fn ($c) => ! empty($c['total']));
        if ($sum === [] || $rows->isEmpty()) {
            return null;
        }
        $t = [$columns[0]['key'] => 'Total'];
        foreach ($sum as $c) {
            $t[$c['key']] = $rows->sum($c['key']);
        }

        return $t;
    }
}
