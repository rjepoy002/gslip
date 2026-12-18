document.addEventListener('DOMContentLoaded', function () {

  // ===============================
  // QUICK TEMPLATE DROPDOWN
  // ===============================
    document.getElementById('quickTemplateLoad')
    ?.addEventListener('change', function () {

    if (window.requestDetails?.blockPending()) {
      this.value = window.TEMPLATE_ID || '';
      return;
    }
    if (Array.from(document.querySelectorAll('.transaction-type')).some(input => input.value === 'advance')) {
      this.value = window.TEMPLATE_ID || '';
      Swal.fire({
        customClass: {popup: 'template-dialog'},
        icon: 'warning',
        text: 'Templates would replace the current form. Submit or clear the Advance Withdrawal rows first.'
      });
      return;
    }
    const templateId = this.value;
    const currentTemplateId = String(window.TEMPLATE_ID || '');

    // ==========================
    // NOTHING SELECTED
    // ==========================
    if (!templateId) {

        window.isDirty = false;

        window.location.href = 'create_gas_slip.php';

        return;
    }

    // ==========================
    // SAME TEMPLATE SELECTED
    // CLEAR PAGE
    // ==========================
    if (templateId === currentTemplateId) {

        Swal.fire({
          customClass: {popup: 'template-dialog'},
        title: 'Clear Current Template?',
        text: 'This will reset the gas slip form.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Clear'
        }).then(result => {

        if (!result.isConfirmed || window.requestDetails?.blockPending()) return;

        window.isDirty = false;

        window.location.href = 'create_gas_slip.php';

        });

        return;
    }

    // ==========================
    // LOAD DIFFERENT TEMPLATE
    // ==========================
    window.isDirty = false;

    window.location.href =
        'create_gas_slip.php?template_id=' +
        encodeURIComponent(templateId);

    });

  // ===============================
  // CHECK TEMPLATE ID
  // ===============================
  if (!window.TEMPLATE_ID || window.TEMPLATE_ID <= 0) {
    return;
  }

  // ===============================
  // FETCH TEMPLATE
  // ===============================
  fetch('load_template.php?id=' + encodeURIComponent(window.TEMPLATE_ID))
    .then(res => res.json())
    .then(res => {

      if (!res.success) {

        Swal.fire({
          customClass: {popup: 'template-dialog'},
          icon: 'error',
          title: 'Template Load Failed',
          text: res.message || 'Unable to load template'
        });

        return;
      }

      const rows = res.rows || [];

      if (rows.length === 0) {
        return;
      }

      const tbody = document.querySelector('#gasSlipGrid tbody');
      if (window.requestDetails?.blockPending()) return;
      
      if (!tbody || Array.from(tbody.querySelectorAll('.transaction-type')).some(input => input.value === 'advance')) return;
      // Prepare every row first so a bad type cannot leave a partially loaded form.
      const original = tbody.querySelector('tr');
      const prepared = rows.map((data, index) => createTemplateRow(data, index, original));
      tbody.replaceChildren(...prepared);
      prepared.forEach(row => {
        if (typeof initializeExistingVehicle === 'function') initializeExistingVehicle(row);
        if (typeof recomputeFuelRequestsForRow === 'function') recomputeFuelRequestsForRow(row);

      });

      // ===============================
      // RENUMBER
      // ===============================
      if (typeof renumberRows === 'function') {
        renumberRows();
      }
      window.gasSlipCards?.loaded(prepared);

      Swal.fire({
        customClass: {popup: 'template-dialog'},
        icon: 'success',
        title: 'Template Loaded',
        timer: 1200,
        showConfirmButton: false
      });

    })
    .catch(err => {

      console.error(err);

      Swal.fire({
        customClass: {popup: 'template-dialog'},
        icon: 'error',
        title: 'Template Load Failed',
        text: err.message
      });

    });

});


// =====================================
// CREATE TEMPLATE ROW
// =====================================
function createTemplateRow(data, index, originalRowTemplate) {

  const row = originalRowTemplate.cloneNode(true);

  // =====================================
  // RESET INPUTS
  // =====================================
  row.querySelectorAll('input').forEach(input => {
    input.value = '';
  });

  // Only legacy template data gets this fallback. Never coerce false, 0 or arrays.
  const stored = data.transaction_type;
  const type = stored == null || stored === '' ? 'normal' : stored;
  if (type !== 'normal' && type !== 'advance') {
    throw new Error(`Row ${index + 1}: Invalid gas slip transaction type.`);
  }
  const typeInput = row.querySelector('.transaction-type');
  if (typeInput) typeInput.value = type;
  const date = row.querySelector('[name="validity_until[]"]');
  if (type === 'advance') {
    // Never use tomorrow's normal validity as a claimed date.
    date.value = data.validity_until ?? '';
  } else if (typeof setValidityPlusOne === 'function') {
    setValidityPlusOne(row);
  }
  if (date) updateGasSlipDateRules(date);

  // =====================================
  // PURPOSE
  // =====================================
  const purpose = row.querySelector('[name="purpose[]"]');

  if (purpose) {
    purpose.value = data.purpose || '';
  }

  // =====================================
  // REQUESTED BY
  // =====================================
  const requestedBy = row.querySelector('[name="requested_by[]"]');

  if (requestedBy) {
    requestedBy.value = data.requested_by || '';
  }

    // =====================================
    // VEHICLE
    // =====================================
    const vehicleId = row.querySelector('[name="vehicle_id[]"]');

    if (vehicleId) {
    vehicleId.value = data.vehicle_id || '';
    }

    // display text
    const vehicleDisplay = row.querySelector('.vehicle-display');

    if (vehicleDisplay) {

    const plate = data.plate_no || '';
    const brand = data.brand || '';
    const model = data.model || '';

    vehicleDisplay.value =
        `${plate} - ${brand} ${model}`.trim();

    }

// category
const categoryInput = row.querySelector('.vehicle-category');

if (categoryInput) {
  categoryInput.value = data.category || '';
}

// efficiency
const efficiencyInput = row.querySelector('.vehicle-efficiency');

if (efficiencyInput) {
  efficiencyInput.value = data.km_per_liter || '';
}

  // =====================================
  // DESTINATIONS
  // =====================================
  const destInput = row.querySelector('.destinations-data');

  if (destInput) {

    // The existing template response resolves metadata by route_id before rows
    // render. Reuse the manual-selection lookup without saving display codes.
    if (typeof rememberDestinationRouteCodes === 'function') {
      rememberDestinationRouteCodes(data.destinations || []);
    }

    destInput.value = JSON.stringify(
      (data.destinations || []).map(destination => {
        const {route_code, ...savedDestination} = destination;
        return savedDestination;
      })
    );

    const count = row.querySelector('.dest-count');

    if (count) {
      count.textContent =
        (data.destinations || []).length;
    }
  }

  // =====================================
  // FUEL REQUESTS
  // =====================================
  const fuelInput = row.querySelector('.fuel-data');

  if (fuelInput) {

    fuelInput.value = JSON.stringify(
      (data.fuel_requests || []).map(entry => ({ ...entry, container: 'no' }))
    );

    if (typeof updateFuelSummary === 'function') updateFuelSummary(row, (data.fuel_requests || []).length);
  }

  // =====================================
  // ROW NUMBER
  // =====================================
  const rowNo = row.querySelector('.row-number');

  if (rowNo) {
    rowNo.textContent = index + 1;
  }

  return row;
}
