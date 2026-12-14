<?php
/**
 * Common HTML Header Component
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

$pageTitle = isset($pageTitle) ? htmlspecialchars($pageTitle) . ' | ' . APP_NAME : APP_NAME . ' - ' . APP_TAGLINE;
$currUser = current_user();
if ($currUser) {
    send_no_cache_headers();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $pageTitle ?></title>

  <!-- PWA & Mobile Web App Meta -->
  <link rel="manifest" href="<?= ROOT_PATH ?>/manifest.json">
  <meta name="theme-color" content="#ff6600">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="OrderGo">
  <link rel="icon" type="image/png" href="<?= ROOT_PATH ?>/assets/icons/favicon.png">
  <link rel="apple-touch-icon" href="<?= ROOT_PATH ?>/assets/icons/icon-192.png">
  
  <!-- Google Fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  
  <!-- Core Design System -->
  <link rel="stylesheet" href="<?= ROOT_PATH ?>/assets/css/main.css?v=<?= time() ?>">
  
  <?php if (!empty($extraCss)): ?>
    <?php foreach ((array)$extraCss as $cssFile): 
      $cssPath = __DIR__ . '/../assets/css/' . $cssFile;
      $cv = file_exists($cssPath) ? filemtime($cssPath) : time();
    ?>
      <link rel="stylesheet" href="<?= ROOT_PATH ?>/assets/css/<?= $cssFile ?>?v=<?= $cv ?>">
    <?php endforeach; ?>
  <?php endif; ?>

  <!-- Lucide Icons CDN -->
  <script src="https://unpkg.com/lucide@latest"></script>

  <!-- PWA & Theme Initialization -->
  <script>
    (function() {
      const savedTheme = localStorage.getItem('ordergo_theme') || 'light';
      document.documentElement.setAttribute('data-theme', savedTheme);
    })();

    window.ORDERGO_ROOT_PATH = '<?= ROOT_PATH ?>';
    window.ORDERGO_BASE_URL  = '<?= BASE_URL ?>';
    window.ORDERGO_USER_ID   = <?= $currUser ? (int)$currUser['user_id'] : 'null' ?>;

    function apiUrl(endpoint) {
      const root = window.ORDERGO_ROOT_PATH || '';
      const clean = endpoint.replace(/^\/?api\//, '').replace(/^\//, '');
      return root + '/api/' + clean;
    }

    // Capture PWA beforeinstallprompt event immediately at head
    window.deferredOrderGoPrompt = null;
    window.addEventListener('beforeinstallprompt', (e) => {
      e.preventDefault();
      window.deferredOrderGoPrompt = e;
      window.dispatchEvent(new Event('ordergo:installready'));
    });

    // Register Service Worker
    if ('serviceWorker' in navigator) {
      window.addEventListener('load', () => {
        navigator.serviceWorker.register(window.ORDERGO_ROOT_PATH + '/sw.js', { scope: window.ORDERGO_ROOT_PATH + '/' })
          .catch((err) => console.warn('ServiceWorker registration:', err));
      });
    }
  </script>
  <script src="<?= ROOT_PATH ?>/assets/js/pwa-install.js?v=<?= time() ?>" defer></script>
</head>
<body>
<?php require __DIR__ . '/navbar.php'; ?>
<div id="toast-container"></div>
