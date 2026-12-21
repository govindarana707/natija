import { exams, examSubjects, participants } from './exam-mocks.js';
import { enrollments, students } from './student-mocks.js';

export function selectMarksScope(examId, className, section, subjectCode) {
    const exam = exams.find(item => item.id === Number(examId));
    const configuration = examSubjects.find(item => item.examId === exam?.id && item.code === subjectCode);
    const readonly = !exam || exam.status !== 'Marks Entry Pending';
    if (!exam || exam.class !== className || !configuration) return { exam, configuration, readonly, rows: [] };
    const rows = participants.filter(item => item.examId === exam.id).flatMap(participant => {
        const enrollment = enrollments.find(item => item.id === participant.enrollmentId);
        const student = students.find(item => item.id === enrollment?.studentId);
        if (!student || enrollment.session !== exam.session || enrollment.class !== className || (section && enrollment.section !== section)) return [];
        return [{ student, enrollment, participant }];
    });
    return { exam, configuration, readonly, rows };
}
