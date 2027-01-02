// Each existing endpoint accepts only its own fields. The server rechecks ownership and version.
export function appointmentMode(scope, action = '') {
    if (scope.startsWith('new-')) return 'appoint';
    if (scope.startsWith('take-')) return 'take';
    if (scope.startsWith('manage-') && ['reassign', 'end'].includes(action)) return action;
    return '';
}
