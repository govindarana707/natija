import test from 'node:test';
import assert from 'node:assert/strict';
import { resultOptions } from '../../resources/js/result-filters.js';
import { selectResultScope } from '../../resources/js/results-state.js';

const options = [
    { exam: 6, id: 19, name: 'Class 1', sections: ['A', 'B'] },
    { exam: 6, id: 20, name: 'Class 2', sections: [] },
    { exam: 7, id: 35, name: 'Class 1', sections: ['C'] },
];

test('loaded IDs keep the selected exam, class and section', () => {
    const state = resultOptions(options, '6', '19', 'B');
    assert.deepEqual(state.classes.map(item => item.id), [19, 20]);
    assert.equal(state.classId, '19');
    assert.equal(state.section, 'B');
});

test('examination changes invalidate foreign classes and sections', () => {
    const state = resultOptions(options, '7', '19', 'A');
    assert.deepEqual(state.classes.map(item => item.id), [35]);
    assert.equal(state.classId, '');
    assert.deepEqual(state.sections, []);
    assert.equal(resultOptions(options, '7', '35', 'A').section, '');
    assert.deepEqual(resultOptions(options, '').classes, []);
});

test('sectionless classes have no selectable section', () => {
    const state = resultOptions(options, '6', '20', 'A');
    assert.equal(state.section, '');
    assert.deepEqual(state.sections, []);
});

test('result filters preserve academic scope and empty states', () => {
    assert.deepEqual(selectResultScope(2, 'Class 9', 'A').rows.map(row => row.enrollment.id), [7]);
    assert.equal(selectResultScope(2, 'Class 10').rows.length, 0);
    assert.equal(selectResultScope(99, 'Class 9').rows.length, 0);
});
