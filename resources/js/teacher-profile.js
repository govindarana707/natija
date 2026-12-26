import { teacherProfilePreview } from './teacher-profile-state';
const root = document.querySelector('[data-teacher-profile]');
if (root) {
    const profile = teacherProfilePreview(undefined, root.dataset.session);
    Object.entries(profile).forEach(([group, values]) => Object.entries(values).forEach(([key, value]) => {
        root.querySelector(`[data-profile="${group}.${key}"]`).textContent = value;
    }));
}
