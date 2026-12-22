import { teachers } from './teacher-mocks.js';
import { assignments, catalog } from './assignment-mocks.js';

export function teacherProfilePreview(teacherId = 'TCH-005', session = '2083') {
    const teacher = teachers.find(item => item.id === teacherId);
    if (!teacher) return null;
    const assigned = assignments.filter(item => item.teacherId === teacher.id && item.session === session);
    return {
        personal: { name: teacher.name, contact: teacher.contact, email: teacher.email },
        professional: { id: teacher.id, status: teacher.status, session, teaching: assigned.map(item => `${item.class} / ${item.section} / ${item.subject} — ${catalog.find(subject => subject.session === item.session && subject.class === item.class && subject.code === item.subject)?.name ?? item.subject}`).join('; ') || 'No assignments for this session.' },
        account: { role: 'Teacher', email: teacher.email, access: 'Mock preview only / No authenticated account' },
    };
}
// Accept only validation flags. Password values never enter preview state or fixtures.
export function validatePasswordPreview({ currentPresent, newPresent, confirmationPresent, confirmationMatches, newDiffers }) {
    const errors = {};
    if (!currentPresent) errors.current = 'Enter a made-up current password.';
    if (!newPresent) errors.new = 'Enter a made-up new password.';
    else if (currentPresent && !newDiffers) errors.new = 'Use a different new password for this preview.';
    if (!confirmationPresent) errors.confirm = 'Confirm the made-up new password.';
    else if (newPresent && !confirmationMatches) errors.confirm = 'Password confirmation does not match.';
    return { ok: !Object.keys(errors).length, errors, message: Object.keys(errors).length ? 'Review the password fields. Values have been cleared.' : 'Password change simulated only. Current password was not verified; no credentials or account were changed. Values have been cleared.' };
}
