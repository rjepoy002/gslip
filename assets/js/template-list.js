(() => {
  const list = document.querySelector('.templates-page .template-list');
  if (!list || list.dataset.ready) return;
  list.dataset.ready = 'true';

  const dialog = Swal.mixin({
    customClass: {popup: 'template-dialog'},
    buttonsStyling: false,
    showCloseButton: true
  });

  async function save(id, name) {
    const deleting = name === undefined;
    const body = new URLSearchParams({id});
    if (!deleting) body.set('template_name', name);
    try {
      const response = await fetch(deleting ? 'delete_template.php' : 'update_template.php', {
        method: 'POST', body
      });
      const data = await response.json();
      if (!data.success) throw new Error(data.message || 'Unable to save changes.');
    } catch (error) {
      await dialog.fire({icon: 'error', title: deleting ? 'Delete Failed' : 'Update Failed', text: error.message});
      return;
    }
    await dialog.fire({
      icon: 'success', title: deleting ? 'Template Deleted' : 'Template Updated',
      timer: 1200, showConfirmButton: false
    });
    location.reload();
  }

  // Only fixed UI strings go into SweetAlert's HTML options.
  function heading(icon, title, subtitle = '') {
    return `<span class="template-heading-copy"><i class="fa-solid fa-${icon}" aria-hidden="true"></i>
      <span>${title}${subtitle ? `<small>${subtitle}</small>` : ''}</span></span>`;
  }

  function action(icon, title, description) {
    return `<span class="template-action-copy">${heading(icon, title, description)}<i class="fa-solid fa-chevron-right" aria-hidden="true"></i></span>`;
  }

  let busy = false;
  list.addEventListener('click', async event => {
    const row = event.target.closest('.template-row');
    if (!row || busy) return;
    busy = true;
    try {
      await manage(row);
    } finally {
      busy = false;
    }
  });

  async function manage(row) {
    const id = row.dataset.id;
    const trigger = row.querySelector('.template-open');
    const name = trigger.querySelector('span').textContent;
    trigger.focus({preventScroll: true});
    const choice = await dialog.fire({
      customClass: {popup: 'template-dialog template-management template-menu'},
      title: heading('copy', 'Template Actions', 'Manage your saved template'),
      html: '<small>Selected template</small><strong></strong>',
      showDenyButton: true, showCancelButton: true,
      confirmButtonText: action('folder-open', 'Load Template', 'Use in Create Gas Slip'),
      cancelButtonText: action('pen', 'Rename Template', 'Change the template name'),
      denyButtonText: action('trash-can', 'Delete Template', 'Permanently remove this template'),
      willOpen(popup) {
        popup.querySelector('.swal2-html-container strong').textContent = name;
        // Keep DOM and tab order aligned with the menu without remapping the results.
        popup.querySelector('.swal2-deny').before(popup.querySelector('.swal2-cancel'));
      }
    });
    if (choice.isConfirmed) {
      location.href = 'create_gas_slip.php?template_id=' + encodeURIComponent(id);
    } else if (choice.isDenied) {
      const result = await dialog.fire({
        title: heading('trash-can', 'Delete Template?'),
        html: '<strong></strong>Remove this saved template? This action cannot be undone.',
        willOpen(popup) {
          popup.querySelector('.swal2-html-container strong').textContent = name;
        },
        customClass: {popup: 'template-dialog template-management template-confirm', confirmButton: 'template-delete'},
        showCancelButton: true, focusCancel: true, confirmButtonText: 'Delete Template'
      });
      if (result.isConfirmed) await save(id);
    } else if (choice.dismiss === Swal.DismissReason.cancel) {
      const result = await dialog.fire({
        customClass: {popup: 'template-dialog template-management template-rename'},
        title: heading('pen', 'Rename Template'),
        input: 'text', inputLabel: 'Template Name', inputValue: name,
        didOpen: popup => popup.querySelector('.swal2-input').focus(),
        inputAttributes: {'aria-label': 'Template Name'}, inputPlaceholder: 'Enter new template name',
        showCancelButton: true, confirmButtonText: 'Save Changes',
        inputValidator: value => value ? undefined : 'Template name is required'
      });
      if (result.isConfirmed) await save(id, result.value);
    }
  }
})();
