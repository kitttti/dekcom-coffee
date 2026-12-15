// Shared utilities across Public Storefront and Back Office
(() => {
  /**
   * Enforce digits-only (0-9) on phone, PromptPay, and numeric inputs.
   */
  window.bindDigitsOnlyInputs = function(root = document) {
    root.querySelectorAll('input[data-digits-only], input[type="tel"], input[type="number"]').forEach((inp) => {
      if (inp.dataset.digitsBound === '1') return;
      inp.dataset.digitsBound = '1';
      inp.setAttribute('inputmode', 'numeric');

      inp.addEventListener('keydown', (e) => {
        if (e.ctrlKey || e.metaKey || e.altKey) return;
        const allowed = [
          'Backspace', 'Delete', 'Tab', 'Escape', 'Enter',
          'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'
        ];
        if (allowed.includes(e.key)) return;
        if (!/^[0-9]$/.test(e.key)) {
          e.preventDefault();
        }
      });

      inp.addEventListener('beforeinput', (e) => {
        if (e.data && /[^0-9]/.test(e.data)) {
          e.preventDefault();
        }
      });

      inp.addEventListener('input', () => {
        const cleaned = inp.value.replace(/\D+/g, '');
        if (inp.value !== cleaned) {
          inp.value = cleaned;
        }
      });

      inp.addEventListener('paste', (e) => {
        e.preventDefault();
        const text = (e.clipboardData || window.clipboardData)?.getData('text') || '';
        const digits = text.replace(/\D+/g, '');
        const maxLen = inp.maxLength > 0 ? inp.maxLength : Infinity;
        try {
          if (inp.type !== 'number' && typeof inp.selectionStart === 'number') {
            const start = inp.selectionStart;
            const end = inp.selectionEnd ?? start;
            inp.value = (inp.value.slice(0, start) + digits + inp.value.slice(end)).slice(0, maxLen);
          } else {
            inp.value = digits.slice(0, maxLen);
          }
        } catch (_) {
          inp.value = digits.slice(0, maxLen);
        }
        inp.dispatchEvent(new Event('input', { bubbles: true }));
      });
    });
  };

  /**
   * Play a short two-tone notification chime via Web Audio API.
   */
  window.playAlertChime = function(freqStart, freqEnd, gainPeak = 0.14, duration = 0.42) {
    try {
      const AudioCtx = window.AudioContext || window.webkitAudioContext;
      if (!AudioCtx) return;
      const ctx = new AudioCtx();
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = 'sine';
      osc.frequency.setValueAtTime(freqStart, ctx.currentTime);
      osc.frequency.setValueAtTime(freqEnd, ctx.currentTime + 0.13);
      gain.gain.setValueAtTime(gainPeak, ctx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + duration);
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start();
      osc.stop(ctx.currentTime + duration + 0.03);
    } catch (_) {}
  };

  document.addEventListener('DOMContentLoaded', () => {
    window.bindDigitsOnlyInputs();

    // Dismiss Page Entry Loader cleanly & fast (respecting reduced motion)
    const pageLoader = document.getElementById('pageLoader');
    if (pageLoader) {
      const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
      const hideLoader = () => {
        if (pageLoader.classList.contains('is-hidden')) return;
        pageLoader.classList.add('is-hidden');
        setTimeout(() => {
          pageLoader.hidden = true;
        }, reducedMotion ? 0 : 300);
      };
      if (reducedMotion) {
        hideLoader();
      } else {
        let readyFired = false;
        const scheduleHide = (delay) => {
          if (readyFired) return;
          readyFired = true;
          setTimeout(hideLoader, delay);
        };
        if (document.readyState === 'complete') {
          scheduleHide(180);
        } else {
          window.addEventListener('load', () => scheduleHide(180), { once: true });
          setTimeout(() => scheduleHide(0), 850);
        }
      }
    }

    // Show slim top route progress bar on internal navigation clicks
    const routeBar = document.getElementById('topRouteProgress');
    if (routeBar) {
      document.addEventListener('click', (e) => {
        const a = e.target.closest?.('a[href]');
        if (!a) return;
        const href = a.getAttribute('href') || '';
        if (
          href === '' ||
          href.startsWith('#') ||
          href.startsWith('javascript:') ||
          a.target === '_blank' ||
          a.hasAttribute('download') ||
          a.hasAttribute('data-nav-cart') ||
          e.ctrlKey || e.metaKey || e.shiftKey || e.altKey
        ) {
          return;
        }
        routeBar.classList.add('is-active');
      });
      window.addEventListener('pageshow', () => routeBar.classList.remove('is-active'));
    }

    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const targetId = btn.getAttribute('data-toggle-password');
        const input = targetId ? document.getElementById(targetId) : null;
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        const icon = btn.querySelector('i');
        if (icon) {
          icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
        }
      });
    });
  });
})();
