const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

test('confirmation window is five one-minute candles or three other candles', () => {
    const source = fs.readFileSync(process.env.ORDER_CHART_SOURCE || path.resolve(__dirname, '../../resources/views/strategies/three-trend-lines.blade.php'), 'utf8');
    const start = source.indexOf('    function withinOrderLeadTime(');
    const end = source.indexOf('    function scheduleIndependentSave(', start);
    const context = {};
    vm.createContext(context);
    vm.runInContext(source.slice(start, end), context);
    assert.equal(context.withinOrderLeadTime({timeframe:'1m',start_time:900}, 600), true);
    assert.equal(context.withinOrderLeadTime({timeframe:'1m',start_time:901}, 600), false);
    assert.equal(context.withinOrderLeadTime({timeframe:'5m',start_time:1500}, 600), true);
    assert.equal(context.withinOrderLeadTime({timeframe:'5m',start_time:1501}, 600), false);
    assert.equal(context.withinOrderLeadTime({timeframe:'bad',start_time:600}, 600), false);
    for (const entry of [99.9, 100, 100.1]) {
        assert.equal(context.shouldConfirmNearMarket({timeframe:'1m', start_time:900, entry}, 100, 600), true);
    }
    assert.equal(context.shouldConfirmNearMarket({timeframe:'1m', start_time:900, entry:100.10001}, 100, 600), false);
    assert.equal(context.shouldConfirmNearMarket({timeframe:'1m', start_time:901, entry:100}, 100, 600), false);
    assert.equal(context.shouldConfirmNearMarket({timeframe:'5m', start_time:1500, entry:200.2}, 200, 600), true);
    assert.equal(context.shouldConfirmNearMarket({timeframe:'5m', start_time:1501, entry:200}, 200, 600), false);
});
