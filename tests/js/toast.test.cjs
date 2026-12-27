const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

test('toast replaces English server errors with Persian and preserves Persian messages', () => {
    class Node { get textContent() { return this.text || ''; } set textContent(value) { this.text=value; } }
    const status=new Node(); status.dataset={}; status.getBoundingClientRect=()=>({left:0,right:100,top:0,bottom:30,width:100,height:30});
    const document={getElementById:()=>status,addEventListener(){}};
    const source=fs.readFileSync(path.resolve(__dirname,'../../public/js/chart-toast.js'),'utf8');
    vm.runInNewContext(source,{Node,document,setTimeout:()=>1,clearTimeout(){},Date});
    status.textContent='Network failure';
    assert.match(status.textContent,/خطا/);
    assert.doesNotMatch(status.textContent,/[A-Za-z]/);
    status.textContent='هشدار: دریافت کندل قطع شده است.';
    assert.equal(status.dataset.kind,'warning');
});
