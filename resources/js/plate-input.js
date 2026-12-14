const SELECTOR = '[data-plate-input]';

function replaceValue(input, value) {
    if (input.value === value) {
        return false;
    }

    const { selectionStart, selectionEnd } = input;
    input.value = value;
    input.setSelectionRange(selectionStart, selectionEnd);

    return true;
}

// Capture bosqichi: x-model kabi tinglovchilar allaqachon katta harfli qiymatni oladi.
export default function registerPlateInputs() {
    document.addEventListener(
        'input',
        (event) => {
            if (event.target.matches?.(SELECTOR)) {
                replaceValue(event.target, event.target.value.toUpperCase());
            }
        },
        true,
    );

    document.addEventListener(
        'submit',
        (event) => {
            event.target.querySelectorAll(SELECTOR).forEach((input) => {
                if (replaceValue(input, input.value.replace(/\s+/g, '').toUpperCase())) {
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                }
            });
        },
        true,
    );
}
