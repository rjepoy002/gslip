<!-- ACTION BAR -->
            <div class="bulk-actions bulk-print-actions">

                <button
                    class="btn btn-primary btn-sm text-nowrap"
                    id="printSelected"
                    <?= isset($result) && !$result->num_rows ? 'hidden disabled' : '' ?>
                >
                    <i class="bi bi-printer"></i>
                    Print Selected
                </button>


                <div class="ms-auto d-flex align-items-center">

                    <button
                        type="button"
                        class="btn btn-sm btn-settings"
                        data-bs-toggle="modal"
                        data-bs-target="#filterModal"
                        title="Settings/Filters"
                        aria-label="Print Settings"
                    >
                        <i class="fas fa-cog fa-lg"></i>
                    </button>

                </div>

            </div>
