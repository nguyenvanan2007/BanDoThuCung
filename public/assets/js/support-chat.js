(() => {
    const widget = document.querySelector('[data-support-widget]');
    if (!widget) {
        return;
    }

    const panel = widget.querySelector('#support-chat-panel');
    const title = widget.querySelector('[data-support-title]');
    const messages = widget.querySelector('[data-support-messages]');
    const greeting = widget.querySelector('[data-support-greeting]');
    const form = widget.querySelector('[data-support-form]');
    const input = widget.querySelector('#support-chat-input');
    const closeButton = widget.querySelector('[data-support-close]');
    const openButtons = Array.from(widget.querySelectorAll('[data-support-open]'));

    if (!(panel instanceof HTMLElement)
        || !(title instanceof HTMLElement)
        || !(messages instanceof HTMLElement)
        || !(greeting instanceof HTMLElement)
        || !(form instanceof HTMLFormElement)
        || !(input instanceof HTMLInputElement)
        || !(closeButton instanceof HTMLButtonElement)
        || openButtons.length === 0) {
        throw new Error('The support chat widget markup is incomplete.');
    }

    let activeButton = null;
    let activeChannel = '';

    const closePanel = () => {
        panel.hidden = true;
        openButtons.forEach((button) => button.setAttribute('aria-expanded', 'false'));
        if (activeButton instanceof HTMLButtonElement) {
            activeButton.focus();
        }
    };

    openButtons.forEach((button) => {
        button.addEventListener('click', () => {
            const channel = button.dataset.supportOpen;
            if (channel !== 'messenger' && channel !== 'zalo') {
                throw new Error('The support chat channel is not supported.');
            }

            if (!panel.hidden && activeChannel === channel) {
                closePanel();
                return;
            }

            activeChannel = channel;
            activeButton = button;
            title.textContent = channel === 'zalo' ? 'Zalo' : 'Messenger';
            messages.replaceChildren(greeting.cloneNode(true));
            panel.hidden = false;
            openButtons.forEach((openButton) => {
                openButton.setAttribute('aria-expanded', openButton === button ? 'true' : 'false');
            });
            input.focus();
        });
    });

    closeButton.addEventListener('click', closePanel);

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const message = input.value.trim();
        if (message === '') {
            input.focus();
            return;
        }

        const bubble = document.createElement('p');
        bubble.className = 'support-chat-message support-chat-message-outgoing';
        bubble.textContent = message;
        messages.append(bubble);
        input.value = '';
        messages.scrollTop = messages.scrollHeight;
        input.focus();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.hidden) {
            closePanel();
        }
    });
})();
