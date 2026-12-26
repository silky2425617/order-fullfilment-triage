<?php
session_start();

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function getOrderAvailability($order, $inventory)
{
    $lines = array();
    $ready = true;

    foreach ($order['items'] as $sku => $quantity) {
        $available = isset($inventory[$sku]['stock']) ? $inventory[$sku]['stock'] : 0;
        $lineReady = $quantity <= $available;

        if (!$lineReady) {
            $ready = false;
        }

        $lines[] = array(
            'sku' => $sku,
            'name' => isset($inventory[$sku]['name']) ? $inventory[$sku]['name'] : 'Unknown item',
            'quantity' => $quantity,
            'available' => $available,
            'ready' => $lineReady
        );
    }

    return array('ready' => $ready, 'lines' => $lines);
}

function redirectWithFlash($type, $message, $status, $search)
{
    $_SESSION['flash'] = array('type' => $type, 'message' => $message);
    $query = array('status' => $status);

    if ($search !== '') {
        $query['search'] = $search;
    }

    header('Location: index.php?' . http_build_query($query));
    exit;
}

if (!isset($_SESSION['inventory'], $_SESSION['orders'])) {
    $_SESSION['inventory'] = array(
        'LAMP-032' => array('name' => 'Arc desk lamp', 'stock' => 3),
        'MUG-204' => array('name' => 'Stoneware mug', 'stock' => 18),
        'NOTE-441' => array('name' => 'Everyday notebook set', 'stock' => 12),
        'TOTE-118' => array('name' => 'Canvas market tote', 'stock' => 4)
    );
    $_SESSION['orders'] = array(
        'ORD-10482' => array(
            'customer' => 'Aman Roy', 'email' => 'aman.roy@example.com', 'date' => '2026-12-26',
            'items' => array('LAMP-032' => 1, 'NOTE-441' => 2), 'total' => 126.00, 'status' => 'pending'
        ),
        'ORD-10481' => array(
            'customer' => 'Preet', 'email' => 'preet@example.com', 'date' => '2026-12-26',
            'items' => array('TOTE-118' => 3, 'MUG-204' => 1), 'total' => 84.50, 'status' => 'pending'
        ),
        'ORD-10480' => array(
            'customer' => 'Lvanaya', 'email' => 'lavanaya@example.com', 'date' => '2026-12-25',
            'items' => array('TOTE-118' => 2, 'NOTE-441' => 4), 'total' => 112.00, 'status' => 'pending'
        ),
        'ORD-10479' => array(
            'customer' => 'Deep', 'email' => 'deep@example.com', 'date' => '2026-12-25',
            'items' => array('LAMP-032' => 4, 'NOTE-441' => 1), 'total' => 172.00, 'status' => 'pending'
        ),
        'ORD-10478' => array(
            'customer' => 'Candy', 'email' => 'candy@example.com', 'date' => '2026-12-24',
            'items' => array('MUG-204' => 5, 'NOTE-441' => 2), 'total' => 98.00, 'status' => 'pending'
        ),
        'ORD-10477' => array(
            'customer' => 'Natali Craig', 'email' => 'natali.craig@example.com', 'date' => '2026-12-24',
            'items' => array('TOTE-118' => 1, 'LAMP-032' => 1), 'total' => 91.00, 'status' => 'pending'
        )
    );
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$allowedStatuses = array('all', 'ready', 'attention', 'dispatched');
$statusFilter = isset($_GET['status']) && in_array($_GET['status'], $allowedStatuses, true)
    ? $_GET['status']
    : 'all';
$search = isset($_GET['search']) ? trim((string) $_GET['search']) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postStatus = isset($_POST['status']) && in_array($_POST['status'], $allowedStatuses, true)
        ? $_POST['status']
        : 'all';
    $postSearch = isset($_POST['search']) ? trim((string) $_POST['search']) : '';
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        redirectWithFlash('error', 'Your session could not be verified. Please try again.', $postStatus, $postSearch);
    }

    $action = isset($_POST['action']) ? $_POST['action'] : '';
    $selectedOrders = array();

    if ($action === 'dispatch_one' && isset($_POST['order_id']) && is_string($_POST['order_id'])) {
        $selectedOrders[] = $_POST['order_id'];
    } elseif ($action === 'dispatch_selected' && isset($_POST['order_ids']) && is_array($_POST['order_ids'])) {
        foreach ($_POST['order_ids'] as $orderId) {
            if (is_string($orderId)) {
                $selectedOrders[] = $orderId;
            }
        }
    } else {
        redirectWithFlash('error', 'Choose an order to dispatch.', $postStatus, $postSearch);
    }

    $selectedOrders = array_values(array_unique($selectedOrders));
    if (count($selectedOrders) === 0) {
        redirectWithFlash('error', 'Select at least one order to dispatch.', $postStatus, $postSearch);
    }

    $inventory = $_SESSION['inventory'];
    $orders = $_SESSION['orders'];
    $requiredStock = array();

    foreach ($selectedOrders as $orderId) {
        if (!isset($orders[$orderId]) || $orders[$orderId]['status'] !== 'pending') {
            redirectWithFlash('error', 'One or more selected orders are no longer awaiting dispatch.', $postStatus, $postSearch);
        }

        $availability = getOrderAvailability($orders[$orderId], $inventory);
        if (!$availability['ready']) {
            redirectWithFlash('error', $orderId . ' has a stock conflict and cannot be dispatched.', $postStatus, $postSearch);
        }

        foreach ($orders[$orderId]['items'] as $sku => $quantity) {
            if (!isset($requiredStock[$sku])) {
                $requiredStock[$sku] = 0;
            }
            $requiredStock[$sku] += $quantity;
        }
    }

    foreach ($requiredStock as $sku => $quantity) {
        $available = isset($inventory[$sku]['stock']) ? $inventory[$sku]['stock'] : 0;
        if ($quantity > $available) {
            $itemName = isset($inventory[$sku]['name']) ? $inventory[$sku]['name'] : $sku;
            redirectWithFlash(
                'error',
                'Bulk dispatch needs ' . $quantity . ' ' . $itemName . ', but only ' . $available . ' are available. No orders were dispatched.',
                $postStatus,
                $postSearch
            );
        }
    }

    foreach ($selectedOrders as $orderId) {
        foreach ($orders[$orderId]['items'] as $sku => $quantity) {
            $inventory[$sku]['stock'] -= $quantity;
        }
        $orders[$orderId]['status'] = 'dispatched';
        $orders[$orderId]['dispatched_at'] = date('Y-m-d H:i:s');
    }

    $_SESSION['inventory'] = $inventory;
    $_SESSION['orders'] = $orders;
    $count = count($selectedOrders);
    $message = $count === 1
        ? $selectedOrders[0] . ' dispatched successfully.'
        : $count . ' orders dispatched successfully.';
    redirectWithFlash('success', $message, $postStatus, $postSearch);
}

