    document.addEventListener('DOMContentLoaded', function() {
        const messageArea = document.getElementById('messageArea');
        if (messageArea) {
             const alertElements = messageArea.querySelectorAll('.alert-dismissible');
             alertElements.forEach(alertElement => {
                 if (alertElement && !alertElement.classList.contains('alert-danger') && !alertElement.classList.contains('alert-warning')) { // Don't auto-hide error/warning
                    setTimeout(() => {
                        const alertInstance = bootstrap.Alert.getOrCreateInstance(alertElement);
                        if (alertInstance) alertInstance.close();
                    }, 7000);
                 }
             });
        }

        // Bootstrap Form Validation
         (() => {
           'use strict'
           const forms = document.querySelectorAll('.needs-validation')
           Array.from(forms).forEach(form => {
             form.addEventListener('submit', event => {
               if (!form.checkValidity()) {
                 event.preventDefault()
                 event.stopPropagation()
               }
               form.classList.add('was-validated')
             }, false)
           })
         })();

        // DataTables Initialization for User Message History
         if (document.getElementById('userMessagesTable')) {
             try {
                 new DataTable('#userMessagesTable', {
                     "pageLength": 5,
                     "order": [[ 0, 'desc' ]], // Sort by Date Sent desc
                     "language": {
                         "search": "Filter history:",
                         "lengthMenu": "Show _MENU_ messages per page",
                         "info": "Showing _START_ to _END_ of _TOTAL_ sent messages",
                         "infoEmpty": "No messages to display",
                         "infoFiltered": "(filtered from _MAX_ total messages)",
                         "emptyTable": "You have not sent any messages yet.",
                         "zeroRecords": "No matching messages found.",
                         "paginate": { "previous": "&laquo; Prev", "next": "Next &raquo;" }
                     },
                     "columnDefs": [
                        { "orderable": false, "targets": [3] } // Disable sorting on 'Action' column
                     ]
                 });
             } catch (e) {
                 console.error("Error initializing DataTable for user history:", e);
                 if(messageArea){
                    const errorDiv = document.createElement('div');
                    errorDiv.className = 'alert alert-warning';
                    errorDiv.textContent = 'Could not initialize message history table features.';
                    messageArea.appendChild(errorDiv);
                 }
             }
         }

        // Modal Population Logic
         const detailsModal = document.getElementById('messageDetailsModal');
         if (detailsModal) {
             detailsModal.addEventListener('show.bs.modal', function (event) {
                 const button = event.relatedTarget;
                 const subject = button.getAttribute('data-message-subject');
                 const dateStr = button.getAttribute('data-message-date');
                 const status = button.getAttribute('data-message-status');
                 const body = button.getAttribute('data-message-body');
                 // const adminReply = button.getAttribute('data-admin-reply'); // If you add admin replies

                 let formattedDate = 'N/A';
                 if (dateStr) {
                    try {
                        const dateObj = new Date(dateStr.replace(' ', 'T')); // Ensure correct ISO parsing for cross-browser
                        if (!isNaN(dateObj)) {
                             formattedDate = dateObj.toLocaleString([], { year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit' });
                        }
                    } catch(e) { console.error("Error formatting date:", e); }
                 }

                 const modalTitle = detailsModal.querySelector('.modal-title');
                 const modalDateEl = detailsModal.querySelector('#modalDetailDate');
                 const modalSubjectEl = detailsModal.querySelector('#modalDetailSubject');
                 const modalStatusEl = detailsModal.querySelector('#modalDetailStatus');
                 const modalBodyEl = detailsModal.querySelector('#modalDetailBody');
                 // const modalAdminReplySection = detailsModal.querySelector('#modalAdminReplySection');
                 // const modalAdminReplyEl = detailsModal.querySelector('#modalDetailAdminReply');


                 modalTitle.textContent = subject ? ('Message: ' + subject.substring(0, 40) + (subject.length > 40 ? '...' : '')) : 'Message Details';
                 modalDateEl.textContent = formattedDate;
                 modalSubjectEl.textContent = subject || 'N/A';
                 modalStatusEl.textContent = status || 'N/A';
                 modalBodyEl.textContent = body || 'No message content.';

                 // if (adminReply && modalAdminReplySection && modalAdminReplyEl) {
                 //    modalAdminReplyEl.textContent = adminReply;
                 //    modalAdminReplySection.style.display = 'block';
                 // } else if(modalAdminReplySection) {
                 //    modalAdminReplySection.style.display = 'none';
                 // }
             });
         }
    });
