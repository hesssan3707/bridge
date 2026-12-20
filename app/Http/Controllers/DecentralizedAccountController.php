<?php

namespace App\Http\Controllers;

use App\Models\DecentralizedAccount;
use App\Services\DecentralizedExchanges\LighterAccountData;
use App\Services\DecentralizedExchanges\AsterAccountData;
use App\Services\DecentralizedExchanges\Providers;
use Illuminate\Http\Request;
use Throwable;

class DecentralizedAccountController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'provider' => ['required', 'in:lighter,aster'],
            'account_reference' => ['required', 'string', $request->input('provider') === 'aster'
                ? 'regex:/^0x[0-9a-fA-F]{40}$/' : 'regex:/^(0|[1-9][0-9]{0,18})$/'],
        ]);

        abort_unless(Providers::enabled($data['provider']), 404);

        DecentralizedAccount::firstOrCreate([
            'user_id' => $request->user()->id,
            'provider' => $data['provider'],
            'account_reference' => $data['provider'] === 'aster' ? strtolower($data['account_reference']) : $data['account_reference'],
        ]);

        return redirect()->route('decentralized-exchanges.index');
    }

    public function show(Request $request, DecentralizedAccount $account, LighterAccountData $lighter, AsterAccountData $aster)
    {
        abort_unless($account->user_id === $request->user()->id && Providers::enabled($account->provider), 404);

        try {
            $details = match ($account->provider) {
                'lighter' => $lighter->find($account->account_reference),
                'aster' => $aster->find($account->account_reference),
            };
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['account' => 'دریافت اطلاعات حساب امکان‌پذیر نیست. شناسه را بررسی کنید و دوباره تلاش کنید.']);
        }

        return view($account->provider === 'lighter' ? 'decentralized-exchanges.account' : 'decentralized-exchanges.aster-account', compact('account', 'details'));
    }

    public function edit(Request $request, DecentralizedAccount $account)
    {
        abort_unless($account->user_id === $request->user()->id && Providers::enabled($account->provider), 404);

        return view('decentralized-exchanges.edit', compact('account'));
    }

    public function update(Request $request, DecentralizedAccount $account)
    {
        abort_unless($account->user_id === $request->user()->id && Providers::enabled($account->provider), 404);
        $data = $request->validate([
            'account_reference' => ['required', 'string', $account->provider === 'aster'
                ? 'regex:/^0x[0-9a-fA-F]{40}$/' : 'regex:/^(0|[1-9][0-9]{0,18})$/'],
        ]);
        $reference = $account->provider === 'aster' ? strtolower($data['account_reference']) : $data['account_reference'];
        if (DecentralizedAccount::where('user_id', $request->user()->id)->where('provider', $account->provider)
            ->where('account_reference', $reference)->where('id', '!=', $account->id)->exists()) {
            return back()->withErrors(['account_reference' => 'این حساب قبلاً ثبت شده است.'])->withInput();
        }
        $account->update(['account_reference' => $reference]);

        return redirect()->route('decentralized-exchanges.index');
    }

    public function destroy(Request $request, DecentralizedAccount $account)
    {
        abort_unless($account->user_id === $request->user()->id, 404);
        $account->delete();

        return redirect()->route('decentralized-exchanges.index');
    }
}
