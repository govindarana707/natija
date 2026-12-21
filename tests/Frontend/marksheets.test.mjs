import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { selectMarksheetPreview } from '../../resources/js/marksheets-state.js';
import { marksheetExamples } from '../../resources/js/marksheet-mocks.js';

test('marksheet binds existing identity and exact authored result snapshot', () => {
    const sheet = selectMarksheetPreview(2, 6);
    assert.equal(sheet.student.id, 'STU-0006');
    assert.equal(sheet.enrollment.class, 'Class 9');
    assert.equal(sheet.total, '702 / 900');
    assert.equal(sheet.gpa, '3.30');
    assert.equal(sheet.publication, 'Awaiting Verification');
    assert.deepEqual(sheet.subjects.map(subject => subject.marks), ['80', '78', '82', '76', '79', '73', '81', '77', '76']);
    assert.equal(sheet.subjects.length, 9);
    assert.equal(selectMarksheetPreview(3, 6).total, '711 / 900');
});
test('incomplete exams, wrong enrollment scopes and missing authored marksheets stay empty', () => {
    assert.equal(selectMarksheetPreview(1, 11), null);
    assert.equal(selectMarksheetPreview(2, 11), null);
    assert.equal(selectMarksheetPreview(2, 8), null);
    assert.equal(selectMarksheetPreview(99, 6), null);
});
test('A4 print stylesheet removes application chrome and preserves hidden empty previews', () => {
    const css = readFileSync(new URL('../../resources/css/marksheets.css', import.meta.url), 'utf8');
    assert.match(css, /@page natija-marksheet\s*\{\s*size:\s*A4 portrait/);
    assert.match(css, /@media print/);
    assert.match(css, /\.marksheet-paper\[hidden\]\s*\{\s*display:\s*none !important/);
});

test('stale or incomplete authored marksheet snapshots are not displayed', () => {
    const example = marksheetExamples[0];
    const original = structuredClone(example);
    try {
        example.revision = 'stale';
        assert.equal(selectMarksheetPreview(2, 6), null);
        example.revision = original.revision;
        example.total = 'inconsistent fixture';
        assert.equal(selectMarksheetPreview(2, 6), null);
        example.total = original.total;
        example.grades = [];
        assert.equal(selectMarksheetPreview(2, 6), null);
    } finally { Object.assign(example, original); }
});
