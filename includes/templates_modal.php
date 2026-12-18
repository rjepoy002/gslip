<div class="modal fade" id="templateModal" tabindex="-1" aria-labelledby="saveTemplateTitle">
  <div class="modal-dialog modal-dialog-scrollable">
    <div class="modal-content">

      <div class="modal-header">
        <i class="fa-regular fa-bookmark" aria-hidden="true"></i>
        <h2 class="modal-title" id="saveTemplateTitle">Save Template</h2>
        <button type="button" class="btn-close" aria-label="Close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="mb-1">
          <label for="template_name" class="form-label">Template Name</label>
          <input type="text" name="template_name" id="template_name" class="form-control" required>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" name="save_template" id="saveTemplateBtn" class="btn btn-primary">
          Save
        </button>        
      </div>

    </div>
  </div>
</div>