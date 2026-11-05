/**
 * OrderGo Direct PWA Install Handler
 * Immediately triggers native OS install prompt without intermediate tutorials.
 */
(function() {
  const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

  function updateInstallButtons() {
    const buttons = document.querySelectorAll('.ordergo-install-btn');
    if (isStandalone) {
      buttons.forEach(b => {
        b.style.setProperty('display', 'none', 'important');
      });
    } else {
      buttons.forEach(b => {
        b.style.display = 'inline-flex';
      });
    }
  }

  // Handle click on any install button
  window.triggerOrderGoInstall = async function() {
    if (window.deferredOrderGoPrompt) {
      // Trigger native OS / browser prompt immediately
      window.deferredOrderGoPrompt.prompt();
      try {
        const choice = await window.deferredOrderGoPrompt.userChoice;
        if (choice.outcome === 'accepted') {
          document.querySelectorAll('.ordergo-install-btn').forEach(b => {
            b.style.setProperty('display', 'none', 'important');
          });
        }
      } catch (err) {
        console.warn('Install prompt error:', err);
      }
      window.deferredOrderGoPrompt = null;
    } else {
      if (typeof showToast === 'function') {
        showToast('To install on desktop, click the Install icon (📥) on the right of your browser address bar!', 'info');
      } else {
        alert('To install on desktop, click the Install icon (📥) on the right of your browser address bar!');
      }
    }
  };

  // Listen for early captured prompt
  window.addEventListener('ordergo:installready', updateInstallButtons);

  // App successfully installed
  window.addEventListener('appinstalled', () => {
    document.querySelectorAll('.ordergo-install-btn').forEach(b => {
      b.style.setProperty('display', 'none', 'important');
    });
    window.deferredOrderGoPrompt = null;
  });

  // Initial check on DOMContentLoaded
  document.addEventListener('DOMContentLoaded', () => {
    updateInstallButtons();
    if (window.lucide) {
      window.lucide.createIcons();
    }
  });
})();
