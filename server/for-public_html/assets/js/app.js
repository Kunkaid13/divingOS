/**
 * Small fetch() wrapper reused by every module's AJAX calls against
 * /api/v1. Same-origin requests already carry the session cookie, so this
 * mainly standardises JSON handling/error surfacing; a bearer token (for
 * non-browser/future Android-style testing) can be set via
 * DivingOS.setToken().
 */
window.DivingOS = (function () {
  const TOKEN_KEY = 'divingos_token';

  function setToken(token) {
    if (token) {
      localStorage.setItem(TOKEN_KEY, token);
    } else {
      localStorage.removeItem(TOKEN_KEY);
    }
  }

  async function api(path, options = {}) {
    const token = localStorage.getItem(TOKEN_KEY);
    const headers = Object.assign(
      { 'Content-Type': 'application/json', Accept: 'application/json' },
      options.headers || {}
    );
    if (token) {
      headers.Authorization = `Bearer ${token}`;
    }

    const response = await fetch(path, {
      credentials: 'same-origin',
      ...options,
      headers,
    });

    const contentType = response.headers.get('content-type') || '';
    const data = contentType.includes('application/json') ? await response.json() : await response.text();

    if (!response.ok) {
      const message = (data && data.error) || `Request failed (${response.status})`;
      throw new Error(message);
    }

    return data;
  }

  return { api, setToken };
})();

/**
 * Grouped nav dropdowns (Dive / Plan / Explore / Gear / Journal / Progress /
 * Account) — click to toggle, one open at a time, closes on outside click
 * or Escape (Escape also returns focus to the trigger that was open).
 */
(function () {
  const groups = document.querySelectorAll('.nav-group');

  function closeAll(except) {
    groups.forEach(function (group) {
      if (group === except) {
        return;
      }
      group.querySelector('.nav-dropdown').classList.remove('show');
      group.querySelector('.nav-group-trigger').setAttribute('aria-expanded', 'false');
    });
  }

  groups.forEach(function (group) {
    const trigger = group.querySelector('.nav-group-trigger');
    const dropdown = group.querySelector('.nav-dropdown');

    trigger.addEventListener('click', function (event) {
      event.stopPropagation();
      const willOpen = !dropdown.classList.contains('show');
      closeAll(group);
      dropdown.classList.toggle('show', willOpen);
      trigger.setAttribute('aria-expanded', String(willOpen));
    });
  });

  document.addEventListener('click', function (event) {
    if (!event.target.closest('.nav-group')) {
      closeAll();
    }
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      const openGroup = document.querySelector('.nav-group .nav-dropdown.show');
      closeAll();
      if (openGroup) {
        openGroup.closest('.nav-group').querySelector('.nav-group-trigger').focus();
      }
    }
  });
})();

/**
 * Mobile nav toggle (hamburger) — shows/hides the grouped nav as a
 * full-width stacked panel below ~860px (see base.css), where the
 * 7-group horizontal nav no longer fits. Above that width this is inert;
 * .nav-toggle is display:none and .nav-links is always visible.
 */
(function () {
  const toggle = document.getElementById('navToggle');
  const links = document.getElementById('navLinks');
  if (!toggle || !links) {
    return;
  }

  function close() {
    links.classList.remove('mobile-open');
    toggle.setAttribute('aria-expanded', 'false');
  }

  toggle.addEventListener('click', function (event) {
    event.stopPropagation();
    const willOpen = !links.classList.contains('mobile-open');
    links.classList.toggle('mobile-open', willOpen);
    toggle.setAttribute('aria-expanded', String(willOpen));
  });

  document.addEventListener('click', function (event) {
    if (!event.target.closest('#navLinks') && !event.target.closest('#navToggle')) {
      close();
    }
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      close();
    }
  });
})();
