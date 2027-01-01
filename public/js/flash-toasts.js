(function () {
    const container = document.getElementById('flash-messages');
    if (!container || !container.classList.contains('flash-toast-container')) {
        return;
    }

    const autohideMs = 6000;

    container.querySelectorAll('[data-ea-flash-toast]').forEach(function (toast) {
        const alert = toast.querySelector('.alert');
        if (!alert) {
            return;
        }

        const removeToast = function () {
            toast.remove();
            if (container.isConnected && container.childElementCount === 0) {
                container.remove();
            }
        };

        alert.addEventListener('closed.bs.alert', removeToast);

        const closeButton = alert.querySelector('[data-bs-dismiss="alert"]');
        if (closeButton) {
            window.setTimeout(function () {
                if (toast.isConnected) {
                    closeButton.click();
                }
            }, autohideMs);
        }
    });
})();