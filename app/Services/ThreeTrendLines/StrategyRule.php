<?php

namespace App\Services\ThreeTrendLines;

interface StrategyRule
{
    public function apply(array $context, array $result): array;
}
