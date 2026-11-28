/* Futsal Hub - accessible blur-in scroll reveal */
(function () {
  'use strict';

  const selector = '[data-reveal]';
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  let observer = null;

  function delayInMs(value) {
    const match = /^(\d+(?:\.\d+)?)(ms|s)$/.exec((value || '0ms').trim());
    if (!match) return 0;
    return Number(match[1]) * (match[2] === 's' ? 1000 : 1);
  }

  function reveal(element, animate) {
    if (!animate) {
      element.classList.add('is-visible');
      return;
    }

    const delay = element.getAttribute('data-delay') || '0ms';
    const delayMs = delayInMs(delay);
    if (/^\d+(?:\.\d+)?(?:ms|s)$/.test(delay.trim())) {
      element.style.setProperty('--reveal-delay', delay);
    }
    element.classList.add('is-animating', 'is-visible');
    window.setTimeout(function () {
      element.classList.remove('is-animating');
    }, delayMs + 750);
  }

  function observe(root) {
    const elements = [];
    if (root.matches && root.matches(selector)) elements.push(root);
    if (root.querySelectorAll) elements.push.apply(elements, root.querySelectorAll(selector));

    if (reducedMotion.matches || !observer) {
      elements.forEach(function (element) { reveal(element, false); });
      return;
    }
    elements.forEach(function (element) {
      if (!element.classList.contains('is-visible')) observer.observe(element);
    });
  }

  if ('IntersectionObserver' in window && !reducedMotion.matches) {
    observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        observer.unobserve(entry.target);
        reveal(entry.target, true);
      });
    }, { threshold: 0.15 });
  }

  document.documentElement.classList.add('has-reveal');
  window.FutsalReveal = { observe: observe };
  observe(document);

  if (reducedMotion.addEventListener) {
    reducedMotion.addEventListener('change', function (event) {
      if (event.matches) observe(document);
    });
  } else if (reducedMotion.addListener) {
    reducedMotion.addListener(function (event) {
      if (event.matches) observe(document);
    });
  }
})();
