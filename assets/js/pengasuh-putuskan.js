(function () {
    function bindToggle(root) {
        root.querySelectorAll('[data-pg-putuskan-toggle]').forEach(function (head) {
            if (head.dataset.bound === '1') {
                return;
            }
            head.dataset.bound = '1';
            head.addEventListener('click', function () {
                var card = head.closest('.pg-putuskan-card');
                if (!card) {
                    return;
                }
                var open = card.classList.toggle('is-open');
                head.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        });
    }

    function init() {
        bindToggle(document);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
