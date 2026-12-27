const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

test('replay updates hidden candles without moving the visible range', async () => {
    const elements = new Map();
    function element(id) {
        if (elements.has(id)) return elements.get(id);
        const handlers = {};
        const item = {
            id, handlers, value:'', textContent:'', innerHTML:'', hidden:false, disabled:false, options:[], dataset:{},
            classList:{toggle() {}}, setAttribute() {}, addEventListener(name, handler) { handlers[name] = handler; },
            click() { return handlers.click?.({target:item, currentTarget:item}); },
            replaceChildren() { item.options = []; }, add(option) { item.options.push(option); }, appendChild() {},
            getBoundingClientRect() { return {left:0, top:0, width:900, height:500}; },
            getContext() { return {clearRect() {}, setTransform() {}, setLineDash() {}}; },
            contains() { return false; }
        };
        elements.set(id, item); return item;
    }
    element('history-page').dataset = {previewUrl:'/preview', dataUrl:'/data', sessionsUrl:'/sessions', csrf:'token'};
    element('ttl-market').value = 'BTCUSDT';
    element('ttl-market').options = [{value:'BTCUSDT'}];
    let range = {from:1200, to:1300}, scrollCount = 0, interval = null, notification = null;
    const scale = {
        getVisibleLogicalRange() { return {...range}; }, setVisibleLogicalRange(value) { range = {...value}; },
        scrollToRealTime() { scrollCount++; }, subscribeVisibleLogicalRangeChange() {},
    };
    const chart = {timeScale() { return scale; }, addCandlestickSeries() { return {setData() {}}; }, subscribeClick() {}, resize() {}};
    const candles = Array.from({length:1501}, (_, index) => ({time:index + 1, open:1, high:2, low:1, close:2}));
    const response = {candles, timeframe:'5m', timeframes:['5m'], exchange:'bybit', news:[]};
    const sandbox = {
        document:{getElementById:element, addEventListener() {}, createElement() { return element(`created-${elements.size}`); }},
        window:{LightweightCharts:{}, candleTimeline:data => data},
        LightweightCharts:{CrosshairMode:{Normal:0}, createChart() { return chart; }},
        matchMedia() { return {matches:false}; }, localStorage:{getItem() { return null; }}, location:{search:''},
        URLSearchParams, Option:function (text, value) { this.text = text; this.value = value; },
        ResizeObserver:class { observe() {} }, devicePixelRatio:1,
        fetch:async url => ({ok:true, json:async () => url === '/sessions' ? [] : url.startsWith('/preview') ? {data:response} : response}),
        setInterval(callback) { interval = callback; return 1; }, clearInterval() { interval = null; },
        setTimeout(callback, delay) { notification = {callback, delay}; return 1; }, clearTimeout() { notification = null; },
    };
    vm.runInNewContext(fs.readFileSync('public/js/chart-history.js', 'utf8'), sandbox);
    for (let index = 0; index < 8; index++) await new Promise(resolve => setImmediate(resolve));

    element('history-rewind').value = '1000';
    element('history-rewind').handlers.blur();
    assert.equal(element('history-rewind').value, 1000);
    assert.equal((range.to - 500) / (range.to - range.from), 0.2);
    let prevented = false;
    element('history-rewind').handlers.beforeinput({data:'e', preventDefault() { prevented = true; }});
    assert.equal(prevented, true);
    const afterJump = scrollCount;
    range = {from:300, to:450};
    element('history-play').click();
    assert.match(element('history-play').innerHTML, /M6 4h4/);
    interval();
    assert.equal(element('history-rewind').value, 999);
    assert.deepEqual(range, {from:300, to:450});
    assert.equal(scrollCount, afterJump);
    element('history-rewind').handlers.focus();
    assert.equal(interval, null);
    element('history-rewind').value = '9999';
    element('history-rewind').handlers.blur();
    assert.equal(element('history-rewind').value, 1500);
    element('history-rewind').value = '999';
    element('history-rewind').handlers.blur();
    element('history-next').click();
    assert.equal(element('history-rewind').value, 998);
    assert.match(element('history-play').innerHTML, /M7 4v16/);
    element('history-faster').click();
    assert.equal(element('history-speed').textContent, '2 CPS');
    element('history-rewind').value = '0';
    element('history-rewind').handlers.blur();
    element('history-play').click();
    assert.equal(notification.delay, 4000);
    notification.callback();
    assert.equal(element('ttl-status').textContent, '');
});
