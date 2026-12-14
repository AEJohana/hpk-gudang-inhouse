/**
 * Unified Smart Searchable Select Enhancer (100% Offline, Zero Dependencies)
 *
 * Otomatis menyulap seluruh <select> di aplikasi (termasuk yang muncul dinamis dari
 * Turbo navigation, AJAX modal, Live Filter @fragment, dan Alpine x-for / x-if)
 * menjadi dropdown modern dengan pencarian mengerucut multi-kata, empty state,
 * navigasi keyboard, dan panel floating ter-portal ke document.body (anti clipping).
 *
 * Atribut kontrol opsional pada elemen <select>:
 * - data-native-select="true"     : Lewati enhancement, biarkan native browser select.
 * - data-smart-search="false"     : Tampil modern seragam tanpa kotak pencarian (dipakai pada per_page / batas baris).
 * - data-smart-placeholder="..."  : Placeholder khusus pada kotak pencarian.
 */

const MAX_VISIBLE_OPTIONS = 80;
const instances = new Map(); // HTMLSelectElement -> SmartSelectInstance

let rootObserver = null;
let scanRafId = null;
let pendingScan = false;
let activeInstance = null;
let floatingPanel = null;
let globalListenersAttached = false;
let lastInvalidFocusAt = 0;

const SELECT_PROTO = typeof HTMLSelectElement !== 'undefined' ? HTMLSelectElement.prototype : null;
const NATIVE_VALUE_DESC = SELECT_PROTO ? Object.getOwnPropertyDescriptor(SELECT_PROTO, 'value') : null;
const NATIVE_INDEX_DESC = SELECT_PROTO ? Object.getOwnPropertyDescriptor(SELECT_PROTO, 'selectedIndex') : null;

/**
 * Daftar prefix class layout/styling yang aman disalin dari <select> ke tombol trigger
 * agar bentuk asli (form lebar rounded-lg/xl maupun kapsul filter h-8 rounded-full) tetap presisi.
 */
const COPY_CLASS_PATTERNS = [
    /^(?:(?:sm|md|lg|xl|2xl):)?w-/,
    /^(?:(?:sm|md|lg|xl|2xl):)?min-w-/,
    /^(?:(?:sm|md|lg|xl|2xl):)?max-w-/,
    /^(?:(?:sm|md|lg|xl|2xl):)?h-/,
    /^(?:(?:sm|md|lg|xl|2xl):)?min-h-/,
    /^(?:(?:sm|md|lg|xl|2xl):)?flex(?:-\S+)?$/,
    /^(?:(?:sm|md|lg|xl|2xl):)?shrink(?:-\S+)?$/,
    /^(?:(?:sm|md|lg|xl|2xl):)?grow(?:-\S+)?$/,
    /^(?:(?:sm|md|lg|xl|2xl):)?order-/,
    /^(?:(?:sm|md|lg|xl|2xl):)?col-span-/,
    /^(?:(?:sm|md|lg|xl|2xl):)?rounded(?:-\S+)?$/,
    /^(?:(?:sm|md|lg|xl|2xl):)?border(?:-\S+)?$/,
    /^(?:(?:sm|md|lg|xl|2xl):)?bg-/,
    /^(?:(?:sm|md|lg|xl|2xl):)?hover:bg-/,
    /^(?:(?:sm|md|lg|xl|2xl):)?text-/,
    /^(?:(?:sm|md|lg|xl|2xl):)?font-/,
    /^(?:(?:sm|md|lg|xl|2xl):)?leading-/,
    /^(?:(?:sm|md|lg|xl|2xl):)?px-/,
    /^(?:(?:sm|md|lg|xl|2xl):)?py-/,
    /^(?:(?:sm|md|lg|xl|2xl):)?pl-/,
    /^(?:(?:sm|md|lg|xl|2xl):)?shadow(?:-\S+)?$/,
    /^transition(?:-\S+)?$/,
];

function shouldEnhanceSelect(select) {
    if (!select || select.tagName !== 'SELECT') return false;
    if (select.multiple) return false;
    if (select.size && select.size > 1) return false;
    if (select.hasAttribute('data-native-select')) return false;
    if (select.dataset.smartSelect === 'false') return false;
    if (instances.has(select)) return false;
    if (!select.isConnected) return false;
    return true;
}

