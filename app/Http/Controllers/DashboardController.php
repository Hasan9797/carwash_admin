<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        protected DashboardService $dashboardService,
    ) {}

    public function index(Request $request): View
    {
        $regionId = $request->user()->scopedRegionId();
        $stats = $this->dashboardService->getStatistics($regionId);
        $chartData = $this->dashboardService->getWeeklyChartData($regionId);

        return view('dashboard', [
            'stats' => $stats,
            'chartData' => $chartData,
        ]);
    }
}
