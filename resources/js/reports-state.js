const scope = ['session_id', 'exam_id', 'class_id', 'section_label', 'subject_id'];

export function dependentFilters(field) {
    const index = scope.indexOf(field);
    return index < 0 ? [] : scope.slice(index + 1);
}
