<?php

namespace App\Services\ThreeTrendLines;

interface Strategy
{
    public function evaluate(array $context): array;
}
