import { dependentFilters } from './reports-state.js';

const filters = document.querySelector('[data-report-filters]');
if (filters) {
    document.body.classList.add('reports-print');
    filters.addEventListener('change', ({ target }) => {
        for (const name of dependentFilters(target.name)) {
            const select = filters.elements.namedItem(name);
            if (select) select.value = '';
        }
        filters.requestSubmit();
    });
}
