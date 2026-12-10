'use strict';

const areaFields = document.querySelector('[data-worker-areas]');

if (areaFields) {
    const province = areaFields.querySelector('[data-worker-province]');
    const areaRows = areaFields.querySelector('[data-worker-area-rows]');
    const addButton = areaFields.querySelector('[data-worker-add-area]');
    const emptyMessage = areaFields.querySelector('[data-worker-empty-areas]');
    const submit = areaFields.closest('form').querySelector('[data-worker-submit]');
    const areaData = JSON.parse(areaFields.querySelector('[data-worker-area-data]').textContent);
    const rowTemplate = areaRows.firstElementChild.cloneNode(true);
    const maxAreas = 30;
    const availableAreas = () => areaData[province.value] ?? [];
    const selects = () => [...areaRows.querySelectorAll('select')];

    function populateAreaSelect(select) {
        const areas = availableAreas();
        select.replaceChildren(new Option('Chọn xã/phường', ''));
        for (const [type, label] of [['ward', 'Phường'], ['commune', 'Xã']]) {
            const options = areas.filter((area) => area.unit_type === type)
                .map((area) => new Option(area.name, String(area.id)));
            if (options.length > 0) {
                const group = document.createElement('optgroup');
                group.label = label;
                group.append(...options);
                select.append(group);
            }
        }
    }

    function updateControls() {
        const areaSelects = selects();
        const selections = new Set(areaSelects.map((select) => select.value).filter(Boolean));
        const areaCount = availableAreas().length;
        for (const select of areaSelects) {
            for (const option of select.options) {
                option.disabled = option.value !== select.value && selections.has(option.value);
            }
            select.disabled = areaCount === 0;
            select.closest('[data-worker-area-row]').querySelector('[data-worker-remove-area]').hidden = areaSelects.length === 1;
        }
        addButton.hidden = areaCount < 2;
        addButton.disabled = areaSelects.length >= Math.min(areaCount, maxAreas);
        emptyMessage.hidden = areaCount > 0;
        submit.disabled = areaCount === 0 || submit.dataset.hasCategories !== '1';
    }

    province.addEventListener('change', () => {
        const [firstSelect, ...otherSelects] = selects();
        for (const select of otherSelects) {
            select.closest('[data-worker-area-row]').remove();
        }
        populateAreaSelect(firstSelect);
        updateControls();
    });

    addButton.addEventListener('click', () => {
        const row = rowTemplate.cloneNode(true);
        const select = row.querySelector('select');
        populateAreaSelect(select);
        areaRows.append(row);
        updateControls();
        select.focus();
    });

    areaRows.addEventListener('change', updateControls);
    areaRows.addEventListener('click', (event) => {
        const removeButton = event.target.closest('[data-worker-remove-area]');
        if (removeButton && selects().length > 1) {
            removeButton.closest('[data-worker-area-row]').remove();
            updateControls();
            addButton.focus();
        }
    });

    updateControls();
}
