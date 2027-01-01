export function resultOptions(options, exam, selectedClass = '', selectedSection = '') {
    const classes = exam ? options.filter(item => String(item.exam) === exam) : [];
    const selected = classes.find(item => String(item.id) === selectedClass);
    const sections = selected?.sections ?? [];

    return {
        classes,
        classId: selected ? selectedClass : '',
        sections,
        section: sections.includes(selectedSection) ? selectedSection : '',
    };
}
