<?php

namespace App\Http\Controllers;

use App\Services\DecentralizedExchanges\LighterMarketData;
use App\Services\DecentralizedExchanges\AsterMarketData;
use Throwable;
use App\Models\DecentralizedAccount;
use Illuminate\Http\Request;
use App\Services\DecentralizedExchanges\Providers;

class DecentralizedExchangeController extends Controller
{
    public function index(Request $request, LighterMarketData $lighter, AsterMarketData $aster)
    {
        $exchanges = [];
        foreach (['Lighter' => $lighter, 'Aster' => $aster] as $name => $provider) {
            if (! Providers::enabled(strtolower($name))) continue;
            try {
                $exchanges[$name] = ['markets' => $provider->markets(), 'unavailable' => false];
            } catch (Throwable $exception) {
                report($exception);
                $exchanges[$name] = ['markets' => [], 'unavailable' => true];
            }
        }

        $accounts = DecentralizedAccount::where('user_id', $request->user()->id)->get();
        $enabledProviders = array_filter(Providers::NAMES, fn ($name, $key) => Providers::enabled($key), ARRAY_FILTER_USE_BOTH);

        return view('decentralized-exchanges.index', compact('exchanges', 'accounts', 'enabledProviders'));
    }
}
