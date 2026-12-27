const {test} = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');

function setup(response) {
    const source = fs.readFileSync(process.env.ORDER_CHART_SOURCE || require('node:path').resolve(__dirname, '../../resources/views/strategies/three-trend-lines.blade.php'), 'utf8');
    const start = source.indexOf('    function withinOrderLeadTime(');
    const end = source.indexOf('    async function finishSelectedOrder(', start);
    const status = {textContent:''};
    const context = {independentSaves:new Map(), independentScores:new Map(), independentDeletes:new Set(), independentDrag:null, renderedCandles:[], status,
        renderIndependentOrders(){}, renderOrderBullets(){}, scheduleScoreRefresh(){}, refreshSimulatedOrders:async()=>{},
        orderPayload:order=>({...order.state, entry:order.state.entries[0].price}), independentUpdateTemplate:'/orders/__ID__', orderHeaders:{}, AbortController,
        fetch:async()=>response, clearTimeout, setTimeout, confirmNearMarketOrder(){throw Error('unexpected confirmation');}};
    vm.createContext(context); vm.runInContext(source.slice(start,end),context);
    return context;
}

test('order saving shows pending state and accepts the saved result', async () => {
    const saved={entries:[{price:101}],side:'buy'};
    const context=setup({ok:true,json:async()=>({data:saved})});
    const order={id:1,state:{entries:[{price:101}],side:'buy'},side:'buy'};
    context.scheduleIndependentSave(order,{entries:[{price:100}],side:'buy'});
    assert.equal(context.independentSaves.has(1),true);
    await new Promise(resolve=>setImmediate(resolve));
    assert.equal(context.independentSaves.has(1),false);
    assert.equal(order.state,saved);
});

test('failed order save restores the original and reports a Persian error', async () => {
    const context=setup({ok:false,json:async()=>({message:'failed'})});
    const original={entries:[{price:100}],side:'buy'};
    const order={id:1,state:{entries:[{price:101}],side:'buy'},side:'buy'};
    context.scheduleIndependentSave(order,original);
    await new Promise(resolve=>setImmediate(resolve));
    assert.equal(context.independentSaves.has(1),false);
    assert.equal(order.state,original);
    assert.match(context.status.textContent,/ناموفق/);
});

test('editing at exactly one tenth of a percent requires confirmation within the time window', () => {
    const context=setup({ok:true,json:async()=>({data:{}})});
    context.renderedCandles=[{close:100}];
    let prompted=false;
    context.confirmNearMarketOrder=()=>{prompted=true;};
    const currentMinute=Math.floor(Date.now()/60000)*60;
    const original={entries:[{price:100.2}],side:'buy',timeframe:'1m',start_time:currentMinute};
    const order={id:1,state:{entries:[{price:100.1}],side:'buy',timeframe:'1m',start_time:currentMinute+300},side:'buy'};
    context.scheduleIndependentSave(order,original);
    assert.equal(prompted,true);
    assert.equal(context.independentSaves.get(1).confirming,true);
});

test('editing another order property also confirms when the entry remains near market', () => {
    const context=setup({ok:true,json:async()=>({data:{}})});
    context.renderedCandles=[{close:100}];
    let prompted=false;
    context.confirmNearMarketOrder=()=>{prompted=true;};
    const currentMinute=Math.floor(Date.now()/60000)*60;
    const original={entries:[{price:100.1}],side:'buy',timeframe:'1m',start_time:currentMinute,stop_loss:90};
    const order={id:1,state:{...original,stop_loss:91},side:'buy'};
    context.scheduleIndependentSave(order,original);
    assert.equal(prompted,true);
});
