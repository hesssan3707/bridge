import asyncio
import json
import sys
import time
from pathlib import Path
from urllib.parse import urlencode

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'storage' / 'app' / 'dex-python'))


def aster_request(credentials, operation, parameters):
    import requests
    from eth_account import Account
    from eth_account.messages import encode_typed_data

    operations = {
        'create_limit_order': ('POST', '/fapi/v3/order'),
        'cancel_order': ('DELETE', '/fapi/v3/order'),
        'amend_order': ('PUT', '/fapi/v3/order'),
        'get_order': ('GET', '/fapi/v3/order'),
    }
    method, endpoint = operations[operation]
    if Account.from_key(credentials['private_key']).address.lower() != credentials['signer_address'].lower():
        return {'state': 'rejected'}
    params = dict(parameters)
    params.update({'user': credentials['wallet_address'], 'signer': credentials['signer_address'],
                   'nonce': str(time.time_ns() // 1000)})
    query = urlencode(params)
    typed_data = {
        'types': {
            'EIP712Domain': [
                {'name': 'name', 'type': 'string'}, {'name': 'version', 'type': 'string'},
                {'name': 'chainId', 'type': 'uint256'}, {'name': 'verifyingContract', 'type': 'address'},
            ],
            'Message': [{'name': 'msg', 'type': 'string'}],
        },
        'primaryType': 'Message',
        'domain': {'name': 'AsterSignTransaction', 'version': '1', 'chainId': 1666,
                   'verifyingContract': '0x0000000000000000000000000000000000000000'},
        'message': {'msg': query},
    }
    signed = Account.sign_message(encode_typed_data(full_message=typed_data), credentials['private_key'])
    signature = signed.signature.hex().removeprefix('0x')
    response = requests.request(method, 'https://fapi3.asterdex.com' + endpoint + '?' + query + '&signature=0x' + signature, timeout=15)
    if 400 <= response.status_code < 500 and response.status_code != 408:
        return {'state': 'rejected'}
    if not response.ok:
        return {'state': 'unknown'}
    data = response.json()
    if not isinstance(data, dict) or 'orderId' not in data or 'symbol' not in data:
        return {'state': 'unknown'}
    return {'state': 'accepted', 'data': data}


async def lighter_request(credentials, operation, parameters):
    import lighter

    client = lighter.SignerClient(
        url='https://mainnet.zklighter.elliot.ai', account_index=int(credentials['account_index']),
        api_private_keys={int(credentials['key_index']): credentials['private_key']},
    )
    try:
        if operation == 'create_limit_order':
            transaction, response, error = await client.create_order(
                market_index=parameters['market_index'], client_order_index=parameters['client_order_index'],
                base_amount=parameters['base_amount'], price=parameters['price'], is_ask=parameters['is_ask'],
                order_type=client.ORDER_TYPE_LIMIT, time_in_force=client.ORDER_TIME_IN_FORCE_GOOD_TILL_TIME,
                reduce_only=parameters['reduce_only'], api_key_index=int(credentials['key_index']),
            )
        elif operation == 'create_protected_limit_order':
            from lighter.signer_client import CreateOrderTxReq

            is_ask = parameters['is_ask']
            exit_is_ask = not is_ask
            def exit_price(trigger):
                price = trigger * (99 if exit_is_ask else 101)
                return price // 100 if exit_is_ask else (price + 99) // 100

            stop_price = exit_price(parameters['stop_loss'])
            profit_price = exit_price(parameters['take_profit'])
            if min(stop_price, profit_price) < 1 or max(stop_price, profit_price) > 4294967295:
                return {'state': 'rejected'}
            parent = CreateOrderTxReq(
                MarketIndex=parameters['market_index'], ClientOrderIndex=parameters['client_order_index'],
                BaseAmount=parameters['base_amount'], Price=parameters['price'], IsAsk=is_ask,
                Type=client.ORDER_TYPE_LIMIT, TimeInForce=client.ORDER_TIME_IN_FORCE_GOOD_TILL_TIME,
                ReduceOnly=0, TriggerPrice=0, OrderExpiry=-1,
            )
            take_profit = CreateOrderTxReq(
                MarketIndex=parameters['market_index'], ClientOrderIndex=0, BaseAmount=0, Price=profit_price,
                IsAsk=exit_is_ask, Type=client.ORDER_TYPE_TAKE_PROFIT,
                TimeInForce=client.ORDER_TIME_IN_FORCE_IMMEDIATE_OR_CANCEL, ReduceOnly=1,
                TriggerPrice=parameters['take_profit'], OrderExpiry=-1,
            )
            stop_loss = CreateOrderTxReq(
                MarketIndex=parameters['market_index'], ClientOrderIndex=0, BaseAmount=0, Price=stop_price,
                IsAsk=exit_is_ask, Type=client.ORDER_TYPE_STOP_LOSS,
                TimeInForce=client.ORDER_TIME_IN_FORCE_IMMEDIATE_OR_CANCEL, ReduceOnly=1,
                TriggerPrice=parameters['stop_loss'], OrderExpiry=-1,
            )
            transaction, response, error = await client.create_grouped_orders(
                grouping_type=client.GROUPING_TYPE_ONE_TRIGGERS_A_ONE_CANCELS_THE_OTHER,
                orders=[parent, take_profit, stop_loss], api_key_index=int(credentials['key_index']),
            )
        elif operation == 'cancel_order':
            transaction, response, error = await client.cancel_order(
                market_index=parameters['market_index'], order_index=parameters['order_index'],
                api_key_index=int(credentials['key_index']),
            )
        elif operation == 'amend_order':
            transaction, response, error = await client.modify_order(
                market_index=parameters['market_index'], order_index=parameters['order_index'],
                base_amount=parameters['base_amount'], price=parameters['price'],
                api_key_index=int(credentials['key_index']),
            )
        elif operation == 'get_order':
            token, error = client.create_auth_token_with_expiry(api_key_index=int(credentials['key_index']))
            if error is not None or not token:
                return {'state': 'rejected'}
            response = await client.order_api.account_orders(
                authorization=token, account_index=int(credentials['account_index']),
                client_order_indexes=str(parameters['client_order_index']), _request_timeout=15.0,
            )
            if response.code != 200:
                return {'state': 'unknown'}
            orders = [order.to_dict() for order in response.orders]
            if not orders and 'market_index' in parameters:
                cursor = None
                for _ in range(5):
                    history = await client.order_api.account_inactive_orders(
                        authorization=token, account_index=int(credentials['account_index']),
                        market_id=parameters['market_index'], market_type='spot', limit=100,
                        cursor=cursor, _request_timeout=4.0,
                    )
                    if history.code != 200:
                        return {'state': 'unknown'}
                    orders = [order.to_dict() for order in history.orders
                              if order.client_order_index == parameters['client_order_index']]
                    if orders or not history.next_cursor or history.next_cursor == cursor:
                        break
                    cursor = history.next_cursor
            return {'state': 'accepted', 'data': {'orders': orders}}
        else:
            return {'state': 'rejected'}
        if error is not None:
            return {'state': 'rejected'}
        if response is None or response.code != 200 or not response.tx_hash:
            return {'state': 'unknown'}
        return {'state': 'accepted', 'data': {'transaction_hash': response.tx_hash, 'status': 'submitted'}}
    finally:
        await client.close()


def main():
    request = json.load(sys.stdin)
    if request['provider'] == 'aster':
        result = aster_request(request['credentials'], request['operation'], request['parameters'])
    elif request['provider'] == 'lighter':
        result = asyncio.run(lighter_request(request['credentials'], request['operation'], request['parameters']))
    else:
        result = {'state': 'rejected'}
    print(json.dumps(result))


if __name__ == '__main__':
    try:
        main()
    except Exception:
        print(json.dumps({'state': 'unknown'}))
