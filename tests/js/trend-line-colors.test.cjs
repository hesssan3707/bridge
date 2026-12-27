const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

test('trend line colors reflect valid, invalid and pending analysis', () => {
    const source = fs.readFileSync(process.env.ORDER_CHART_SOURCE || path.resolve(__dirname, '../../resources/views/strategies/three-trend-lines.blade.php'), 'utf8');
    const start = source.indexOf('    function trendLineState(');
    const end = source.indexOf('    function renderSelectedHandles(', start);
    const context = {trendLineQuality:new Map(), analysisZones:new Map(), lineColors:['#f59e0b'], zoneColor:()=> '#22c55e'};
    vm.createContext(context);
    vm.runInContext(source.slice(start, end), context);
    const shape = {id:1, shape_type:'trendline'};
    assert.equal(context.shapeColor(shape, 0), '#475569');
    context.trendLineQuality.set(1, {valid:true, contacts:2});
    assert.equal(context.shapeColor(shape, 0), '#38bdf8');
    context.trendLineQuality.set(1, {valid:false, contacts:1, has_invalid_contacts:true, contact_points:[{valid:false, actual_contact:true}]});
    assert.equal(context.shapeColor(shape, 0), '#ef4444');
    context.trendLineQuality.set(1, {valid:false, stopped_at:123});
    assert.equal(context.shapeColor(shape, 0), '#ef4444');
    context.trendLineQuality.set(1, {valid:false, contacts:1});
    assert.equal(context.shapeColor(shape, 0), '#475569');
});

test('single invalid contact is normal and ignored contacts do not invalidate', () => {
    const source = fs.readFileSync(process.env.ORDER_CHART_SOURCE || path.resolve(__dirname, '../../resources/views/strategies/three-trend-lines.blade.php'), 'utf8');
    const start = source.indexOf('    function trendLineState(');
    const end = source.indexOf('    function shapeColor(', start);
    const context = {};
    vm.createContext(context);
    vm.runInContext(source.slice(start, end), context);
    assert.equal(context.trendLineState({contacts:0, contact_points:[{valid:false, actual_contact:true}]}), 'normal');
    assert.equal(context.trendLineState({valid:true, contacts:2, contact_points:[{valid:false, ignored:true, actual_contact:true}]}), 'valid');
    assert.equal(context.trendLineState({valid:false, contacts:0, stopped_at:0}), 'invalid');
});
