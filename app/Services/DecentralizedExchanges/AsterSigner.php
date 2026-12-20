<?php

namespace App\Services\DecentralizedExchanges;

use Elliptic\EC;
use InvalidArgumentException;
use kornrunner\Keccak;

class AsterSigner
{
    public function sign(string $query, string $privateKey, string $signerAddress): string
    {
        $privateKey = preg_replace('/^0x/i', '', $privateKey);
        if (!preg_match('/^[0-9a-fA-F]{64}$/', $privateKey)
            || gmp_cmp(gmp_init($privateKey, 16), 0) <= 0
            || gmp_cmp(gmp_init($privateKey, 16), gmp_init('FFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFEBAAEDCE6AF48A03BBFD25E8CD0364141', 16)) >= 0
            || !preg_match('/^0x[0-9a-fA-F]{40}$/', $signerAddress)) {
            throw new InvalidArgumentException('Invalid Aster signer credentials.');
        }

        $key = (new EC('secp256k1'))->keyFromPrivate($privateKey, 'hex');
        $publicKey = $key->getPublic(false, 'hex');
        $address = '0x'.substr(Keccak::hash(hex2bin(substr($publicKey, 2)), 256), -40);
        if (!hash_equals(strtolower($signerAddress), $address)) {
            throw new InvalidArgumentException('Aster signer address does not match the private key.');
        }

        $hash = fn (string $value): string => hex2bin(Keccak::hash($value, 256));
        $domain = $hash($hash('EIP712Domain(string name,string version,uint256 chainId,address verifyingContract)')
            .$hash('AsterSignTransaction').$hash('1').hex2bin(str_pad(dechex(1666), 64, '0', STR_PAD_LEFT)).str_repeat("\0", 32));
        $message = $hash($hash('Message(string msg)').$hash($query));
        $signature = $key->sign(bin2hex($hash("\x19\x01".$domain.$message)), ['canonical' => true]);
        if (!in_array($signature->recoveryParam, [0, 1], true)) {
            throw new InvalidArgumentException('Unable to generate an Ethereum signature.');
        }

        return '0x'.str_pad($signature->r->toString(16), 64, '0', STR_PAD_LEFT)
            .str_pad($signature->s->toString(16), 64, '0', STR_PAD_LEFT)
            .dechex(27 + $signature->recoveryParam);
    }
}
