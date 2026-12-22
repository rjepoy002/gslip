let routeEditLoadVersion = 0;

// Wrap each existing body once, leaving its header and footer in place.
function setupRouteSections(modal) {
    const mobile = matchMedia('(max-width: 991.98px)');
    const sections = [
        ['.route-fields', 'routeDetailsSection', true],
        ['.route-planner-body', 'routeMapSection', true],
        ['.route-sequence-body', 'routeSequenceSection', false]
    ];

    for (const [selector, id, initiallyOpen] of sections) {
        const body = modal.querySelector(selector);
        const header = body.previousElementSibling;
        const title = header.querySelector('strong').textContent.trim();
        const panel = document.createElement('div');
        panel.id = id;
        panel.className = 'route-collapse collapse';
        body.before(panel);
        panel.append(body);

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'route-toggle d-lg-none';
        button.setAttribute('aria-controls', id);
        const icon = document.createElement('i');
        icon.setAttribute('aria-hidden', 'true');
        button.append(icon);
        header.append(button);

        const collapse = bootstrap.Collapse.getOrCreateInstance(panel, {toggle: false});
        function sync(open) {
            button.setAttribute('aria-expanded', String(open));
            button.title = (open ? 'Collapse ' : 'Expand ') + title;
            button.setAttribute('aria-label', button.title);
            icon.className = 'bi bi-chevron-' + (open ? 'up' : 'down');
        }

        // Native constraint validation needs the invalid control focusable immediately.
        function setImmediately(open) {
            if (panel.classList.contains('collapsing')) {
                panel.dispatchEvent(new Event('transitionend'));
            }
            panel.classList.toggle('show', open);
            sync(open);
        }

        panel.addEventListener('show.bs.collapse', () => sync(true));
        panel.addEventListener('hide.bs.collapse', () => sync(false));
        header.addEventListener('click', () => {
            if (mobile.matches) collapse.toggle();
        });
        if (selector === '.route-fields') {
            panel.addEventListener('invalid', () => {
                if (mobile.matches) setImmediately(true);
            }, true);
        }
        modal.addEventListener('show.bs.modal', () => setImmediately(initiallyOpen));
    }
}

setupRouteSections(document.getElementById('addRoutesModal'));

