// Servis kabul ekranı: araç seçimi, plaka arama, hasar krokisi, yakıt göstergesi ve imza alanı.

function initIntakeModes(form) {
    const radios = form.querySelectorAll('[data-intake-mode]');
    const apply = () => {
        const mode = form.querySelector('[data-intake-mode]:checked')?.value ?? 'existing';
        form.querySelectorAll('[data-intake-panel]').forEach((panel) => {
            const active = panel.dataset.intakePanel.split(' ').includes(mode);
            panel.hidden = !active;
            panel.querySelectorAll('input, select, textarea').forEach((field) => {
                field.disabled = !active;
            });
        });
    };
    radios.forEach((radio) => radio.addEventListener('change', apply));
    apply();
}

function text(tag, value, className = '') {
    const el = document.createElement(tag);
    el.textContent = value;
    if (className) {
        el.className = className;
    }
    return el;
}

function initPlateLookup(form) {
    const input = form.querySelector('[data-plate-input]');
    const button = form.querySelector('[data-plate-search]');
    const target = form.querySelector('[data-vehicle-id]');
    const info = form.querySelector('[data-vehicle-info]');
    const warning = form.querySelector('[data-open-service-warning]');
    const warningText = form.querySelector('[data-open-service-text]');
    if (!input || !button) {
        return;
    }

    const search = async () => {
        const plate = input.value.trim();
        if (plate.length < 2) {
            return;
        }
        target.value = '';
        info.replaceChildren(text('div', 'Aranıyor…', 'text-secondary'));
        try {
            const response = await fetch(`${form.dataset.lookupUrl}?plaka=${encodeURIComponent(plate)}`, { headers: { Accept: 'application/json' } });
            if (!response.ok) {
                info.replaceChildren(text('div', 'Arama yapılamadı.', 'text-danger'));
                return;
            }
            const data = await response.json();
            info.replaceChildren();
            if (!data.found) {
                const box = text('div', `${data.plate} kayıtlı değil. `, 'border rounded p-2');
                const link = text('button', 'Yeni araç olarak aç', 'btn btn-sm btn-link p-0');
                link.type = 'button';
                link.addEventListener('click', () => {
                    form.querySelector('#vehicle_mode_new_vehicle').click();
                    const newPlate = form.querySelector('[data-new-plate]');
                    if (newPlate) {
                        newPlate.value = data.plate;
                    }
                });
                box.append(link);
                info.append(box);
                return;
            }
            target.value = data.vehicle.id;
            const box = document.createElement('div');
            box.className = 'border rounded p-2 bg-light';
            box.append(text('strong', data.vehicle.plate), document.createTextNode(` · ${data.vehicle.description || '—'}`));
            if (data.customer) {
                box.append(document.createElement('br'), document.createTextNode(`${data.customer.label}${data.customer.phone ? ' · ' + data.customer.phone : ''}`));
            }
            if (data.vehicle.current_km !== null) {
                box.append(document.createElement('br'), document.createTextNode(`Son km: ${Number(data.vehicle.current_km).toLocaleString('tr-TR')}`));
            }
            if (data.last_service) {
                box.append(document.createElement('br'), document.createTextNode(`Son servis: ${data.last_service.tracking_no} · ${data.last_service.date} · ${data.last_service.status}`));
            }
            info.append(box);
            if (warning) {
                const open = data.open_services ?? [];
                warning.hidden = open.length === 0;
                if (open.length > 0) {
                    warningText.textContent = `Bu aracın açık servisi var: ${open.join(', ')}.`;
                }
            }
        } catch {
            info.replaceChildren(text('div', 'Arama yapılamadı.', 'text-danger'));
        }
    };

    button.addEventListener('click', search);
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            search();
        }
    });
}

const INITIALS = { scratch: 'Ç', dent: 'G', broken: 'K', paint: 'B' };

function initDamageDiagram(form) {
    const diagram = form.querySelector('[data-damage-diagram]');
    if (!diagram) {
        return;
    }
    const refresh = (zone) => {
        const group = diagram.querySelector(`[data-damage-zone="${zone}"]`);
        const types = [...form.querySelectorAll(`[data-damage-input="${zone}"]:checked`)].map((el) => el.dataset.damageType);
        group.querySelector('rect').classList.toggle('is-marked', types.length > 0);
        group.querySelector('[data-damage-label]').textContent = types.map((t) => INITIALS[t] ?? '?').join(' ');
    };
    const toggle = (zone) => {
        const type = form.querySelector('[data-damage-tool]:checked')?.value ?? 'scratch';
        const box = form.querySelector(`[data-damage-input="${zone}"][data-damage-type="${type}"]`);
        if (box) {
            box.checked = !box.checked;
            refresh(zone);
        }
    };
    diagram.querySelectorAll('[data-damage-zone]').forEach((group) => {
        const zone = group.dataset.damageZone;
        group.addEventListener('click', () => toggle(zone));
        group.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                toggle(zone);
            }
        });
    });
    form.querySelectorAll('[data-damage-input]').forEach((box) => {
        box.addEventListener('change', () => refresh(box.dataset.damageInput));
    });
}

function initFuel(form) {
    const input = form.querySelector('[data-fuel-input]');
    const output = form.querySelector('[data-fuel-output]');
    if (input && output) {
        input.addEventListener('input', () => {
            output.textContent = `${input.value}/8`;
        });
    }
}

function initSignature(form) {
    const wrapper = form.querySelector('[data-signature]');
    if (!wrapper) {
        return;
    }
    const canvas = wrapper.querySelector('[data-signature-pad]');
    const value = wrapper.querySelector('[data-signature-value]');
    const ctx = canvas.getContext('2d');
    let drawing = false;
    let dirty = false;

    const resize = () => {
        const ratio = window.devicePixelRatio || 1;
        canvas.width = canvas.clientWidth * ratio;
        canvas.height = 160 * ratio;
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        ctx.lineWidth = 2;
        ctx.lineCap = 'round';
        ctx.strokeStyle = '#111';
        dirty = false;
        value.value = '';
    };
    const point = (event) => {
        const rect = canvas.getBoundingClientRect();
        return [event.clientX - rect.left, event.clientY - rect.top];
    };

    canvas.style.touchAction = 'none';
    canvas.addEventListener('pointerdown', (event) => {
        drawing = true;
        canvas.setPointerCapture(event.pointerId);
        ctx.beginPath();
        ctx.moveTo(...point(event));
    });
    canvas.addEventListener('pointermove', (event) => {
        if (!drawing) {
            return;
        }
        ctx.lineTo(...point(event));
        ctx.stroke();
        dirty = true;
    });
    const stop = () => {
        drawing = false;
    };
    canvas.addEventListener('pointerup', stop);
    canvas.addEventListener('pointercancel', stop);
    wrapper.querySelector('[data-signature-clear]').addEventListener('click', () => {
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        dirty = false;
        value.value = '';
    });
    form.addEventListener('submit', () => {
        value.value = dirty ? canvas.toDataURL('image/png') : '';
    });
    resize();
}

function initAutosubmit() {
    document.querySelectorAll('[data-autosubmit]').forEach((select) => {
        select.addEventListener('change', () => select.form.requestSubmit());
    });
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-intake-form]').forEach((form) => {
        initIntakeModes(form);
        initPlateLookup(form);
        initDamageDiagram(form);
        initFuel(form);
        initSignature(form);
    });
    initAutosubmit();
});
