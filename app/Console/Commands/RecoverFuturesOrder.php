<?php

namespace App\Console\Commands;

use App\Services\Exchanges\FuturesOrderDispatch;
use Illuminate\Console\Command;

class RecoverFuturesOrder extends Command
{
    protected $signature = 'futures:recover-accepted {dispatch : Accepted dispatch identifier}';

    protected $description = 'Restore a locally missing order from a previously accepted exchange response';

    public function handle(FuturesOrderDispatch $service): int
    {
        try {
            $order = $service->recoverAccepted((int) $this->argument('dispatch'));
            $this->info('Recovered local order '.$order->id.'.');
            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $this->error('Recovery failed: '.$exception->getMessage());
            return self::FAILURE;
        }
    }
}
