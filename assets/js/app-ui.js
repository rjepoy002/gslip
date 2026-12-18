/* =========================================================
   APP UI (GLOBAL)
========================================================= */

document.addEventListener('DOMContentLoaded', function () {
  initSidebarToggle();
  initLogoutSweetAlert();
  showFlashMessage();
  initPrintCheckCell(); // 👈 add this
  initAdvanceWithdrawalTooltip();
}, {once: true});

function initAdvanceWithdrawalTooltip() {
  const selector = '.advance-withdrawal-tag, .validity-date-help, .drafts-page .draft-tag';
  let trigger;
  let tooltip;

  function hide() {
    tooltip?.remove();
    tooltip = trigger = null;
  }

  function show(button) {
    if (trigger === button) return;
    hide();
    trigger = button;
    tooltip = document.createElement('div');
    tooltip.className = 'advance-withdrawal-tooltip no-modal';
    // The trigger already exposes the same warning to assistive technology.
    tooltip.setAttribute('aria-hidden', 'true');
    tooltip.textContent = button.getAttribute('aria-label');
    if (button.matches('.validity-date-help')) document.body.append(tooltip);
    else button.after(tooltip);

    position();
  }

  function position() {
    if (!trigger) return;
    const rect = trigger.getBoundingClientRect();
    if (!trigger.isConnected || rect.bottom < 0 || rect.top > window.innerHeight) {
      hide();
      return;
    }
    const {offsetWidth: width, offsetHeight: height} = tooltip;
    const left = Math.max(8, Math.min(rect.left, document.documentElement.clientWidth - width - 8));
    tooltip.style.left = `${left}px`;
    tooltip.style.top = `${rect.top >= height + 8 ? rect.top - height : rect.bottom}px`;
  }

  document.addEventListener('pointerover', event => {
    const button = event.target.closest(selector);
    if (button && event.pointerType === 'mouse') show(button);
  });
  document.addEventListener('pointerout', event => {
    if (!trigger || event.pointerType !== 'mouse') return;
    if (event.target !== trigger && event.target !== tooltip) return;
    if (event.relatedTarget !== trigger && event.relatedTarget !== tooltip && !trigger.matches(':focus-visible')) hide();
  });
  document.addEventListener('focusin', event => {
    if (event.target.matches(selector)) show(event.target);
  });
  document.addEventListener('focusout', event => {
    if (event.target === trigger && event.relatedTarget !== tooltip) hide();
  });
  document.addEventListener('click', event => {
    const button = event.target.closest(selector);
    if (button) show(button);
    else if (event.target !== tooltip) hide();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && trigger) hide();
  });
  window.addEventListener('pagehide', hide);
  window.addEventListener('resize', position);
  window.addEventListener('scroll', position, true);
}

/* ================= FLASH MESSAGE ================= */
function showFlashMessage() {
  const el = document.getElementById('flashMessage');
  if (!el) return;

  Swal.fire({
    icon: 'success',
    title: 'Success',
    text: el.dataset.message,
    timer: 2000,
    showConfirmButton: false
  });
}

/* ================= SIDEBAR ================= */
function initSidebarToggle() {
  const sidebar = document.querySelector('.app-sidebar');
  const content = document.querySelector('.app-content');
  const toggleBtn = document.getElementById('sidebarToggle');
  if (!sidebar || !content || !toggleBtn) return;

  let collapsed = false;
  try { collapsed = localStorage.getItem('sidebarCollapsed') === 'true'; } catch {}
  if (collapsed) {
    sidebar.classList.add('collapsed');
    content.classList.add('sidebar-collapsed');
  }

  toggleBtn.addEventListener('click', () => {
    sidebar.classList.toggle('collapsed');
    content.classList.toggle('sidebar-collapsed');
    try { localStorage.setItem('sidebarCollapsed', sidebar.classList.contains('collapsed')); } catch {}
  });
}

/* ================= LOGOUT ================= */
function initLogoutSweetAlert() {
  const logoutBtn = document.getElementById('logoutBtn');
  if (!logoutBtn) return;

  logoutBtn.addEventListener('click', e => {
    e.preventDefault();
    Swal.fire({
      title: 'Logout Confirmation',
      text: 'Are you sure you want to log out?',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonText: 'Yes, logout',
      cancelButtonText: 'Cancel',
      reverseButtons: true
    }).then(r => {
      if (r.isConfirmed) window.gslipLogout ? window.gslipLogout() : window.location.assign('logout.php');
    });
  });
}

/* ================= PRINT CHECKBOX CELLS ================= */
function initPrintCheckCell() {

  // BODY CELLS (single toggle)
  document.querySelectorAll('.check-cell').forEach(cell => {
    cell.addEventListener('click', function (e) {
      if (e.target.tagName.toLowerCase() === 'input') return;

      const checkbox = this.querySelector('.print-check');
      if (!checkbox) return;

      checkbox.checked = !checkbox.checked;
      syncCheckAllState();
    });
  });

  // HEADER CELL (check all)
  const checkAllCell = document.querySelector('.check-all-cell');
  const checkAllBox  = document.getElementById('checkAll');

  if (checkAllCell && checkAllBox) {
    document.querySelectorAll('.print-check').forEach(box => box.addEventListener('change', syncCheckAllState));
    syncCheckAllState();
    checkAllCell.addEventListener('click', function (e) {
      if (e.target.closest('input, label')) return;

      checkAllBox.checked = !checkAllBox.checked;
      toggleAllCheckboxes(checkAllBox.checked);
    });

    // Direct click on checkbox still works
    checkAllBox.addEventListener('change', function () {
      toggleAllCheckboxes(this.checked);
    });
  }
}

/* ================= HELPERS ================= */
function toggleAllCheckboxes(state) {
  document.querySelectorAll('.print-check').forEach(cb => {
    cb.checked = state;
  });
  syncCheckAllState();
}

function syncCheckAllState() {
  const all = document.querySelectorAll('.print-check');
  const checked = document.querySelectorAll('.print-check:checked');
  const checkAll = document.getElementById('checkAll');

  if (!checkAll) return;

  checkAll.checked = all.length > 0 && all.length === checked.length;
  checkAll.indeterminate = checked.length > 0 && checked.length < all.length;
  const count = document.getElementById('print-selected-count');
  if (count) count.textContent = checked.length + ' selected';
}