$inventory = $_SESSION['inventory'];
$orders = $_SESSION['orders'];
$flash = isset($_SESSION['flash']) ? $_SESSION['flash'] : null;
unset($_SESSION['flash']);
$summary = array('all' => 0, 'ready' => 0, 'attention' => 0, 'dispatched' => 0);
$visibleOrders = array();
$searchNeedle = strtolower($search);

foreach ($orders as $orderId => $order) {
    $availability = getOrderAvailability($order, $inventory);
    $summary['all']++;

    if ($order['status'] === 'dispatched') {
        $summary['dispatched']++;
    } elseif ($availability['ready']) {
        $summary['ready']++;
    } else {
        $summary['attention']++;
    }

    $searchable = strtolower($orderId . ' ' . $order['customer'] . ' ' . $order['email']);
    foreach ($availability['lines'] as $line) {
        $searchable .= ' ' . strtolower($line['sku'] . ' ' . $line['name']);
    }

    if ($searchNeedle !== '' && strpos($searchable, $searchNeedle) === false) {
        continue;
    }

    if ($statusFilter === 'dispatched' && $order['status'] !== 'dispatched') {
        continue;
    }
    if ($statusFilter === 'ready' && ($order['status'] !== 'pending' || !$availability['ready'])) {
        continue;
    }
    if ($statusFilter === 'attention' && ($order['status'] !== 'pending' || $availability['ready'])) {
        continue;
    }

    $visibleOrders[] = array(
        'id' => $orderId,
        'order' => $order,
        'availability' => $availability
    );
}

