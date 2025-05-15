    function togglePasswordForm() {
        const section = document.getElementById('password-section');
        if (section) {
            const isHidden = section.style.display === 'none' || section.style.display === '';
            section.style.display = isHidden ? 'block' : 'none';
            if (isHidden) {
                document.getElementById('current_password')?.focus();
            }
        }
    }

    (function () {
        'use strict'
        const hideAlerts = (containerId) => {
            const alertList = document.querySelectorAll(`#${containerId} .alert-dismissible`);
            alertList.forEach(function (alert) {
                setTimeout(() => {
                    const alertInstance = bootstrap.Alert.getOrCreateInstance(alert);
                    if (alertInstance) {
                        alertInstance.close();
                    }
                }, 7000); // Increased to 7 seconds
            });
        };
        hideAlerts('messageAreaProfile');
        hideAlerts('messageAreaAddress');

         const forms = document.querySelectorAll('.needs-validation');
         Array.from(forms).forEach(form => {
             form.addEventListener('submit', event => {
                 if (!form.checkValidity()) {
                     event.preventDefault();
                     event.stopPropagation();
                 }
                 form.classList.add('was-validated');
             }, false);
         });

         if(window.location.hash === '#address_form_anchor') { // Changed hash to match anchor
             const formElement = document.getElementById('address_form_anchor');
             if (formElement) {
                setTimeout(() => {
                    formElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    const firstInput = formElement.closest('form').querySelector('input:not([type=hidden])');
                     if (firstInput) firstInput.focus(); else document.getElementById('addr_street')?.focus(); // Fallback focus
                }, 150);
             }
         }
    })();
