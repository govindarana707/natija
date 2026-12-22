import { teachers } from './teacher-mocks.js';
import { assignments, catalog } from './assignment-mocks.js';
import { exams, examSubjects } from './exam-mocks.js';
import { selectMarksScope } from './marks-entry-state.js';

export function teacherDashboardPreview(teacherId = 'TCH-005', session = '2083') {
    const teacher = teachers.find(item => item.id === teacherId);
    const assigned = teacher ? assignments.filter(item => item.teacherId === teacher.id && item.session === session).map(item => ({ ...item, name: catalog.find(subject => subject.session === item.session && subject.class === item.class && subject.code === item.subject)?.name ?? item.subject })) : [];
    const work = assigned.flatMap(assignment => exams.filter(exam => exam.session === session && exam.class === assignment.class).map(exam => {
        const configured = examSubjects.some(subject => subject.examId === exam.id && subject.code === assignment.subject);
        const scope = selectMarksScope(exam.id, assignment.class, assignment.section, assignment.subject);
        return { assignment, exam, pending: configured && !scope.readonly && scope.rows.length > 0, status: !configured ? 'Configuration pending' : scope.readonly ? exam.status : scope.rows.length ? 'Not started' : 'No participants' };
    }));
    return { teacher, assigned, work, counts: { assignments: assigned.length, pending: work.filter(item => item.pending).length, drafts: 0, submitted: 0 } };
}
