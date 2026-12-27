const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

test('outage notice remains visible until the affected orders recover', () => {
    const source = fs.readFileSync(process.env.ORDER_CHART_SOURCE || path.resolve(__dirname, '../../resources/views/strategies/three-trend-lines.blade.php'), 'utf8');
    const start = source.indexOf('    function setIndependentOrders(');
    const end = source.indexOf('    async function removeIndependentOrder(', start);
    const notice = {hidden:true};
    const context = {independentOrders:new Map(), independentDeletes:new Set(), independentSaves:new Map(), independentDrag:null,
        independentScoreRequests:new Set(), independentScores:new Map(), candleOutageNotice:false,
        document:{getElementById:()=>notice}, renderOrderBullets(){}};
    vm.createContext(context);
    vm.runInContext(source.slice(start, end), context);
    const order = {id:1, state:{independent:true, candle_outage:{since:100}}};
    context.setIndependentOrders([order]);
    assert.equal(notice.hidden, false);
    context.setIndependentOrders([order]);
    assert.equal(notice.hidden, false);
    context.setIndependentOrders([{id:1, state:{independent:true}}]);
    assert.equal(notice.hidden, true);
});
