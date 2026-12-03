<?php

namespace App\Http\Controllers\Api;

use Carbon\Carbon;
use App\Http\Controllers\Controller;
use App\Models\Crop;
use App\Models\Expense;
use App\Models\Sale;
use App\Models\PostHarvestLoss;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminAnalyticsController extends Controller
{
    /**
     * Ensure that only administrators can access analytics.
     */
    private function authorizeAdmin(Request $request): ?JsonResponse
    {
        if (!$request->user() || $request->user()->role !== 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Admin access required.',
            ], 403);
        }

        return null;
    }

    /**
     * Get farmer-owned farm IDs.
     */
    private function farmerFarmIds()
    {
        return DB::table('farms')
            ->join('users', 'farms.user_id', '=', 'users.id')
            ->where('users.role', 'farmer')
            ->whereNull('users.deleted_at')
            ->pluck('farms.id');
    }

    /**
     * Revenue vs Expenses by crop.
     */
    public function revenueExpenses(Request $request): JsonResponse
    {
        if ($response = $this->authorizeAdmin($request)) {
            return $response;
        }

        $farmIds = $this->farmerFarmIds();

        $crops = Crop::query()
            ->whereHas('plot', function ($query) use ($farmIds) {
                $query->whereIn('farm_id', $farmIds);
            })
            ->with(['harvests.sales', 'harvests.postHarvestLosses', 'expenses'])
            ->get();

        $chartData = $crops->map(function ($crop) {
            $revenue = $crop->harvests
                ->flatMap->sales
                ->sum(fn ($sale) => (float) $sale->quantity_sold * (float) $sale->price_per_unit);

            $cropExpenses = $crop->expenses
                ->where('category', '!=', 'Post-Harvest Loss')
                ->sum('amount');

            $postHarvestLoss = $crop->harvests
                ->flatMap->postHarvestLosses
                ->sum('loss_amount');

            return [
                'crop_id' => $crop->id,
                'crop_name' => $crop->crop_name,
                'season' => $crop->season,
                'total_revenue' => round($revenue, 2),
                'total_expenses' => round($cropExpenses + $postHarvestLoss, 2),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Admin revenue and expenses retrieved successfully.',
            'data' => [
                'chart_data' => $chartData,
                'total_revenue' => round($chartData->sum('total_revenue'), 2),
                'total_expenses' => round($chartData->sum('total_expenses'), 2),
            ],
        ]);
    }

    /**
     * Expense distribution by category.
     */
    public function expenseDistribution(Request $request): JsonResponse
    {
        if ($response = $this->authorizeAdmin($request)) {
            return $response;
        }

        $farmIds = $this->farmerFarmIds();

        $regularExpenses = Expense::query()
            ->whereIn('farm_id', $farmIds)
            ->where('category', '!=', 'Post-Harvest Loss')
            ->select('category', DB::raw('SUM(amount) as total_amount'))
            ->groupBy('category')
            ->get();

        $lossAmount = PostHarvestLoss::query()
            ->whereHas('harvest.crop.plot', function ($query) use ($farmIds) {
                $query->whereIn('farm_id', $farmIds);
            })
            ->sum('loss_amount');

        $distribution = $regularExpenses->map(function ($expense) {
            return [
                'category' => $expense->category,
                'amount' => round((float) $expense->total_amount, 2),
            ];
        });

        if ($lossAmount > 0) {
            $distribution->push([
                'category' => 'Post-Harvest Loss',
                'amount' => round((float) $lossAmount, 2),
            ]);
        }

        $totalExpenses = $distribution->sum('amount');

        $distribution = $distribution->map(function ($item) use ($totalExpenses) {
            return [
                'category' => $item['category'],
                'amount' => $item['amount'],
                'percentage' => $totalExpenses > 0
                    ? round(($item['amount'] / $totalExpenses) * 100, 2)
                    : 0,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Admin expense distribution retrieved successfully.',
            'data' => [
                'chart_data' => $distribution,
                'total_expenses' => round($totalExpenses, 2),
            ],
        ]);
    }

    /**
     * Monthly profit trend.
     */
    public function profitTrend(Request $request): JsonResponse
    {
        if ($response = $this->authorizeAdmin($request)) {
            return $response;
        }

        $farmIds = $this->farmerFarmIds();

        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        $salesQuery = Sale::query()
            ->whereHas('harvest.crop.plot', function ($query) use ($farmIds) {
                $query->whereIn('farm_id', $farmIds);
            });

        $expenseQuery = Expense::query()
            ->whereIn('farm_id', $farmIds)
            ->where('category', '!=', 'Post-Harvest Loss');

        $lossQuery = PostHarvestLoss::query()
            ->whereHas('harvest.crop.plot', function ($query) use ($farmIds) {
                $query->whereIn('farm_id', $farmIds);
            });

        if ($startDate) {
            $salesQuery->whereDate('sale_date', '>=', $startDate);
            $expenseQuery->whereDate('expense_date', '>=', $startDate);
            $lossQuery->whereDate('loss_date', '>=', $startDate);
        }

        if ($endDate) {
            $salesQuery->whereDate('sale_date', '<=', $endDate);
            $expenseQuery->whereDate('expense_date', '<=', $endDate);
            $lossQuery->whereDate('loss_date', '<=', $endDate);
        }

        $sales = $salesQuery->get();
        $expenses = $expenseQuery->get();
        $losses = $lossQuery->get();

        $monthlyData = [];

        $allDates = collect()
            ->merge($sales->pluck('sale_date'))
            ->merge($expenses->pluck('expense_date'))
            ->merge($losses->pluck('loss_date'))
            ->filter()
            ->map(fn ($date) => \Carbon\Carbon::parse($date)->format('Y-m'));

        foreach ($allDates->unique()->sort()->values() as $month) {
            $monthlySales = $sales->filter(
                fn ($sale) => Carbon::parse($sale->sale_date)->format('Y-m') === $month
            );

            $monthlyExpenses = $expenses->filter(
                fn ($expense) => Carbon::parse($expense->expense_date)->format('Y-m') === $month
            );

            $monthlyLosses = $losses->filter(
                fn ($loss) => Carbon::parse($loss->loss_date)->format('Y-m') === $month
            );

            $revenue = $monthlySales->sum(
                fn ($sale) => (float) $sale->quantity_sold * (float) $sale->price_per_unit
            );

            $regularExpenses = $monthlyExpenses->sum('amount');
            $lossAmount = $monthlyLosses->sum('loss_amount');

            $totalExpenses = $regularExpenses + $lossAmount;
            $profit = $revenue - $totalExpenses;

            $monthlyData[] = [
                'month' => $month,
                'label' => \Carbon\Carbon::createFromFormat('Y-m', $month)->format('M Y'),
                'revenue' => round($revenue, 2),
                'total_expenses' => round($totalExpenses, 2),
                'profit' => round($profit, 2),
            ];
        }

        return response()->json([
            'success' => true,
            'message' => 'Admin profit trend retrieved successfully.',
            'data' => [
                'chart_data' => $monthlyData,
            ],
        ]);
    }

    /**
     * Crop performance comparison.
     */
    public function cropPerformance(Request $request): JsonResponse
    {
        if ($response = $this->authorizeAdmin($request)) {
            return $response;
        }

        $farmIds = $this->farmerFarmIds();

        $crops = Crop::query()
            ->whereHas('plot', function ($query) use ($farmIds) {
                $query->whereIn('farm_id', $farmIds);
            })
            ->with(['harvests.sales', 'harvests.postHarvestLosses', 'expenses'])
            ->get();

        $cropPerformance = $crops->map(function ($crop) {
            $yield = $crop->harvests->sum('quantity_harvested');

            $revenue = $crop->harvests
                ->flatMap->sales
                ->sum(fn ($sale) => (float) $sale->quantity_sold * (float) $sale->price_per_unit);

            $cropExpenses = $crop->expenses
                ->where('category', '!=', 'Post-Harvest Loss')
                ->sum('amount');

            $lossAmount = $crop->harvests
                ->flatMap->postHarvestLosses
                ->sum('loss_amount');

            $totalExpenses = $cropExpenses + $lossAmount;
            $profit = $revenue - $totalExpenses;

            return [
                'crop_id' => $crop->id,
                'crop_name' => $crop->crop_name,
                'season' => $crop->season,
                'total_yield' => round((float) $yield, 2),
                'total_revenue' => round($revenue, 2),
                'total_expenses' => round($totalExpenses, 2),
                'profit' => round($profit, 2),
                'profit_margin' => $revenue > 0
                    ? round(($profit / $revenue) * 100, 2)
                    : 0,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Admin crop performance retrieved successfully.',
            'data' => [
                'chart_data' => $cropPerformance,
            ],
        ]);
    }
}