function isSearchableSelect(select) {
    if (select.dataset.smartSearch === 'false') return false;
    if (select.dataset.smartSearch === 'true') return true;
    if (select.hasAttribute('data-per-page-select')) return false;
    if ((select.getAttribute('name') || '') === 'per_page') return false;
    return true;
}

function mirrorClassesToTrigger(select, triggerEl) {
    const classList = Array.from(select.classList);
    const kept = ['hpk-ss-trigger'];

    for (const cls of classList) {
        if (cls === 'hpk-ss-native' || cls === 'hidden') continue;
        if (COPY_CLASS_PATTERNS.some((re) => re.test(cls))) {
            kept.push(cls);
        }
    }

    // Pastikan tombol trigger selalu tampil sebagai flex/inline-flex sejajar
    const isFullWidth = classList.some((c) => c === 'w-full' || /^(?:sm|md|lg|xl|2xl):w-full$/.test(c));
    kept.push(isFullWidth ? 'hpk-ss-trigger-block' : 'hpk-ss-trigger-inline');

    triggerEl.className = Array.from(new Set(kept)).join(' ');
}

function isSelectHiddenBySelf(select) {
    if (select.hidden) return true;
    if (select.style && select.style.display === 'none') return true;
    if (select.classList.contains('hidden')) {
        const hasResponsiveDisplay = Array.from(select.classList).some((c) =>
            /^(?:sm|md|lg|xl|2xl):(?:block|inline|inline-block|flex|inline-flex)$/.test(c)
        );
        if (!hasResponsiveDisplay) return true;
    }
    return false;
}

function extractOptions(select) {
    const result = [];
    let optIndex = 0;

    for (const child of Array.from(select.children)) {
        if (child.tagName === 'OPTGROUP') {
            const groupLabel = child.label || '';
            const groupDisabled = !!child.disabled;
            for (const opt of Array.from(child.children)) {
                if (opt.tagName !== 'OPTION') continue;
                result.push({
                    index: optIndex++,
                    value: opt.value,
                    text: (opt.textContent || '').replace(/\s+/g, ' ').trim(),
                    disabled: groupDisabled || !!opt.disabled,
                    group: groupLabel,
                });
            }
        } else if (child.tagName === 'OPTION') {
            result.push({
                index: optIndex++,
                value: child.value,
                text: (child.textContent || '').replace(/\s+/g, ' ').trim(),
                disabled: !!child.disabled,
                group: '',
            });
        }
    }

    return result;
}

