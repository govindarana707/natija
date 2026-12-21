import { exams } from './exam-mocks';
import Modal from 'bootstrap/js/dist/modal';
import { selectResultScope, processingPreview, selectMeritPreview, initialReviewPreview, reviewResultPreview } from './results-state';

const root = document.querySelector('[data-results-ui]');
if (root) {
    const selects = Object.fromEntries(['exam', 'class', 'section'].map(key => [key, root.querySelector(`#results-${key}`)]));
    const loaded = new Set();
    const reviews = new Map();
    const rows = root.querySelector('[data-result-rows]');
    const feedback = root.querySelector('[data-results-feedback]');
    const scope = () => selectResultScope(selects.exam.value, selects.class.value, selects.section.value);
    function reviewState(current) {
        if (!reviews.has(current.exam.id) || reviews.get(current.exam.id).revision !== (current.snapshot?.revision ?? null)) reviews.set(current.exam.id, initialReviewPreview(current));
        return reviews.get(current.exam.id);
    }
    function requestFor(current, state, operation) {
        return { operation, examId: current.exam.id, expectedRevision: current.snapshot?.revision, expectedStatus: state.status, loaded: loaded.has(current.exam.id) };
    }
    function options(select, values, placeholder = null) {
        select.replaceChildren(); if (placeholder) select.add(new Option(placeholder, ''));
        values.forEach(value => select.add(new Option(value.label ?? value, value.value ?? value)));
    }
    function render() {
        const current = scope();
        const review = reviewState(current);
        const status = review.status;
        root.querySelector('[data-results-context]').textContent = `${current.exam.name} / ${current.exam.session} / ${current.exam.class} / ${status} (mock). ${current.ready ? 'Complete marks snapshot available.' : 'Marks completion check not satisfied.'}`;
        root.querySelector('[data-result-count]').textContent = `${current.rows.length} students`;
        rows.replaceChildren();
        current.rows.forEach(row => {
            const tr = rows.insertRow();
            [row.student.id, row.student.name, row.enrollment.roll, row.enrollment.section, row.required ? `${row.completed}/${row.required} subjects / ${row.invalid} invalid` : 'Marks pending', loaded.has(current.exam.id) && current.ready ? row.score : 'Not loaded', `${status} (mock)`].forEach((value, index) => {
                const cell = document.createElement(index ? 'td' : 'th'); if (!index) cell.scope = 'row'; cell.textContent = value; tr.append(cell);
            });
        });
        if (!current.rows.length) { const cell = rows.insertRow().insertCell(); cell.colSpan = 7; cell.className = 'text-center text-secondary py-4'; cell.textContent = 'No mock result participants in this scope.'; }
        const merit = selectMeritPreview(current, loaded.has(current.exam.id));
        const meritBody = root.querySelector('[data-merit-rows]'); meritBody.replaceChildren();
        merit.forEach(row => {
            const tr = meritBody.insertRow();
            [row.rank, row.student.id, row.student.name, row.enrollment.roll, row.enrollment.section, row.score].forEach((value, index) => {
                const cell = document.createElement(index ? 'td' : 'th'); if (!index) cell.scope = 'row'; cell.textContent = value; tr.append(cell);
            });
        });
        if (!merit.length) { const cell = meritBody.insertRow().insertCell(); cell.colSpan = 6; cell.className = 'text-center text-secondary py-4'; cell.textContent = 'No mock merit rows. Load a complete processing preview for this scope.'; }
        root.querySelector('[data-merit-count]').textContent = `${merit.length} mock ranks`;
        root.querySelector('[data-review-status]').textContent = `Mock status: ${status} / Snapshot: ${current.snapshot?.revision ?? 'None'}`;
        const verification = reviewResultPreview(current, review, requestFor(current, review, 'verify'));
        const publication = reviewResultPreview(current, review, requestFor(current, review, 'publish'));
        root.querySelector('[data-verify-preview]').disabled = !verification.ok;
        root.querySelector('[data-publish-preview]').disabled = !publication.ok;
        root.querySelector('[data-review-hint]').textContent = !current.ready || !loaded.has(current.exam.id) ? 'Load a complete processing preview first.' : current.section ? 'Select All sections to review the complete exam/class mock cohort.' : status === 'Published' ? 'This mock snapshot already has Published display status.' : status === 'Verified' ? 'Verified mock snapshot is ready for publication confirmation preview.' : 'Complete mock snapshot is ready for verification confirmation preview.';
    }
    function changeExam() {
        const exam = exams.find(item => item.id === Number(selects.exam.value));
        options(selects.class, [exam.class]);
        const sections = [...new Set(selectResultScope(exam.id, exam.class).rows.map(row => row.enrollment.section))];
        options(selects.section, sections, 'All sections'); feedback.textContent = ''; render();
    }
    root.querySelector('[data-process-preview]').addEventListener('click', () => {
        const current = scope(); const result = processingPreview(current);
        if (result.ok) loaded.add(current.exam.id);
        feedback.textContent = result.message; render();
    });
    const dialog = root.querySelector('#result-confirmation');
    const confirm = root.querySelector('[data-confirm-result-preview]');
    let pending = null;
    function openConfirmation(operation) {
        const current = scope(); const state = reviewState(current);
        const request = requestFor(current, state, operation);
        const check = reviewResultPreview(current, state, request);
        if (!check.ok) { feedback.textContent = check.message; return; }
        pending = request; confirm.disabled = true;
        root.querySelector('#result-confirmation-title').textContent = operation === 'verify' ? 'Confirm verification preview' : 'Confirm publication preview';
        root.querySelector('#result-confirmation-description').textContent = `${operation === 'verify' ? 'Simulate Verified' : 'Simulate Published'} status for ${current.exam.name}, ${current.exam.session}, ${current.exam.class}, all ${current.rows.length} mock students, snapshot ${current.snapshot.revision}? This affects only the mock display in this page. Nothing is officially verified or published and no public access is enabled.`;
        Modal.getOrCreateInstance(dialog).show();
    }
    dialog.addEventListener('shown.bs.modal', () => { confirm.disabled = !pending; });
    dialog.addEventListener('hidden.bs.modal', () => { pending = null; root.querySelector('[data-process-preview]').focus(); });
    confirm.addEventListener('click', () => {
        if (!pending) return;
        const request = pending; pending = null; confirm.disabled = true;
        const current = scope();
        const result = reviewResultPreview(current, reviewState(current), { ...request, loaded: loaded.has(current.exam.id) });
        if (result.ok) reviews.set(current.exam.id, result.state);
        feedback.textContent = result.message; render(); Modal.getOrCreateInstance(dialog).hide();
    });
    root.querySelector('[data-verify-preview]').addEventListener('click', () => openConfirmation('verify'));
    root.querySelector('[data-publish-preview]').addEventListener('click', () => openConfirmation('publish'));
    options(selects.exam, exams.map(exam => ({ value: exam.id, label: `${exam.name} / ${exam.session} / ${exam.class}` })));
    selects.exam.addEventListener('change', changeExam);
    ['class', 'section'].forEach(key => selects[key].addEventListener('change', () => { feedback.textContent = ''; render(); }));
    changeExam();
}
