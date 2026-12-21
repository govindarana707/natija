import test from 'node:test';
import assert from 'node:assert/strict';
import { selectReportPreview } from '../../resources/js/reports-state.js';

test('reports reuse complete result snapshot identity and authored statistics', () => {
    const report = selectReportPreview('2083', 2, 'Class 9');
    assert.equal(report.summary.revision, 'mock-second-v1');
    assert.equal(report.summary.students, report.scope.rows.length);
    assert.equal(report.summary.mean, '73.50%');
    assert.equal(report.classRows.length, 2);
});
test('session, class, section and subject filters prevent cross-scope report data', () => {
    assert.equal(selectReportPreview('2082', 2, 'Class 9').summary, null);
    assert.equal(selectReportPreview('2083', 2, 'Class 10').summary, null);
    const report = selectReportPreview('2083', 2, 'Class 9', 'A', 'MAT-09');
    assert.equal(report.summary.students, 1);
    assert.equal(report.subjectRows.length, 1);
    assert.equal(report.subjectRows[0].mean, '72.00 / 100');
    assert.equal(selectReportPreview('2083', 1, 'Class 10').summary, null);
    assert.equal(selectReportPreview('2084', 99, '').summary, null);
});
