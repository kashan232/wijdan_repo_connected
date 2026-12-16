<?php

namespace App\Services\PeriodClosing;

use App\Models\ReportCutoff as ReportCutoffModel;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class ReportCutoff
{
    public const REPORTS = [
        'item_stock' => 'Item Stock Report (/report/item-stock)',
        'purchase' => 'Purchase Report (/report/purchase)',
        'sale' => 'Sale Report (/report/sale)',
        'niaz' => 'Niaz Report (/report/niaz)',
        'sale_bonus' => 'Sale Bonus Report (/report/sale-bonus)',
        'sale_category' => 'Sale Category Report (/report/sale/category)',
        'system_reports' => 'System Reports (/System/Reports)',
        'expense_voucher' => 'Expense Voucher Report (/report/expense/vocher)',
    ];

    public static function getSettings(): ReportCutoffModel
    {
        return Cache::remember('report_cutoff_settings', 60, function () {
            return ReportCutoffModel::instance();
        });
    }

    public static function clearCache(): void
    {
        Cache::forget('report_cutoff_settings');
    }

    public static function canBypassCutoff(): bool
    {
        $user = Auth::user();
        if (!$user) {
            return false;
        }

        return method_exists($user, 'hasRole') && $user->hasRole('period_viewer');
    }

    public static function getCutoffEndDate(string $reportKey): ?Carbon
    {
        if (static::canBypassCutoff()) {
            return null;
        }

        $settings = static::getSettings();
        if (!$settings->is_active || !$settings->cutoff_end_date) {
            return null;
        }

        $enabled = $settings->enabled_reports ?? [];
        if (!in_array($reportKey, $enabled, true)) {
            return null;
        }

        return $settings->cutoff_end_date->copy()->endOfDay();
    }

    /**
     * Apply cutoff filter for a date or datetime column.
     * Hides all records on or before cutoff_end_date.
     */
    public static function apply($query, string $reportKey, string $dateColumn, bool $isDateTime = false)
    {
        $cutoff = static::getCutoffEndDate($reportKey);
        if (!$cutoff) {
            return $query;
        }

        if ($isDateTime) {
            return $query->where($dateColumn, '>', $cutoff->toDateTimeString());
        }

        return $query->whereDate($dateColumn, '>', $cutoff->toDateString());
    }
}
