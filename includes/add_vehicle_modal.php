
<!-- /* ========================================================= -->
  <!-- ADD VEHICLE MODAL -->
<!-- ========================================================= */ -->

<div class="modal fade" id="addVehicleModal" tabindex="-1" aria-labelledby="formTitle">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">

      <form id="vehicleForm" method="POST">

        <input type="hidden" name="vehicle_id" id="vehicle_id">
        <input type="hidden" name="form_mode" id="form_mode" value="add">

        <div class="modal-header">
          <i class="fas fa-car" aria-hidden="true"></i>
          <h5 class="modal-title" id="formTitle">Add New Vehicle</h5>
          <button type="button" class="btn-close" aria-label="Close" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body">

          <div class="vehicle-field">
            <label class="form-label" for="plate_no">Plate No <span class="text-danger" aria-hidden="true">*</span></label>
            <input type="text" name="plate_no" class="form-control"
                  id="plate_no" placeholder="Plate No" required>
          </div>

          <div class="vehicle-field">
            <label class="form-label" for="brand">Brand <span class="text-danger" aria-hidden="true">*</span></label>
            <input type="text" name="brand" class="form-control"
                  id="brand" placeholder="Brand" required>
          </div>

          <div class="vehicle-field">
            <label class="form-label" for="model">Model <span class="text-danger" aria-hidden="true">*</span></label>
            <input type="text" name="model" class="form-control"
                  id="model" placeholder="Model" required>
          </div>

          <div class="vehicle-field">
            <label class="form-label" for="category">Category <span class="text-danger" aria-hidden="true">*</span></label>
            <select name="category" id="category" class="form-select" required>
              <option value="" disabled selected>-- Select --</option>
              <option value="4-wheels">4-Wheels</option>
              <option value="2-wheels">2-Wheels</option>
              <option value="trucks">Trucks</option>
            </select>
          </div>

          <div class="vehicle-field">
            <label class="form-label" for="km_per_liter">KM per Liter <span class="text-danger" aria-hidden="true">*</span></label>
            <div class="position-relative">
              <input type="number"
                    class="form-control pe-5"
                    step="0.10"
                    id="km_per_liter"
                    name="km_per_liter"
                    placeholder="e.g. 12.50" required>
              <!-- IMPORTANT: Use data-bs-dismiss -->
              <button type="button"
                      class="btn btn-sm position-absolute top-50 end-0 translate-middle-y me-2 border-0 bg-transparent"
                      data-bs-dismiss="modal"
                      data-bs-toggle="modal"
                      data-bs-target="#kmModal" aria-label="Choose KM/L from vehicle reference" title="Vehicle Reference">
                  <i class="fas fa-book-open" aria-hidden="true"></i>
              </button>
            </div>
          </div>

          <div id="idlingRateRow" class="vehicle-field" style="display: none;">
            <label class="form-label" for="idling_rate">Idle Rate (L/hr)</label>
            <input type="number"
                  step="0.01"
                  name="idling_rate"
                  id="idling_rate"
                  class="form-control"
                  placeholder="e.g. 1.5">
          </div>

          <!-- Ownership -->
          <div class="vehicle-field">
            <label class="form-label" for="ownership">Ownership <span class="text-danger" aria-hidden="true">*</span></label>
            <select
              name="ownership"
              id="ownership"
              class="form-select"
              required
              <?= !$isIsdDepartment ? 'disabled' : '' ?>
            >
              <option value="" disabled <?= $isIsdDepartment ? 'selected' : '' ?>>Select Ownership</option>
              <option value="coop-owned">Coop-Owned</option>
              <option value="private" <?= !$isIsdDepartment ? 'selected' : '' ?>>Private</option>
            </select>
            <div id="ownershipRestrictionHint"
               class="form-text <?= $isIsdDepartment ? 'd-none' : '' ?>">
              Vehicles managed by your department are registered as Private.
            </div>
          </div>

          <!-- Status -->
          <div class="vehicle-field">
            <label class="form-label" for="status">Status <span class="text-danger" aria-hidden="true">*</span></label>
            <select name="status" id="status" class="form-select" required>
              <option value="" disabled>-- Select Status --</option>
              <option value="active" selected>Active</option>
              <option value="inactive">Inactive</option>
            </select>
          </div>

          <!-- Remarks -->
          <div class="vehicle-remarks">
            <label class="form-label" for="remarks">Remarks</label>
            <input type="text"
                  name="remarks"
                  id="remarks"
                  class="form-control"
                  placeholder="Remarks">
          </div>

        </div>  

        <div class="modal-footer">
          <button type="button" 
            id="cancelEditBtn"
            class="btn btn-outline-secondary"
            data-bs-dismiss="modal">
            Cancel
          </button>
          <button type="submit" id="addBtn" class="btn btn-primary">
            <i class="fas fa-save me-1" aria-hidden="true"></i> Save Vehicle
          </button>

          <button type="submit" id="updateBtn" class="btn btn-primary d-none">
            <i class="fas fa-save me-1" aria-hidden="true"></i> Update Vehicle
          </button>
        </div>

      </form>

    </div>
  </div>
</div>
