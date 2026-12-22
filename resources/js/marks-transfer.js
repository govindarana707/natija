import { sampleMarksTemplate, simulatedMarksFile, validateMarksImport, applyMarksImport } from './marks-transfer-state';

export function initializeMarksTransfer(root, { currentScope, entries, render }) {
    const exportDialog = root.querySelector('[data-export-dialog]');
    const importDialog = root.querySelector('[data-import-dialog]');
    const input = root.querySelector('#marks-import-file');
    const scenario = root.querySelector('#marks-import-scenario');
    const feedback = root.querySelector('[data-import-feedback]');
    const apply = root.querySelector('[data-apply-import]');
    let validatedFile = null;
    function reset() { validatedFile = null; apply.disabled = true; feedback.textContent = ''; root.querySelector('[data-import-rows]').replaceChildren(); }
    function cells(row, values) { values.forEach(value => { row.insertCell().textContent = value; }); }
    root.querySelector('[data-export-sample]').addEventListener('click', () => {
        const template = sampleMarksTemplate(currentScope()); if (!template) return;
        root.querySelector('[data-export-scope]').textContent = `${template.scope.session} / Exam ${template.scope.examId} / ${template.scope.class} / ${template.scope.section} / ${template.scope.subject}; theory ${template.scope.theory}, practical ${template.scope.practical}`;
        const head = root.querySelector('[data-export-columns]'); head.replaceChildren(); const header = document.createElement('tr'); head.append(header);
        template.columns.forEach(label => { const th = document.createElement('th'); th.scope = 'col'; th.textContent = label; header.append(th); });
        const body = root.querySelector('[data-export-rows]'); body.replaceChildren();
        template.rows.forEach(row => cells(body.insertRow(), [row.studentId, row.studentName, ...('theory' in row ? [''] : []), ...('practical' in row ? [''] : []), '']));
        exportDialog.showModal();
    });
    root.querySelector('[data-import-marks]').addEventListener('click', () => {
        if (!sampleMarksTemplate(currentScope())) return;
        reset(); input.value = ''; importDialog.showModal();
    });
    input.addEventListener('change', reset); scenario.addEventListener('change', reset);
    root.querySelector('[data-close-export]').addEventListener('click', () => exportDialog.close());
    root.querySelector('[data-close-import]').addEventListener('click', () => importDialog.close());
    root.querySelector('[data-validate-import]').addEventListener('click', () => {
        reset();
        if (!input.files.length || !/\.xlsx?$/i.test(input.files[0].name)) { feedback.textContent = 'Select an .xlsx or .xls filename for this simulated preview.'; return; }
        const template = sampleMarksTemplate(currentScope());
        if (!template) { feedback.textContent = 'The selected scope is empty or read-only.'; return; }
        const file = simulatedMarksFile(template, scenario.value);
        const result = validateMarksImport(currentScope(), file);
        feedback.textContent = result.ok ? `${result.rows.length} valid fixture row(s). Apply Marks will replace table values without saving or submitting.` : ['Cannot apply this fixture.', ...result.errors].join(' ');
        const body = root.querySelector('[data-import-rows]');
        result.rows.forEach(row => cells(body.insertRow(), [row.row, row.studentId, row.studentName, row.entry.theory, row.entry.practical, row.entry.absent ? 'Yes' : 'No', row.errors.join(' ') || 'Valid']));
        validatedFile = result.ok ? file : null; apply.disabled = !result.ok;
    });
    apply.addEventListener('click', () => {
        const result = applyMarksImport(currentScope(), validatedFile, entries);
        if (!result.ok) { reset(); feedback.textContent = 'Revalidate the fixture for the current editable scope.'; return; }
        importDialog.close(); reset(); render();
        root.querySelector('[data-marks-feedback]').textContent = 'Simulated import applied to editable marks. Review values, then Save Draft or Submit Marks separately.';
    });
    for (const select of root.querySelectorAll('.compact-filters select')) select.addEventListener('change', reset);
}
