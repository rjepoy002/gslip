(() => {
  const pickers = document.querySelectorAll('.gas-slip-picker');
  const viewport = window.visualViewport;
  if (!pickers.length || !viewport) return;

  function fitViewport() {
    for (const picker of pickers) {
      if (picker.classList.contains('show')) {
        picker.style.setProperty('--picker-visible-height', viewport.height + 'px');
      }
    }
  }

  for (const picker of pickers) picker.addEventListener('shown.bs.modal', fitViewport);
  viewport.addEventListener('resize', fitViewport);
})();