$totalOrders = count($orders);
$pendingOrders = $summary['ready'] + $summary['attention'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fulfillment desk |star</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <a class="brand" href="index.php" aria-label="star home">
            <span class="brand-mark">N</span>
            <span>star<span class="brand-subtitle">OPERATIONS</span></span>
        </a>
        <div class="workspace-label">WORKSPACE</div>
        <nav class="side-nav" aria-label="Main navigation">
            <a class="nav-link" href="index.php"><span class="nav-icon">⌂</span>Overview</a>
            <a class="nav-link active" href="index.php?status=all"><span class="nav-icon">▤</span>Orders <span class="nav-count"><?php echo e($pendingOrders); ?></span></a>
            <a class="nav-link" href="#inventory-stock"><span class="nav-icon">▦</span>Inventory</a>
            <a class="nav-link" href="#fulfillment-summary"><span class="nav-icon">◷</span>Fulfillment</a>
        </nav>
        <div class="sidebar-bottom">
            <div class="help-card">
                <div class="help-icon">?</div>
                <strong>Need a hand?</strong>
                <p>Check stock and dispatch orders from one place.</p>
            </div>
            <div class="user-profile">
                <div class="avatar">SA</div>
                <div><strong>Silky Angural</strong><span>Dispatch manager</span></div>
                <span class="more-icon">···</span>
            </div>
        </div>
    </aside>

    <main class="main-content">
        <header class="topbar">
            <div class="breadcrumbs"><span>Operations</span><span class="crumb-separator">/</span><strong>Orders</strong></div>
            <div class="topbar-right"><span class="live-indicator"></span>Warehouse sync active <span class="topbar-divider"></span><span class="date-label"><?php echo e(date('D, M j')); ?></span><div class="avatar avatar-small">JD</div></div>
        </header>

        <div class="page-content">
            <section class="page-heading">
                <div>
                    <div class="eyebrow">FULFILLMENT WORKSPACE</div>
                    <h1>Order triage</h1>
                    <p class="page-description">Review stock, resolve conflicts, and get orders moving.</p>
                </div>
                <div class="heading-note"><span class="sync-icon">↻</span> Inventory updated just now</div>
            </section>

            <?php if ($flash !== null): ?>
                <div class="flash-message flash-<?php echo e($flash['type']); ?>" role="status">
                    <span class="flash-symbol"><?php echo $flash['type'] === 'success' ? '✓' : '!'; ?></span>
                    <?php echo e($flash['message']); ?>
                </div>
            <?php endif; ?>

            <section class="summary-grid" id="fulfillment-summary" aria-label="Order summary">
                <article class="summary-card">
                    <div class="summary-top"><span class="summary-label">Open orders</span><span class="summary-icon icon-violet">▤</span></div>
                    <div class="summary-value"><?php echo e($pendingOrders); ?></div>
                    <div class="summary-foot"><span class="trend-dot dot-violet"></span>Awaiting fulfillment</div>
                </article>
                <article class="summary-card">
                    <div class="summary-top"><span class="summary-label">Ready to dispatch</span><span class="summary-icon icon-green">✓</span></div>
                    <div class="summary-value"><?php echo e($summary['ready']); ?></div>
                    <div class="summary-foot"><span class="trend-dot dot-green"></span>All items in stock</div>
                </article>
                <article class="summary-card">
                    <div class="summary-top"><span class="summary-label">Stock conflicts</span><span class="summary-icon icon-amber">!</span></div>
                    <div class="summary-value"><?php echo e($summary['attention']); ?></div>
                    <div class="summary-foot"><span class="trend-dot dot-amber"></span>Needs your attention</div>
                </article>
                <article class="summary-card">
                    <div class="summary-top"><span class="summary-label">Dispatched orders</span><span class="summary-icon icon-blue">↗</span></div>
                    <div class="summary-value"><?php echo e($summary['dispatched']); ?></div>
                    <div class="summary-foot"><span class="trend-dot dot-blue"></span>Of <?php echo e($totalOrders); ?> total orders</div>
                </article>
            </section>

            <section class="orders-panel" id="orders">
                <div class="panel-heading">
                    <div>
                        <h2>Incoming orders <span class="total-pill"><?php echo e($summary['all']); ?></span></h2>
                        <p>Check item availability before dispatching.</p>
                    </div>
                    <div class="panel-meta"><span class="live-indicator"></span>Stock checked live</div>
                </div>
                <div class="toolbar">
                    <nav class="filter-tabs" aria-label="Filter orders">
                        <?php
                        $tabs = array(
                            'all' => array('label' => 'All orders', 'count' => $summary['all']),
                            'ready' => array('label' => 'Ready', 'count' => $summary['ready']),
                            'attention' => array('label' => 'Needs attention', 'count' => $summary['attention']),
                            'dispatched' => array('label' => 'Dispatched', 'count' => $summary['dispatched'])
                        );
                        foreach ($tabs as $key => $tab):
                        ?>
                            <a class="filter-tab<?php echo $statusFilter === $key ? ' selected' : ''; ?>" href="index.php?<?php echo e(http_build_query(array_filter(array('status' => $key, 'search' => $search), 'strlen'))); ?>">
                                <?php echo e($tab['label']); ?><span class="tab-count"><?php echo e($tab['count']); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                    <form class="search-form" method="get" action="index.php">
                        <input type="hidden" name="status" value="<?php echo e($statusFilter); ?>">
                        <label class="search-box"><span class="search-icon">⌕</span><input type="search" name="search" value="<?php echo e($search); ?>" placeholder="Search orders..." aria-label="Search orders"><kbd>/</kbd></label>
                        <button class="filter-button" type="submit" aria-label="Apply search">⌕</button>
                    </form>
                </div>

                <form id="bulk-form" method="post" action="index.php">
                    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="action" value="dispatch_selected">
                    <input type="hidden" name="status" value="<?php echo e($statusFilter); ?>">
                    <input type="hidden" name="search" value="<?php echo e($search); ?>">
                </form>
                <div class="bulk-bar">
                    <label class="select-all"><input type="checkbox" id="select-all" aria-label="Select all ready orders"><span>Select all ready orders</span></label>
                    <div class="bulk-actions"><span id="selection-count">0 selected</span><button class="button button-primary button-small" type="submit" form="bulk-form" id="bulk-dispatch" disabled><span>↗</span> Dispatch selected</button></div>
                </div>

                <div class="table-wrap">
                    <table class="orders-table">
                        <thead>
                        <tr>
                            <th class="check-column"><span class="sr-only">Select</span></th>
                            <th>ORDER</th>
                            <th>CUSTOMER</th>
                            <th>ITEMS &amp; STOCK</th>
                            <th>TOTAL</th>
                            <th>STATUS</th>
                            <th><span class="sr-only">Actions</span></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($visibleOrders as $entry):
                            $orderId = $entry['id'];
                            $order = $entry['order'];
                            $availability = $entry['availability'];
                            $isDispatched = $order['status'] === 'dispatched';
                            $isReady = !$isDispatched && $availability['ready'];
                            $singleFormId = 'dispatch-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $orderId);
                        ?>
                            <tr class="<?php echo !$isDispatched && !$availability['ready'] ? 'row-conflict' : ''; ?>">
                                <td class="check-column">
                                    <?php if ($isReady): ?>
                                        <input class="order-checkbox" type="checkbox" name="order_ids[]" value="<?php echo e($orderId); ?>" form="bulk-form" aria-label="Select <?php echo e($orderId); ?>">
                                    <?php else: ?>
                                        <span class="empty-check" aria-hidden="true"></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a class="order-id" href="#<?php echo e($singleFormId); ?>"><?php echo e($orderId); ?></a>
                                    <span class="order-date"><?php echo e(date('M j, Y', strtotime($order['date']))); ?></span>
                                </td>
                                <td><span class="customer-name"><?php echo e($order['customer']); ?></span><span class="customer-email"><?php echo e($order['email']); ?></span></td>
                                <td>
                                    <div class="item-list">
                                        <?php foreach ($availability['lines'] as $line): ?>
                                            <div class="item-line">
                                                <span class="item-name"><?php echo e($line['name']); ?><span class="item-sku"><?php echo e($line['sku']); ?></span></span>
                                                <span class="stock-indicator <?php echo $isDispatched ? 'stock-sent' : ($line['ready'] ? 'stock-ok' : 'stock-low'); ?>">
                                                    <?php if ($isDispatched): ?>
                                                        <span class="stock-dot"></span>Sent × <?php echo e($line['quantity']); ?>
                                                    <?php elseif ($line['ready']): ?>
                                                        <span class="stock-dot"></span><?php echo e($line['quantity']); ?> / <?php echo e($line['available']); ?>
                                                    <?php else: ?>
                                                        <span class="stock-dot"></span>Need <?php echo e($line['quantity']); ?> · have <?php echo e($line['available']); ?>
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                                <td class="order-total">$<?php echo e(number_format($order['total'], 2)); ?></td>
                                <td>
                                    <?php if ($isDispatched): ?>
                                        <span class="status-badge status-dispatched"><span class="status-dot"></span>Dispatched</span>
                                    <?php elseif ($availability['ready']): ?>
                                        <span class="status-badge status-ready"><span class="status-dot"></span>Ready</span>
                                    <?php else: ?>
                                        <span class="status-badge status-conflict"><span class="status-dot"></span>Stock conflict</span>
                                    <?php endif; ?>
                                </td>
                                <td class="action-cell">
                                    <?php if ($isReady): ?>
                                        <form id="<?php echo e($singleFormId); ?>" method="post" action="index.php">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="action" value="dispatch_one">
                                            <input type="hidden" name="order_id" value="<?php echo e($orderId); ?>">
                                            <input type="hidden" name="status" value="<?php echo e($statusFilter); ?>">
                                            <input type="hidden" name="search" value="<?php echo e($search); ?>">
                                            <button class="button button-outline" type="submit">Dispatch <span>↗</span></button>
                                        </form>
                                    <?php elseif (!$isDispatched): ?>
                                        <span class="blocked-label">Resolve stock</span>
                                    <?php else: ?>
                                        <span class="dispatched-check">✓</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (count($visibleOrders) === 0): ?>
                            <tr><td class="empty-state" colspan="7"><span class="empty-state-icon">⌕</span><strong>No orders found</strong><span>Try a different search or filter to see orders.</span><a href="index.php">Clear filters</a></td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="table-footer"><span>Showing <strong><?php echo e(count($visibleOrders)); ?></strong> of <strong><?php echo e($summary['all']); ?></strong> orders</span><span class="demo-note">Demo workspace · changes are saved for this session</span></div>
            </section>

            <section class="inventory-section" id="inventory-stock">
                <div class="inventory-heading"><div><div class="eyebrow">WAREHOUSE SNAPSHOT</div><h2>Available stock</h2></div><span class="inventory-caption"><span class="live-indicator"></span>Current on-hand units</span></div>
                <div class="inventory-grid">
                    <?php foreach ($inventory as $sku => $product): ?>
                        <article class="inventory-card">
                            <div class="product-mark"><?php echo e(substr($product['name'], 0, 1)); ?></div>
                            <div class="product-info"><strong><?php echo e($product['name']); ?></strong><span><?php echo e($sku); ?></span></div>
                            <div class="product-stock<?php echo $product['stock'] < 5 ? ' low-stock' : ''; ?>"><strong><?php echo e($product['stock']); ?></strong><span>available</span></div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
            <footer class="page-footer">star Operations <span>·</span> Order fulfillment workspace</footer>
        </div>
    </main>
</div>
<script src="script.js"></script>
</body>
</html>
