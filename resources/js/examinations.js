import Modal from 'bootstrap/js/dist/modal';
import { examClasses, exams, examSubjects, schedules, participants } from './exam-mocks';
import { catalog } from './assignment-mocks';
import { students, enrollments } from './student-mocks';

const root = document.querySelector('[data-exams-ui]');
if (root) {
    const year = root.querySelector('#exam-session');
    const classFilter = root.querySelector('#exam-class-filter');
    const rows = root.querySelector('[data-exam-rows]');
    const form = root.querySelector('[data-exam-form]');
    const editor = root.querySelector('#exam-editor');
    const fields = Object.fromEntries(['name', 'year', 'class', 'type', 'status', 'start', 'end'].map(key => [key, root.querySelector(`#exam-${key}`)]));
    const error = root.querySelector('[data-exam-error]');
    const locked = exam => ['Published', 'Awaiting Verification'].includes(exam.status);
    let editingId = null;
    function options(select, values, placeholder = null) {
        select.replaceChildren();
        if (placeholder) select.add(new Option(placeholder, ''));
        values.forEach(value => select.add(new Option(value.label ?? value, value.value ?? value)));
        if (!select.options.length) select.add(new Option('No classes in this session', ''));
    }
    function render() {
        rows.replaceChildren();
        const visible = exams.filter(exam => exam.session === year.value && (!classFilter.value || exam.class === classFilter.value));
        visible.forEach(exam => {
            const row = rows.insertRow();
            [exam.name, exam.session, exam.class, exam.type, `${exam.start} to ${exam.end}`, exam.status].forEach((value, index) => {
                const cell = document.createElement(index ? 'td' : 'th'); if (!index) cell.scope = 'row'; cell.textContent = value; row.append(cell);
            });
            const button = document.createElement('button'); button.type = 'button'; button.className = 'class-edit-action'; button.textContent = 'Edit';
            button.disabled = locked(exam); button.setAttribute('aria-label', `Edit ${exam.name}`); button.addEventListener('click', () => edit(exam)); row.insertCell().append(button);
        });
        if (!visible.length) { const cell = rows.insertRow().insertCell(); cell.colSpan = 7; cell.className = 'text-center text-secondary py-4'; cell.textContent = 'No examinations in this session and class.'; }
        root.querySelector('[data-exam-count]').textContent = `${visible.length} examinations`;
        refreshContext();
    }
    function edit(exam = null) {
        if (exam && locked(exam)) return;
        editingId = exam?.id ?? null; form.reset(); error.textContent = '';
        fields.year.value = exam?.session ?? year.value; options(fields.class, examClasses[fields.year.value]);
        ['name', 'type', 'status', 'start', 'end'].forEach(key => { fields[key].value = exam?.[key] ?? ({ type: 'Term', status: 'Draft' }[key] ?? ''); });
        if (exam) fields.class.value = exam.class;
        else if (classFilter.value) fields.class.value = classFilter.value;
        fields.year.disabled = Boolean(exam); fields.class.disabled = Boolean(exam);
        root.querySelector('#exam-editor-title').textContent = exam ? 'Edit Examination' : 'Add Examination';
        form.querySelector('[type=submit]').disabled = true; Modal.getOrCreateInstance(editor).show();
    }
    editor.addEventListener('shown.bs.modal', () => { form.querySelector('[type=submit]').disabled = false; fields.name.focus(); });
    editor.addEventListener('hidden.bs.modal', () => root.querySelector('[data-add-exam]').focus());
    form.addEventListener('input', () => { error.textContent = ''; });
    fields.year.addEventListener('change', () => options(fields.class, examClasses[fields.year.value]));
    form.addEventListener('submit', event => {
        event.preventDefault(); if (!form.reportValidity()) return;
        const candidate = { name: fields.name.value.trim(), session: fields.year.value, class: fields.class.value, type: fields.type.value, status: fields.status.value, start: fields.start.value, end: fields.end.value };
        if (!candidate.name || !examClasses[candidate.session].includes(candidate.class)) { error.textContent = 'Enter a name and select a valid academic class.'; return; }
        if (candidate.end < candidate.start) { error.textContent = 'End date must be on or after the start date.'; return; }
        if (schedules.some(slot => slot.examId === editingId && (slot.date < candidate.start || slot.date > candidate.end))) { error.textContent = 'Existing schedule dates must remain within the examination range.'; return; }
        if (exams.some(exam => exam.id !== editingId && exam.session === candidate.session && exam.class === candidate.class && exam.name.toLowerCase() === candidate.name.toLowerCase())) { error.textContent = 'This examination already exists in the selected session and class.'; return; }
        if (editingId) Object.assign(exams.find(exam => exam.id === editingId), candidate);
        else exams.push({ id: Math.max(...exams.map(exam => exam.id)) + 1, ...candidate });
        year.value = candidate.session; options(classFilter, examClasses[year.value], 'All classes'); render();
        root.querySelector('[data-exam-feedback]').textContent = `Examination ${editingId ? 'updated' : 'added'} in this preview only.`;
        Modal.getOrCreateInstance(editor).hide();
    });
    year.addEventListener('change', () => { options(classFilter, examClasses[year.value], 'All classes'); render(); });
    classFilter.addEventListener('change', render);
    root.querySelector('[data-reset-exams]').addEventListener('click', () => { year.value = '2083'; options(classFilter, examClasses[year.value], 'All classes'); render(); });
    root.querySelector('[data-add-exam]').addEventListener('click', () => edit());
    let selectedExamId = exams[0].id;
    let editingSubjectId = null;
    const contextSelect = root.querySelector('#configured-exam');
    const subjectRows = root.querySelector('[data-exam-subject-rows]');
    const subjectEditor = root.querySelector('#exam-subject-editor');
    const subjectForm = root.querySelector('[data-exam-subject-form]');
    const subjectSelect = root.querySelector('#configured-subject');
    const markFields = Object.fromEntries(['full', 'pass', 'theory', 'practical'].map(key => [key, root.querySelector(`#exam-marks-${key}`)]));
    const subjectError = root.querySelector('[data-exam-subject-error]');
    const currentExam = () => exams.find(exam => exam.id === selectedExamId);
    const scopedCatalog = () => catalog.filter(item => item.session === currentExam().session && item.class === currentExam().class);
    function refreshContext() {
        options(contextSelect, exams.map(exam => ({ value: exam.id, label: `${exam.name} / ${exam.session} / ${exam.class}` })));
        contextSelect.value = String(selectedExamId);
        root.querySelector('[data-exam-lock]').textContent = locked(currentExam()) ? 'Read-only processed/published examination.' : 'Configuration preview only.';
        renderSubjects();
        renderSchedule();
        renderSymbols();
    }
    function renderSubjects() {
        subjectRows.replaceChildren();
        const visible = examSubjects.filter(item => item.examId === selectedExamId);
        visible.forEach(item => {
            const row = subjectRows.insertRow();
            const label = scopedCatalog().find(subject => subject.code === item.code);
            [`${item.code} / ${label?.name ?? 'Subject'}`, item.full, item.pass ?? 'Not configured', item.theory, item.practical].forEach(text => { row.insertCell().textContent = text; });
            const button = document.createElement('button'); button.type = 'button'; button.className = 'class-edit-action'; button.textContent = 'Edit'; button.disabled = locked(currentExam());
            button.setAttribute('aria-label', `Edit configuration ${item.code}`); button.addEventListener('click', () => editSubject(item)); row.insertCell().append(button);
        });
        if (!visible.length) { const cell = subjectRows.insertRow().insertCell(); cell.colSpan = 6; cell.className = 'text-center text-secondary py-4'; cell.textContent = 'No subject configurations in this mock exam.'; }
        root.querySelector('[data-add-exam-subject]').disabled = locked(currentExam()) || !scopedCatalog().length;
    }
    function showPanel(name) {
        root.querySelectorAll('[data-exam-panel]').forEach(panel => { panel.hidden = panel.dataset.examPanel !== name; });
        root.querySelector('[data-exam-context]').hidden = name === 'listing';
        root.querySelectorAll('[data-exam-tab]').forEach(button => { const active = button.dataset.examTab === name; button.setAttribute('aria-pressed', String(active)); button.classList.toggle('btn-primary', active); button.classList.toggle('btn-outline-primary', !active); });
    }
    root.querySelectorAll('[data-exam-tab]').forEach(button => button.addEventListener('click', () => showPanel(button.dataset.examTab)));
    contextSelect.addEventListener('change', () => { selectedExamId = Number(contextSelect.value); refreshContext(); });
    function editSubject(item = null) {
        if (locked(currentExam())) return;
        editingSubjectId = item?.id ?? null; subjectForm.reset(); subjectError.textContent = '';
        options(subjectSelect, scopedCatalog().map(subject => ({ value: subject.code, label: `${subject.code} / ${subject.name}` })));
        if (item) subjectSelect.value = item.code;
        subjectSelect.disabled = Boolean(item);
        Object.entries(markFields).forEach(([key, input]) => { input.value = item?.[key] ?? ''; });
        root.querySelector('#exam-subject-editor-title').textContent = item ? 'Edit Exam Subject' : 'Add Exam Subject';
        subjectForm.querySelector('[type=submit]').disabled = true; Modal.getOrCreateInstance(subjectEditor).show();
    }
    subjectEditor.addEventListener('shown.bs.modal', () => { subjectForm.querySelector('[type=submit]').disabled = false; markFields.full.focus(); });
    subjectEditor.addEventListener('hidden.bs.modal', () => root.querySelector('[data-add-exam-subject]').focus());
    subjectForm.addEventListener('input', () => { subjectError.textContent = ''; });
    subjectForm.addEventListener('submit', event => {
        event.preventDefault(); if (locked(currentExam()) || !subjectForm.reportValidity()) return;
        const values = Object.fromEntries(Object.entries(markFields).map(([key, input]) => [key, Number(input.value)]));
        if (values.pass > values.full) { subjectError.textContent = 'Pass marks cannot exceed full marks.'; return; }
        if (Math.round(values.theory * 100) + Math.round(values.practical * 100) !== Math.round(values.full * 100)) { subjectError.textContent = 'Theory and practical maximum marks must add up to full marks.'; return; }
        if (examSubjects.some(item => item.id !== editingSubjectId && item.examId === selectedExamId && item.code === subjectSelect.value)) { subjectError.textContent = 'This subject is already configured for this exam.'; return; }
        if (editingSubjectId) Object.assign(examSubjects.find(item => item.id === editingSubjectId), values);
        else examSubjects.push({ id: Math.max(0, ...examSubjects.map(item => item.id)) + 1, examId: selectedExamId, code: subjectSelect.value, ...values });
        renderSubjects(); renderSchedule(); root.querySelector('[data-exam-feedback]').textContent = 'Subject configuration updated in this preview only.';
        Modal.getOrCreateInstance(subjectEditor).hide();
    });
    root.querySelector('[data-add-exam-subject]').addEventListener('click', () => editSubject());
    const scheduleRows = root.querySelector('[data-schedule-rows]');
    const scheduleEditor = root.querySelector('#schedule-editor');
    const scheduleForm = root.querySelector('[data-schedule-form]');
    const scheduleFields = Object.fromEntries(['subject', 'date', 'start', 'end', 'room'].map(key => [key, root.querySelector(`#schedule-${key}`)]));
    const scheduleError = root.querySelector('[data-schedule-error]');
    const symbolRows = root.querySelector('[data-symbol-rows]');
    const symbolError = root.querySelector('[data-symbol-error]');
    let editingScheduleId = null;
    function renderSchedule() {
        scheduleRows.replaceChildren();
        const visible = schedules.filter(slot => slot.examId === selectedExamId);
        visible.forEach(slot => {
            const row = scheduleRows.insertRow();
            [slot.code, slot.date, slot.start, slot.end, slot.room].forEach(value => { row.insertCell().textContent = value; });
            const button = document.createElement('button'); button.type = 'button'; button.className = 'class-edit-action'; button.textContent = 'Edit'; button.disabled = locked(currentExam());
            button.setAttribute('aria-label', `Edit schedule ${slot.code}`); button.addEventListener('click', () => editSchedule(slot)); row.insertCell().append(button);
        });
        if (!visible.length) { const cell = scheduleRows.insertRow().insertCell(); cell.colSpan = 6; cell.className = 'text-center text-secondary py-4'; cell.textContent = 'No schedule in this mock exam. Configure subjects before adding a schedule.'; }
        root.querySelector('[data-add-schedule]').disabled = locked(currentExam()) || !examSubjects.some(subject => subject.examId === selectedExamId);
    }
    function editSchedule(slot = null) {
        if (locked(currentExam())) return;
        editingScheduleId = slot?.id ?? null; scheduleForm.reset(); scheduleError.textContent = '';
        options(scheduleFields.subject, examSubjects.filter(subject => subject.examId === selectedExamId).map(subject => subject.code));
        if (slot) scheduleFields.subject.value = slot.code;
        scheduleFields.subject.disabled = Boolean(slot);
        ['date', 'start', 'end', 'room'].forEach(key => { scheduleFields[key].value = slot?.[key] ?? ''; });
        scheduleFields.date.min = currentExam().start; scheduleFields.date.max = currentExam().end;
        root.querySelector('#schedule-editor-title').textContent = slot ? 'Edit Schedule' : 'Add Schedule';
        scheduleForm.querySelector('[type=submit]').disabled = true; Modal.getOrCreateInstance(scheduleEditor).show();
    }
    scheduleEditor.addEventListener('shown.bs.modal', () => { scheduleForm.querySelector('[type=submit]').disabled = false; scheduleFields.date.focus(); });
    scheduleEditor.addEventListener('hidden.bs.modal', () => root.querySelector('[data-add-schedule]').focus());
    scheduleForm.addEventListener('input', () => { scheduleError.textContent = ''; });
    scheduleForm.addEventListener('submit', event => {
        event.preventDefault(); if (locked(currentExam()) || !scheduleForm.reportValidity()) return;
        const slot = { examId: selectedExamId, code: scheduleFields.subject.value, date: scheduleFields.date.value, start: scheduleFields.start.value, end: scheduleFields.end.value, room: scheduleFields.room.value.trim() };
        if (!slot.room || slot.start >= slot.end || slot.date < currentExam().start || slot.date > currentExam().end) { scheduleError.textContent = 'Enter a room, a valid exam date and an end time after the start time.'; return; }
        if (schedules.some(item => item.id !== editingScheduleId && item.examId === selectedExamId && item.code === slot.code)) { scheduleError.textContent = 'This subject already has a schedule in this preview exam.'; return; }
        if (editingScheduleId) Object.assign(schedules.find(item => item.id === editingScheduleId), slot);
        else schedules.push({ id: Math.max(0, ...schedules.map(item => item.id)) + 1, ...slot });
        renderSchedule(); root.querySelector('[data-exam-feedback]').textContent = 'Schedule updated in this preview only.';
        Modal.getOrCreateInstance(scheduleEditor).hide();
    });
    function scopedParticipants() {
        return participants.filter(person => person.examId === selectedExamId).filter(person => {
            const enrollment = enrollments.find(item => item.id === person.enrollmentId);
            return enrollment?.session === currentExam().session && enrollment.class === currentExam().class;
        });
    }
    function renderSymbols() {
        symbolRows.replaceChildren(); symbolError.textContent = '';
        const visible = scopedParticipants();
        visible.forEach(person => {
            const enrollment = enrollments.find(item => item.id === person.enrollmentId);
            const student = students.find(item => item.id === enrollment.studentId);
            const row = symbolRows.insertRow();
            [student.id, student.name, `${enrollment.class} / ${enrollment.section}`, enrollment.roll].forEach(value => { row.insertCell().textContent = value; });
            const input = document.createElement('input'); input.type = 'text'; input.className = 'form-control form-control-sm'; input.maxLength = 40;
            input.value = person.symbol; input.placeholder = 'Unassigned'; input.disabled = locked(currentExam());
            input.dataset.symbolEnrollment = String(person.enrollmentId); input.setAttribute('aria-label', `Symbol number for ${student.id}`); row.insertCell().append(input);
        });
        if (!visible.length) { const cell = symbolRows.insertRow().insertCell(); cell.colSpan = 5; cell.className = 'text-center text-secondary py-4'; cell.textContent = 'No explicit mock participants in this examination.'; }
        root.querySelector('[data-apply-symbols]').disabled = locked(currentExam()) || !visible.length;
    }
    root.querySelector('[data-symbol-form]').addEventListener('input', () => { symbolError.textContent = ''; });
    root.querySelector('[data-symbol-form]').addEventListener('submit', event => {
        event.preventDefault(); if (locked(currentExam())) return;
        const inputs = [...symbolRows.querySelectorAll('input')];
        const values = inputs.map(input => input.value.trim()); const assigned = values.filter(Boolean);
        if (new Set(assigned).size !== assigned.length) { symbolError.textContent = 'Duplicate symbol numbers in this preview exam. Use distinct values or leave unassigned.'; return; }
        const roster = scopedParticipants();
        inputs.forEach((input, index) => { roster.find(person => person.enrollmentId === Number(input.dataset.symbolEnrollment)).symbol = values[index]; });
        renderSymbols(); root.querySelector('[data-exam-feedback]').textContent = 'Manual symbol preview applied in memory only. No official allocation occurred.';
    });
    root.querySelector('[data-add-schedule]').addEventListener('click', () => editSchedule());
    options(classFilter, examClasses[year.value], 'All classes'); render();
}
