document.addEventListener('DOMContentLoaded', () => {
    const forms = document.querySelectorAll('.needs-validation');

    forms.forEach((form) => {
        const confirmFields = form.querySelectorAll('[data-match-target]');
        const syncMatchValidity = () => {
            confirmFields.forEach((confirmInput) => {
                const targetSelector = confirmInput.getAttribute('data-match-target');
                const targetInput = targetSelector ? form.querySelector(targetSelector) : null;
                if (!targetInput) {
                    return;
                }

                if (confirmInput.value !== '' && confirmInput.value !== targetInput.value) {
                    confirmInput.setCustomValidity('Passwords do not match.');
                } else {
                    confirmInput.setCustomValidity('');
                }
            });
        };

        form.addEventListener('input', syncMatchValidity);

        form.addEventListener('submit', (event) => {
            syncMatchValidity();
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add('was-validated');
        });
    });
});