$(function () {


/* =========================================
   DATATABLE INITIALIZATION
========================================= */

if (
    $.fn.DataTable.isDataTable(
        '#RoutesTable'
    )
) {

    $('#RoutesTable')
        .DataTable()
        .destroy();

}


const table =
    $('#RoutesTable').DataTable({

        autoWidth: false,
        paging: true,

        searching: true,

        ordering: true,

        responsive: true,

        pageLength: 15,

        pagingType: "full_numbers",

        lengthMenu: [
            [15, 25, 50, 75, 100],
            [15, 25, 50, 75, 100]
        ],

        language: {

            lengthMenu:
                'Rows per page: _MENU_',

            search: '',

            searchPlaceholder:
                'Search',
            emptyTable: 'No routes found',

            infoCallback:
                function (
                    settings,
                    start,
                    end,
                    max,
                    total
                ) {

                    return (
                        'Entries: ' +
                        start +
                        '–' +
                        end +
                        '  |  Total: ' +
                        total
                    );

                },

            paginate: {

                first: 'First',

                previous: '<',

                next: '>',

                last: 'Last'

            }

        },

        dom: '<"management-tools"fl>rt<"management-footer"ip>'
    });

    setupManagementTable(table, '#route-add', '#route-sort', 'Search routes');

    /* =========================================
   ROW CLICK → EDIT MODE
========================================= */

$(document).on(
    'click',
    '.Routes-row',
    function () {

        const routeId =
            $(this).data('id');


        const modalElement =
            document.getElementById(
                'addRoutesModal'
            );


        const modal =
            new bootstrap.Modal(
                modalElement
            );


        /* Fill route form */

        $('#routes_id').val(
            routeId
        );

        $('#area').val(
            $(this).data('area')
        );


        /* Get saved Route value */

        const savedRoute =
            (
                $(this).data('route') || ''
            )
            .toString()
            .trim();


        /*
         * Automatically check 2-Wheels Route
         * when a Route value exists.
         */

        const twoWheelsCheckbox =
            document.getElementById(
                'twoWheelsRoute'
            );


        if (twoWheelsCheckbox) {

            twoWheelsCheckbox.checked =
                savedRoute !== '';

            twoWheelsCheckbox.dispatchEvent(
                new Event('change')
            );

        }


        /* Restore saved Route value */

        $('#route_input').val(
            savedRoute
        );


        /* Continue loading fields */

        $('#origin').val(
            $(this).data('origin')
        );

        $('#destination').val(
            $(this).data('destination')
        );

        $('#distance_km').val(
            $(this).data('distance_km')
        );

        $('#fuel_allocation').val(
            $(this).data('fuel_allocation')
        );


        /* Restore Fixed Fuel */

        $('#is_fixed_fuel').prop(
            'checked',
            Number(
                $(this).data('is_fixed_fuel')
            ) === 1
        );


        toggleFixedFuel();


        $('#status').val(
            $(this).data('status')
        );

        $('#remarks').val(
            $(this).data('remarks')
        );


        $('#formTitle').text(
            'Edit Route'
        );

        $('#addBtn').addClass(
            'd-none'
        );

        $('#updateBtn').removeClass(
            'd-none'
        );

        $('#form_mode').val(
            'edit'
        );


        // Register before showing; Bootstrap may finish immediately without animation.
        const loadVersion = ++routeEditLoadVersion;
        const savedDistance = this.getAttribute('data-distance_km');
        const savedFuel = this.getAttribute('data-fuel_allocation');
        document.getElementById('distance_km').value = savedDistance ?? '';
        document.getElementById('fuel_allocation').value = savedFuel ?? '';
        showSavedRouteDistance(savedDistance);
        showRouteLoading('Loading saved route...');
        $(modalElement).one('shown.bs.modal', async function () {
            try {
                const response = await fetch('routes.php?action=get_route_locations&route_id=' + encodeURIComponent(routeId));
                const data = await response.json();
                if (loadVersion !== routeEditLoadVersion) return;
                if (!response.ok || data.status !== 'success') throw new Error(data.message || 'Unable to load route');
                const saved = data.route;
                if (!saved) throw new Error('Route was not found');
                // Apply toggle side effects before restoring authoritative saved values.
                $('#twoWheelsRoute').prop('checked', saved.is_two_wheels_route);
                toggleTwoWheelsRoute();
                $('#is_fixed_fuel').prop('checked', Number(saved.is_fixed_fuel) === 1);
                toggleFixedFuel();
                for (const [id, value] of Object.entries({area: saved.area, route_input: saved.route,
                    origin: saved.origin, destination: saved.destination, distance_km: saved.distance_km,
                    fuel_allocation: saved.fuel_allocation, status: saved.status, remarks: saved.remarks})) {
                    document.getElementById(id).value = value ?? '';
                }
                await restoreSavedRoute(saved, data.locations || []);
            } catch (error) {
                if (loadVersion === routeEditLoadVersion) {
                    document.getElementById('routePlannerStatus').textContent =
                        'Unable to load saved map locations. Saved form values are preserved. Please reopen to retry.';
                    console.error(error);
                }
            } finally {
                if (loadVersion === routeEditLoadVersion) hideRouteLoading();
            }
        });
        modal.show();

    }
);


/* =========================================
   SAVE Routes (AJAX)
========================================= */

$('#RoutesForm').on(
    'submit',
    function (e) {

        e.preventDefault();

        if (!document.getElementById('is_fixed_fuel').checked &&
            document.getElementById('route_map_dirty').value === '1' &&
            !document.getElementById('route_data').value) {
            Swal.fire({icon: 'warning', title: 'Finalize Route', text: 'Please finalize the route before saving modified map points.'});
            return;
        }

        $.ajax({

            url: 'routes.php',

            type: 'POST',

            data: $(this).serialize(),

            dataType: 'json',


            success:
                function (response) {

                    if (
                        response.status ===
                        'success'
                    ) {

                        Swal.fire({

                            icon: 'success',

                            title: 'Success',

                            text:
                                response.message,

                            timer: 2000,

                            showConfirmButton:
                                false

                        }).then(
                            () => {
                                location.reload();
                            }
                        );

                    } else {

                        Swal.fire({

                            icon: 'error',

                            title: 'Error',

                            text:
                                response.message

                        });

                    }

                },


            error:
                function (xhr) {

                    let message =
                        "Unknown server error.";


                    try {

                        const json =
                            JSON.parse(
                                xhr.responseText
                            );


                        if (json.message) {

                            message =
                                json.message;

                        }

                    } catch (e) {

                        message =
                            xhr.responseText;

                    }


                    Swal.fire({

                        icon: 'error',

                        title: 'Server Error',

                        text: message

                    });

                }

        });

    }
);

});


