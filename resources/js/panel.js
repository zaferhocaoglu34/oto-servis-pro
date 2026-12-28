// İşletme paneli küçük davranışları: müşteri tipine göre alanlar, araç sahibi seçimi ve model listesi.

function toggleCustomerType(form) {
    const checked = form.querySelector('[data-customer-type] input:checked');
    const type = checked ? checked.value : 'individual';
    form.querySelectorAll('[data-show-for]').forEach((el) => {
        el.hidden = el.dataset.showFor !== type;
    });
}

function initCustomerForms() {
    document.querySelectorAll('[data-customer-form]').forEach((form) => {
        form.querySelectorAll('[data-customer-type] input').forEach((input) => {
            input.addEventListener('change', () => toggleCustomerType(form));
        });
        toggleCustomerType(form);
    });
}

function initOwnerMode() {
    const radios = document.querySelectorAll('[data-owner-mode]');
    if (radios.length === 0) {
        return;
    }
    const apply = () => {
        const mode = document.querySelector('[data-owner-mode]:checked')?.value ?? 'existing';
        document.querySelectorAll('[data-owner-panel]').forEach((panel) => {
            const active = panel.dataset.ownerPanel === mode;
            panel.hidden = !active;
            panel.querySelectorAll('input, select, textarea').forEach((field) => {
                field.disabled = !active;
            });
        });
    };
    radios.forEach((radio) => radio.addEventListener('change', apply));
    apply();
}

function initCustomerLookups() {
    document.querySelectorAll('[data-customer-lookup]').forEach((box) => {
        const url = box.dataset.customerLookup;
        const input = box.querySelector('[data-lookup-input]');
        const value = box.querySelector('[data-lookup-value]');
        const results = box.querySelector('[data-lookup-results]');
        let timer = null;
        let controller = null;

        const clear = () => {
            results.replaceChildren();
        };

        input.addEventListener('input', () => {
            value.value = '';
            clearTimeout(timer);
            const term = input.value.trim();
            if (term.length < 2) {
                clear();
                return;
            }
            timer = setTimeout(async () => {
                controller?.abort();
                controller = new AbortController();
                try {
                    const response = await fetch(`${url}?q=${encodeURIComponent(term)}`, {
                        headers: { Accept: 'application/json' },
                        signal: controller.signal,
                    });
                    if (!response.ok) {
                        return;
                    }
                    const { data } = await response.json();
                    clear();
                    data.forEach((item) => {
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'list-group-item list-group-item-action small';
                        button.textContent = item.label;
                        button.addEventListener('click', () => {
                            value.value = item.id;
                            input.value = item.label;
                            clear();
                        });
                        results.append(button);
                    });
                    if (data.length === 0) {
                        const empty = document.createElement('div');
                        empty.className = 'list-group-item small text-secondary';
                        empty.textContent = 'Eşleşen müşteri yok.';
                        results.append(empty);
                    }
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        clear();
                    }
                }
            }, 250);
        });

        document.addEventListener('click', (event) => {
            if (!box.contains(event.target)) {
                clear();
            }
        });
    });
}

function initModelOptions() {
    const select = document.querySelector('[data-brand-select]');
    const list = document.querySelector('[data-model-options]');
    if (!select || !list) {
        return;
    }
    const models = JSON.parse(select.dataset.models || '{}');
    const apply = () => {
        list.replaceChildren();
        (models[select.value] ?? []).forEach((name) => {
            const option = document.createElement('option');
            option.value = name;
            list.append(option);
        });
    };
    select.addEventListener('change', apply);
    apply();
}

// "Kopyala" düğmesi: pano izni yoksa metni seçili bırakır, kullanıcı elle kopyalar.
function initCopyButtons() {
    document.querySelectorAll('[data-copy]').forEach((button) => {
        const source = document.querySelector(button.dataset.copy);
        const label = button.textContent;
        button.addEventListener('click', async () => {
            source.select();
            try {
                await navigator.clipboard.writeText(source.value);
                button.textContent = 'Kopyalandı';
            } catch {
                button.textContent = 'Seçildi, kopyalayın';
            }
            setTimeout(() => {
                button.textContent = label;
            }, 2000);
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initCustomerForms();
    initOwnerMode();
    initCustomerLookups();
    initModelOptions();
    initCopyButtons();
});
