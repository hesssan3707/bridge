<?php

namespace App\Services\DecentralizedExchanges;

interface MarketDataProvider
{
    public function markets(): array;
}
