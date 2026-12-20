<?php

namespace App\Services\DecentralizedExchanges\Trading;

interface AccountReader
{
    public function balance(): array;

    public function positions(?string $symbol = null): array;
}
