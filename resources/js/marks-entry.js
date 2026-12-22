import { exams, examSubjects } from './exam-mocks';
import { catalog } from './assignment-mocks';
import { selectMarksScope, markEntryKey, inspectMarkEntry, prepareMarksAction } from './marks-entry-state';

import { teacherMarksChoices, createTeacherMarksPreview } from './teacher-marks-state';
import { initializeMarksTransfer } from './marks-transfer';
import { selectTeacherSubmission, returnedMarksPreview } from './teacher-submissions-state';

const root = document.querySelector('[data-marks-ui]');
if (root) {
    const teacherMode = root.hasAttribute('data-teacher-marks');
    const teacherState = teacherMode ? createTeacherMarksPreview() : null;
    const selects = Object.fromEntries(['exam', 'class', 'section', 'subject'].map(key => [key, root.querySelector(`#marks-${key}`)]));
    const body = root.querySelector('[data-marks-rows]');
    function options(select, values, placeholder = null) {
        select.replaceChildren();
        if (placeholder) select.add(new Option(placeholder, ''));
        values.forEach(value => select.add(new Option(value.label ?? value, value.value ?? value)));
        if (!select.options.length) select.add(new Option('No configured subjects', ''));
    }
    function examScope() {
        const exam = exams.find(item => item.id === Number(selects.exam.value));
        if (teacherMode) {
            const assigned = teacherMarksChoices(selects.exam.value).assigned;
            options(selects.class, [...new Set(assigned.map(item => item.class))]);
            teacherFilters(); return;
        }
        options(selects.class, [exam.class]);
        options(selects.subject, examSubjects.filter(item => item.examId === exam.id).map(item => ({ value: item.code, label: `${item.code} / ${catalog.find(subject => subject.session === exam.session && subject.class === exam.class && subject.code === item.code)?.name ?? item.code}` })));
        options(selects.section, ['A', 'B'], 'All sections');
        render();
    }
    function teacherFilters() {
        const assigned = teacherMarksChoices(selects.exam.value).assigned.filter(item => item.class === selects.class.value);
        const previousSection = selects.section.value;
        options(selects.section, [...new Set(assigned.map(item => item.section))]);
        if ([...selects.section.options].some(item => item.value === previousSection)) selects.section.value = previousSection;
        const previousSubject = selects.subject.value;
        options(selects.subject, [...new Set(assigned.filter(item => item.section === selects.section.value).map(item => item.subject))].map(code => ({ value: code, label: `${code} / ${catalog.find(item => item.code === code)?.name ?? code}` })));
        if ([...selects.subject.options].some(item => item.value === previousSubject)) selects.subject.value = previousSubject;
        render();
    }
    const entries = new Map();
    const drafts = new Map();
    let rowUpdates = [];
    let showMissing = false;
    const currentScope = () => ({ ...(teacherMode ? teacherState.select(selects.exam.value, selects.class.value, selects.section.value, selects.subject.value) : selectMarksScope(selects.exam.value, selects.class.value, selects.section.value, selects.subject.value)), section: selects.section.value });
    const scopeKey = () => JSON.stringify([selects.exam.value, selects.subject.value, selects.section.value]);
    function updateProgress() {
        const scope = currentScope();
        const summary = prepareMarksAction(scope.submitted ? { ...scope, readonly: false } : scope, entries);
        root.querySelector('[data-marks-progress]').textContent = `${summary.complete} of ${summary.total} complete / ${summary.absent} absent / ${summary.invalid} invalid`;
        const progress = root.querySelector('#marks-progress-bar'); progress.max = Math.max(1, summary.total); progress.value = summary.complete;
        const saved = drafts.get(scopeKey());
        const changed = saved ? JSON.stringify(saved) !== JSON.stringify(summary.snapshot) : summary.snapshot.some(entry => entry.absent || String(entry.theory).trim() || String(entry.practical).trim());
        root.querySelector('[data-marks-save-state]').textContent = scope.submitted ? 'Submitted (mock) / Read-only until refresh.' : changed ? 'Unsaved changes in this scope.' : saved ? 'Draft snapshot saved in memory for this scope.' : 'No draft saved for this scope.';
        const disabled = scope.readonly || !scope.configuration || !scope.rows.length || inspectMarkEntry({}, scope.configuration).errors.configuration;
        root.querySelector('[data-save-marks]').disabled = Boolean(disabled);
        root.querySelector('[data-submit-marks]').disabled = Boolean(disabled);
        if (teacherMode) for (const control of root.querySelectorAll('[data-export-sample], [data-import-marks]')) control.disabled = Boolean(disabled);
    }
    function render() {
        const scope = currentScope();
        const limits = scope.configuration ? `Theory maximum ${scope.configuration.theory}; practical maximum ${scope.configuration.practical}.` : 'No configured subject.';
        root.querySelector('[data-marks-context]').textContent = `${scope.exam?.session ?? ''} / ${scope.exam?.class ?? ''} / ${scope.submitted ? 'Submitted (mock)' : scope.exam?.status ?? 'No assigned examination'}. ${limits} ${scope.readonly ? 'Read-only examination.' : 'Explicit mock participants only; no grading criteria are used.'}`;
        root.querySelector('[data-marks-count]').textContent = `${scope.rows.length} participants`;
        root.querySelector('[data-marks-error]').textContent = '';
        root.querySelector('[data-marks-feedback]').textContent = '';
        body.replaceChildren(); rowUpdates = []; showMissing = false;
        scope.rows.forEach(({ student, enrollment }) => {
            const key = markEntryKey(scope.exam.id, scope.configuration.code, enrollment.id);
            if (!entries.has(key)) entries.set(key, { theory: '', practical: '', absent: false });
            const entry = entries.get(key);
            const row = body.insertRow();
            [student.id, student.name, enrollment.roll, enrollment.section].forEach((value, index) => {
                const cell = document.createElement(index ? 'td' : 'th'); if (!index) cell.scope = 'row'; cell.textContent = value; row.append(cell);
            });
            const inputs = {};
            const errorId = `marks-error-${enrollment.id}`;
            const blocked = scope.readonly || Boolean(inspectMarkEntry({}, scope.configuration).errors.configuration);
            for (const component of ['theory', 'practical']) {
                const input = document.createElement('input'); input.type = 'text'; input.inputMode = 'decimal'; input.className = 'form-control form-control-sm marks-input';
                input.autocomplete = 'off'; input.value = entry[component];
                input.setAttribute('aria-label', `${component === 'theory' ? 'Theory' : 'Practical'} marks for ${student.id}`);
                input.setAttribute('aria-describedby', errorId);
                input.placeholder = scope.configuration[component] === 0 ? 'Not applicable' : `0-${scope.configuration[component]}`;
                input.addEventListener('input', () => { entry[component] = input.value; changed(); });
                inputs[component] = input; row.insertCell().append(input);
            }
            const absent = document.createElement('input'); absent.type = 'checkbox'; absent.className = 'form-check-input'; absent.checked = entry.absent; absent.disabled = blocked;
            absent.setAttribute('aria-label', `Absent ${student.id}`);
            absent.addEventListener('change', () => {
                entry.absent = absent.checked;
                if (entry.absent) for (const component of ['theory', 'practical']) { entry[component] = ''; inputs[component].value = ''; }
                changed();
            });
            row.insertCell().append(absent);
            const statusCell = row.insertCell(); const label = document.createElement('span'); const error = document.createElement('small');
            error.id = errorId; error.className = 'd-block text-danger'; statusCell.append(label, error);
            function updateRow() {
                const state = inspectMarkEntry(entry, scope.configuration);
                label.textContent = state.label;
                error.textContent = [...Object.values(state.errors), ...(showMissing ? state.missing.map(component => `Enter ${component} marks.`) : [])].join(' ');
                for (const component of ['theory', 'practical']) {
                    inputs[component].disabled = blocked || entry.absent || scope.configuration[component] === 0;
                    inputs[component].setAttribute('aria-invalid', String(Boolean(state.errors[component] || (showMissing && state.missing.includes(component)))));
                }
            }
            function changed() {
                root.querySelector('[data-marks-error]').textContent = ''; root.querySelector('[data-marks-feedback]').textContent = '';
                updateRow(); updateProgress();
            }
            rowUpdates.push(updateRow); updateRow();
        });
        if (!scope.rows.length) {
            const cell = body.insertRow().insertCell(); cell.colSpan = 8; cell.className = 'text-center text-secondary py-4';
            cell.textContent = !scope.configuration ? (teacherMode ? 'No configured subject available in this assigned scope.' : 'No exam subject configuration. Configure subjects before entering marks.') : 'No explicit participants in this class and section.';
        }
        updateProgress();
    }
    function action(submit = false, confirmed = false) {
        const scope = currentScope();
        const result = prepareMarksAction(scope, entries, submit);
        showMissing = submit; rowUpdates.forEach(update => update());
        root.querySelector('[data-marks-error]').textContent = result.message;
        root.querySelector('[data-marks-feedback]').textContent = '';
        if (!result.ok) { body.querySelector('[aria-invalid="true"]')?.focus(); return; }
        if (submit && teacherMode) {
            if (!confirmed) { root.querySelector('[data-marks-confirm]').showModal(); return; }
            const submitted = teacherState.submit(scope, entries);
            if (!submitted.ok) { root.querySelector('[data-marks-error]').textContent = submitted.message; return; }
            render(); root.querySelector('[data-marks-feedback]').textContent = 'Submitted preview / This scope is read-only until refresh. No official submission occurred.'; return;
        }
        if (!submit) drafts.set(scopeKey(), result.snapshot);
        updateProgress();
        root.querySelector('[data-marks-feedback]').textContent = submit
            ? `Submission preview ready for ${result.total} participants in this scope. Nothing was officially submitted or locked.`
            : `Draft saved in memory for ${result.total} participants, including incomplete rows. Refresh clears this draft.`;
    }
    root.querySelector('[data-save-marks]').addEventListener('click', () => action(false));
    root.querySelector('[data-submit-marks]').addEventListener('click', () => action(true));
    root.querySelector('[data-marks-form]').addEventListener('submit', event => { event.preventDefault(); action(false); });
    if (teacherMode) {
        initializeMarksTransfer(root, { currentScope, entries, render });
        const dialog = root.querySelector('[data-marks-confirm]');
        root.querySelector('[data-cancel-submit]').addEventListener('click', () => dialog.close());
        root.querySelector('[data-confirm-submit]').addEventListener('click', () => { dialog.close(); action(true, true); });
    }
    options(selects.exam, (teacherMode ? teacherMarksChoices().exams : exams).map(exam => ({ value: exam.id, label: `${exam.name} / ${exam.session} / ${exam.class}` })));
    selects.exam.addEventListener('change', examScope);
    ['class', 'section', 'subject'].forEach(key => selects[key].addEventListener('change', teacherMode && key !== 'subject' ? teacherFilters : render));
    examScope();
    if (teacherMode) {
        const returnedId = new URLSearchParams(window.location.search).get('returned');
        const record = selectTeacherSubmission(returnedId);
        if (record?.status === 'Returned') {
            selects.exam.value = String(record.examId); examScope();
            selects.class.value = record.class; teacherFilters();
            selects.section.value = record.section; teacherFilters();
            selects.subject.value = record.subject;
            const correction = returnedMarksPreview(returnedId, currentScope());
            if (correction) {
                correction.entries.forEach(([key, value]) => entries.set(key, value)); render();
                root.querySelector('[data-marks-feedback]').textContent = `Returned mock entry / Admin remarks: ${correction.remarks} Corrections remain in memory until refresh.`;
            }
        }
    }
}
