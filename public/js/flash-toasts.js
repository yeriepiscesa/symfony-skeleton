(function () {
    const container = document.getElementById('flash-messages');
    if (!container || !container.classList.contains('flash-toast-container')) {
        return;
    }

    const autohideSeconds = Number.parseInt(container.dataset.autohideSeconds ?? '6', 10);
    const autohideMs = Number.isFinite(autohideSeconds) && autohideSeconds > 0 ? autohideSeconds * 1000 : 0;
    const leaveFallbackMs = 320;

    function removeContainerIfEmpty() {
        if (container.isConnected && container.childElementCount === 0) {
            container.remove();
        }
    }

    function dismissToast(toast) {
        if (!toast.isConnected || toast.classList.contains('ea-flash-toast--leaving')) {
            return;
        }

        toast.classList.add('ea-flash-toast--leaving');

        let removed = false;
        const finalize = function () {
            if (removed || !toast.isConnected) {
                return;
            }
            removed = true;
            toast.remove();
            removeContainerIfEmpty();
        };

        const fallbackId = window.setTimeout(finalize, leaveFallbackMs);
        const onAnimationEnd = function (event) {
            if (event.target !== toast || !event.animationName.startsWith('ea-flash-toast-out-')) {
                return;
            }
            window.clearTimeout(fallbackId);
            finalize();
        };

        toast.addEventListener('animationend', onAnimationEnd);
    }

    container.querySelectorAll('[data-ea-flash-toast]').forEach(function (toast) {
        const alert = toast.querySelector('.alert');
        if (!alert) {
            return;
        }

        const closeButton = alert.querySelector('[data-bs-dismiss="alert"]');
        if (closeButton) {
            closeButton.addEventListener(
                'click',
                function (event) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    dismissToast(toast);
                },
                true,
            );
        }

        if (closeButton && autohideMs > 0) {
            window.setTimeout(function () {
                dismissToast(toast);
            }, autohideMs);
        }
    });
})();