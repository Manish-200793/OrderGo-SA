<?php
/**
 * Global Utility & Formatting Helpers
 */

require_once __DIR__ . '/../config/config.php';

function sanitize(string $input): string {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

function format_price($price): string {
    $val = floatval($price);
    return '₹' . number_format($val, (floor($val) == $val ? 0 : 2));
}

function generate_order_id(): string {
    return 'ORD-' . strtoupper(dechex(time())) . strtoupper(bin2hex(random_bytes(2)));
}

function generate_txn_id(): string {
    return 'TXN-' . strtoupper(dechex(time())) . strtoupper(bin2hex(random_bytes(2)));
}

function send_no_cache_headers(): void {
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
    }
}

function json_response($data, int $statusCode = 200): void {
    http_response_code($statusCode);
    send_no_cache_headers();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

function ensure_cart_table(PDO $db): void {
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $db->exec("
        CREATE TABLE IF NOT EXISTS odg_cart_items (
          id INT AUTO_INCREMENT PRIMARY KEY,
          user_id INT NOT NULL,
          item_id INT NOT NULL,
          quantity INT NOT NULL DEFAULT 1,
          updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY uniq_odg_cart_user_item (user_id, item_id),
          FOREIGN KEY (user_id) REFERENCES odg_users(user_id) ON DELETE CASCADE,
          FOREIGN KEY (item_id) REFERENCES odg_menu_items(item_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $ensured = true;
}

function clear_user_cart(PDO $db, int $userId): void {
    ensure_cart_table($db);
    $stmt = $db->prepare("DELETE FROM odg_cart_items WHERE user_id = ?");
    $stmt->execute([$userId]);
}

function get_image_url(?string $path): string {
    if (empty($path)) {
        return ROOT_PATH . '/assets/images/placeholder.jpg';
    }
    // If it starts with http, return as is
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        return $path;
    }
    // If it starts with /images/, map to /assets/images/
    if (str_starts_with($path, '/images/')) {
        return ROOT_PATH . '/assets' . $path;
    }
    // If it already starts with assets/ or uploads/
    if (str_starts_with($path, 'assets/') || str_starts_with($path, 'uploads/')) {
        return ROOT_PATH . '/' . $path;
    }
    if (str_starts_with($path, '/')) {
        return ROOT_PATH . $path;
    }
    return ROOT_PATH . '/' . $path;
}

function render_status_badge(string $status): string {
    $badges = [
        'pending'   => ['class' => 'badge-pending',   'label' => 'Pending',   'icon' => 'clock'],
        'preparing' => ['class' => 'badge-preparing', 'label' => 'Preparing', 'icon' => 'cooking-pot'],
        'ready'     => ['class' => 'badge-ready',     'label' => 'Ready',     'icon' => 'check-circle-2'],
        'completed' => ['class' => 'badge-completed', 'label' => 'Completed', 'icon' => 'package-check'],
        'cancelled' => ['class' => 'badge-cancelled', 'label' => 'Cancelled', 'icon' => 'x-circle'],
    ];

    $info = $badges[strtolower($status)] ?? ['class' => 'badge-default', 'label' => ucfirst($status), 'icon' => 'help-circle'];
    return "<span class=\"badge {$info['class']}\"><i data-lucide=\"{$info['icon']}\"></i> {$info['label']}</span>";
}
