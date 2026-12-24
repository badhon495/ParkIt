// Forms with data-confirm ask before they submit.
document.addEventListener('submit', (event) => {
    const question = event.target.dataset.confirm;
    if (question && !window.confirm(question)) {
        event.preventDefault();
        return;
    }
    // A double click sends once. Otherwise the second booking fails against the first and shows an error.
    if (event.target.dataset.sent) event.preventDefault();
    event.target.dataset.sent = 'yes';
    // A stopped request, or a search opened in a new tab, leaves this page open. Its button must work again.
    setTimeout(() => delete event.target.dataset.sent, 5000);
});
// Coming back with the back button brings the old page, so its forms must work again.
window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-sent]').forEach((form) => delete form.dataset.sent);
});

// The account menu closes on Escape or a click elsewhere.
const menu = document.querySelector('.account');
if (menu) {
    document.addEventListener('click', (event) => {
        if (!menu.contains(event.target)) menu.open = false;
    });
    menu.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        menu.open = false;
        menu.querySelector('summary').focus();
    });
}

// Booking form: mark the hours already taken on the chosen date and keep the total current.
// The server checks both again, so the form still works without this script.
const booking = document.querySelector('[data-booking]');
if (booking) {
    const { taken, rent, today, hour } = JSON.parse(booking.dataset.booking);
    const date = booking.querySelector('[name="booking_date"]');
    const hours = [...booking.querySelectorAll('[name="booking_slots[]"]')];
    const total = booking.querySelector('[data-total]');

    const updateTotal = () => {
        const count = hours.filter((input) => input.checked).length;
        total.textContent = count
            ? `${count} ${count === 1 ? 'hour' : 'hours'}, ৳${(count * rent).toLocaleString('en-US')}`
            : 'No hours chosen yet';
    };

    const updateHours = () => {
        const takenToday = taken[date.value] ?? [];
        for (const input of hours) {
            const value = Number(input.value);
            const isTaken = takenToday.includes(value);
            const isPast = date.value === today && value < hour;
            const isClosed = input.dataset.closed !== undefined;
            input.disabled = isClosed || isTaken || isPast;
            if (input.disabled) input.checked = false;
            const bay = input.closest('.bay');
            bay.classList.toggle('is-taken', isTaken && !isClosed);
            bay.classList.toggle('is-closed', isClosed || (isPast && !isTaken));
            bay.querySelector('[data-state]').textContent = isTaken ? ', taken' : input.disabled ? ', closed' : '';
        }
        updateTotal();
    };

    date.addEventListener('change', updateHours);
    // Desktop Chrome imitating a phone opens the calendar only from the small icon. Touch only: a mouse user may type the date.
    date.addEventListener('click', (event) => {
        if (event.pointerType !== 'touch') return;
        try { date.showPicker(); } catch { /* Older browsers keep their own way to open it. */ }
    });
    booking.addEventListener('change', updateTotal);
    updateHours();
    window.addEventListener('pageshow', updateHours); // The browser may restore an earlier date.
}

// An eye button that shows the password. Built here because it does nothing without this script.
for (const input of document.querySelectorAll('[data-reveal]')) {
    const box = document.createElement('div');
    box.className = 'reveal';
    input.replaceWith(box);
    box.innerHTML = `<button type="button" aria-label="Show password" aria-pressed="false"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-6.5 10-6.5S22 12 22 12s-3.5 6.5-10 6.5S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><path class="slash" d="M4 4l16 16"/></svg></button>`;
    box.prepend(input);
    const button = box.querySelector('button');
    const show = (shown) => {
        input.type = shown ? 'text' : 'password';
        button.setAttribute('aria-pressed', shown);
    };
    button.addEventListener('click', () => show(input.type === 'password'));
    // Hidden again on submit, so the browser never remembers it as ordinary text.
    input.form.addEventListener('submit', () => show(false));
}
