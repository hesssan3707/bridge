import asyncio
import json
import sys
import time
from pathlib import Path
from urllib.parse import urlencode

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'storage' / 'app' / 'dex-python'))


async def validate_lighter(credentials):
    import lighter

    client = lighter.SignerClient(
        url='https://mainnet.zklighter.elliot.ai',
        account_index=int(credentials['account_index']),
        api_private_keys={int(credentials['key_index']): credentials['private_key']},
    )
    try:
        return client.check_client() is None
    finally:
        await client.close()


def validate_aster(credentials):
    import requests
    from eth_account import Account
    from eth_account.messages import encode_typed_data

    account = Account.from_key(credentials['private_key'])
    if account.address.lower() != credentials['signer_address'].lower():
        return False
    params = {
        'user': credentials['wallet_address'],
        'signer': credentials['signer_address'],
        'nonce': str(time.time_ns() // 1000),
    }
    query = urlencode(params)
    typed_data = {
        'types': {
            'EIP712Domain': [
                {'name': 'name', 'type': 'string'},
                {'name': 'version', 'type': 'string'},
                {'name': 'chainId', 'type': 'uint256'},
                {'name': 'verifyingContract', 'type': 'address'},
            ],
            'Message': [{'name': 'msg', 'type': 'string'}],
        },
        'primaryType': 'Message',
        'domain': {
            'name': 'AsterSignTransaction',
            'version': '1',
            'chainId': 1666,
            'verifyingContract': '0x0000000000000000000000000000000000000000',
        },
        'message': {'msg': query},
    }
    signature = Account.sign_message(encode_typed_data(full_message=typed_data), credentials['private_key']).signature.hex()
    response = requests.get(
        'https://fapi3.asterdex.com/fapi/v3/account?' + query + '&signature=0x' + signature.removeprefix('0x'),
        timeout=15,
    )
    if not response.ok:
        return False
    data = response.json()
    return isinstance(data, dict) and isinstance(data.get('canTrade'), bool) and isinstance(data.get('assets'), list)


def main():
    request = json.load(sys.stdin)
    if request['provider'] == 'lighter':
        valid = asyncio.run(validate_lighter(request['credentials']))
    elif request['provider'] == 'aster':
        valid = validate_aster(request['credentials'])
    else:
        valid = False
    print(json.dumps({'valid': valid}))


if __name__ == '__main__':
    try:
        main()
    except Exception:
        print(json.dumps({'valid': False}))