function appendHighlightedText(container, text, tokens) {
    container.textContent = '';
    if (!tokens || tokens.length === 0 || !text) {
        container.textContent = text || '';
        return;
    }

    const escaped = tokens
        .filter((t) => t.length > 0)
        .map((t) => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
    if (escaped.length === 0) {
        container.textContent = text;
        return;
    }

    const regex = new RegExp(`(${escaped.join('|')})`, 'gi');
    const parts = text.split(regex);
    const lowerTokens = new Set(tokens.map((t) => t.toLowerCase()));

    for (const part of parts) {
        if (!part) continue;
        if (lowerTokens.has(part.toLowerCase()) || escaped.some((e) => new RegExp(`^${e}$`, 'i').test(part))) {
            const mark = document.createElement('mark');
            mark.className = 'hpk-ss-highlight';
            mark.textContent = part;
            container.appendChild(mark);
        } else {
            container.appendChild(document.createTextNode(part));
        }
    }
}

function ensureFloatingPanel() {
    if (floatingPanel && floatingPanel.el && floatingPanel.el.isConnected) {
        return floatingPanel;
    }

    const el = document.createElement('div');
    el.className = 'hpk-ss-panel';
    el.setAttribute('role', 'listbox');
    el.style.display = 'none';

    const searchWrap = document.createElement('div');
    searchWrap.className = 'hpk-ss-search-wrap';

    const searchIcon = document.createElement('i');
    searchIcon.className = 'fa-solid fa-magnifying-glass hpk-ss-search-icon';
    searchIcon.setAttribute('aria-hidden', 'true');

    const searchInput = document.createElement('input');
    searchInput.type = 'text';
    searchInput.className = 'hpk-ss-search-input';
    searchInput.setAttribute('autocomplete', 'off');
    searchInput.setAttribute('spellcheck', 'false');
    searchInput.placeholder = 'Ketik untuk mencari...';

    const clearBtn = document.createElement('button');
    clearBtn.type = 'button';
    clearBtn.className = 'hpk-ss-search-clear';
    clearBtn.title = 'Bersihkan pencarian';
    clearBtn.innerHTML = '<i class="fa-solid fa-xmark"></i>';
    clearBtn.style.display = 'none';

    searchWrap.appendChild(searchIcon);
    searchWrap.appendChild(searchInput);
    searchWrap.appendChild(clearBtn);

    const listEl = document.createElement('div');
    listEl.className = 'hpk-ss-list';

    const footerEl = document.createElement('div');
    footerEl.className = 'hpk-ss-footer';
    footerEl.style.display = 'none';

    el.appendChild(searchWrap);
    el.appendChild(listEl);
    el.appendChild(footerEl);

    document.body.appendChild(el);

    const state = {
        el,
        searchWrap,
        searchInput,
        clearBtn,
        listEl,
        footerEl,
        query: '',
        filteredOptions: [],
        highlightedPos: -1,
    };

    searchInput.addEventListener('input', () => {
        if (!activeInstance) return;
        state.query = searchInput.value;
        clearBtn.style.display = state.query.length > 0 ? 'flex' : 'none';
        renderPanelOptions(activeInstance, true);
        positionFloatingPanel(activeInstance);
    });

    clearBtn.addEventListener('mousedown', (e) => {
        e.preventDefault();
        if (!activeInstance) return;
        searchInput.value = '';
        state.query = '';
        clearBtn.style.display = 'none';
        renderPanelOptions(activeInstance, true);
        positionFloatingPanel(activeInstance);
        searchInput.focus({ preventScroll: true });
    });

    el.addEventListener('mousedown', (e) => {
        // Mencegah blur mendadak saat klik scrollbar atau area kosong di dalam panel
        if (e.target !== searchInput) {
            e.preventDefault();
        }
    });

    floatingPanel = state;
    return state;
}

function renderPanelOptions(instance, resetHighlight = false) {
    const panel = ensureFloatingPanel();
    const allOptions = extractOptions(instance.select);
    const currentValue = instance.select.value;
    const rawQuery = (panel.query || '').trim();
    const tokens = rawQuery !== '' ? rawQuery.toLowerCase().split(/\s+/).filter(Boolean) : [];

    let matched = allOptions;
    if (tokens.length > 0) {
        matched = allOptions.filter((opt) => {
            const haystack = `${opt.text} ${opt.group}`.toLowerCase();
            return tokens.every((tk) => haystack.includes(tk));
        });

        // Prioritaskan opsi yang diawali kata pencarian agar paling relevan di atas
        const qLower = rawQuery.toLowerCase();
        matched.sort((a, b) => {
            const aStarts = a.text.toLowerCase().startsWith(qLower) ? 0 : 1;
            const bStarts = b.text.toLowerCase().startsWith(qLower) ? 0 : 1;
            if (aStarts !== bStarts) return aStarts - bStarts;
            return a.index - b.index;
        });
    }

    const totalMatched = matched.length;
    const visible = totalMatched > MAX_VISIBLE_OPTIONS ? matched.slice(0, MAX_VISIBLE_OPTIONS) : matched;
    panel.filteredOptions = visible;

    if (resetHighlight) {
        if (tokens.length > 0) {
            panel.highlightedPos = visible.findIndex((o) => !o.disabled);
        } else {
            const selPos = visible.findIndex((o) => o.value === currentValue && !o.disabled);
            panel.highlightedPos = selPos >= 0 ? selPos : visible.findIndex((o) => !o.disabled);
        }
    } else if (panel.highlightedPos >= visible.length) {
        panel.highlightedPos = visible.findIndex((o) => !o.disabled);
    }

    panel.listEl.textContent = '';

    if (visible.length === 0) {
        const emptyWrap = document.createElement('div');
        emptyWrap.className = 'hpk-ss-empty';

        const iconEl = document.createElement('i');
        iconEl.className = 'fa-solid fa-magnifying-glass hpk-ss-empty-icon';
        emptyWrap.appendChild(iconEl);

        const msgEl = document.createElement('div');
        msgEl.className = 'hpk-ss-empty-text';
        msgEl.textContent = rawQuery
            ? `Tidak ditemukan hasil untuk "${rawQuery}"`
            : 'Tidak ada pilihan tersedia';
        emptyWrap.appendChild(msgEl);

        if (rawQuery) {
            const resetBtn = document.createElement('button');
            resetBtn.type = 'button';
            resetBtn.className = 'hpk-ss-empty-reset';
            resetBtn.textContent = 'Reset Pencarian';
            resetBtn.addEventListener('mousedown', (e) => {
                e.preventDefault();
                panel.searchInput.value = '';
                panel.query = '';
                panel.clearBtn.style.display = 'none';
                renderPanelOptions(instance, true);
                positionFloatingPanel(instance);
                panel.searchInput.focus({ preventScroll: true });
            });
            emptyWrap.appendChild(resetBtn);
        }

        panel.listEl.appendChild(emptyWrap);
        panel.footerEl.style.display = 'none';
        return;
    }

    const frag = document.createDocumentFragment();
    let lastGroup = null;

    visible.forEach((opt, pos) => {
        if (opt.group && opt.group !== lastGroup) {
            lastGroup = opt.group;
            const grpEl = document.createElement('div');
            grpEl.className = 'hpk-ss-group-label';
            grpEl.textContent = opt.group;
            frag.appendChild(grpEl);
        }

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'hpk-ss-option';
        btn.setAttribute('role', 'option');
        btn.dataset.pos = String(pos);

        const isSelected = opt.value === currentValue;
        const isHighlighted = pos === panel.highlightedPos;

        if (isSelected) {
            btn.classList.add('is-selected');
            btn.setAttribute('aria-selected', 'true');
        } else {
            btn.setAttribute('aria-selected', 'false');
        }

        if (isHighlighted) {
            btn.classList.add('is-highlighted');
        }

        if (opt.disabled) {
            btn.disabled = true;
            btn.classList.add('is-disabled');
        }

        const labelSpan = document.createElement('span');
        labelSpan.className = 'hpk-ss-option-label';
        appendHighlightedText(labelSpan, opt.text || '(Kosong)', tokens);
        btn.appendChild(labelSpan);

        if (isSelected) {
            const checkIcon = document.createElement('i');
            checkIcon.className = 'fa-solid fa-check hpk-ss-option-check';
            checkIcon.setAttribute('aria-hidden', 'true');
            btn.appendChild(checkIcon);
        }

        btn.addEventListener('mouseenter', () => {
            if (opt.disabled) return;
            setHighlightedPos(pos, false);
        });

        btn.addEventListener('mousedown', (e) => {
            e.preventDefault();
            if (opt.disabled) return;
            selectOptionAndClose(instance, opt.value);
        });

        frag.appendChild(btn);
    });

    panel.listEl.appendChild(frag);

    if (totalMatched > MAX_VISIBLE_OPTIONS) {
        panel.footerEl.textContent = `Menampilkan ${MAX_VISIBLE_OPTIONS} dari ${totalMatched.toLocaleString('id-ID')} pilihan — ketik untuk mempersempit hasil`;
        panel.footerEl.style.display = 'block';
    } else {
        panel.footerEl.style.display = 'none';
    }

    scrollHighlightedIntoView();
}

function setHighlightedPos(pos, scroll = true) {
    if (!floatingPanel) return;
    const prev = floatingPanel.listEl.querySelector('.hpk-ss-option.is-highlighted');
    if (prev) prev.classList.remove('is-highlighted');

    floatingPanel.highlightedPos = pos;
    const next = floatingPanel.listEl.querySelector(`.hpk-ss-option[data-pos="${pos}"]`);
    if (next) {
        next.classList.add('is-highlighted');
        if (scroll) {
            next.scrollIntoView({ block: 'nearest' });
        }
    }
}

function scrollHighlightedIntoView() {
    if (!floatingPanel || floatingPanel.highlightedPos < 0) return;
    const activeEl = floatingPanel.listEl.querySelector(`.hpk-ss-option[data-pos="${floatingPanel.highlightedPos}"]`);
    if (activeEl) {
        activeEl.scrollIntoView({ block: 'nearest' });
    }
}

function moveHighlight(delta) {
    if (!floatingPanel || floatingPanel.filteredOptions.length === 0) return;
    const list = floatingPanel.filteredOptions;
    const len = list.length;
    let idx = floatingPanel.highlightedPos;

    for (let step = 0; step < len; step++) {
        idx = idx < 0 ? (delta > 0 ? 0 : len - 1) : (idx + delta + len) % len;
        if (!list[idx].disabled) {
            setHighlightedPos(idx, true);
            return;
        }
    }
}

function positionFloatingPanel(instance) {
    if (!floatingPanel || !instance || !instance.triggerEl.isConnected) return;

    const rect = instance.triggerEl.getBoundingClientRect();
    if (rect.width === 0 && rect.height === 0) {
        closeFloatingPanel(false);
        return;
    }

    if (rect.bottom < 0 || rect.top > window.innerHeight) {
        closeFloatingPanel(false);
        return;
    }

    const panelEl = floatingPanel.el;
    const viewportW = window.innerWidth;
    const viewportH = window.innerHeight;
    const minW = instance.searchable ? 220 : 136;
    const width = Math.min(viewportW - 16, Math.max(rect.width, minW));

    panelEl.style.width = `${Math.round(width)}px`;

    let left = rect.left;
    if (left + width > viewportW - 8) {
        left = Math.max(8, rect.right - width);
    }
    if (left < 8) left = 8;

    const spaceBelow = viewportH - rect.bottom - 10;
    const spaceAbove = rect.top - 10;
    const measuredH = Math.min(310, panelEl.offsetHeight || 260);

    const openUpward = spaceBelow < Math.min(220, measuredH) && spaceAbove > spaceBelow;

    panelEl.style.left = `${Math.round(left)}px`;
    if (openUpward) {
        const maxListH = Math.max(110, Math.min(240, spaceAbove - (instance.searchable ? 56 : 16)));
        floatingPanel.listEl.style.maxHeight = `${Math.round(maxListH)}px`;
        panelEl.style.top = 'auto';
        panelEl.style.bottom = `${Math.round(viewportH - rect.top + 4)}px`;
        panelEl.dataset.placement = 'top';
    } else {
        const maxListH = Math.max(110, Math.min(240, spaceBelow - (instance.searchable ? 56 : 16)));
        floatingPanel.listEl.style.maxHeight = `${Math.round(maxListH)}px`;
        panelEl.style.bottom = 'auto';
        panelEl.style.top = `${Math.round(rect.bottom + 4)}px`;
        panelEl.dataset.placement = 'bottom';
    }
}

function openFloatingPanel(instance) {
    if (!instance || instance.select.disabled) return;

    if (activeInstance && activeInstance !== instance) {
        closeFloatingPanel(false);
    }

    activeInstance = instance;
    const panel = ensureFloatingPanel();

    panel.query = '';
    panel.searchInput.value = '';
    panel.clearBtn.style.display = 'none';
    panel.searchInput.placeholder =
        instance.select.dataset.smartPlaceholder || 'Ketik untuk mencari...';
    panel.searchWrap.style.display = instance.searchable ? 'flex' : 'none';

    instance.triggerEl.setAttribute('aria-expanded', 'true');
    instance.triggerEl.dataset.open = 'true';

    panel.el.style.display = 'block';
    renderPanelOptions(instance, true);
    positionFloatingPanel(instance);

    if (instance.searchable) {
        requestAnimationFrame(() => {
            if (activeInstance === instance && floatingPanel) {
                floatingPanel.searchInput.focus({ preventScroll: true });
            }
        });
    }
}

function closeFloatingPanel(restoreFocus = false) {
    const prev = activeInstance;
    activeInstance = null;

    if (floatingPanel && floatingPanel.el) {
        floatingPanel.el.style.display = 'none';
        floatingPanel.query = '';
        floatingPanel.searchInput.value = '';
        floatingPanel.filteredOptions = [];
        floatingPanel.highlightedPos = -1;
    }

    if (prev && prev.triggerEl) {
        prev.triggerEl.setAttribute('aria-expanded', 'false');
        delete prev.triggerEl.dataset.open;
        if (restoreFocus && prev.triggerEl.isConnected) {
            prev.triggerEl.focus({ preventScroll: true });
        }
    }
}

function selectOptionAndClose(instance, value) {
    const select = instance.select;
    const previousValue = select.value;

    // Gunakan setter native agar tidak rekursif
    if (NATIVE_VALUE_DESC && NATIVE_VALUE_DESC.set) {
        NATIVE_VALUE_DESC.set.call(select, value);
    } else {
        select.value = value;
    }

    instance.triggerEl.classList.remove('hpk-ss-invalid');
    instance.syncFromNative();
    closeFloatingPanel(true);

    if (previousValue !== select.value) {
        select.dispatchEvent(new Event('input', { bubbles: true }));
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }
}

function onDocumentPointerDown(e) {
    if (!activeInstance || !floatingPanel) return;
    if (floatingPanel.el.contains(e.target)) return;
    if (activeInstance.triggerEl.contains(e.target)) return;
    closeFloatingPanel(false);
}

function onDocumentKeyDown(e) {
    if (!activeInstance || !floatingPanel) return;

    if (e.key === 'Escape') {
        e.preventDefault();
        e.stopPropagation();
        closeFloatingPanel(true);
        return;
    }

    if (e.key === 'Tab') {
        closeFloatingPanel(false);
        return;
    }

    if (e.key === 'ArrowDown') {
        e.preventDefault();
        moveHighlight(1);
        return;
    }

    if (e.key === 'ArrowUp') {
        e.preventDefault();
        moveHighlight(-1);
        return;
    }

    if (e.key === 'Enter') {
        const pos = floatingPanel.highlightedPos;
        if (pos >= 0 && floatingPanel.filteredOptions[pos] && !floatingPanel.filteredOptions[pos].disabled) {
            e.preventDefault();
            e.stopPropagation();
            selectOptionAndClose(activeInstance, floatingPanel.filteredOptions[pos].value);
        }
    }
}

function onViewportChange(e) {
    if (!activeInstance || !floatingPanel) return;
    if (e && e.target && floatingPanel.el.contains(e.target)) return;
    positionFloatingPanel(activeInstance);
}

function attachGlobalListeners() {
    if (globalListenersAttached) return;
    globalListenersAttached = true;

    document.addEventListener('pointerdown', onDocumentPointerDown, true);
    document.addEventListener('keydown', onDocumentKeyDown, true);
    window.addEventListener('scroll', onViewportChange, true);
    window.addEventListener('resize', onViewportChange);
}

function detachGlobalListeners() {
    if (!globalListenersAttached) return;
    globalListenersAttached = false;

    document.removeEventListener('pointerdown', onDocumentPointerDown, true);
    document.removeEventListener('keydown', onDocumentKeyDown, true);
    window.removeEventListener('scroll', onViewportChange, true);
    window.removeEventListener('resize', onViewportChange);
}

function enhanceSelect(select) {
    if (!shouldEnhanceSelect(select)) return;

    const searchable = isSearchableSelect(select);

    const triggerEl = document.createElement('button');
    triggerEl.type = 'button';
    triggerEl.setAttribute('aria-haspopup', 'listbox');
    triggerEl.setAttribute('aria-expanded', 'false');
    if (select.title) triggerEl.title = select.title;
    if (select.getAttribute('aria-label')) {
        triggerEl.setAttribute('aria-label', select.getAttribute('aria-label'));
    }

    const labelEl = document.createElement('span');
    labelEl.className = 'hpk-ss-trigger-label';

    const chevronEl = document.createElement('i');
    chevronEl.className = 'fa-solid fa-chevron-down hpk-ss-chevron';
    chevronEl.setAttribute('aria-hidden', 'true');

    triggerEl.appendChild(labelEl);
    triggerEl.appendChild(chevronEl);

    mirrorClassesToTrigger(select, triggerEl);

    select.classList.add('hpk-ss-native');
    select.setAttribute('tabindex', '-1');
    select.setAttribute('aria-hidden', 'true');

    // Sisipkan tepat setelah <select> sebagai sibling (100% aman untuk Alpine x-if & x-for)
    select.after(triggerEl);

    const instance = {
        select,
        triggerEl,
        labelEl,
        searchable,
        selectObserver: null,
        boundForm: select.form || null,
        syncFromNative() {
            const selectedOpt =
                select.selectedIndex >= 0 && select.options[select.selectedIndex]
                    ? select.options[select.selectedIndex]
                    : select.options[0] || null;

            const labelText = selectedOpt
                ? (selectedOpt.textContent || '').replace(/\s+/g, ' ').trim()
                : 'Pilih...';

            labelEl.textContent = labelText;

            const isPlaceholder =
                !selectedOpt ||
                (selectedOpt.value === '' &&
                    (labelText.startsWith('--') || labelText.toLowerCase().includes('pilih')));
            triggerEl.classList.toggle('is-placeholder', isPlaceholder);

            const isDisabled = !!select.disabled;
            triggerEl.disabled = isDisabled;
            triggerEl.classList.toggle('is-disabled', isDisabled);

            const isHidden = isSelectHiddenBySelf(select);
            triggerEl.style.display = isHidden ? 'none' : '';
            if (isHidden && activeInstance === instance) {
                closeFloatingPanel(false);
            }

            if (activeInstance === instance && floatingPanel && floatingPanel.el.style.display !== 'none') {
                renderPanelOptions(instance, false);
            }
        },
        destroy() {
            if (activeInstance === instance) {
                closeFloatingPanel(false);
            }
            if (instance.selectObserver) {
                instance.selectObserver.disconnect();
                instance.selectObserver = null;
            }
            if (instance.boundForm && instance.onFormReset) {
                instance.boundForm.removeEventListener('reset', instance.onFormReset);
            }
            select.removeEventListener('change', instance.onNativeChange);
            select.removeEventListener('focus', instance.onNativeFocus);
            select.removeEventListener('invalid', instance.onNativeInvalid);

            try {
                delete select.value;
                delete select.selectedIndex;
            } catch (e) {}

            select.classList.remove('hpk-ss-native');
            select.removeAttribute('tabindex');
            select.removeAttribute('aria-hidden');

            if (triggerEl.parentNode) {
                triggerEl.parentNode.removeChild(triggerEl);
            }
            instances.delete(select);
        },
    };

    // Intercept programmatic select.value / select.selectedIndex (Alpine x-model & live-filter Reset)
    if (NATIVE_VALUE_DESC && NATIVE_VALUE_DESC.get && NATIVE_VALUE_DESC.set) {
        try {
            Object.defineProperty(select, 'value', {
                configurable: true,
                get() {
                    return NATIVE_VALUE_DESC.get.call(this);
                },
                set(val) {
                    NATIVE_VALUE_DESC.set.call(this, val);
                    instance.syncFromNative();
                },
            });
        } catch (e) {}
    }

    if (NATIVE_INDEX_DESC && NATIVE_INDEX_DESC.get && NATIVE_INDEX_DESC.set) {
        try {
            Object.defineProperty(select, 'selectedIndex', {
                configurable: true,
                get() {
                    return NATIVE_INDEX_DESC.get.call(this);
                },
                set(idx) {
                    NATIVE_INDEX_DESC.set.call(this, idx);
                    instance.syncFromNative();
                },
            });
        } catch (e) {}
    }

    triggerEl.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (select.disabled) return;
        if (activeInstance === instance) {
            closeFloatingPanel(true);
        } else {
            openFloatingPanel(instance);
        }
    });

    triggerEl.addEventListener('keydown', (e) => {
        if (select.disabled) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === ' ' || e.key === 'Enter') {
            e.preventDefault();
            e.stopPropagation();
            openFloatingPanel(instance);
        } else if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey && searchable) {
            // Memungkinkan user langsung mengetik saat trigger sedang fokus!
            e.preventDefault();
            openFloatingPanel(instance);
            requestAnimationFrame(() => {
                if (activeInstance === instance && floatingPanel) {
                    floatingPanel.searchInput.value = e.key;
                    floatingPanel.query = e.key;
                    floatingPanel.clearBtn.style.display = 'flex';
                    renderPanelOptions(instance, true);
                    positionFloatingPanel(instance);
                }
            });
        }
    });

    instance.onNativeChange = () => {
        triggerEl.classList.remove('hpk-ss-invalid');
        instance.syncFromNative();
    };

    instance.onNativeFocus = () => {
        if (triggerEl.isConnected && !triggerEl.disabled) {
            triggerEl.focus({ preventScroll: true });
        }
    };

    instance.onNativeInvalid = (e) => {
        e.preventDefault();
        triggerEl.classList.add('hpk-ss-invalid');

        const form = select.form;
        const firstInvalid = form ? form.querySelector(':invalid') : select;
        const now = Date.now();
        if (firstInvalid === select && now - lastInvalidFocusAt > 120) {
            lastInvalidFocusAt = now;
            triggerEl.scrollIntoView({ block: 'center', behavior: 'smooth' });
            openFloatingPanel(instance);
        }
    };

    select.addEventListener('change', instance.onNativeChange);
    select.addEventListener('focus', instance.onNativeFocus);
    select.addEventListener('invalid', instance.onNativeInvalid);

    if (instance.boundForm) {
        instance.onFormReset = () => {
            requestAnimationFrame(() => {
                triggerEl.classList.remove('hpk-ss-invalid');
                instance.syncFromNative();
            });
        };
        instance.boundForm.addEventListener('reset', instance.onFormReset);
    }

    // Pantau perubahan dinamis <option> (x-for), :disabled, dan x-show (style/hidden)
    instance.selectObserver = new MutationObserver(() => {
        instance.syncFromNative();
    });
    instance.selectObserver.observe(select, {
        childList: true,
        subtree: true,
        attributes: true,
        attributeFilter: ['disabled', 'style', 'class', 'hidden', 'selected'],
    });

    instances.set(select, instance);
    instance.syncFromNative();

    // Tangkap nilai x-model yang mungkin diterapkan Alpine di microtask berikutnya
    queueMicrotask(() => {
        if (select.isConnected && instances.has(select)) {
            instance.syncFromNative();
        }
    });
}