/* =========================================================
   RESET ROUTES FORM
========================================================= */

function resetRoutesForm() {

    $('#RoutesForm')[0].reset();

    $('#routes_id').val('');

    $('#form_mode').val('add');

    $('#formTitle').text(
        'Add Route'
    );

    // Default Area to user's assigned area
    $('#area').val(userAreaName);

    // Update Origin based on selected Area
    copyAreaToOrigin();

    $('#addBtn').removeClass(
        'd-none'
    );

    $('#updateBtn').addClass(
        'd-none'
    );


    /*
     * Reset Route / Fuel Allocation
     * visibility.
     */

    toggleTwoWheelsRoute();

    /*
     * Reset Fixed Fuel state.
     */

    toggleFixedFuel();
}


/* =========================================================
   AUTO-FILL ORIGIN FROM AREA
========================================================= */

function copyAreaToOrigin() {

    const areaSelect =
        document.getElementById('area');

    const selectedText =
        areaSelect
        .options[
            areaSelect.selectedIndex
        ]
        .text;

    document.getElementById(
        'origin'
    ).value =
        selectedText;
}


/* =========================================================
   FUEL ALLOCATION EDITABILITY
   Calculated allocations must still submit, so use readonly rather
   than disabled whenever Fixed Fuel is off.
========================================================= */

let fixedFuelWasEnabled = false;

function updateFuelAllocationState() {

    const fuelInput = document.getElementById('fuel_allocation');
    const fixedFuelCheckbox = document.getElementById('is_fixed_fuel');

    if (!fuelInput) {
        return;
    }

    fuelInput.readOnly = !(fixedFuelCheckbox && fixedFuelCheckbox.checked);
}


/* =========================================================
   TOGGLE 2-WHEELS ROUTE
========================================================= */

function toggleTwoWheelsRoute() {

    const twoWheelsCheckbox =
        document.getElementById(
            'twoWheelsRoute'
        );

    const routeRow =
        document.getElementById(
            'route_row'
        );

    const routeInput =
        document.getElementById(
            'route_input'
        );

    const fuelAllocationRow =
        document.getElementById(
            'fuel_allocation_row'
        );

    const fuelInput =
        document.getElementById(
            'fuel_allocation'
        );

    const fixedFuelRow =
        document.getElementById(
            'fixed_fuel_row'
        );

    const fixedFuelCheckbox =
        document.getElementById(
            'is_fixed_fuel'
        );


    if (
        !twoWheelsCheckbox ||
        !routeRow ||
        !routeInput ||
        !fuelAllocationRow ||
        !fuelInput
    ) {
        return;
    }


    const isTwoWheels =
        twoWheelsCheckbox.checked;


    /* ---------------------------------------------------------
       SHOW / HIDE 2-WHEELS FIELDS
    --------------------------------------------------------- */

    routeRow.style.display =
        isTwoWheels
            ? ''
            : 'none';

    fuelAllocationRow.style.display =
        isTwoWheels
            ? ''
            : 'none';


    /* ---------------------------------------------------------
       SHOW / HIDE FIXED FUEL
    --------------------------------------------------------- */

    if (fixedFuelRow) {

        fixedFuelRow.style.display =
            isTwoWheels
                ? ''
                : 'none';

    }


    /* ---------------------------------------------------------
       2-WHEELS ON
    --------------------------------------------------------- */

    if (isTwoWheels) {

        routeInput.required =
            true;

        fuelInput.required =
            true;

    }


    /* ---------------------------------------------------------
       2-WHEELS OFF
    --------------------------------------------------------- */

    else {

        routeInput.required =
            false;

        fuelInput.required =
            false;


        routeInput.value =
            '';

        fuelInput.value =
            '';


        /* Turn Fixed Fuel OFF */

        if (fixedFuelCheckbox) {

            fixedFuelCheckbox.checked =
                false;

        }

    }


    /* ---------------------------------------------------------
       APPLY FIXED FUEL BEHAVIOR
    --------------------------------------------------------- */

    if (typeof toggleFixedFuel === 'function') {

        toggleFixedFuel();

    }

    updateFuelAllocationState();

}


