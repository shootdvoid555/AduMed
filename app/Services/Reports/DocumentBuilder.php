<?php

namespace App\Services\Reports;

use App\Models\AcademicTerm;
use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Support\AcademicYear;
use App\Support\Rbac\Role;
use App\Support\Reports\ReportRange;
use Carbon\CarbonImmutable;

final class DocumentBuilder
{
    public const PDF_ROW_CAP = 2000;

    public const XLSX_ROW_CAP = 10000;

    /** Owner decision: only the Director and doctors (physician, dentist) can approve. */
    public const APPROVER_ROLES = [Role::DIRECTOR, Role::PHYSICIAN, Role::DENTIST];

    /**
     * @param  list<array{title: string, columns: array, rows: array, note?: string, position?: 'before'|'after', sheet?: bool}>  $sections
     */
    public function build(ReportDefinition $def, array $filters, ?ReportRange $range, ?int $clinicId, ?int $approverId, bool $showApproved, int $rowCap, array $sections = []): ReportDocument
    {
        $all = $def->rows($filters, $range, $clinicId)->values();
        $rows = $all->take($rowCap)->all();
        $user = auth()->user();
        $staff = $user?->clinicStaff;
        // Some definitions (e.g. FootTraffic) take the filters to vary their
        // column set; PHP allows the extra argument even for definitions
        // whose columns() does not declare it.
        $columns = $def->columns($filters);

        return new ReportDocument(
            title: $def->title(),
            schoolYearLine: $range ? $this->schoolYearLine($range) : '',
            rangeLine: trim(($range ? $range->label() : 'As of '.now()->format('M j, Y')).'  |  '.$this->branchLabel($clinicId)),
            compareLine: null,
            filterLines: $this->filterLines($filters),
            columns: $columns,
            rows: $rows,
            totals: $this->totals($columns, $all),
            generatedAt: CarbonImmutable::now(config('app.timezone')),
            generatedBy: $user?->name ?? 'Unknown',
            generatedByRole: Role::LABELS[$staff?->role ?? ''] ?? '',
            approvedBy: $showApproved ? $this->approver($approverId) : null,
            totalRows: $all->count(),
            truncated: $all->count() > $rowCap,
            sections: $sections,
        );
    }

    /**
     * Header and signature fields only, for the on-screen preview
     * (ReportCanvas). Deliberately does not call $def->rows(): the preview
     * does not need the row data twice (DataTable already has it from the
     * page's own rows prop), so this skips re-running the definition's query.
     *
     * @return array{schoolYearLine: string, rangeLine: string, filterLines: list<string>, generatedAt: string, generatedBy: string, generatedByRole: string, approvedBy: array{name: string, role: string}|null}
     */
    public function meta(array $filters, ?ReportRange $range, ?int $clinicId, ?int $approverId, bool $showApproved): array
    {
        $user = auth()->user();
        $staff = $user?->clinicStaff;

        return [
            'schoolYearLine' => $range ? $this->schoolYearLine($range) : '',
            'rangeLine' => trim(($range ? $range->label() : 'As of '.now()->format('M j, Y')).'  |  '.$this->branchLabel($clinicId)),
            'filterLines' => $this->filterLines($filters),
            'generatedAt' => CarbonImmutable::now(config('app.timezone'))->toIso8601String(),
            'generatedBy' => $user?->name ?? 'Unknown',
            'generatedByRole' => Role::LABELS[$staff?->role ?? ''] ?? '',
            'approvedBy' => $showApproved ? $this->approver($approverId) : null,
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
            rangeLine: trim($range->label().'  |  '.($branchLabel ?? 'All Satellites')),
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
    private function approver(?int $id): ?array
    {
        $q = ClinicStaff::query()->with('user:id,name')->where('is_active', true)
            ->whereIn('role', self::APPROVER_ROLES);   // an id outside these roles is ignored
        $staff = ($id ? (clone $q)->find($id) : null) ?? (clone $q)->where('role', Role::DIRECTOR)->first();

        return $staff?->user ? ['name' => $staff->user->name, 'role' => Role::LABELS[$staff->role] ?? ''] : null;
    }

    /** Eligible staff for the dropdown, Director first as the default. */
    public static function approvers(): array
    {
        $list = ClinicStaff::query()->with('user:id,name')->where('is_active', true)
            ->whereIn('role', self::APPROVER_ROLES)->get()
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

    // Owner decision: when no single branch is selected the label is "All Satellites" on every report
    // (including the 'selectable' scope reports: disease-trend, outbreak-monitoring).
    private function branchLabel(?int $clinicId): string
    {
        return $clinicId ? (Clinic::whereKey($clinicId)->value('name') ?? 'Selected branch') : 'All Satellites';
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
