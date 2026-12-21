import { exams } from './exam-mocks';
import { reportSnapshots } from './report-mocks';
import { selectReportPreview } from './reports-state';

const root = document.querySelector('[data-reports-ui]');
if (root) {
    document.body.classList.add('reports-print');
    const fields = Object.fromEntries(['session', 'exam', 'class', 'section', 'subject'].map(key => [key, root.querySelector(`#report-${key}`)]));
    function options(select, values, placeholder = null) {
        select.replaceChildren(); if (placeholder) select.add(new Option(placeholder, ''));
        values.forEach(value => select.add(new Option(value.label ?? value, value.value ?? value)));
        if (!select.options.length) select.add(new Option('No options in this scope', ''));
    }
    function append(body, values) {
        const row = body.insertRow(); values.forEach((value, index) => { const cell = document.createElement(index ? 'td' : 'th'); if (!index) cell.scope = 'row'; cell.textContent = value; row.append(cell); });
    }
    function render() {
        const report = selectReportPreview(fields.session.value, fields.exam.value, fields.class.value, fields.section.value, fields.subject.value);
        const summary = root.querySelector('[data-report-summary]'); const classes = root.querySelector('[data-report-classes]'); const subjects = root.querySelector('[data-report-subjects]');
        [summary, classes, subjects].forEach(body => body.replaceChildren());
        if (report.summary) {
            append(summary, [report.scope.exam.name, report.scope.exam.class, report.summary.students, report.summary.mean, `${report.summary.status} (mock)`]);
            report.classRows.forEach(row => append(classes, [report.scope.exam.class, row.section, row.students, row.mean, `${report.summary.status} (mock)`]));
            report.subjectRows.forEach(row => append(subjects, [`${row.code} / ${row.name}`, report.scope.exam.class, row.section, row.students, row.mean]));
        }
        [summary, classes, subjects].forEach(body => { if (!body.rows.length) { const cell = body.insertRow().insertCell(); cell.colSpan = 5; cell.className = 'text-center text-secondary py-4'; cell.textContent = 'No complete authored report in this scope.'; } });
        root.querySelector('[data-report-context]').textContent = report.summary ? `Mock snapshot ${report.summary.revision}. No performance calculations were run.` : 'No complete mock report available. Incomplete marks are not treated as results.';
    }
    function examChanged() {
        const exam = exams.find(item => item.id === Number(fields.exam.value));
        options(fields.class, exam ? [exam.class] : []);
        const report = reportSnapshots.find(item => item.examId === exam?.id);
        options(fields.section, report?.sections.map(item => item.section) ?? [], 'All sections');
        options(fields.subject, [...new Set(report?.subjects.map(item => item.code) ?? [])], 'All subjects'); render();
    }
    function sessionChanged() { options(fields.exam, exams.filter(item => item.session === fields.session.value).map(item => ({ value: item.id, label: `${item.name} / ${item.class}` }))); examChanged(); }
    options(fields.session, ['2083', '2082', '2084']); fields.session.addEventListener('change', sessionChanged);
    fields.exam.addEventListener('change', examChanged);
    ['class', 'section', 'subject'].forEach(key => fields[key].addEventListener('change', render)); sessionChanged();
}
