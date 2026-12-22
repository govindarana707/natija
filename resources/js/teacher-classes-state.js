import { teacherDashboardPreview } from './teacher-dashboard-state.js';
import { enrollments, students, academicClasses } from './student-mocks.js';

export const teacherSessions = Object.keys(academicClasses).sort().reverse();
export function teacherClassesPreview(session = '2083', className = '', teacherId = 'TCH-005') {
    const { teacher, assigned } = teacherDashboardPreview(teacherId, session);
    const classes = [...new Set(assigned.map(item => item.class))];
    const rows = assigned.filter(item => !className || item.class === className).map(item => ({ ...item,
        totalStudents: new Set(enrollments.filter(enrollment => enrollment.session === item.session && enrollment.class === item.class && enrollment.section === item.section && enrollment.status === 'Active' && students.some(student => student.id === enrollment.studentId)).map(enrollment => enrollment.studentId)).size,
    }));
    return { teacher, classes, rows };
}
