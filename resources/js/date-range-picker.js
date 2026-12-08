const uzLocale = {
    firstDayOfWeek: 1,
    weekdays: {
        shorthand: ['Yak', 'Dush', 'Sesh', 'Chor', 'Pay', 'Jum', 'Shan'],
        longhand: [
            'Yakshanba',
            'Dushanba',
            'Seshanba',
            'Chorshanba',
            'Payshanba',
            'Juma',
            'Shanba',
        ],
    },
    months: {
        shorthand: ['Yan', 'Fev', 'Mar', 'Apr', 'May', 'Iyun', 'Iyul', 'Avg', 'Sen', 'Okt', 'Noy', 'Dek'],
        longhand: [
            'Yanvar',
            'Fevral',
            'Mart',
            'Aprel',
            'May',
            'Iyun',
            'Iyul',
            'Avgust',
            'Sentyabr',
            'Oktyabr',
            'Noyabr',
            'Dekabr',
        ],
    },
    rangeSeparator: ' — ',
};

function parseYmd(value) {
    if (!value || typeof value !== 'string') {
        return null;
    }

    const match = value.trim().match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!match) {
        return null;
    }

    return new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
}

function initPickerWrapper(wrapper) {
    if (wrapper.dataset.fpInitialized === '1' || typeof window.flatpickr !== 'function') {
        return;
    }

    const displayInput = wrapper.querySelector('[data-range-display]');
    const fromInput = wrapper.querySelector('[data-range-from]');
    const toInput = wrapper.querySelector('[data-range-to]');
    const clearBtn = wrapper.querySelector('[data-range-clear]');

    if (!displayInput || !fromInput || !toInput) {
        return;
    }

    wrapper.dataset.fpInitialized = '1';

    const initialFrom = parseYmd(wrapper.dataset.from || fromInput.value);
    const initialTo = parseYmd(wrapper.dataset.to || toInput.value);

    const defaultDates = [];
    if (initialFrom && initialTo) {
        defaultDates.push(initialFrom, initialTo);
    } else if (initialFrom) {
        defaultDates.push(initialFrom);
    } else if (initialTo) {
        defaultDates.push(initialTo);
    }

    const toggleClear = (hasValue) => {
        if (clearBtn) {
            clearBtn.classList.toggle('hidden', !hasValue);
        }
    };

    const syncHiddenInputs = (selectedDates, instance) => {
        if (selectedDates.length >= 2) {
            fromInput.value = instance.formatDate(selectedDates[0], 'Y-m-d');
            toInput.value = instance.formatDate(selectedDates[1], 'Y-m-d');
            toggleClear(true);
        } else if (selectedDates.length === 1) {
            const single = instance.formatDate(selectedDates[0], 'Y-m-d');
            fromInput.value = single;
            toInput.value = single;
            toggleClear(true);
        } else {
            fromInput.value = '';
            toInput.value = '';
            toggleClear(false);
        }
    };

    const fp = window.flatpickr(displayInput, {
        mode: 'range',
        dateFormat: 'd.m.Y',
        locale: uzLocale,
        allowInput: false,
        clickOpens: true,
        appendTo: document.body,
        defaultDate: defaultDates.length > 0 ? defaultDates : null,
        onReady(selectedDates, _dateStr, instance) {
            if (selectedDates.length > 0) {
                syncHiddenInputs(selectedDates, instance);
            } else {
                toggleClear(Boolean(displayInput.value));
            }
        },
        onChange(selectedDates, _dateStr, instance) {
            syncHiddenInputs(selectedDates, instance);
        },
        onClose(selectedDates, _dateStr, instance) {
            syncHiddenInputs(selectedDates, instance);
        },
    });

    if (clearBtn) {
        clearBtn.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            fp.clear();
            fromInput.value = '';
            toInput.value = '';
            displayInput.value = '';
            toggleClear(false);
        });
    }
}

export default function initDateRangePickers() {
    if (typeof window.flatpickr !== 'function') {
        return;
    }

    document.querySelectorAll('[data-date-range-picker]').forEach(initPickerWrapper);
}
