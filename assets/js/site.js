(() => {
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

  // Mobile sidebar drawer toggle
  const sidebarToggle = document.getElementById('sidebarToggle');
  const sidebarBackdrop = document.getElementById('sidebarBackdrop');
  const closeSidebar = () => document.body.classList.remove('sidebar-open');
  sidebarToggle?.addEventListener('click', () => document.body.classList.toggle('sidebar-open'));
  sidebarBackdrop?.addEventListener('click', closeSidebar);
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape') closeSidebar();
  });

  // Password visibility toggles (Login / Register)
  document.querySelectorAll('[data-toggle-password]').forEach(btn => {
    btn.addEventListener('click', () => {
      const targetId = btn.getAttribute('data-toggle-password');
      const input = targetId ? document.getElementById(targetId) : null;
      if (!input) return;
      const isHidden = input.type === 'password';
      input.type = isHidden ? 'text' : 'password';
      btn.setAttribute('aria-pressed', String(isHidden));
      btn.querySelector('[data-eye-open]')?.classList.toggle('d-none', isHidden);
      btn.querySelector('[data-eye-closed]')?.classList.toggle('d-none', !isHidden);
    });
  });

  // Inline password reset help toggle
  document.getElementById('forgotHelpBtn')?.addEventListener('click', () => {
    document.getElementById('forgotHelpNote')?.classList.toggle('d-none');
  });

  if (!reduceMotion) {
    const revealTargets = document.querySelectorAll([
      '.home-hero-card', '.quick-dock', '.feature-callout', '.page-heading',
      '.shelf-scene', '.item-card', '.stat-card', '.panel', '.auth-card',
      '.auth-panel-card', '.filter-panel', '.detail-image', '.detail-facts',
      '.empty-state', '.notice-row', '.report-row', '.table-responsive', 'tbody tr'
    ].join(','));

    revealTargets.forEach((element, index) => {
      element.dataset.reveal = 'true';
      element.style.setProperty('--reveal-delay', `${Math.min((index % 6) * 45, 225)}ms`);
    });

    document.body.classList.add('motion-ready');
    if ('IntersectionObserver' in window) {
      const observer = new IntersectionObserver(entries => {
        entries.forEach(entry => {
          if (entry.isIntersecting) {
            entry.target.classList.add('is-visible');
            observer.unobserve(entry.target);
          }
        });
      }, { threshold: 0.06, rootMargin: '0px 0px -20px 0px' });
      revealTargets.forEach(element => observer.observe(element));
    } else {
      revealTargets.forEach(element => element.classList.add('is-visible'));
    }

    const navigationDelay = 340;
    const pendingForms = new WeakSet();
    const beginExit = style => {
      document.body.dataset.transition = style;
      document.body.classList.add('page-leaving');
    };

    document.addEventListener('click', event => {
      const anchor = event.target instanceof Element ? event.target.closest('a[href]') : null;
      if (!anchor || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      if (anchor.target && anchor.target !== '_self' || anchor.hasAttribute('download')) return;

      const destination = new URL(anchor.href, window.location.href);
      if (destination.origin !== window.location.origin || (destination.hash && destination.pathname === window.location.pathname && destination.search === window.location.search)) return;
      if (destination.href === window.location.href) return;

      event.preventDefault();
      closeSidebar();
      const style = anchor.closest('.app-sidebar,.app-topbar') ? 'navigation' : 'default';
      beginExit(style);
      window.setTimeout(() => window.location.assign(destination.href), navigationDelay);
    });

    document.addEventListener('submit', event => {
      const form = event.target;
      if (!(form instanceof HTMLFormElement) || event.defaultPrevented || pendingForms.has(form)) return;

      event.preventDefault();
      pendingForms.add(form);
      const submitter = event.submitter;
      if (submitter?.name && submitter.value) {
        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = submitter.name;
        hidden.value = submitter.value;
        form.append(hidden);
      }
      beginExit('form');
      window.setTimeout(() => HTMLFormElement.prototype.submit.call(form), navigationDelay);
    });
  }

  // Interactive Shelf Carousel on Home Page
  const scene = document.querySelector('.shelf-scene');
  if (!scene) return;

  let items = [];
  try { items = JSON.parse(scene.dataset.items || '[]'); } catch (_) { return; }

  const feature = document.getElementById('shelfFeature');
  const photo = document.getElementById('shelfPhoto');
  const category = document.getElementById('shelfCategory');
  const name = document.getElementById('shelfName');
  const meta = document.getElementById('shelfMeta');
  const count = document.getElementById('shelfCount');
  const link = document.getElementById('shelfLink');
  let active = 0;
  let paintTimer;

  const showItem = (index, direction = 1, animate = true) => {
    if (!items.length) return;
    active = (index + items.length) % items.length;
    const item = items[active];
    if (animate) {
      feature.dataset.direction = direction > 0 ? 'next' : 'previous';
      feature.classList.add('is-changing');
    }
    window.clearTimeout(paintTimer);
    paintTimer = window.setTimeout(() => {
      category.textContent = item.category || 'Shared nearby';
      name.textContent = item.name || 'A useful find';
      meta.textContent = `${item.code} · Shared by ${item.owner} · ${item.location}`;
      count.textContent = `${active + 1} of ${items.length}`;
      link.href = `index.php?page=item&id=${encodeURIComponent(item.id)}`;
      const safeImage = /^uploads\/[\w.-]+$/.test(item.image || '') ? item.image : '';
      photo.style.backgroundImage = safeImage ? `url("${safeImage}")` : '';
      photo.classList.toggle('has-image', Boolean(safeImage));
      const initials = (item.category || 'SHARE').trim().split(/\s+/).map(word => word[0]).join('').slice(0, 2).toUpperCase();
      photo.querySelector('span').textContent = initials || 'SH';
      feature.classList.remove('is-changing');
    }, animate ? 220 : 0);
  };

  showItem(0, 1, false);
  document.getElementById('shelfNext')?.addEventListener('click', () => showItem(active + 1, 1));
  document.getElementById('shelfPrev')?.addEventListener('click', () => showItem(active - 1, -1));

  if (reduceMotion || !finePointer) return;
  scene.addEventListener('pointermove', event => {
    const bounds = scene.getBoundingClientRect();
    const x = (event.clientX - bounds.left) / bounds.width - 0.5;
    const y = (event.clientY - bounds.top) / bounds.height - 0.5;
    feature.style.setProperty('--tilt-x', `${-y * 4}deg`);
    feature.style.setProperty('--tilt-y', `${x * 5}deg`);
  });
  scene.addEventListener('pointerleave', () => {
    feature.style.setProperty('--tilt-x', '0deg');
    feature.style.setProperty('--tilt-y', '0deg');
  });
})();
