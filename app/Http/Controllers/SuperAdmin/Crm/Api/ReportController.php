<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\SuperAdmin\Crm\Concerns\ScopesCrmOwnData;
use App\Http\Controllers\SuperAdmin\Crm\DashboardController as WebDashboardController;
use Illuminate\Http\Request;

class ReportController extends WebDashboardController
{
    use ScopesCrmOwnData;

    public function index(Request $request)
    {
        $this->applyOwnDataFilter($request);

        return response()->json([
            'success' => true,
            'message' => 'Reports fetched successfully.',
            'data' => parent::reports($request)->getData(),
        ]);
    }

    public function show(Request $request, string $report)
    {
        $this->applyOwnDataFilter($request);
        $page = $this->reportPage($report, $request);
        if (!$page) {
            return response()->json([
                'success' => false,
                'message' => 'Report not found.',
                'data' => null,
            ], 404);
        }

        $rows = collect($page['rows'])->values();
        $exportRows = collect($page['export_rows'] ?? [])->values();
        $total = $rows->count();

        $pageNo = max(1, (int) $request->input('page_no', $request->input('page', 1)));
        $perPage = (int) $request->input('item_per_page', $request->input('per_page', 10));
        $perPage = max(1, min($perPage, 100));
        $lastPage = max(1, (int) ceil($total / $perPage));
        if ($pageNo > $lastPage) {
            $pageNo = $lastPage;
        }
        $offset = ($pageNo - 1) * $perPage;

        $pagedRows = $rows->slice($offset, $perPage)->values();
        $pagedExport = $exportRows->slice($offset, $perPage)->values();

        return response()->json([
            'success' => true,
            'message' => 'Report fetched successfully.',
            'data' => [
                'report' => $report,
                'title' => $page['title'],
                'subtitle' => $page['subtitle'] ?? 'New business only',
                'columns' => $page['columns'],
                'kpis' => $page['kpis'] ?? [],
                'filters' => $page['filters'] ?? [],
                'filter_options' => $page['filter_options'] ?? [],
                'count' => $total,
                'rows' => $pagedRows,
                'export_rows' => $pagedExport,
                'pagination' => [
                    'page_no' => $pageNo,
                    'item_per_page' => $perPage,
                    'last_page' => $lastPage,
                    'total' => $total,
                    'from' => $total > 0 ? $offset + 1 : null,
                    'to' => $total > 0 ? min($offset + $perPage, $total) : null,
                ],
            ],
        ]);
    }
}
