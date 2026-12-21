// Template Actions presentation, with the calling page retaining all result handlers.
const GslipActions = (() => {
    // Only fixed labels and icon names enter these HTML strings.
    function heading(icon, title, subtitle) {
        return `<span class="template-heading-copy"><i class="fa-solid fa-${icon}" aria-hidden="true"></i>
            <span>${title}<small>${subtitle}</small></span></span>`;
    }

    function card(icon, title, subtitle) {
        return `<span class="template-action-copy">${heading(icon, title, subtitle)}
            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></span>`;
    }

    function menu(variant, label, summary, details) {
        return {
            // Scope the existing Template Actions selectors to the SweetAlert container.
            customClass: {
                container: 'templates-page',
                popup: 'template-dialog template-management template-menu ' + variant
            },
            buttonsStyling: false,
            showDenyButton: true,
            html: `<small>${label}</small><strong></strong>`,
            willOpen(popup) {
                const panel = popup.querySelector('.swal2-html-container');
                panel.querySelector('strong').textContent = summary;
                if (details) {
                    const line = document.createElement('span');
                    line.className = 'action-detail';
                    line.textContent = details;
                    panel.append(line);
                }
            }
        };
    }

    return {
        account(row) {
            const name = row.querySelector('.account-name').textContent.trim();
            const details = Array.from(row.querySelectorAll('[data-label="Designation"], [data-label="Area"]'),
                cell => cell.textContent.trim()).filter(Boolean).join(' · ');
            return {
                ...menu('account-actions', 'Selected account', name, details),
                title: heading('user-check', 'Account Actions', 'Manage this account registration.'),
                showCloseButton: true,
                closeButtonAriaLabel: 'Close account actions',
                confirmButtonText: card('user-check', 'Accept Account', 'Approve this account registration.'),
                denyButtonText: card('user-xmark', 'Decline Account', 'Reject this account registration.')
            };
        },
        print(count, copies) {
            const slips = count === 1 ? '1 gas slip' : `${count} gas slips`;
            const quantity = copies === 1 ? '1 copy' : `${copies} copies`;
            return {
                ...menu('print-actions', 'Print summary', `${slips} · ${quantity} per slip`),
                title: heading('print', 'Print Confirmation', 'Confirm the printing result.'),
                showCancelButton: true,
                confirmButtonText: card('circle-check', 'Mark as Printed', 'Printing was successful.'),
                denyButtonText: card('rotate-right', 'Try Again', 'Retry printing the gas slips.'),
                cancelButtonText: card('circle-xmark', 'Cancel Printing', 'Cancel without marking as printed.')
            };
        }
    };
})();
