import { resultOptions } from './result-filters';

const filters = document.querySelector('[data-result-filters]');
if (filters) {
    const options = JSON.parse(filters.dataset.classes);
    const exam = filters.elements.namedItem('exam_id');
    const schoolClass = filters.elements.namedItem('exam_class_id');
    const section = filters.elements.namedItem('section_label');
    const sectionField = filters.querySelector('[data-result-sections]');
    const prompt = document.querySelector('[data-result-prompt]');
    const loaded = [exam.value, schoolClass.value, section.value];

    function synchronize() {
        const scope = resultOptions(options, exam.value, schoolClass.value, section.value);
        schoolClass.replaceChildren(new Option(exam.value && !scope.classes.length ? 'No classes configured' : 'Select class', ''));
        for (const item of scope.classes) schoolClass.add(new Option(item.name, item.id));
        schoolClass.value = scope.classId;
        schoolClass.disabled = scope.classes.length === 0;

        section.replaceChildren(new Option('All sections', ''));
        for (const label of scope.sections) section.add(new Option(label, label));
        section.value = scope.section;
        section.disabled = sectionField.hidden = scope.sections.length === 0;

        const dirty = [exam.value, schoolClass.value, section.value].some((value, index) => value !== loaded[index]);
        document.querySelectorAll('[data-result-scope]').forEach(element => { element.hidden = dirty; });
        prompt.hidden = !dirty;
    }

    filters.addEventListener('change', ({ target }) => {
        if (target === exam) schoolClass.value = '';
        if (target !== section) section.value = '';
        synchronize();
    });
    window.addEventListener('pageshow', synchronize);
    synchronize();
}