/* =========================================================
   TOGGLE FIXED FUEL
========================================================= */

function toggleFixedFuel() {

    const fixedFuelCheckbox =
        document.getElementById(
            'is_fixed_fuel'
        );

    const distanceInput =
        document.getElementById(
            'distance_km'
        );

    const routeRow =
        document.getElementById(
            'route_row'
        );

    const routeInput =
        document.getElementById(
            'route_input'
        );

    const routeMapElement =
        document.getElementById(
            'routeMap'
        );

    const routeSearchInput =
        document.getElementById(
            'routeSearchInput'
        );

    const routeSearchBtn =
        document.getElementById(
            'routeSearchBtn'
        );

    const useCurrentLocationBtn =
        document.getElementById(
            'useCurrentLocationBtn'
        );

    const finalizeButton =
        document.getElementById(
            'finalizeRouteBtn'
        );

    const fuelInput =
        document.getElementById(
            'fuel_allocation'
        );


    if (!fixedFuelCheckbox) {
        return;
    }


    const isFixedFuel =
        fixedFuelCheckbox.checked;

    const wasFixedFuel = fixedFuelWasEnabled;

    updateFuelAllocationState();


    if (isFixedFuel) {

        /* -----------------------------------------------------
           HIDE ROUTE
        ----------------------------------------------------- */

        if (routeRow) {

            routeRow.style.display =
                'none';

        }


        /* -----------------------------------------------------
           Route is not required for Fixed Fuel.
        ----------------------------------------------------- */

        if (routeInput) {

            routeInput.required =
                false;

        }


        /* -----------------------------------------------------
           HIDE DISTANCE
        ----------------------------------------------------- */

        if (distanceInput) {

            const distanceRow =
                distanceInput.closest(
                    '.form-floating'
                );

            if (distanceRow) {

                distanceRow.style.display =
                    'none';

            }

        }


        /* -----------------------------------------------------
           Fixed Fuel always uses distance 0.
        ----------------------------------------------------- */

        if (distanceInput) {

            distanceInput.value =
                '0.1';

        }


        /* -----------------------------------------------------
           Disable map.
        ----------------------------------------------------- */

        if (routeMapElement) {

            routeMapElement.style.pointerEvents =
                'none';

            routeMapElement.style.opacity =
                '0.5';

        }


        /* -----------------------------------------------------
           Disable map controls.
        ----------------------------------------------------- */

        if (routeSearchInput) {

            routeSearchInput.disabled =
                true;

        }

        if (routeSearchBtn) {

            routeSearchBtn.disabled =
                true;

        }

        if (useCurrentLocationBtn) {

            useCurrentLocationBtn.disabled =
                true;

        }

        if (finalizeButton) {

            finalizeButton.disabled =
                true;

        }


        /* -----------------------------------------------------
           Clear existing map route.
        ----------------------------------------------------- */

        clearRoutePlanner();


        /* -----------------------------------------------------
           Distance must remain zero.
        ----------------------------------------------------- */

        if (distanceInput) {

            distanceInput.value =
                '0.1';

        }


    } else {

        /*
         * A manual Fixed Fuel value must not be reused as a
         * calculated allocation. The route planner will set a new
         * value after the user rebuilds/finalizes the normal route.
         */
        if (wasFixedFuel && fuelInput) {
            fuelInput.value = '';
        }

        /* -----------------------------------------------------
           SHOW ROUTE
        ----------------------------------------------------- */

        if (routeRow) {

            const twoWheelsCheckbox =
                document.getElementById(
                    'twoWheelsRoute'
                );

            routeRow.style.display =
                twoWheelsCheckbox &&
                twoWheelsCheckbox.checked
                    ? ''
                    : 'none';

        }


        /* -----------------------------------------------------
           Restore Route requirement according
           to the 2-Wheels Route setting.
        ----------------------------------------------------- */

        if (routeInput) {

            const twoWheelsCheckbox =
                document.getElementById(
                    'twoWheelsRoute'
                );

            routeInput.required =
                twoWheelsCheckbox
                    ? twoWheelsCheckbox.checked
                    : false;

        }


        /* -----------------------------------------------------
           SHOW DISTANCE
        ----------------------------------------------------- */

        if (distanceInput) {

            const distanceRow =
                distanceInput.closest(
                    '.form-floating'
                );

            if (distanceRow) {

                distanceRow.style.display =
                    '';

            }

        }


        /* -----------------------------------------------------
           Enable map again.
        ----------------------------------------------------- */

        if (routeMapElement) {

            routeMapElement.style.pointerEvents =
                '';

            routeMapElement.style.opacity =
                '';

        }


        /* -----------------------------------------------------
           Enable map controls.
        ----------------------------------------------------- */

        if (routeSearchInput) {

            routeSearchInput.disabled =
                false;

        }

        if (routeSearchBtn) {

            routeSearchBtn.disabled =
                false;

        }

        if (useCurrentLocationBtn) {

            useCurrentLocationBtn.disabled =
                false;

        }


        /* -----------------------------------------------------
           Distance will be calculated
           after route finalization.
        ----------------------------------------------------- */

        if (distanceInput && wasFixedFuel) {

            distanceInput.value =
                '';

        }


        updateDestinationList();

    }

    fixedFuelWasEnabled = isFixedFuel;
    updateFuelAllocationState();

}


