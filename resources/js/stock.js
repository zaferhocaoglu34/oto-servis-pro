// Stok ekranları ve servis satırı: barkod okuyucu, satır ekleme ve parça arama.
// Barkod okuyucu klavye gibi yazıp Enter'a basar; Enter formu göndermez, sonraki alana geçer.

function initScannerFields(root = document) {
    root.querySelectorAll('[data-scanner-field]').forEach((field) => {
        field.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter') {
                return;
            }
            event.preventDefault();
            const inputs = Array.from(field.form?.querySelectorAll('input:not([type=hidden]), select, textarea') ?? []);
            const next = inputs[inputs.indexOf(field) + 1];
            if (next) {
                next.focus();
                next.select?.();
            }
        });
    });
}

function initLineRows() {
    document.querySelectorAll('[data-line-form]').forEach((form) => {
        const body = form.querySelector('[data-line-rows]');
        const button = form.querySelector('[data-line-add]');
        if (!body || !button) {
            return;
        }
        button.addEventListener('click', () => {
            const rows = body.querySelectorAll('[data-line-row]');
            const template = rows[rows.length - 1];
            const clone = template.cloneNode(true);
            const index = rows.length;
            clone.querySelectorAll('input').forEach((input) => {
                input.name = input.name.replace(/items\[\d+\]/, `items[${index}]`);
                input.value = '';
            });
            body.appendChild(clone);
            initScannerFields(clone);
            clone.querySelector('input')?.focus();
        });
    });
}

function initServiceProductSearch() {
    document.querySelectorAll('[data-line-entry]').forEach((form) => {
        const type = form.querySelector('[name=line_type]');
        const partFields = form.querySelectorAll('[data-part-field]');
        const input = form.querySelector('[data-product-search]');
        const list = document.getElementById(input?.getAttribute('list') ?? '');
        const info = form.querySelector('[data-product-availability]');
        const applyType = () => {
            const isPart = type?.value === 'part';
            partFields.forEach((el) => {
                el.hidden = !isPart;
                el.querySelectorAll('input').forEach((field) => {
                    field.disabled = !isPart;
                });
            });
        };
        type?.addEventListener('change', applyType);
        applyType();
        if (!input || !list) {
            return;
        }

        let items = [];
        let timer = null;
        const showAvailability = () => {
            const code = input.value.split(' · ')[0].trim().toLocaleUpperCase('tr-TR');
            const match = items.find((item) => item.sku === code);
            if (!match) {
                info.textContent = '';
                info.className = 'form-text';
                return;
            }
            info.textContent = match.tracked ? `Depoda (${form.dataset.warehouse ?? 'varsayılan'}): ${match.available} ${match.unit ?? ''}` : 'Stok takibi kapalı ürün';
            if (match.price) {
                info.textContent += ` · ${match.price}`;
            }
            info.className = match.short ? 'form-text text-danger' : 'form-text';
        };
        const search = async () => {
            const term = input.value.split(' · ')[0].trim();
            if (term.length < 2) {
                return;
            }
            try {
                const response = await fetch(`${form.dataset.productsUrl}?q=${encodeURIComponent(term)}`, { headers: { Accept: 'application/json' } });
                if (!response.ok) {
                    return;
                }
                const data = await response.json();
                items = data.items ?? [];
                form.dataset.warehouse = data.warehouse ?? '';
                list.replaceChildren(...items.map((item) => {
                    const option = document.createElement('option');
                    option.value = `${item.sku} · ${item.name}`;
                    option.textContent = item.tracked ? `Depoda ${item.available} ${item.unit ?? ''}` : 'Takipsiz';
                    return option;
                }));
                showAvailability();
            } catch {
                // Arama yapılamazsa kullanıcı stok kodunu yazarak devam edebilir.
            }
        };
        input.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(search, 250);
            showAvailability();
        });
        input.addEventListener('change', showAvailability);
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initScannerFields();
    initLineRows();
    initServiceProductSearch();
});
