(function () {
    const showLabel = document.body.dataset.showPassword || 'Show';
    const hideLabel = document.body.dataset.hidePassword || 'Hide';

    document.querySelectorAll('input[type="password"]').forEach((input) => {
        if (input.dataset.passwordToggleReady) {
            return;
        }
        input.dataset.passwordToggleReady = '1';

        const wrapper = document.createElement('div');
        wrapper.className = 'password-field';
        input.parentNode.insertBefore(wrapper, input);
        wrapper.appendChild(input);

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'password-toggle';
        button.textContent = showLabel;
        button.setAttribute('aria-pressed', 'false');
        button.setAttribute('aria-controls', input.id);
        wrapper.appendChild(button);

        button.addEventListener('click', () => {
            const visible = input.type === 'text';
            input.type = visible ? 'password' : 'text';
            button.textContent = visible ? showLabel : hideLabel;
            button.setAttribute('aria-pressed', visible ? 'false' : 'true');
        });
    });
})();
