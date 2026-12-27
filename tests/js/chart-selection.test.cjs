const assert = require('node:assert/strict');
const select = require('../../public/js/chart-selection.js');

const candidate = (key, area, updatedAt) => ({key, area, updatedAt});
assert.equal(select([candidate('large', 100, 20), candidate('small', 89, 10)]).key, 'small');
assert.equal(select([candidate('large', 100, 20), candidate('small', 90, 10)]).key, 'large');
assert.equal(select([candidate('large', 100, 10), candidate('small', 95, 20)]).key, 'small');
assert.equal(select([candidate('large', 120, 30), candidate('middle', 108, 20), candidate('small', 100, 10)]).key, 'middle');
assert.equal(select([]), null);
assert.equal(select([candidate('bad', 0, 20)]), null);
