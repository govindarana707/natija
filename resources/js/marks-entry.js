import { exams, examSubjects } from './exam-mocks';
import { catalog } from './assignment-mocks';
import { selectMarksScope } from './marks-entry-state';

const root = document.querySelector('[data-marks-ui]');
if (root) {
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
        options(selects.class, [exam.class]);
        options(selects.subject, examSubjects.filter(item => item.examId === exam.id).map(item => ({ value: item.code, label: `${item.code} / ${catalog.find(subject => subject.session === exam.session && subject.class === exam.class && subject.code === item.code)?.name ?? item.code}` })));
        options(selects.section, ['A', 'B'], 'All sections');
        render();
    }
    function render() {
        const scope = selectMarksScope(selects.exam.value, selects.class.value, selects.section.value, selects.subject.value);
        root.querySelector('[data-marks-context]').textContent = `${scope.exam.session} / ${scope.exam.class} / ${scope.exam.status}. ${scope.readonly ? 'Read-only examination.' : 'Only explicit mock participants are listed.'}`;
        root.querySelector('[data-marks-count]').textContent = `${scope.rows.length} participants`;
        body.replaceChildren();
        scope.rows.forEach(({ student, enrollment }) => {
            const row = body.insertRow();
            [student.id, student.name, enrollment.roll, enrollment.section, 'Not entered'].forEach((value, index) => {
                const cell = document.createElement(index ? 'td' : 'th'); if (!index) cell.scope = 'row'; cell.textContent = value; row.append(cell);
            });
        });
        if (!scope.rows.length) {
            const cell = body.insertRow().insertCell(); cell.colSpan = 5; cell.className = 'text-center text-secondary py-4';
            cell.textContent = !scope.configuration ? 'No exam subject configuration. Configure subjects before entering marks.' : 'No explicit participants in this class and section.';
        }
    }
    options(selects.exam, exams.map(exam => ({ value: exam.id, label: `${exam.name} / ${exam.session} / ${exam.class}` })));
    selects.exam.addEventListener('change', examScope);
    ['class', 'section', 'subject'].forEach(key => selects[key].addEventListener('change', render));
    examScope();
}