/* =========================================================
   INITIALIZE CHECKBOX LISTENERS
========================================================= */

document.addEventListener(
    'DOMContentLoaded',
    function () {

        const twoWheelsCheckbox =
            document.getElementById(
                'twoWheelsRoute'
            );


        if (twoWheelsCheckbox) {

            twoWheelsCheckbox.addEventListener(
                'change',
                toggleTwoWheelsRoute
            );

            toggleTwoWheelsRoute();

        }


        const fixedFuelCheckbox =
            document.getElementById(
                'is_fixed_fuel'
            );


        if (fixedFuelCheckbox) {

            fixedFuelCheckbox.addEventListener(
                'change',
                toggleFixedFuel
            );

            toggleFixedFuel();

        }

    }
);


/* =========================================================
   ROUTE LOADING OVERLAY
========================================================= */

function showRouteLoading(
    message = 'Loading Route...'
) {

    const overlay =
        document.getElementById(
            'routeLoadingOverlay'
        );

    const messageElement =
        document.getElementById(
            'routeLoadingMessage'
        );


    if (!overlay) {

        console.error(
            'routeLoadingOverlay not found.'
        );

        return;
    }


    if (messageElement) {

        messageElement.textContent =
            message;

    }


    overlay.classList.remove(
        'd-none'
    );

}


function hideRouteLoading() {

    const overlay =
        document.getElementById(
            'routeLoadingOverlay'
        );


    if (!overlay) {
        return;
    }


    overlay.classList.add(
        'd-none'
    );

}

document.getElementById('addRoutesModal').addEventListener('hide.bs.modal', () => {
    ++routeEditLoadVersion;
    hideRouteLoading();
});
