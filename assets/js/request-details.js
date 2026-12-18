(() => {
  const grid = document.getElementById('gasSlipGrid');
  const dialog = document.getElementById('requestPurposeModal');
  if (!grid || !dialog) return;

  const purposeSelector = '[name="purpose[]"]';
  const requesterSelector = '[name="requested_by[]"]';
  const mobile = matchMedia('(max-width: 991.98px)');
  const modal = bootstrap.Modal.getOrCreateInstance(dialog, {backdrop: 'static', keyboard: false});
  const textarea = dialog.querySelector('textarea');
  const previewSelector = '.gas-slip-purpose-preview';
  let active;

  // PHP trim() removes these ASCII characters. Spread counts Unicode code points.
  const trim = value => value.replace(/^[ \t\n\r\0\v]+|[ \t\n\r\0\v]+$/g, '');
  const normalize = value => trim(value.replace(/\r\n?|\n/g, ' '));
  const length = value => [...value].length;
  const hasRow = () => grid.contains(active.row) && active.row.querySelector(purposeSelector) === active.purpose;
  const hasUnapplied = () => Boolean(active && textarea.value !== active.originalPurpose);

  function message(text) {
    const element = dialog.querySelector('[data-editor-message]');
    if (element.textContent !== text) element.textContent = text;
    element.hidden = !text;
  }

  function update() {
    const attached = hasRow();
    const count = length(normalize(textarea.value));
    const counter = dialog.querySelector('[data-editor-count]');
    counter.textContent = `${count} / 255`;
    counter.classList.toggle('text-danger', count > 255);
    textarea.setAttribute('aria-invalid', String(count > 255));
    dialog.querySelector('[data-editor-apply]').disabled = !attached || count > 255;
    if (!attached) message('The row was replaced. Copy your text before cancelling.');
    else if (count > 255) message('Purpose must be 255 characters or fewer.');
  }

  function focusEditor() {
    textarea.focus({preventScroll: true});
  }

  function close(restoreFocus = true) {
    const {row, trigger} = active;
    active = undefined;
    modal.hide();
    if (!restoreFocus) return;
    const preview = row.querySelector(mobile.matches ? previewSelector : purposeSelector);
    const targets = [trigger, preview, row.querySelector('.gas-slip-card-toggle'), document.getElementById('btnAddRow')];
    targets.find(element => element?.getClientRects().length)?.focus();
  }

  function blockPending(row) {
    if (!hasUnapplied() || (row && row !== active.row)) return false;
    message(hasRow() ? 'Apply or cancel your changes before continuing.' : 'The row was replaced. Copy your text before cancelling.');
    focusEditor();
    return true;
  }

  function validateField(field) {
    const isPurpose = field.matches(purposeSelector);
    const max = isPurpose ? 255 : 100;
    const invalid = length(trim(field.value)) > max;
    const error = invalid ? `${isPurpose ? 'Purpose' : 'Requested By'} must be ${max} characters or fewer.` : '';
    field.setCustomValidity(error);
    field.setAttribute('aria-invalid', String(invalid));
    return error;
  }

  grid.addEventListener('input', event => {
    if (!event.target.matches(`${purposeSelector}, ${requesterSelector}`)) return;
    validateField(event.target);
    window.isDirty = true;
  });

  function openFrom(trigger) {
    const row = trigger.closest('tr');
    if (active?.row === row) {
      focusEditor();
      return;
    }
    if (blockPending()) return;
    if (active) close(false);
    window.gasSlipCards?.expand(row);
    const purpose = row.querySelector(purposeSelector);
    active = {row, trigger, purpose, originalPurpose: purpose.value};
    textarea.value = purpose.value;
    message('');
    update();
    modal.show();
  }

  grid.addEventListener('click', event => {
    const trigger = event.target.closest(`${purposeSelector}, ${previewSelector}`);
    if (trigger) openFrom(trigger);
  });

  grid.addEventListener('keydown', event => {
    if (!event.target.matches(purposeSelector) || !['Enter', ' '].includes(event.key)) return;
    event.preventDefault();
    event.stopPropagation();
    if (!event.repeat) openFrom(event.target);
  });

  function apply() {
    if (!hasRow()) return;
    const purpose = normalize(textarea.value);
    if (!purpose || length(purpose) > 255) {
      textarea.setAttribute('aria-invalid', 'true');
      message('Enter a Purpose of 1 to 255 characters.');
      textarea.focus();
      return;
    }
    const {purpose: field, originalPurpose} = active;
    const changed = hasUnapplied() && purpose !== field.value;
    if (changed) {
      field.value = purpose;
      validateField(field);
      window.isDirty = true;
    }
    close();
    if (changed) {
      field.dispatchEvent(new CustomEvent('gas-slip-editor-commit', {
        bubbles: true, detail: {previous: originalPurpose}
      }));
    }
  }

  textarea.addEventListener('input', () => {
    if (length(normalize(textarea.value)) <= 255) message('');
    update();
  });
  dialog.addEventListener('click', event => {
    if (!active) return;
    if (event.target.closest('[data-editor-apply]')) apply();
    else if (event.target.closest('[data-editor-cancel]')) close();
    else if (event.target.closest('[data-editor-close]') && !blockPending()) close();
  });
  dialog.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || !active) return;
    event.preventDefault();
    event.stopPropagation();
    if (!blockPending()) close();
  }, {capture: true});
  function fitViewport() {
    if (window.visualViewport) dialog.style.setProperty('--slip-visible-height', `${window.visualViewport.height}px`);
  }
  dialog.addEventListener('shown.bs.modal', () => {
    fitViewport();
    focusEditor();
  });
  window.visualViewport?.addEventListener('resize', () => {
    if (active) fitViewport();
  });

  new MutationObserver(() => {
    if (active && !hasRow() && !hasUnapplied()) close(false);
    else if (active) update();
  }).observe(grid.tBodies[0], {childList: true, subtree: true});
  document.getElementById('btnTemplate')?.addEventListener('click', event => {
    if (blockPending()) event.stopPropagation();
  });

  window.requestDetails = {
    hasUnapplied, blockPending,
    validateInline() {
      const fields = grid.querySelectorAll(`${purposeSelector}, ${requesterSelector}`);
      for (const field of fields) {
        const error = validateField(field);
        if (!error) continue;
        if (field.readOnly) {
          openFrom(field);
          message(error);
        } else {
          window.gasSlipCards?.focus(field);
          field.reportValidity();
        }
        return false;
      }
      return true;
    }
  };
})();
