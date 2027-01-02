import './bootstrap';
import './academic-sessions';
import './classes';
import './subjects';
import './students';
import './teachers';
import './assignments';
import './assignment-directory';
import './marks-entry';
import './results';
import './reports';
import './marksheets';
import './settings';
import './exam-settings';
import './login-preview';
import './teacher-dashboard';
import './teacher-classes';
import './teacher-submissions';
import './teacher-profile';
import './student-portal';
import Offcanvas from 'bootstrap/js/dist/offcanvas';
import 'bootstrap/js/dist/collapse';
import 'bootstrap/js/dist/dropdown';
import 'bootstrap/js/dist/modal';

const navigationToggle = document.querySelector('[data-sidebar-toggle]');
const navigation = document.getElementById('admin-sidebar');
const desktop = window.matchMedia('(min-width: 992px)');

if (navigationToggle && navigation) {
    const syncNavigation = () => {
        navigationToggle.setAttribute('aria-expanded', String(desktop.matches
            ? !document.body.classList.contains('sidebar-collapsed')
            : navigation.classList.contains('show')));
    };

    navigationToggle.addEventListener('click', () => {
        if (desktop.matches) document.body.classList.toggle('sidebar-collapsed');
        else Offcanvas.getOrCreateInstance(navigation).toggle();
        syncNavigation();
    });
    navigation.addEventListener('shown.bs.offcanvas', syncNavigation);
    navigation.addEventListener('hidden.bs.offcanvas', syncNavigation);
    desktop.addEventListener('change', syncNavigation);
    syncNavigation();
}

document.getElementById('preview-notice')?.addEventListener('show.bs.modal', (event) => {
    document.getElementById('preview-notice-title').textContent = event.relatedTarget?.dataset.previewTitle ?? 'Frontend preview';
});

import './marks-entry-backend';

import './examination-list';

import './examination-subject-form';

import './participant-actions';

import './schedule-editor';
