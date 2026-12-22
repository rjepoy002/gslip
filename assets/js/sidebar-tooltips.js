(() => {
  function setupGroups(sidebar, nav) {
    const desktop = window.matchMedia('(min-width: 992px)');
    const groups = [];
    for (const links of nav.querySelectorAll('.sidebar-links')) {
      if (!links.querySelector('a.nav-link')) {
        links.hidden = true;
        continue;
      }

      const name = links.dataset.group;
      const key = `gslip.sidebar.${nav.dataset.userId}.${name}`;
      let open = name === 'Workspace';
      try {
        const saved = localStorage.getItem(key);
        if (saved === 'true' || saved === 'false') open = saved === 'true';
      } catch { /* Storage can be unavailable in private browsing. */ }

      // Reveal the current page without changing the saved preference.
      if (links.querySelector('a.active')) open = true;
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'nav-section';
      button.textContent = name;
      links.id = 'sidebar-' + name.toLowerCase();
      button.setAttribute('aria-controls', links.id);

      const panel = document.createElement('div');
      panel.className = 'sidebar-group';
      links.before(button, panel);
      panel.append(links);

      const render = () => {
        const rail = desktop.matches && sidebar.classList.contains('collapsed');
        button.setAttribute('aria-expanded', String(rail || open));
        panel.inert = !rail && !open;
      };
      button.addEventListener('click', () => {
        open = !open;
        render();
        try { localStorage.setItem(key, String(open)); } catch { /* Keep the in-page state. */ }
      });
      render();
      groups.push(render);
    }

    const syncRail = () => groups.forEach(render => render());
    desktop.addEventListener('change', syncRail);
    new MutationObserver(syncRail).observe(sidebar, { attributes: true, attributeFilter: ['class'] });
  }

  const initialize = () => {
    const sidebar = document.querySelector('.app-sidebar');
    const nav = sidebar?.querySelector('.sidebar-nav');
    const desktopPointer = window.matchMedia(
      '(min-width: 992px) and (hover: hover) and (pointer: fine)'
    );

    if (!sidebar || !nav) return;

    setupGroups(sidebar, nav);

    // Only classify the rendered counts. Page refreshes and DOM updates own the values.
    const styleCounts = () => {
      nav.querySelectorAll('.badge').forEach(badge => {
        badge.classList.toggle('is-zero', badge.textContent.trim() === '0');
      });
    };
    styleCounts();
    new MutationObserver(styleCounts).observe(nav, { childList: true, characterData: true, subtree: true });

    const employee = sidebar.querySelector('.sidebar-employee');
    if (employee && window.bootstrap?.Tooltip) {
      const nameTip = new bootstrap.Tooltip(employee, {
        placement: 'top', fallbackPlacements: ['bottom'], container: 'body'
      });
      employee.addEventListener('click', () => {
        employee.focus({ preventScroll: true });
        nameTip.show();
      });
      employee.addEventListener('keydown', event => {
        if (event.key === 'Escape') nameTip.hide();
      });
      new MutationObserver(() => nameTip.hide()).observe(sidebar, { attributes: true, attributeFilter: ['class'] });
    }

    const tooltip = document.createElement('div');
    tooltip.className = 'sidebar-tooltip';
    tooltip.setAttribute('role', 'tooltip');
    document.body.appendChild(tooltip);

    const labelFor = (link) => {
      const label = link.querySelector('span');
      if (!label) return '';

      const labelCopy = label.cloneNode(true);
      labelCopy.querySelectorAll('.badge').forEach((badge) => badge.remove());
      return labelCopy.textContent.replace(/\s+/g, ' ').trim();
    };

    nav.querySelectorAll('a.nav-link').forEach((link) => {
      const label = labelFor(link);
      if (!label) return;

      link.dataset.sidebarTitle = label;
      if (link.classList.contains('active')) link.setAttribute('aria-current', 'page');
      if (!link.hasAttribute('aria-label')) link.setAttribute('aria-label', label);
    });

    const hide = () => tooltip.classList.remove('is-visible');
    const show = (link) => {
      if (
        !desktopPointer.matches ||
        (!sidebar.classList.contains('collapsed') && !link.matches('.sidebar-edit')) ||
        !link.dataset.sidebarTitle
      ) {
        hide();
        return;
      }

      const bounds = link.getBoundingClientRect();
      tooltip.textContent = link.dataset.sidebarTitle;
      tooltip.style.left = `${Math.round(bounds.right + 10)}px`;
      tooltip.style.top = `${Math.round(bounds.top + (bounds.height / 2))}px`;
      tooltip.classList.add('is-visible');
    };

    const edit = sidebar.querySelector('.sidebar-edit');
    if (edit) {
      edit.dataset.sidebarTitle = edit.title;
      edit.removeAttribute('title');
      edit.addEventListener('click', hide);
    }
    const targets = '.sidebar-nav a.nav-link, .sidebar-edit';
    for (const eventName of ['pointerover', 'focusin']) {
      sidebar.addEventListener(eventName, event => {
        const link = event.target.closest(targets);
        if (link) show(link);
      });
    }
    sidebar.addEventListener('pointerout', event => {
      const link = event.target.closest(targets);
      if (link && !link.contains(event.relatedTarget)) hide();
    });
    sidebar.addEventListener('focusout', hide);
    nav.addEventListener('scroll', hide, {passive: true});
    sidebar.querySelector('#sidebarToggle')?.addEventListener('click', hide);
    desktopPointer.addEventListener('change', hide);
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initialize, { once: true });
  } else {
    initialize();
  }
})();
