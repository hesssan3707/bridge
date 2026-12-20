import importlib.util
import asyncio
import pathlib
import sys
import unittest
from unittest.mock import AsyncMock, Mock, patch
from urllib.parse import parse_qs, urlsplit


script = pathlib.Path(__file__).resolve().parents[2] / 'resources' / 'dex' / 'validate_connection.py'
spec = importlib.util.spec_from_file_location('validate_connection', script)
validator = importlib.util.module_from_spec(spec)
spec.loader.exec_module(validator)


class AsterConnectionTest(unittest.TestCase):
    def test_signed_request_matches_agent_and_validates_account_response(self):
        from eth_account import Account
        from eth_account.messages import encode_typed_data

        key = '0x' + '0' * 63 + '1'
        signer = Account.from_key(key).address
        credentials = {'private_key': key, 'signer_address': signer, 'wallet_address': '0x' + '2' * 40}
        response = Mock(ok=True)
        response.json.return_value = {'canTrade': True, 'assets': []}
        with patch('requests.get', return_value=response) as get:
            self.assertTrue(validator.validate_aster(credentials))
        url = get.call_args.args[0]
        parts = urlsplit(url)
        self.assertEqual('fapi3.asterdex.com', parts.netloc)
        self.assertEqual('/fapi/v3/account', parts.path)
        query, signature = parts.query.rsplit('&signature=', 1)
        fields = parse_qs(query)
        self.assertEqual([signer], fields['signer'])
        data = {
            'types': {
                'EIP712Domain': [
                    {'name': 'name', 'type': 'string'}, {'name': 'version', 'type': 'string'},
                    {'name': 'chainId', 'type': 'uint256'}, {'name': 'verifyingContract', 'type': 'address'},
                ],
                'Message': [{'name': 'msg', 'type': 'string'}],
            },
            'primaryType': 'Message',
            'domain': {'name': 'AsterSignTransaction', 'version': '1', 'chainId': 1666,
                       'verifyingContract': '0x' + '0' * 40},
            'message': {'msg': query},
        }
        self.assertEqual(signer, Account.recover_message(encode_typed_data(full_message=data), signature=signature))

    def test_rejects_key_that_does_not_match_agent(self):
        credentials = {'private_key': '0x' + '0' * 63 + '1', 'signer_address': '0x' + '3' * 40,
                       'wallet_address': '0x' + '2' * 40}
        with patch('requests.get') as get:
            self.assertFalse(validator.validate_aster(credentials))
            get.assert_not_called()


class LighterConnectionTest(unittest.TestCase):
    def test_uses_official_signer_to_check_account_key_and_closes_client(self):
        client = Mock()
        client.check_client.return_value = None
        client.close = AsyncMock()
        sdk = Mock()
        sdk.SignerClient.return_value = client
        credentials = {'account_index': '42', 'key_index': '3', 'private_key': 'example'}
        with patch.dict(sys.modules, {'lighter': sdk}):
            self.assertTrue(asyncio.run(validator.validate_lighter(credentials)))
        sdk.SignerClient.assert_called_once_with(
            url='https://mainnet.zklighter.elliot.ai', account_index=42, api_private_keys={3: 'example'},
        )
        client.check_client.assert_called_once()
        client.close.assert_awaited_once()


if __name__ == '__main__':
    unittest.main()
