import asyncio
import importlib.util
import pathlib
import sys
import unittest
from unittest.mock import AsyncMock, Mock, patch
from urllib.parse import urlsplit


script = pathlib.Path(__file__).resolve().parents[2] / 'resources' / 'dex' / 'trading.py'
spec = importlib.util.spec_from_file_location('dex_trading', script)
trading = importlib.util.module_from_spec(spec)
spec.loader.exec_module(trading)


class DexTradingTest(unittest.TestCase):
    def test_aster_sends_signed_order_to_expected_endpoint(self):
        from eth_account import Account
        from eth_account.messages import encode_typed_data

        key = '0x' + '0' * 63 + '1'
        signer = Account.from_key(key).address
        credentials = {'private_key': key, 'signer_address': signer, 'wallet_address': '0x' + '2' * 40}
        response = Mock(ok=True, status_code=200)
        response.json.return_value = {'orderId': 12, 'symbol': 'BTCUSDT'}
        with patch('requests.request', return_value=response) as request:
            result = trading.aster_request(credentials, 'create_limit_order', {'symbol': 'BTCUSDT', 'side': 'BUY'})
        self.assertEqual('accepted', result['state'])
        method, url = request.call_args.args
        self.assertEqual('POST', method)
        parts = urlsplit(url)
        self.assertEqual(('fapi3.asterdex.com', '/fapi/v3/order'), (parts.netloc, parts.path))
        query, signature = parts.query.rsplit('&signature=', 1)
        data = {
            'types': {'EIP712Domain': [
                {'name': 'name', 'type': 'string'}, {'name': 'version', 'type': 'string'},
                {'name': 'chainId', 'type': 'uint256'}, {'name': 'verifyingContract', 'type': 'address'},
            ], 'Message': [{'name': 'msg', 'type': 'string'}]},
            'primaryType': 'Message',
            'domain': {'name': 'AsterSignTransaction', 'version': '1', 'chainId': 1666,
                       'verifyingContract': '0x' + '0' * 40},
            'message': {'msg': query},
        }
        self.assertEqual(signer, Account.recover_message(encode_typed_data(full_message=data), signature=signature))

    def test_lighter_reports_submitted_transaction_without_claiming_order_is_confirmed(self):
        client = Mock(ORDER_TYPE_LIMIT=0, ORDER_TIME_IN_FORCE_GOOD_TILL_TIME=1)
        client.create_order = AsyncMock(return_value=(None, Mock(code=200, tx_hash='hash'), None))
        client.close = AsyncMock()
        sdk = Mock()
        sdk.SignerClient.return_value = client
        credentials = {'account_index': '1', 'key_index': '2', 'private_key': 'example'}
        parameters = {'market_index': 7, 'client_order_index': 123, 'base_amount': 10, 'price': 100,
                      'is_ask': False, 'reduce_only': False}
        with patch.dict(sys.modules, {'lighter': sdk}):
            result = asyncio.run(trading.lighter_request(credentials, 'create_limit_order', parameters))
        self.assertEqual({'state': 'accepted', 'data': {'transaction_hash': 'hash', 'status': 'submitted'}}, result)
        client.close.assert_awaited_once()

    def test_lighter_queries_by_client_order_index_with_signed_token(self):
        client = Mock()
        client.create_auth_token_with_expiry.return_value = ('token', None)
        client.order_api.account_orders = AsyncMock(return_value=Mock(code=200, orders=[Mock(to_dict=Mock(return_value={'order_index': 10}))]))
        client.close = AsyncMock()
        sdk = Mock()
        sdk.SignerClient.return_value = client
        credentials = {'account_index': '1', 'key_index': '2', 'private_key': 'example'}
        with patch.dict(sys.modules, {'lighter': sdk}):
            result = asyncio.run(trading.lighter_request(credentials, 'get_order', {'client_order_index': 123}))
        self.assertEqual([{'order_index': 10}], result['data']['orders'])
        client.order_api.account_orders.assert_awaited_once_with(
            authorization='token', account_index=1, client_order_indexes='123', _request_timeout=15.0,
        )

    def test_lighter_searches_inactive_spot_orders_when_recent_lookup_is_empty(self):
        client = Mock()
        client.create_auth_token_with_expiry.return_value = ('token', None)
        client.order_api.account_orders = AsyncMock(return_value=Mock(code=200, orders=[]))
        order = Mock(client_order_index=123, to_dict=Mock(return_value={'client_order_index': 123, 'market_index': 3}))
        client.order_api.account_inactive_orders = AsyncMock(return_value=Mock(code=200, orders=[order], next_cursor=None))
        client.close = AsyncMock()
        sdk = Mock()
        sdk.SignerClient.return_value = client
        credentials = {'account_index': '1', 'key_index': '2', 'private_key': 'example'}
        with patch.dict(sys.modules, {'lighter': sdk}):
            result = asyncio.run(trading.lighter_request(credentials, 'get_order', {'client_order_index': 123, 'market_index': 3}))
        self.assertEqual(3, result['data']['orders'][0]['market_index'])
        self.assertEqual('spot', client.order_api.account_inactive_orders.await_args.kwargs['market_type'])

    def test_lighter_submits_entry_and_reduce_only_exits_in_one_group(self):
        client = Mock(ORDER_TYPE_LIMIT=0, ORDER_TYPE_TAKE_PROFIT=4, ORDER_TYPE_STOP_LOSS=2,
                      ORDER_TIME_IN_FORCE_GOOD_TILL_TIME=1, ORDER_TIME_IN_FORCE_IMMEDIATE_OR_CANCEL=0,
                      GROUPING_TYPE_ONE_TRIGGERS_A_ONE_CANCELS_THE_OTHER=3)
        client.create_grouped_orders = AsyncMock(return_value=(None, Mock(code=200, tx_hash='group-hash'), None))
        client.close = AsyncMock()
        sdk = Mock()
        sdk.SignerClient.return_value = client
        signer = Mock()
        signer.CreateOrderTxReq.side_effect = lambda **fields: fields
        credentials = {'account_index': '1', 'key_index': '2', 'private_key': 'example'}
        parameters = {'market_index': 7, 'client_order_index': 123, 'base_amount': 10, 'price': 20000,
                      'is_ask': False, 'stop_loss': 19000, 'take_profit': 22000}
        with patch.dict(sys.modules, {'lighter': sdk, 'lighter.signer_client': signer}):
            result = asyncio.run(trading.lighter_request(credentials, 'create_protected_limit_order', parameters))
        self.assertEqual('group-hash', result['data']['transaction_hash'])
        args = client.create_grouped_orders.await_args.kwargs
        self.assertEqual(3, args['grouping_type'])
        entry, take_profit, stop_loss = args['orders']
        self.assertEqual((123, 10, False), (entry['ClientOrderIndex'], entry['BaseAmount'], entry['IsAsk']))
        self.assertEqual((1, 22000, 21780), (take_profit['ReduceOnly'], take_profit['TriggerPrice'], take_profit['Price']))
        self.assertEqual((1, 19000, 18810), (stop_loss['ReduceOnly'], stop_loss['TriggerPrice'], stop_loss['Price']))
        client.close.assert_awaited_once()


if __name__ == '__main__':
    unittest.main()
