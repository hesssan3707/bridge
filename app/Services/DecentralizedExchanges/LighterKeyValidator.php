<?php

namespace App\Services\DecentralizedExchanges;

use Elliptic\EC;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use kornrunner\Keccak;

class LighterKeyValidator
{
    public function address(string $privateKey): string
    {
        $privateKey = preg_replace('/^0x/i', '', $privateKey);
        if (!preg_match('/^[0-9a-fA-F]{64}$/', $privateKey)
            || gmp_cmp(gmp_init($privateKey, 16), 0) <= 0
            || gmp_cmp(gmp_init($privateKey, 16), gmp_init('FFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFEBAAEDCE6AF48A03BBFD25E8CD0364141', 16)) >= 0) {
            throw new InvalidArgumentException('Invalid Lighter ECDSA key.');
        }

        $publicKey = (new EC('secp256k1'))->keyFromPrivate($privateKey, 'hex')->getPublic(false, 'hex');
        return '0x'.substr(Keccak::hash('LIGHTER_L2_ECDSA_V1'.hex2bin(substr($publicKey, 2)), 256), -40);
    }

    public function validate(array $credentials): bool
    {
        $account = (string) ($credentials['account_index'] ?? '');
        $keyIndex = (string) ($credentials['key_index'] ?? '');
        if (!preg_match('/^(0|[1-9][0-9]{0,18})$/', $account) || gmp_cmp($account, '9223372036854775807') > 0
            || !preg_match('/^(0|[1-9][0-9]{0,2})$/', $keyIndex) || (int) $keyIndex > 254
            || !is_string($credentials['private_key'] ?? null)) {
            return false;
        }

        $address = $this->address($credentials['private_key']);
        $response = Http::timeout(15)->connectTimeout(10)->get('https://mainnet.zklighter.elliot.ai/api/v1/apikeys', [
            'account_index' => $account,
        ]);
        $data = $response->json();
        if (!$response->successful() || !is_array($data) || ($data['code'] ?? null) !== 200 || !is_array($data['api_keys'] ?? null)) {
            return false;
        }

        foreach ($data['api_keys'] as $key) {
            if (is_array($key) && (string) ($key['account_index'] ?? '') === $account
                && (string) ($key['api_key_index'] ?? '') === $keyIndex && ($key['key_type'] ?? null) === 1
                && is_string($key['public_key'] ?? null) && hash_equals($address, strtolower($key['public_key']))) {
                return true;
            }
        }

        return false;
    }
}
