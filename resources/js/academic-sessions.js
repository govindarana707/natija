import Modal from 'bootstrap/js/dist/modal';

const root = document.querySelector('[data-sessions-ui]');

if (root) {
    // Synthetic AD ranges paired with example BS session labels, not calendar conversion.
    const sessions = [
        { id: 1, name: '2083', start: '2026-04-14', end: '2027-04-13', status: 'Active' },
        { id: 2, name: '2084', start: '2027-04-14', end: '2028-04-13', status: 'Upcoming' },
        { id: 3, name: '2082', start: '2025-04-14', end: '2026-04-13', status: 'Completed' },
        { id: 4, name: '2081', start: '2024-04-14', end: '2025-04-13', status: 'Completed' },
    ];
    const search = root.querySelector('#session-search');
    const filter = root.querySelector('#session-filter');
    const rows = root.querySelector('[data-session-rows]');
    const form = root.querySelector('[data-session-form]');
    const editor = root.querySelector('#session-editor');
    const name = form.querySelector('#session-name');
    const start = form.querySelector('#session-start');
    const end = form.querySelector('#session-end');
    const status = form.querySelector('#session-status');
    let editingId = null;

    const render = () => {
        const visible = sessions.filter(session => session.name.toLowerCase().includes(search.value.trim().toLowerCase()) && (!filter.value || session.status === filter.value));
        rows.replaceChildren();
        visible.forEach(session => {
            const row = document.createElement('tr');
            [session.name, session.start, session.end, session.status].forEach((value, index) => {
                const cell = document.createElement(index === 0 ? 'th' : 'td');
                if (index === 0) cell.scope = 'row';
                if (index === 3) {
                    const badge = document.createElement('span');
                    badge.className = `session-status session-status-${value.toLowerCase()}`;
                    badge.textContent = value;
                    cell.append(badge);
                } else cell.textContent = value;
                row.append(cell);
            });
            const cell = document.createElement('td');
            const edit = document.createElement('button');
            edit.type = 'button';
            edit.className = 'btn btn-sm btn-outline-secondary';
            edit.textContent = 'Edit';
            edit.setAttribute('aria-label', `Edit session ${session.name}`);
            edit.addEventListener('click', () => openEditor(session));
            cell.append(edit);
            row.append(cell);
            rows.append(row);
        });
        if (!visible.length) {
            const row = rows.insertRow();
            const cell = row.insertCell();
            cell.colSpan = 5;
            cell.className = 'text-center text-secondary py-4';
            cell.textContent = 'No sessions match your filters.';
        }
        root.querySelector('[data-session-count]').textContent = `${visible.length} of ${sessions.length} sessions`;
    };

    const openEditor = (session = null) => {
        editingId = session?.id ?? null;
        form.reset();
        name.setCustomValidity('');
        end.setCustomValidity('');
        name.value = session?.name ?? '';
        start.value = session?.start ?? '';
        end.value = session?.end ?? '';
        status.value = session?.status ?? 'Upcoming';
        root.querySelector('#session-editor-title').textContent = session ? 'Edit Session' : 'Add Session';
        Modal.getOrCreateInstance(editor).show();
    };
    editor.addEventListener('shown.bs.modal', () => name.focus());
    editor.addEventListener('hidden.bs.modal', () => {
        const trigger = editingId === null ? root.querySelector('[data-add-session]') : [...rows.querySelectorAll('button')].find(button => button.getAttribute('aria-label') === `Edit session ${sessions.find(session => session.id === editingId)?.name}`);
        (trigger ?? root.querySelector('[data-add-session]')).focus();
    });
    form.addEventListener('input', () => {
        name.setCustomValidity('');
        end.setCustomValidity('');
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        const label = name.value.trim();
        name.setCustomValidity(!label ? 'Enter a session name.' : sessions.some(session => session.id !== editingId && session.name.toLowerCase() === label.toLowerCase()) ? 'A sample session with this name already exists.' : '');
        end.setCustomValidity(end.value < start.value ? 'End date must be on or after the start date.' : '');
        if (!form.reportValidity()) return;
        const values = { name: label, start: start.value, end: end.value, status: status.value };
        if (editingId === null) sessions.push({ id: Math.max(...sessions.map(session => session.id)) + 1, ...values });
        else Object.assign(sessions.find(session => session.id === editingId), values);
        search.value = '';
        filter.value = '';
        render();
        root.querySelector('[data-session-feedback]').textContent = `Session ${label} ${editingId === null ? 'added' : 'updated'} in this preview only.`;
        Modal.getOrCreateInstance(editor).hide();
    });
    search.addEventListener('input', render);
    filter.addEventListener('change', render);
    root.querySelector('[data-add-session]').addEventListener('click', () => openEditor());
    root.querySelector('[data-reset-sessions]').addEventListener('click', () => { search.value = ''; filter.value = ''; render(); });
    render();
}