function scanAndPruneSelects() {
    // 1. Bersihkan instance yatim yang <select>-nya sudah dihapus Alpine (x-if / x-for) atau fragment swap
    for (const [select, instance] of Array.from(instances.entries())) {
        if (!select.isConnected) {
            instance.destroy();
        }
    }

    // 2. Enhance semua <select> baru di halaman
    document.querySelectorAll('select').forEach((sel) => {
        enhanceSelect(sel);
    });
}

function scheduleScan() {
    if (pendingScan) return;
    pendingScan = true;
    scanRafId = requestAnimationFrame(() => {
        pendingScan = false;
        scanRafId = null;
        scanAndPruneSelects();
    });
}

export function initSmartSelects() {
    attachGlobalListeners();
    scanAndPruneSelects();

    if (!rootObserver && document.body) {
        rootObserver = new MutationObserver((mutations) => {
            let needsScan = false;
            for (const m of mutations) {
                if (m.type !== 'childList') continue;
                for (const node of m.addedNodes) {
                    if (node.nodeType !== 1) continue;
                    if (node.classList && (node.classList.contains('hpk-ss-trigger') || node.classList.contains('hpk-ss-panel'))) {
                        continue;
                    }
                    if (node.tagName === 'SELECT' || (node.querySelector && node.querySelector('select'))) {
                        needsScan = true;
                        break;
                    }
                }
                if (needsScan) break;
                for (const node of m.removedNodes) {
                    if (node.nodeType !== 1) continue;
                    if (node.tagName === 'SELECT' || (node.querySelector && node.querySelector('select'))) {
                        needsScan = true;
                        break;
                    }
                }
                if (needsScan) break;
            }
            if (needsScan) {
                scheduleScan();
            }
        });
        rootObserver.observe(document.body, { childList: true, subtree: true });
    }
}

export function cleanupSmartSelects() {
    if (scanRafId !== null) {
        cancelAnimationFrame(scanRafId);
        scanRafId = null;
        pendingScan = false;
    }
    if (rootObserver) {
        rootObserver.disconnect();
        rootObserver = null;
    }

    closeFloatingPanel(false);

    for (const instance of Array.from(instances.values())) {
        instance.destroy();
    }
    instances.clear();

    if (floatingPanel && floatingPanel.el && floatingPanel.el.parentNode) {
        floatingPanel.el.parentNode.removeChild(floatingPanel.el);
    }
    floatingPanel = null;

    detachGlobalListeners();
}
