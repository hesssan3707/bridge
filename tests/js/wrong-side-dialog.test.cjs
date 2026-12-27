const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

test('wrong-side warning offers resume or deletion with the warning timestamp', async () => {
    const source = fs.readFileSync(process.env.ORDER_CHART_SOURCE || path.resolve(__dirname, '../../resources/views/strategies/three-trend-lines.blade.php'), 'utf8');
    const start = source.indexOf('    function showOrderGap(');
    const end = source.indexOf('    function renderIndependentOrders(', start);
    const code = source.slice(start, end).replace("@json(url('/chart/simulated-orders'))", "'/chart/simulated-orders'");
    const nodes = new Map();
    const dialog = {showModal(){this.open = true;}, close(){this.open = false;}};
    nodes.set('ttl-order-gap-dialog', dialog);
    for (const id of ['ttl-order-gap-message','ttl-order-gap-continue','ttl-order-gap-delete','ttl-order-gap-cancel']) nodes.set(id, {});
    let request;
    const context = {document:{getElementById:id=>nodes.get(id)}, orderHeaders:{}, status:{}, simulatedSyncAt:1,
        fetch:async (url, options) => { request={url, options}; return {ok:true, json:async()=>({orders:[]})}; },
        setIndependentOrders(){}, drawShapes(){}, synchronizeSimulatedOrders:async()=>{}, removeIndependentOrder:async()=>{}};
    vm.createContext(context);
    vm.runInContext(code, context);
    context.showOrderGap({id:9, state:{wrong_side:{time:420}}});
    assert.equal(dialog.open, true);
    assert.match(nodes.get('ttl-order-gap-message').textContent, /سمت نامناسب/);
    await nodes.get('ttl-order-gap-continue').onclick();
    assert.equal(request.url, '/chart/simulated-orders/9/resume-wrong-side');
    assert.deepEqual(JSON.parse(request.options.body), {time:420});
    assert.equal(dialog.open, false);
});
