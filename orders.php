<?php
/**
 * OrderGo - Student Order History Page
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

require_login();
$user = current_user();
$db = get_db();

$tab = $_GET['tab'] ?? 'active';

if ($tab === 'past') {
    $stmt = $db->prepare("SELECT * FROM odg_orders WHERE user_id = ? AND status IN ('completed', 'cancelled') ORDER BY created_at DESC");
} else {
    $stmt = $db->prepare("SELECT * FROM odg_orders WHERE user_id = ? AND status IN ('pending', 'preparing', 'ready') ORDER BY created_at DESC");
}
$stmt->execute([$user['user_id']]);
$orders = $stmt->fetchAll();

// Attach items to each order
foreach ($orders as &$ord) {
    $iStmt = $db->prepare("
        SELECT oi.*, mi.name, mi.image_url 
        FROM odg_order_items oi 
        JOIN odg_menu_items mi ON oi.item_id = mi.item_id 
        WHERE oi.order_id = ?
    ");
    $iStmt->execute([$ord['order_id']]);
    $ord['items'] = $iStmt->fetchAll();
}
unset($ord);

$pageTitle = 'My Orders';
$extraCss = ['orders.css'];
require __DIR__ . '/includes/header.php';
?>

<div class="page container">
  <div class="page-header" style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 1rem;">
    <div style="flex: 1; min-width: 250px;">
      <h1 class="page-title">My Orders</h1>
      <p class="page-subtitle">Track your active meals and review order history</p>
    </div>
    <a href="<?= ROOT_PATH ?>/menu.php" class="btn btn-primary btn-sm" style="flex-shrink: 0; margin-top: auto;">
      <i data-lucide="plus"></i> Order More Food
    </a>
  </div>

  <!-- Order Tabs -->
  <div class="orders-tabs">
    <a href="?tab=active" class="btn <?= $tab === 'active' ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
      Active Orders
    </a>
    <a href="?tab=past" class="btn <?= $tab === 'past' ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
      Past / Completed
    </a>
  </div>

  <!-- Orders List -->
  <div class="orders-list" id="orders-list-container">
    <?php if (empty($orders)): ?>
      <div class="glass-card empty-state" style="padding: 4rem 2rem;">
        <i data-lucide="inbox" style="width: 56px; height: 56px; margin: 0 auto 1rem; color: var(--text-muted); opacity: 0.4;"></i>
        <h3>No <?= $tab === 'active' ? 'Active' : 'Past' ?> Orders</h3>
        <p style="margin-bottom: 1.5rem;">
          <?= $tab === 'active' ? "You don't have any meals cooking right now." : "You haven't completed any orders yet." ?>
        </p>
        <a href="<?= ROOT_PATH ?>/menu.php" class="btn btn-primary btn-sm">Order Food Now</a>
      </div>
    <?php else: ?>
      <?php foreach ($orders as $order): ?>
        <div class="glass-card order-card" onclick="window.location.href='order-detail.php?id=<?= $order['order_id'] ?>'" style="cursor: pointer; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 1rem;">
          <div class="order-card-info" style="flex: 1; min-width: 200px;">
            <div style="display: flex; align-items: center; gap: 0.75rem; margin-bottom: 4px; flex-wrap: wrap;">
              <span class="order-card-id">#<?= substr($order['order_id'], -6) ?></span>
              <?= render_status_badge($order['status']) ?>
            </div>
            <span class="order-card-meta">
              <?= date('D, M j, Y • g:i A', strtotime($order['created_at'])) ?>
            </span>
            <div style="font-size: 0.9rem; color: var(--text-secondary); margin-top: 0.5rem;">
              <?= implode(', ', array_map(fn($i) => "{$i['quantity']}x {$i['name']}", $order['items'])) ?>
            </div>
          </div>

          <div style="display: flex; flex-direction: column; align-items: flex-end; gap: 0.5rem; flex-shrink: 0;">
            <span class="order-card-price"><?= format_price($order['total_price']) ?></span>
            <span class="btn btn-secondary btn-sm" style="pointer-events: none;">
              <?= $order['status'] === 'completed' ? 'View Details <i data-lucide="check"></i>' : 'Track & QR <i data-lucide="arrow-right"></i>' ?>
            </span>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<script>
(function() {
  const currentTab = <?= json_encode($tab === 'past' ? 'past' : 'active') ?>;
  const container = document.getElementById('orders-list-container');
  if (!container) return;

  let lastSignature = <?= json_encode(implode('|', array_map(
    static fn(array $o): string => "{$o['order_id']}:{$o['status']}:{$o['payment_status']}:{$o['updated_at']}",
    $orders
  ))) ?>;
  let syncInFlight = false;

  function escapeHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function renderOrders(orders) {
    if (!Array.isArray(orders) || orders.length === 0) {
      const emptyTitle = currentTab === 'active' ? 'No Active Orders' : 'No Past Orders';
      const emptyMsg = currentTab === 'active'
        ? "You don't have any meals cooking right now."
        : "You haven't completed any orders yet.";
      container.innerHTML = `
        <div class="glass-card empty-state" style="padding: 4rem 2rem;">
          <i data-lucide="inbox" style="width: 56px; height: 56px; margin: 0 auto 1rem; color: var(--text-muted); opacity: 0.4;"></i>
          <h3>${emptyTitle}</h3>
          <p style="margin-bottom: 1.5rem;">${emptyMsg}</p>
          <a href="<?= ROOT_PATH ?>/menu.php" class="btn btn-primary btn-sm">Order Food Now</a>
        </div>
      `;
    } else {
      container.innerHTML = orders.map(order => {
        const actionLabel = order.status === 'completed'
          ? 'View Details <i data-lucide="check"></i>'
          : 'Track & QR <i data-lucide="arrow-right"></i>';
        return `
          <div class="glass-card order-card" onclick="window.location.href='order-detail.php?id=${encodeURIComponent(order.order_id)}'" style="cursor: pointer; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 1rem;">
            <div class="order-card-info" style="flex: 1; min-width: 200px;">
              <div style="display: flex; align-items: center; gap: 0.75rem; margin-bottom: 4px; flex-wrap: wrap;">
                <span class="order-card-id">#${escapeHtml(order.short_id)}</span>
                ${order.status_badge_html || ''}
              </div>
              <span class="order-card-meta">${escapeHtml(order.created_label)}</span>
              <div style="font-size: 0.9rem; color: var(--text-secondary); margin-top: 0.5rem;">
                ${escapeHtml(order.items_summary)}
              </div>
            </div>
            <div style="display: flex; flex-direction: column; align-items: flex-end; gap: 0.5rem; flex-shrink: 0;">
              <span class="order-card-price">${escapeHtml(order.price_label)}</span>
              <span class="btn btn-secondary btn-sm" style="pointer-events: none;">
                ${actionLabel}
              </span>
            </div>
          </div>
        `;
      }).join('');
    }

    if (window.lucide) {
      window.lucide.createIcons();
    }
  }

  async function syncOrders() {
    if (syncInFlight) return;
    syncInFlight = true;
    try {
      const endpoint = typeof apiUrl === 'function'
        ? apiUrl('orders_api.php?action=list&tab=' + encodeURIComponent(currentTab))
        : '/api/orders_api.php?action=list&tab=' + encodeURIComponent(currentTab);
      const res = await fetch(endpoint, { method: 'GET', cache: 'no-store' });
      if (!res.ok) return;
      const data = await res.json();
      if (!data || !data.success || !Array.isArray(data.orders)) return;

      const sig = data.orders
        .map(o => `${o.order_id}:${o.status}:${o.payment_status}:${o.updated_at}`)
        .join('|');
      if (sig !== lastSignature) {
        lastSignature = sig;
        renderOrders(data.orders);
      }
    } catch (e) {
      // Ignore transient network failures
    } finally {
      syncInFlight = false;
    }
  }

  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') syncOrders();
  });
  window.addEventListener('focus', syncOrders);
  window.addEventListener('pageshow', (e) => {
    if (e.persisted) syncOrders();
  });
  setInterval(() => {
    if (document.visibilityState === 'visible') syncOrders();
  }, 4000);
})();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
