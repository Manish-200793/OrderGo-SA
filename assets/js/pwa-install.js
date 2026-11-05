/**
 * OrderGo Direct PWA Install Handler
 * Immediately triggers native OS install prompt without intermediate tutorials.
 */
(function() {
  const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

  function updateInstallButtons() {
    const buttons = document.querySelectorAll('.ordergo-install-btn');
    if (isStandalone) {
      buttons.forEach(b => b.style.display = 'none');
      return;
    }

    if (window.deferredOrderGoPrompt) {
      buttons.forEach(b => b.style.display = 'inline-flex');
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
          document.querySelectorAll('.ordergo-install-btn').forEach(b => b.style.display = 'none');
        }
      } catch (err) {
        console.warn('Install prompt error:', err);
      }
      window.deferredOrderGoPrompt = null;
    } else {
      // On desktop Chrome/Edge if already available or installed
      console.log('Install prompt not currently deferred or already installed.');
    }
  };

  // Listen for early captured prompt
  window.addEventListener('ordergo:installready', updateInstallButtons);

  // App successfully installed
  window.addEventListener('appinstalled', () => {
    document.querySelectorAll('.ordergo-install-btn').forEach(b => b.style.display = 'none');
    window.deferredOrderGoPrompt = null;
  });

  // Initial check on DOMContentLoaded
  document.addEventListener('DOMContentLoaded', () => {
    updateInstallButtons();
    // Re-check after Lucide renders icons
    if (window.lucide) {
      window.lucide.createIcons();
    }
  });
})();
