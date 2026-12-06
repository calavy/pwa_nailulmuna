(function () {
    function bindToggle(root) {
        root.querySelectorAll('[data-pg-putuskan-toggle]').forEach(function (head) {
            if (head.dataset.bound === '1') {
                return;
            }
            head.dataset.bound = '1';
            function toggle() {
                var card = head.closest('.pg-putuskan-card');
                if (!card) {
                    return;
                }
                var open = card.classList.toggle('is-open');
                head.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
            head.addEventListener('click', function (ev) {
                if (ev.target.closest('a, button, form, input, label')) {
                    return;
                }
                toggle();
            });
            head.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter' || ev.key === ' ') {
                    ev.preventDefault();
                    toggle();
                }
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
