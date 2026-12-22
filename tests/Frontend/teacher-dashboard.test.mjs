import test from 'node:test';
import assert from 'node:assert/strict';
import { teacherDashboardPreview } from '../../resources/js/teacher-dashboard-state.js';

test('teacher dashboard reuses Anita assignment and configured exam without invented saved entries', () => {
    const preview = teacherDashboardPreview();
    assert.equal(preview.teacher.name, 'Anita Thapa');
    assert.deepEqual(preview.assigned.map(item => [item.teacherId, item.class, item.section, item.subject]), [['TCH-005', 'Class 10', 'A', 'SOC-10']]);
    assert.deepEqual(preview.counts, { assignments: 1, pending: 1, drafts: 0, submitted: 0 });
    assert.equal(preview.work[0].exam.id, 1);
    assert.equal(preview.work[0].status, 'Not started');
});
test('unconfigured, historical and missing teacher scopes do not become pending marks work', () => {
    const sita = teacherDashboardPreview('TCH-001');
    assert.equal(sita.assigned.length, 2);
    assert.equal(sita.counts.pending, 0);
    assert.ok(sita.work.every(item => item.status === 'Configuration pending'));
    assert.equal(teacherDashboardPreview('TCH-001', '2082').assigned.length, 1);
    const missing = teacherDashboardPreview('unknown');
    assert.deepEqual(missing.assigned, []);
    assert.deepEqual(missing.work, []);
});
