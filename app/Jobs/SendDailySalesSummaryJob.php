<?php

namespace App\Jobs;

use App\Services\Finance\FinancialReportService;
use App\Services\Notification\NotificationCenterService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendDailySalesSummaryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(FinancialReportService $reports, NotificationCenterService $notifications): void
    {
        $today = now(config('netcontrol.display_timezone', 'Asia/Jakarta'))->toDateString();
        $summary = $reports->buildProfitReport(['from' => $today, 'to' => $today, 'include_simulated' => false]);

        $notifications->notify('daily_sales_report', [
            'date' => $today,
            'qty' => $summary['vouchers_sold'],
            'gross' => 'Rp'.number_format($summary['gross_revenue_idr'], 0, ',', '.'),
            'net' => 'Rp'.number_format($summary['net_profit_idr'], 0, ',', '.'),
        ]);
    }
}
