<?php

namespace App\Console\Commands;

use App\Models\UserExchange;
use App\Services\DecentralizedExchanges\Trading\OrderSubmissionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileLighterOrder extends Command
{
    protected $signature = 'lighter:reconcile-order {submission : شناسه ثبت سفارش}';

    protected $description = 'Resolve a Lighter order submission against the exchange';

    public function handle(OrderSubmissionService $service): int
    {
        $submissionId = $this->argument('submission');
        if (!ctype_digit($submissionId) || (int) $submissionId < 1 || (string) (int) $submissionId !== $submissionId) {
            $this->error('Invalid submission identifier.');
            return self::FAILURE;
        }

        $submission = DB::table('dex_order_submissions')->where('id', $submissionId)->where('provider', 'lighter')->first();
        $exchange = $submission ? UserExchange::find($submission->user_exchange_id) : null;
        if (!$exchange) {
            $this->error('Lighter submission or account not found.');
            return self::FAILURE;
        }

        try {
            $result = $service->reconcile($exchange, (int) $submissionId);
            $this->info('Order '.$result->exchange_order_id.' status: '.$result->exchange_status);
            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $this->error('Unable to reconcile order: '.$exception->getMessage());
            return self::FAILURE;
        }
    }
}
