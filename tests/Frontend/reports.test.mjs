import test from 'node:test';
import assert from 'node:assert/strict';
import { dependentFilters } from '../../resources/js/reports-state.js';

test('changing academic scope clears only dependent report selections', () => {
    assert.deepEqual(dependentFilters('session_id'), ['exam_id', 'class_id', 'section_label', 'subject_id']);
    assert.deepEqual(dependentFilters('exam_id'), ['class_id', 'section_label', 'subject_id']);
    assert.deepEqual(dependentFilters('class_id'), ['section_label', 'subject_id']);
    assert.deepEqual(dependentFilters('section_label'), ['subject_id']);
    assert.deepEqual(dependentFilters('subject_id'), []);
});
