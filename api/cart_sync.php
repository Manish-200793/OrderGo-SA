<?php
/**
 * OrderGo - Cross-Device Cart Synchronization API
 * Persists authenticated user trays in MySQL (odg_cart_items).
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

send_no_cache_headers();
require_login();

$user = current_user();
$userId = (int)$user['user_id'];
$db = get_db();
ensure_cart_table($db);

function fetch_user_cart(PDO $db, int $userId): array {
    $stmt = $db->prepare("
        SELECT c.item_id, c.quantity, mi.name, mi.price, mi.image_url, mi.stock, mi.is_available
        FROM odg_cart_items c
        INNER JOIN odg_menu_items mi ON c.item_id = mi.item_id
        WHERE c.user_id = ?
        ORDER BY c.id ASC
    ");
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll();

    return array_map(static function (array $row): array {
        return [
            'item_id'      => (int)$row['item_id'],
            'name'         => $row['name'],
            'price'        => floatval($row['price']),
            'image_url'    => $row['image_url'],
            'quantity'     => (int)$row['quantity'],
            'stock'        => (int)$row['stock'],
            'is_available' => (int)$row['is_available'],
        ];
    }, $rows);
}

function upsert_cart_items(PDO $db, int $userId, array $entries, bool $increment = true): void {
    $checkStmt = $db->prepare("SELECT item_id FROM odg_menu_items WHERE item_id = ?");
    $sql = $increment
        ? "INSERT INTO odg_cart_items (user_id, item_id, quantity) VALUES (?, ?, ?)
           ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)"
        : "INSERT INTO odg_cart_items (user_id, item_id, quantity) VALUES (?, ?, ?)
           ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)";
    $upsertStmt = $db->prepare($sql);

    foreach ($entries as $entry) {
        $itemId = (int)($entry['item_id'] ?? 0);
        $qty = max(1, (int)($entry['quantity'] ?? 1));
        if ($itemId <= 0) {
            continue;
        }
        $checkStmt->execute([$itemId]);
        if ($checkStmt->fetch()) {
            $upsertStmt->execute([$userId, $itemId, $qty]);
        }
    }
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    json_response([
        'success' => true,
        'items'   => fetch_user_cart($db, $userId),
    ]);
}

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $action = $_GET['action'] ?? ($input['action'] ?? '');

    try {
        switch ($action) {
            case 'add':
                $itemId = (int)($input['item_id'] ?? 0);
                $qty = max(1, (int)($input['quantity'] ?? 1));
                upsert_cart_items($db, $userId, [['item_id' => $itemId, 'quantity' => $qty]], true);
                break;

            case 'add_items':
            case 'merge':
                $entries = is_array($input['items'] ?? null) ? $input['items'] : [];
                if (!empty($entries)) {
                    $db->beginTransaction();
                    upsert_cart_items($db, $userId, $entries, true);
                    $db->commit();
                }
                break;

            case 'update':
                $itemId = (int)($input['item_id'] ?? 0);
                $qty = (int)($input['quantity'] ?? 0);
                if ($itemId > 0) {
                    if ($qty <= 0) {
                        $stmt = $db->prepare("DELETE FROM odg_cart_items WHERE user_id = ? AND item_id = ?");
                        $stmt->execute([$userId, $itemId]);
                    } else {
                        upsert_cart_items($db, $userId, [['item_id' => $itemId, 'quantity' => $qty]], false);
                    }
                }
                break;

            case 'remove':
                $itemId = (int)($input['item_id'] ?? 0);
                if ($itemId > 0) {
                    $stmt = $db->prepare("DELETE FROM odg_cart_items WHERE user_id = ? AND item_id = ?");
                    $stmt->execute([$userId, $itemId]);
                }
                break;

            case 'clear':
                clear_user_cart($db, $userId);
                break;

            default:
                json_response(['success' => false, 'error' => 'Unsupported cart action'], 400);
        }

        json_response([
            'success' => true,
            'items'   => fetch_user_cart($db, $userId),
        ]);
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        json_response(['success' => false, 'error' => 'Failed to update cart: ' . $e->getMessage()], 500);
    }
}

json_response(['success' => false, 'error' => 'Method not allowed'], 405);
