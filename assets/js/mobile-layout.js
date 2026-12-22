document.addEventListener('DOMContentLoaded', () => {
  const sidebar = document.querySelector('.app-sidebar');
  const sidebarToggle = document.getElementById('sidebarToggle');
  if (!sidebar) return;

  // Keep just the profile body scrollable when the keyboard shrinks the visual viewport.
  const profile = document.getElementById('editProfileModal');
  const viewport = window.visualViewport;
  if (profile && viewport) {
    const fitProfile = () => {
      profile.style.setProperty('--profile-height', viewport.height + 'px');
      profile.style.setProperty('--profile-top', viewport.offsetTop + 'px');
    };
    profile.addEventListener('show.bs.modal', () => {
      fitProfile();
      viewport.addEventListener('resize', fitProfile);
      viewport.addEventListener('scroll', fitProfile);
    });
    profile.addEventListener('hidden.bs.modal', () => {
      viewport.removeEventListener('resize', fitProfile);
      viewport.removeEventListener('scroll', fitProfile);
    });
  }

  // Native selects can clip long labels. Expose the full selection only when needed.
  const recommender = profile?.querySelector('#profile-recommender');
  const detail = profile?.querySelector('#profile-recommender-detail');
  if (recommender && detail) {
    const measure = document.createElement('canvas').getContext('2d');
    const fitSelection = () => {
      if (!recommender.clientWidth) return;
      const label = recommender.selectedOptions[0]?.text || '';
      const style = getComputedStyle(recommender);
      measure.font = style.font;
      const space = recommender.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
      detail.hidden = !recommender.value || measure.measureText(label).width <= space;
      detail.textContent = detail.hidden ? '' : label;
    };
    profile.addEventListener('shown.bs.modal', fitSelection);
    recommender.addEventListener('change', fitSelection);
    if (window.ResizeObserver) new ResizeObserver(fitSelection).observe(recommender);
  }

  const mobileMedia = window.matchMedia('(max-width: 991.98px)');
  const menuButton = document.createElement('button');
  menuButton.type = 'button';
  menuButton.className = 'mobile-menu-toggle';
  menuButton.setAttribute('aria-label', 'Open navigation menu');
  menuButton.setAttribute('aria-expanded', 'false');
  menuButton.innerHTML = '<i class="fa-solid fa-bars" aria-hidden="true"></i>';

  const backdrop = document.createElement('div');
  backdrop.className = 'mobile-sidebar-backdrop';
  backdrop.setAttribute('aria-hidden', 'true');
  const menuSlot = document.querySelector('.gas-slip-create .gas-slip-menu-slot');
  (menuSlot || document.body).append(menuButton);
  document.body.append(backdrop);

  const setOpen = (open) => {
    if (!mobileMedia.matches) return;
    sidebar.classList.toggle('mobile-open', open);
    backdrop.classList.toggle('is-visible', open);
    document.body.classList.toggle('mobile-nav-open', open);
    menuButton.setAttribute('aria-expanded', String(open));
    menuButton.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
  };

  menuButton.addEventListener('click', () => setOpen(!sidebar.classList.contains('mobile-open')));
  backdrop.addEventListener('click', () => setOpen(false));

  if (sidebarToggle) {
    sidebarToggle.addEventListener('click', (event) => {
      if (!mobileMedia.matches) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      setOpen(!sidebar.classList.contains('mobile-open'));
    }, true);
  }

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') setOpen(false);
  });

  const handleViewportChange = (event) => {
    if (!event.matches) {
      sidebar.classList.remove('mobile-open');
      backdrop.classList.remove('is-visible');
      document.body.classList.remove('mobile-nav-open');
    }
  };

  if (mobileMedia.addEventListener) {
    mobileMedia.addEventListener('change', handleViewportChange);
  } else {
    mobileMedia.addListener(handleViewportChange);
  }
});
