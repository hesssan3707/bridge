<?php

namespace Tests\Feature;

use App\Models\DecentralizedAccount;
use App\Models\User;
use App\Services\DecentralizedExchanges\LighterAccountData;
use App\Services\DecentralizedExchanges\AsterAccountData;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use UnexpectedValueException;

class DecentralizedAccountTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('role')->default('user');
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_16_000001_create_decentralized_accounts_table.php'))->up();
        Schema::create('disabled_exchanges', function (Blueprint $table) { $table->string('name')->primary(); });
    }

    public function test_user_can_add_an_account_without_creating_duplicates(): void
    {
        $user = new User;
        $user->role = 'user';
        $user->save();

        $this->actingAs($user)->post(route('decentralized-accounts.store'), ['provider' => 'lighter', 'account_reference' => '123'])->assertRedirect();
        $this->actingAs($user)->post(route('decentralized-accounts.store'), ['provider' => 'lighter', 'account_reference' => '123'])->assertRedirect();
        $this->assertSame(1, DecentralizedAccount::count());
        $this->actingAs($user)->post(route('decentralized-accounts.store'), ['provider' => 'lighter', 'account_reference' => '01'])->assertSessionHasErrors('account_reference');
    }

    public function test_other_users_cannot_view_or_delete_a_saved_account(): void
    {
        $owner = new User;
        $owner->role = 'user';
        $owner->save();
        $other = new User;
        $other->role = 'user';
        $other->save();
        $account = DecentralizedAccount::create(['user_id' => $owner->id, 'provider' => 'lighter', 'account_reference' => '1']);

        $this->actingAs($other)->get(route('decentralized-accounts.show', $account))->assertNotFound();
        $this->actingAs($other)->delete(route('decentralized-accounts.destroy', $account))->assertNotFound();
        $this->assertDatabaseHas('decentralized_accounts', ['id' => $account->id]);
    }

    public function test_account_response_must_match_requested_index(): void
    {
        Http::fake(['mainnet.zklighter.elliot.ai/*' => Http::response(['code' => 200, 'accounts' => [[
            'index' => 2, 'available_balance' => '10', 'total_asset_value' => '12',
        ]]])]);

        $this->expectException(UnexpectedValueException::class);
        (new LighterAccountData)->find('1');
    }

    public function test_aster_addresses_are_normalized_and_private_accounts_are_not_shown_as_empty(): void
    {
        $user = new User;
        $user->role = 'user';
        $user->save();
        $address = '0x'.str_repeat('A', 40);
        Http::fake(['tapi.asterdex.com/*' => Http::response([
            'jsonrpc' => '2.0', 'id' => 1,
            'result' => ['address' => strtolower($address), 'accountPrivacy' => 'enabled'],
        ])]);

        $this->actingAs($user)->post(route('decentralized-accounts.store'), ['provider' => 'aster', 'account_reference' => $address])->assertRedirect();
        $account = DecentralizedAccount::firstOrFail();
        $this->assertSame(strtolower($address), $account->account_reference);
        $this->actingAs($user)->get(route('decentralized-accounts.show', $account))->assertOk()->assertSee('حریم خصوصی این حساب فعال است');
    }

    public function test_aster_response_must_match_requested_address(): void
    {
        Http::fake(['tapi.asterdex.com/*' => Http::response([
            'jsonrpc' => '2.0', 'id' => 1,
            'result' => ['address' => '0x'.str_repeat('1', 40), 'accountPrivacy' => 'disabled'],
        ])]);

        $this->expectException(UnexpectedValueException::class);
        (new AsterAccountData)->find('0x'.str_repeat('2', 40));
    }

    public function test_disabled_provider_cannot_be_added_or_edited(): void
    {
        $user = new User;
        $user->role = 'user';
        $user->save();
        $account = DecentralizedAccount::create(['user_id' => $user->id, 'provider' => 'lighter', 'account_reference' => '1']);
        \Illuminate\Support\Facades\DB::table('disabled_exchanges')->insert(['name' => 'dex:lighter']);

        $this->actingAs($user)->post(route('decentralized-accounts.store'), ['provider' => 'lighter', 'account_reference' => '2'])->assertNotFound();
        $this->actingAs($user)->put(route('decentralized-accounts.update', $account), ['account_reference' => '2'])->assertNotFound();
        $this->actingAs($user)->delete(route('decentralized-accounts.destroy', $account))->assertRedirect();
    }

    public function test_only_owner_can_edit_saved_account(): void
    {
        $owner = new User;
        $owner->role = 'user';
        $owner->save();
        $other = new User;
        $other->role = 'user';
        $other->save();
        $account = DecentralizedAccount::create(['user_id' => $owner->id, 'provider' => 'lighter', 'account_reference' => '1']);

        $this->actingAs($other)->put(route('decentralized-accounts.update', $account), ['account_reference' => '2'])->assertNotFound();
        $this->actingAs($owner)->put(route('decentralized-accounts.update', $account), ['account_reference' => '2'])->assertRedirect();
        $this->assertSame('2', $account->fresh()->account_reference);
    }
}
