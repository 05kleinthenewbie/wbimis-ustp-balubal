<?php

namespace App\Http\Controllers\IctSupport;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Campus;
use App\Models\DefectiveEquipment;
use App\Models\Department;
use App\Models\IctServiceCategory;
use App\Models\JobRequest;
use App\Models\SystemSetting;
use App\Models\TechnicalReport;
use App\Models\User;
use App\Services\IctSupport\WorkingHoursSlaService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class IctSupportReportController extends Controller
{
    /**
     * Display Technical and Management Reports with date, category, department, and status filters.
     */
    public function index(Request $request, WorkingHoursSlaService $slaService): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(
            $user->isAdministrator() || $user->isDesignatedTechnician(),
            403,
            'Only authorized ICT administrators and technical staff can access ICT Support reports.',
        );

        $filters = $this->resolveFilters($request);
        $reportData = $this->buildReportPayload($user, $filters, $slaService);

        return Inertia::render('ict-support/reports/index', [
            ...$reportData,
            'categories' => IctServiceCategory::active()->get(['id', 'name']),
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'statuses' => JobRequest::STATUSES,
            'isAdmin' => $user->isAdministrator(),
        ]);
    }

    /**
     * Render a clean printable view suitable for Save-as-PDF printing.
     */
    public function print(Request $request, WorkingHoursSlaService $slaService): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(
            $user->isAdministrator() || $user->isDesignatedTechnician(),
            403,
            'Only authorized ICT administrators and technical staff can export ICT Support reports.',
        );

        $filters = $this->resolveFilters($request);
        $reportData = $this->buildReportPayload($user, $filters, $slaService);

        AuditLog::record(
            'Generated printable ICT Support PDF report view',
            'ict_support_reports',
            null,
            "Period {$filters['date_from']} to {$filters['date_to']}",
            null,
            $filters,
            $user->id,
        );

        return Inertia::render('ict-support/reports/print', [
            ...$reportData,
            'isAdmin' => $user->isAdministrator(),
        ]);
    }

    /**
     * Export privacy-safe ICT Technical Support reports to CSV or Excel SpreadsheetML (.xls).
     */
    public function export(Request $request, WorkingHoursSlaService $slaService): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(
            $user->isAdministrator() || $user->isDesignatedTechnician(),
            403,
            'Only authorized ICT administrators and technical staff can export ICT Support reports.',
        );

        $format = strtolower((string) $request->query('format', 'csv'));
        if (! in_array($format, ['csv', 'excel'], true)) {
            $format = 'csv';
        }

        $filters = $this->resolveFilters($request);
        $reportData = $this->buildReportPayload($user, $filters, $slaService);

        AuditLog::record(
            "Exported ICT Technical Support report ({$format})",
            'ict_support_reports',
            null,
            "Period {$filters['date_from']} to {$filters['date_to']}",
            null,
            $filters,
            $user->id,
        );

        $rows = $this->flattenExportRows($reportData);
        $timestamp = now()->format('Ymd-His');

        if ($format === 'excel') {
            $xml = $this->buildSpreadsheetMlXml($rows);

            return response()->streamDownload(function () use ($xml): void {
                echo $xml;
            }, "ict-support-report-{$timestamp}.xls", [
                'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            ]);
        }

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($handle, $row, ',', '"', '\\');
            }
            fclose($handle);
        }, "ict-support-report-{$timestamp}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array{date_from: string, date_to: string, category_id: string, department_id: string, status: string}
     */
    private function resolveFilters(Request $request): array
    {
        $defaultFrom = now()->startOfYear()->format('Y-m-d');
        $defaultTo = now()->format('Y-m-d');

        $rawFrom = trim((string) $request->query('date_from', $defaultFrom));
        $rawTo = trim((string) $request->query('date_to', $defaultTo));

        $dateFrom = $defaultFrom;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawFrom) === 1) {
            try {
                $dateFrom = CarbonImmutable::createFromFormat('!Y-m-d', $rawFrom)->format('Y-m-d');
            } catch (Throwable) {
                $dateFrom = $defaultFrom;
            }
        }

        $dateTo = $defaultTo;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawTo) === 1) {
            try {
                $dateTo = CarbonImmutable::createFromFormat('!Y-m-d', $rawTo)->format('Y-m-d');
            } catch (Throwable) {
                $dateTo = $defaultTo;
            }
        }

        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'category_id' => filled($request->query('category_id')) ? (string) $request->query('category_id') : 'all',
            'department_id' => filled($request->query('department_id')) ? (string) $request->query('department_id') : 'all',
            'status' => filled($request->query('status')) ? (string) $request->query('status') : 'all',
        ];
    }

    /**
     * Build aggregated, role-scoped database report metrics using WorkingHoursSlaService.
     *
     * @param  array{date_from: string, date_to: string, category_id: string, department_id: string, status: string}  $filters
     * @return array<string, mixed>
     */
    private function buildReportPayload(User $user, array $filters, WorkingHoursSlaService $slaService): array
    {
        $isAdmin = $user->isAdministrator();
        $userCampusId = $user->resolvedCampusId();
        $campusScopeName = $userCampusId !== null
            ? (Campus::query()->whereKey($userCampusId)->value('name') ?? 'Campus')
            : 'All Campuses';

        $baseQuery = JobRequest::query()
            ->when($userCampusId !== null, fn (Builder $q) => $q->where('job_requests.campus_id', $userCampusId))
            ->when(! $isAdmin, function (Builder $q) use ($user): void {
                $q->where(function (Builder $inner) use ($user): void {
                    $inner->where('assigned_staff_id', $user->id)
                        ->orWhere('requester_id', $user->id);
                });
            })
            ->whereDate('requested_at', '>=', $filters['date_from'])
            ->whereDate('requested_at', '<=', $filters['date_to'])
            ->when(
                $filters['category_id'] !== 'all' && is_numeric($filters['category_id']),
                fn (Builder $q) => $q->whereHas(
                    'services.serviceType',
                    fn (Builder $tq) => $tq->where('category_id', (int) $filters['category_id'])
                )
            )
            ->when(
                $filters['department_id'] !== 'all' && is_numeric($filters['department_id']),
                fn (Builder $q) => $q->where('department_id', (int) $filters['department_id'])
            )
            ->when(
                $filters['status'] !== 'all' && in_array($filters['status'], JobRequest::STATUSES, true),
                fn (Builder $q) => $q->where('status', $filters['status'])
            );

        $requests = (clone $baseQuery)
            ->with([
                'department:id,name',
                'assignedStaff' => fn ($q) => $q->without(['role', 'studentProfile', 'facultyProfile'])->select(['id', 'name']),
                'services.serviceType.category:id,name',
            ])
            ->latest('requested_at')
            ->get();

        $now = CarbonImmutable::now();
        $slaConfig = SystemSetting::slaReference($userCampusId);
        $slaWithinCount = 0;
        $slaOverdueCount = 0;
        $slaApproachingCount = 0;
        $totalWorkingHours = 0.0;
        $respondedCount = 0;
        $ratingsSum = 0;
        $ratingsCount = 0;
        $requestIds = [];

        foreach ($requests as $jr) {
            $requestIds[] = $jr->id;
            $snap = $slaService->responseSlaSnapshot($jr, $now, $slaConfig);

            if ($snap['is_overdue']) {
                $slaOverdueCount++;
            } else {
                $slaWithinCount++;
                if ($snap['is_approaching']) {
                    $slaApproachingCount++;
                }
            }

            if ($jr->responded_at !== null) {
                $respondedCount++;
                $totalWorkingHours += $snap['elapsed_working_hours'];
            }

            if ($jr->rating !== null) {
                $ratingsCount++;
                $ratingsSum += (int) $jr->rating;
            }
        }

        $totalRequests = $requests->count();
        $slaComplianceRate = $totalRequests > 0
            ? round(($slaWithinCount / $totalRequests) * 100, 1)
            : 100.0;

        $byStatusRows = (clone $baseQuery)->toBase()
            ->selectRaw('status, COUNT(*) as aggregate_count')
            ->groupBy('status')
            ->orderByDesc('aggregate_count')
            ->get();

        $byStatus = [];
        foreach ($byStatusRows as $row) {
            $byStatus[] = [
                'label' => (string) $row->status,
                'count' => (int) $row->aggregate_count,
            ];
        }

        $byDepartmentRows = (clone $baseQuery)->toBase()
            ->leftJoin('departments', 'job_requests.department_id', '=', 'departments.id')
            ->selectRaw("COALESCE(departments.name, 'Unspecified / Student') as department_name, COUNT(*) as aggregate_count")
            ->groupBy('departments.id', 'departments.name')
            ->orderByDesc('aggregate_count')
            ->get();

        $byDepartment = [];
        foreach ($byDepartmentRows as $row) {
            $byDepartment[] = [
                'label' => (string) $row->department_name,
                'count' => (int) $row->aggregate_count,
            ];
        }

        $byCategoryRows = (clone $baseQuery)->toBase()
            ->join('job_request_services', 'job_requests.id', '=', 'job_request_services.job_request_id')
            ->join('ict_service_types', 'job_request_services.service_type_id', '=', 'ict_service_types.id')
            ->join('ict_service_categories', 'ict_service_types.category_id', '=', 'ict_service_categories.id')
            ->selectRaw('ict_service_categories.name as category_name, COUNT(DISTINCT job_requests.id) as aggregate_count')
            ->groupBy('ict_service_categories.id', 'ict_service_categories.name')
            ->orderByDesc('aggregate_count')
            ->get();

        $byCategory = [];
        foreach ($byCategoryRows as $row) {
            $byCategory[] = [
                'label' => (string) $row->category_name,
                'count' => (int) $row->aggregate_count,
            ];
        }

        $technicianRows = (clone $baseQuery)->toBase()
            ->leftJoin('users', 'job_requests.assigned_staff_id', '=', 'users.id')
            ->whereNotNull('job_requests.assigned_staff_id')
            ->selectRaw('users.id as staff_id, users.name as staff_name')
            ->selectRaw('COUNT(*) as total_assigned')
            ->selectRaw("COALESCE(SUM(CASE WHEN job_requests.status IN ('assigned', 'in_progress', 'reopened') THEN 1 ELSE 0 END), 0) as active_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN job_requests.status IN ('completed', 'pending_verification', 'verified', 'report_pending', 'repair_approved', 'closed') THEN 1 ELSE 0 END), 0) as completed_count")
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('completed_count')
            ->get();

        $technicianWorkload = [];
        foreach ($technicianRows as $row) {
            $technicianWorkload[] = [
                'name' => (string) $row->staff_name,
                'assigned' => (int) $row->total_assigned,
                'active' => (int) $row->active_count,
                'completed' => (int) $row->completed_count,
            ];
        }

        $defectiveSummary = [];
        $repairApprovalHistory = [];

        if ($requestIds !== []) {
            $defectRecords = DefectiveEquipment::query()
                ->with(['inventoryItem:id,property_no,item_name,condition', 'jobRequest:id,form_number'])
                ->whereIn('job_request_id', $requestIds)
                ->latest('date_reported')
                ->get();

            foreach ($defectRecords as $def) {
                $defectiveSummary[] = [
                    'id' => $def->id,
                    'form_number' => $def->jobRequest?->form_number,
                    'property_no' => $def->inventoryItem?->property_no,
                    'item_name' => $def->inventoryItem?->item_name,
                    'condition' => $def->inventoryItem?->condition,
                    'repair_status' => $def->repair_status,
                    'damage_description' => $def->damage_description,
                    'date_reported' => $def->date_reported->toIso8601String(),
                ];
            }

            $reportRecords = TechnicalReport::query()
                ->with(['submittedBy:id,name', 'approver:id,name', 'inventoryItem:id,property_no,item_name', 'jobRequest:id,form_number'])
                ->whereIn('job_request_id', $requestIds)
                ->latest('submitted_at')
                ->get();

            foreach ($reportRecords as $rep) {
                $repairApprovalHistory[] = [
                    'id' => $rep->id,
                    'report_number' => $rep->report_number,
                    'revision_no' => $rep->revision_no,
                    'form_number' => $rep->jobRequest?->form_number,
                    'equipment' => $rep->inventoryItem
                        ? "{$rep->inventoryItem->item_name} ({$rep->inventoryItem->property_no})"
                        : 'General Repair',
                    'repair_outcome' => $rep->repair_outcome,
                    'approval_status' => $rep->approval_status,
                    'submitted_by' => $rep->submittedBy->name ?? 'N/A',
                    'approver' => $rep->approver?->name,
                    'submitted_at' => $rep->submitted_at?->toIso8601String(),
                    'reviewed_at' => $rep->reviewed_at?->toIso8601String(),
                ];
            }
        }

        $monthlyMap = [];
        $annualMap = [];
        foreach ($requests as $jr) {
            $reqAt = $jr->requested_at ?? $jr->created_at;
            if ($reqAt === null) {
                continue;
            }

            $monthKey = $reqAt->format('Y-m');
            if (! isset($monthlyMap[$monthKey])) {
                $monthlyMap[$monthKey] = [
                    'period' => $reqAt->format('M Y'),
                    'submitted' => 0,
                    'completed' => 0,
                    'closed' => 0,
                ];
            }
            $monthlyMap[$monthKey]['submitted']++;

            $yearKey = $reqAt->format('Y');
            if (! isset($annualMap[$yearKey])) {
                $annualMap[$yearKey] = [
                    'year' => $yearKey,
                    'submitted' => 0,
                    'completed' => 0,
                    'closed' => 0,
                ];
            }
            $annualMap[$yearKey]['submitted']++;

            if ($jr->completed_at !== null) {
                $monthlyMap[$monthKey]['completed']++;
                $annualMap[$yearKey]['completed']++;
            }

            if ($jr->status === JobRequest::STATUS_CLOSED) {
                $monthlyMap[$monthKey]['closed']++;
                $annualMap[$yearKey]['closed']++;
            }
        }

        ksort($monthlyMap);
        krsort($annualMap);

        return [
            'generatedAt' => now()->toIso8601String(),
            'campusScopeName' => $campusScopeName,
            'filters' => $filters,
            'summary' => [
                'total_requests' => $totalRequests,
                'closed_requests' => $requests->where('status', JobRequest::STATUS_CLOSED)->count(),
                'repair_requests' => $requests->where('is_repair_request', true)->count(),
                'sla_compliance_rate' => $slaComplianceRate,
                'sla_within' => $slaWithinCount,
                'sla_overdue' => $slaOverdueCount,
                'sla_approaching' => $slaApproachingCount,
                'avg_response_working_hours' => $respondedCount > 0 ? round($totalWorkingHours / $respondedCount, 2) : 0.0,
                'average_rating' => $ratingsCount > 0 ? round($ratingsSum / $ratingsCount, 2) : null,
                'rated_count' => $ratingsCount,
                'temp_replacements' => $requests->where('needs_temp_replacement', true)->count(),
            ],
            'breakdowns' => [
                'byStatus' => $byStatus,
                'byDepartment' => $byDepartment,
                'byCategory' => $byCategory,
            ],
            'technicianWorkload' => $technicianWorkload,
            'defectiveSummary' => $defectiveSummary,
            'repairApprovalHistory' => $repairApprovalHistory,
            'monthlyStats' => array_values($monthlyMap),
            'annualStats' => array_values($annualMap),
        ];
    }

    /**
     * Flatten privacy-safe report summary tables into spreadsheet rows (no personal PII).
     *
     * @param  array<string, mixed>  $reportData
     * @return list<list<string>>
     */
    private function flattenExportRows(array $reportData): array
    {
        $filters = $reportData['filters'];
        $summary = $reportData['summary'];
        $campusScopeName = (string) ($reportData['campusScopeName'] ?? 'Campus');
        $portalHeading = $campusScopeName === 'All Campuses'
            ? 'USTP ICT Portal - ICT Technical Support Report'
            : "USTP {$campusScopeName} ICT Portal - ICT Technical Support Report";

        $rows = [
            [$portalHeading],
            ['Generated At', (string) $reportData['generatedAt']],
            ['Reporting Period', "{$filters['date_from']} to {$filters['date_to']}"],
            ['Section', 'Metric / Category', 'Count / Value', 'Details'],
            ['Summary', 'Total Job Requests', (string) $summary['total_requests'], ''],
            ['Summary', 'Closed Requests', (string) $summary['closed_requests'], ''],
            ['Summary', 'Repair Requests', (string) $summary['repair_requests'], ''],
            ['SLA', 'Response SLA Compliance (%)', (string) $summary['sla_compliance_rate'].'%', "Within: {$summary['sla_within']}, Overdue: {$summary['sla_overdue']}"],
            ['SLA', 'Avg Initial Response (Working Hours)', (string) $summary['avg_response_working_hours'], 'Official Mon-Fri working hours'],
            ['Feedback', 'Average Rating', (string) ($summary['average_rating'] ?? 'N/A'), "Rated requests: {$summary['rated_count']}"],
        ];

        foreach ($reportData['breakdowns']['byStatus'] as $item) {
            $rows[] = ['By Status', (string) $item['label'], (string) $item['count'], ''];
        }

        foreach ($reportData['breakdowns']['byCategory'] as $item) {
            $rows[] = ['By Service Category', (string) $item['label'], (string) $item['count'], ''];
        }

        foreach ($reportData['breakdowns']['byDepartment'] as $item) {
            $rows[] = ['By Department', (string) $item['label'], (string) $item['count'], ''];
        }

        foreach ($reportData['technicianWorkload'] as $tech) {
            $rows[] = ['Technician Workload', (string) $tech['name'], (string) $tech['completed'], "Assigned: {$tech['assigned']}, Active: {$tech['active']}"];
        }

        foreach ($reportData['repairApprovalHistory'] as $rep) {
            $rows[] = ['Repair Approvals', (string) $rep['report_number'], (string) $rep['approval_status'], "Request: {$rep['form_number']} | Outcome: {$rep['repair_outcome']} | Approver: ".($rep['approver'] ?? 'Pending')];
        }

        foreach ($reportData['defectiveSummary'] as $def) {
            $rows[] = ['Defective Equipment', (string) ($def['property_no'] ?? 'N/A'), (string) $def['repair_status'], "Item: {$def['item_name']} | Request: {$def['form_number']}"];
        }

        return array_map(
            fn (array $row): array => array_map(
                fn (string $cell): string => $this->sanitizeSpreadsheetCell($cell),
                $row,
            ),
            $rows,
        );
    }

    /**
     * Guard CSV and Excel XML cells against spreadsheet formula injection (CWE-1236).
     */
    private function sanitizeSpreadsheetCell(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $firstChar = $value[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * Build valid Excel SpreadsheetML (.xls) XML from flattened rows safely escaping XML characters.
     *
     * @param  list<list<string>>  $rows
     */
    private function buildSpreadsheetMlXml(array $rows): string
    {
        $xmlRows = '';
        foreach ($rows as $row) {
            $cells = '';
            foreach ($row as $cell) {
                $escaped = htmlspecialchars($cell, ENT_XML1 | ENT_COMPAT, 'UTF-8');
                $cells .= "<Cell><Data ss:Type=\"String\">{$escaped}</Data></Cell>";
            }
            $xmlRows .= "<Row>{$cells}</Row>\n";
        }

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            ."<?mso-application progid=\"Excel.Sheet\"?>\n"
            .'<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" '
            ."xmlns:ss=\"urn:schemas-microsoft-com:office:spreadsheet\">\n"
            ."<Worksheet ss:Name=\"ICT Support Report\">\n"
            ."<Table>\n{$xmlRows}</Table>\n"
            ."</Worksheet>\n</Workbook>";
    }
}
