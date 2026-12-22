import test from 'node:test';
import assert from 'node:assert/strict';
import { lookupStudentPreview } from '../../resources/js/student-portal-state.js';
import { portalExamples } from '../../resources/js/portal-mocks.js';

const example = key => portalExamples.find(item => item.key === key);
test('only the published synthetic snapshot returns a result and marksheet', () => {
    const result = lookupStudentPreview(example('published'));
    assert.equal(result.state, 'published');
    assert.equal(result.sheet.student.id, 'STU-0006');
    assert.equal(result.sheet.publication, 'Published');
    assert.equal(result.sheet.total, '711 / 900');
    assert.equal(result.sheet.symbol, 'MOCK-000006');
    assert.equal(result.sheet.percentage, undefined);
});
test('wrong symbol and wrong DOB use the same generic published lookup failure', () => {
    const request = example('published');
    const wrongSymbol = lookupStudentPreview({ ...request, symbol: 'NO-MATCH' });
    const wrongDob = lookupStudentPreview({ ...request, dob: '2011-06-16' });
    assert.deepEqual(wrongSymbol, wrongDob);
    assert.equal(wrongSymbol.state, 'invalid');
    assert.equal(wrongSymbol.sheet, undefined);
    assert.equal(lookupStudentPreview({ ...request, symbol: 'MOCK-6' }).state, 'invalid');
});
test('unpublished and empty states expose no student result irrespective of matching identifiers', () => {
    const pending = lookupStudentPreview(example('unpublished'));
    assert.equal(pending.state, 'unpublished');
    assert.equal(pending.sheet, undefined);
    assert.deepEqual(lookupStudentPreview({ ...example('unpublished'), symbol: 'WRONG', dob: '2011-06-16' }), pending);
    assert.equal(lookupStudentPreview(example('empty')).state, 'empty');
});
test('lookup validates required fields and canonical AD calendar dates', () => {
    assert.equal(lookupStudentPreview({}).state, 'validation');
    assert.ok(lookupStudentPreview({ ...example('published'), dob: '2011-02-30' }).errors.dob);
    assert.ok(lookupStudentPreview({ ...example('published'), symbol: '' }).errors.symbol);
    assert.ok(lookupStudentPreview({ ...example('published'), examId: 999 }).errors.exam);
});
