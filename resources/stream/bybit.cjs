const WebSocket = require('ws');
const markets = JSON.parse(process.argv[2]);
const pending = new Map();
process.stdout.on('error', () => process.exit(1));

function connect(exchange, symbols) {
    const url = exchange === 'weex' ? 'wss://ws-contract.weex.com/v3/ws/public' : 'wss://stream.bybit.com/v5/public/linear';
    const socket = new WebSocket(url, {handshakeTimeout: 10000, maxPayload: 1048576, perMessageDeflate: false});
    let received = Date.now();
    socket.on('open', () => {
        console.error(exchange + ' connected');
        const args = symbols.map(symbol => exchange === 'weex' ? symbol + '@kline_1m_LAST_PRICE' : 'kline.1.' + symbol);
        while (args.length) {
            const batch = args.splice(0, 10);
            socket.send(JSON.stringify(exchange === 'weex' ? {method:'SUBSCRIBE', params:batch, id:1} : {op:'subscribe', args:batch}));
        }
    });
    socket.on('message', raw => {
        let message;
        try { message = JSON.parse(raw.toString()); } catch { return; }
        received = Date.now();
        if (message.success === false || message.error || (message.code && message.code !== 0)) {
            console.error(exchange + ': ' + JSON.stringify(message));
            return;
        }
        const symbol = exchange === 'weex' ? message.s : message.topic?.slice(8);
        if ((exchange === 'weex' ? message.e !== 'kline' : !message.topic?.startsWith('kline.1.')) || !symbols.includes(symbol)) return;
        for (const item of (exchange === 'weex' ? message.d : message.data) || []) {
            const bar = exchange === 'weex' ? {start:item.t, open:item.o, high:item.h, low:item.l, close:item.c} : item;
            const event = {exchange, symbol, ts: exchange === 'weex' ? message.E : message.ts, bar};
            const key = exchange + ':' + symbol + ':' + bar.start;
            if (!pending.has(key) || pending.get(key).ts <= event.ts) pending.set(key, event);
        }
    });
    socket.on('error', error => console.error(exchange + ': ' + error.message));
    socket.on('close', () => { clearInterval(heartbeat); setTimeout(() => connect(exchange, symbols), 3000); });
    const heartbeat = setInterval(() => {
        if (Date.now() - received > 60000) socket.terminate();
        else if (socket.readyState === WebSocket.OPEN) {
            if (exchange === 'bybit') socket.send('{"op":"ping"}');
            else socket.ping();
        }
    }, 15000);
    socket.on('pong', () => { received = Date.now(); });
}

for (const [exchange, symbols] of Object.entries(markets)) connect(exchange, symbols);
setInterval(() => {
    if (process.stdout.writableNeedDrain) return;
    process.stdout.write(JSON.stringify([...pending.values()]) + '\n');
    pending.clear();
}, 1000);
