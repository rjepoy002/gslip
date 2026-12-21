<!-- =========================================================
  Add and edit fuel items
========================================================= -->

<div class="modal fade" id="addFuelItemsModal" tabindex="-1" aria-labelledby="formTitle">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">

      <form id="fuelitemsform" method="POST">

        <input type="hidden" name="fuel_item_id" id="fuel_item_id">
        <input type="hidden" name="form_mode" id="form_mode" value="add">

        <div class="modal-header">
          <i class="fas fa-gas-pump" aria-hidden="true"></i>
          <h5 class="modal-title" id="formTitle">Add Fuel Item</h5>
          <button
            type="button"
            class="btn-close" aria-label="Close"
            data-bs-dismiss="modal">
          </button>
        </div>

        <div class="modal-body">

          <!-- Fuel Name -->
          <div>
            <label class="form-label" for="fuel_name">Fuel Name <span aria-hidden="true" class="text-danger">*</span></label>
            <input
              type="text"
              name="fuel_name"
              required
              id="fuel_name"
              class="form-control"
              placeholder="e.g. Diesel">
          </div>

          <!-- Unit -->
          <div>
            <label class="form-label" for="unit">Unit <span aria-hidden="true" class="text-danger">*</span></label>
            <input
              type="text"
              name="unit"
              required
              id="unit"
              class="form-control"
              placeholder="e.g. Liter">
          </div>

          <!-- Status -->
          <div>
            <label class="form-label" for="status">Status <span aria-hidden="true" class="text-danger">*</span></label>
            <select
              name="status"
              id="status"
              class="form-select"
              required>
              <option value="" disabled selected>
                Select status
              </option>
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
            </select>
          </div>

          <!-- Remarks -->
          <div>
            <label class="form-label" for="remarks">Remarks</label>
            <input
              type="text"
              name="remarks"
              id="remarks"
              class="form-control"
              placeholder="Optional notes about this item">
          </div>

        </div>

        <div class="modal-footer">

          <button
            type="button"
            id="cancelEditBtn"
            class="btn btn-outline-secondary"
            data-bs-dismiss="modal">
            Cancel
          </button>

          <button
            type="submit"
            id="addBtn"
            class="btn btn-primary">
            <i class="fas fa-save me-1" aria-hidden="true"></i> Save Fuel Item
          </button>

          <button
            type="submit"
            id="updateBtn"
            class="btn btn-primary d-none">
            <i class="fas fa-save me-1" aria-hidden="true"></i> Update Fuel Item
          </button>

        </div>

      </form>

    </div>
  </div>
</div>