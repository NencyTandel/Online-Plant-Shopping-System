
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../database.php';

/* ADMIN LOGIN CHECK */
if (
    !isset($_SESSION['login_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../login.php");
    exit();
}

/* ADMIN EMAIL */
$login_id = (int)$_SESSION['login_id'];
$admin_name = "Administrator";

$stmt = mysqli_prepare(
    $conn,
    "SELECT email FROM login
     WHERE login_id = ?
     AND role = 'admin'
     LIMIT 1"
);

if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $login_id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    if ($result && mysqli_num_rows($result) > 0) {
        $row = mysqli_fetch_assoc($result);
        if (!empty($row['email'])) {
            $admin_name = $row['email'];
        }
    }

    mysqli_stmt_close($stmt);
}

/* CHECK TABLE EXISTS */
function tableExists($conn, $table)
{
    $table = mysqli_real_escape_string($conn, $table);
    $result = mysqli_query($conn, "SHOW TABLES LIKE '$table'");

    return $result && mysqli_num_rows($result) > 0;
}

/* SAFE COUNT FUNCTION */
function getCount($conn, $sql)
{
    $result = mysqli_query($conn, $sql);

    if (!$result) {
        return 0;
    }

    $row = mysqli_fetch_assoc($result);
    return (int)($row['total'] ?? 0);
}

/* SAFE SUM FUNCTION */
function getSum($conn, $sql)
{
    $result = mysqli_query($conn, $sql);

    if (!$result) {
        return 0;
    }

    $row = mysqli_fetch_assoc($result);
    return (float)($row['total'] ?? 0);
}

/* COUNTS */
$total_customers = tableExists($conn, 'customer')
    ? getCount($conn, "SELECT COUNT(*) AS total FROM customer")
    : 0;

$total_suppliers = tableExists($conn, 'supplier')
    ? getCount($conn, "SELECT COUNT(*) AS total FROM supplier")
    : 0;

$total_categories = tableExists($conn, 'plant_categories')
    ? getCount($conn, "SELECT COUNT(*) AS total FROM plant_categories")
    : 0;

$total_plants = tableExists($conn, 'plant')
    ? getCount($conn, "SELECT COUNT(*) AS total FROM plant")
    : 0;

/* PLANT APPROVALS */
$pending_plants = 0;

if (tableExists($conn, 'plant')) {
    $pending_plants = getCount(
        $conn,
        "SELECT COUNT(*) AS total
         FROM plant
         WHERE status = 'Pending'"
    );
}

/* ORDERS */
$total_orders = 0;
$pending_orders = 0;
$confirmed_orders = 0;
$processing_orders = 0;
$shipped_orders = 0;
$delivered_orders = 0;

if (tableExists($conn, 'order_mast')) {

    $total_orders = getCount(
        $conn,
        "SELECT COUNT(*) AS total FROM order_mast"
    );

    $pending_orders = getCount(
        $conn,
        "SELECT COUNT(*) AS total FROM order_mast
         WHERE order_status = 'Pending'"
    );

    $confirmed_orders = getCount(
        $conn,
        "SELECT COUNT(*) AS total FROM order_mast
         WHERE order_status = 'Confirmed'"
    );

    $processing_orders = getCount(
        $conn,
        "SELECT COUNT(*) AS total FROM order_mast
         WHERE order_status = 'Processing'"
    );

    $shipped_orders = getCount(
        $conn,
        "SELECT COUNT(*) AS total FROM order_mast
         WHERE order_status = 'Shipped'"
    );

    $delivered_orders = getCount(
        $conn,
        "SELECT COUNT(*) AS total FROM order_mast
         WHERE order_status = 'Delivered'"
    );
}

/* FINANCIAL DETAILS */
$total_revenue = 0;
$total_billing = 0;
$total_commission = 0;
$pending_supplier_payment = 0;

if (tableExists($conn, 'bill')) {

    /* All bills */
    $total_billing = getSum(
        $conn,
        "SELECT COALESCE(SUM(total_amount), 0) AS total
         FROM bill"
    );

    /* Paid bills only */
    $total_revenue = getSum(
        $conn,
        "SELECT COALESCE(SUM(total_amount), 0) AS total
         FROM bill
         WHERE payment_status = 'Paid'"
    );

    /*
       Commission and supplier payment columns
       are not present in the current bill table.
       Therefore, these values remain zero.
    */
}

/* RECENT ORDERS */
$recent_orders = false;

if (tableExists($conn, 'order_mast')) {
    $recent_orders = mysqli_query(
        $conn,
        "SELECT order_id, customer_id, order_date,
                total_amount, order_status
         FROM order_mast
         ORDER BY order_id DESC
         LIMIT 8"
    );
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>UPVAN - Admin Dashboard</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f1f8f3;
    color: #333;
}

.header {
    background: #2e7d32;
    color: white;
    padding: 18px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.logo {
    font-size: 25px;
    font-weight: bold;
}

.header-right {
    display: flex;
    align-items: center;
    gap: 18px;
}

.logout {
    background: white;
    color: #2e7d32;
    padding: 8px 15px;
    border-radius: 6px;
    text-decoration: none;
    font-weight: bold;
}

.nav {
    background: #1b5e20;
    padding: 13px 6%;
    display: flex;
    flex-wrap: wrap;
    gap: 25px;
}

.nav a {
    color: white;
    text-decoration: none;
    font-size: 14px;
}

.nav a:hover {
    color: #c8e6c9;
}

.container {
    max-width: 1250px;
    margin: 35px auto;
    padding: 0 20px;
}

.page-top {
    margin-bottom: 25px;
}

.page-top h1 {
    margin: 0 0 8px;
    color: #2e7d32;
}

.page-top p {
    margin: 0;
    color: #777;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,.07);
    border-left: 5px solid #2e7d32;
}

.stat-card.blue { border-left-color: #1565c0; }
.stat-card.orange { border-left-color: #ef6c00; }
.stat-card.purple { border-left-color: #6a1b9a; }
.stat-card.teal { border-left-color: #00838f; }

.stat-card h3 {
    margin: 0 0 10px;
    color: #777;
    font-size: 14px;
}

.stat-number {
    font-size: 30px;
    font-weight: bold;
    color: #2e7d32;
}

.blue .stat-number { color: #1565c0; }
.orange .stat-number { color: #ef6c00; }
.purple .stat-number { color: #6a1b9a; }
.teal .stat-number { color: #00838f; }

.finance-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.finance-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,.07);
}

.finance-card h3 {
    margin: 0 0 10px;
    color: #777;
    font-size: 14px;
}

.finance-amount {
    font-size: 25px;
    font-weight: bold;
    color: #2e7d32;
}

.finance-card.commission .finance-amount { color: #1565c0; }
.finance-card.pending .finance-amount { color: #ef6c00; }

.status-summary {
    background: white;
    padding: 20px;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,.07);
    margin-bottom: 25px;
}

.status-summary h2 {
    margin: 0 0 18px;
    color: #2e7d32;
}

.status-items {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 12px;
}

.status-item {
    background: #f7f9f7;
    padding: 15px;
    text-align: center;
    border-radius: 8px;
}

.status-item strong {
    display: block;
    font-size: 23px;
    color: #2e7d32;
    margin-bottom: 5px;
}

.status-item span {
    color: #777;
    font-size: 12px;
}

.dashboard-grid {
    display: grid;
    grid-template-columns: 1.4fr 1fr;
    gap: 22px;
}

.panel {
    background: white;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,.07);
    overflow: hidden;
}

.panel-header {
    padding: 18px 20px;
    border-bottom: 1px solid #eee;
    display: flex;
    justify-content: space-between;
}

.panel-header h2 {
    margin: 0;
    color: #2e7d32;
    font-size: 19px;
}

.panel-header a {
    color: #2e7d32;
    text-decoration: none;
    font-weight: bold;
    font-size: 13px;
}

.table-wrapper {
    overflow-x: auto;
}

.order-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 600px;
}

.order-table th {
    background: #f5f9f5;
    padding: 12px;
    text-align: left;
    font-size: 13px;
}

.order-table td {
    padding: 13px 12px;
    border-bottom: 1px solid #eee;
    font-size: 13px;
}

.order-id {
    color: #2e7d32;
    font-weight: bold;
}

.status {
    padding: 5px 9px;
    border-radius: 15px;
    font-size: 11px;
    font-weight: bold;
}

.status-pending { background: #fff3e0; color: #e65100; }
.status-confirmed { background: #e3f2fd; color: #1565c0; }
.status-processing { background: #ede7f6; color: #6a1b9a; }
.status-shipped { background: #e0f7fa; color: #00838f; }
.status-delivered { background: #e8f5e9; color: #2e7d32; }

.quick-actions {
    padding: 20px;
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
}

.action {
    padding: 16px;
    border-radius: 9px;
    background: #f5f9f5;
    text-decoration: none;
    color: #333;
    border: 1px solid #e0e0e0;
}

.action:hover {
    background: #e8f5e9;
}

.action-icon {
    font-size: 25px;
    margin-bottom: 7px;
}

.action-title {
    font-weight: bold;
    color: #2e7d32;
    font-size: 14px;
}

.action-text {
    color: #777;
    font-size: 11px;
    margin-top: 4px;
}

@media(max-width:1000px) {
    .stats-grid { grid-template-columns: repeat(2,1fr); }
    .dashboard-grid { grid-template-columns: 1fr; }
    .status-items { grid-template-columns: repeat(3,1fr); }
}

@media(max-width:650px) {
    .header {
        flex-direction: column;
        gap: 12px;
    }

    .stats-grid,
    .finance-grid {
        grid-template-columns: 1fr;
    }

    .status-items { grid-template-columns: repeat(2,1fr); }
    .quick-actions { grid-template-columns: 1fr; }
}
</style>
</head>

<body>

<header class="header">
    <div class="logo">🌿 UPVAN</div>

    <div class="header-right">
        <span>👤 <?php echo htmlspecialchars($admin_name); ?></span>
        <a href="../logout.php" class="logout">Logout</a>
    </div>
</header>

<nav class="nav">
    <a href="dashboard.php">Dashboard</a>
    <a href="customers.php">Customers</a>
    <a href="suppliers.php">Suppliers</a>
    <a href="categories.php">Categories</a>
    <a href="plants.php">Plants</a>
    <a href="offers.php">Offers</a>
    <a href="orders.php">Orders</a>
    <a href="bills.php">Bills</a>
    <a href="reviews.php">Reviews</a>
</nav>

<div class="container">

    <div class="page-top">
        <h1>👋 Admin Dashboard</h1>
        <p>Manage and monitor the UPVAN plant marketplace.</p>
    </div>

    <!-- STATISTICS -->
    <div class="stats-grid">

        <div class="stat-card">
            <h3>Total Customers</h3>
            <div class="stat-number"><?php echo number_format($total_customers); ?></div>
        </div>

        <div class="stat-card blue">
            <h3>Total Suppliers</h3>
            <div class="stat-number"><?php echo number_format($total_suppliers); ?></div>
        </div>

        <div class="stat-card orange">
            <h3>Total Plants</h3>
            <div class="stat-number"><?php echo number_format($total_plants); ?></div>
        </div>

        <div class="stat-card purple">
            <h3>Total Categories</h3>
            <div class="stat-number"><?php echo number_format($total_categories); ?></div>
        </div>

        <div class="stat-card teal">
            <h3>Total Orders</h3>
            <div class="stat-number"><?php echo number_format($total_orders); ?></div>
        </div>

        <div class="stat-card orange">
            <h3>Pending Orders</h3>
            <div class="stat-number"><?php echo number_format($pending_orders); ?></div>
        </div>

        <div class="stat-card">
            <h3>Delivered Orders</h3>
            <div class="stat-number"><?php echo number_format($delivered_orders); ?></div>
        </div>

        <div class="stat-card blue">
            <h3>Total Revenue</h3>
            <div class="stat-number">₹<?php echo number_format($total_revenue, 2); ?></div>
        </div>

        <div class="stat-card orange">
            <h3>Pending Plant Approvals</h3>
            <div class="stat-number"><?php echo number_format($pending_plants); ?></div>
        </div>

    </div>

    <!-- FINANCE -->
    <div class="finance-grid">

        <div class="finance-card">
            <h3>💰 Total Billing</h3>
            <div class="finance-amount">
                ₹<?php echo number_format($total_billing, 2); ?>
            </div>
        </div>

        <div class="finance-card commission">
            <h3>📈 Admin Commission</h3>
            <div class="finance-amount">
                ₹<?php echo number_format($total_commission, 2); ?>
            </div>
        </div>

        <div class="finance-card pending">
            <h3>⏳ Pending Supplier Payments</h3>
            <div class="finance-amount">
                ₹<?php echo number_format($pending_supplier_payment, 2); ?>
            </div>
        </div>

    </div>

    <!-- ORDER STATUS -->
    <div class="status-summary">
        <h2>📦 Order Status</h2>

        <div class="status-items">

            <div class="status-item">
                <strong><?php echo $pending_orders; ?></strong>
                <span>Pending</span>
            </div>

            <div class="status-item">
                <strong><?php echo $confirmed_orders; ?></strong>
                <span>Confirmed</span>
            </div>

            <div class="status-item">
                <strong><?php echo $processing_orders; ?></strong>
                <span>Processing</span>
            </div>

            <div class="status-item">
                <strong><?php echo $shipped_orders; ?></strong>
                <span>Shipped</span>
            </div>

            <div class="status-item">
                <strong><?php echo $delivered_orders; ?></strong>
                <span>Delivered</span>
            </div>

        </div>
    </div>

    <!-- RECENT ORDERS + QUICK ACTIONS -->
    <div class="dashboard-grid">

        <div class="panel">

            <div class="panel-header">
                <h2>🛒 Recent Orders</h2>
                <a href="orders.php">View All</a>
            </div>

            <div class="table-wrapper">

                <?php if (
                    $recent_orders &&
                    mysqli_num_rows($recent_orders) > 0
                ): ?>

                    <table class="order-table">
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Customer</th>
                                <th>Date</th>
                                <th>Amount</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php while ($order = mysqli_fetch_assoc($recent_orders)): ?>

                            <?php
                            $status_class = strtolower(
                                str_replace(
                                    ' ',
                                    '-',
                                    $order['order_status'] ?? ''
                                )
                            );
                            ?>

                            <tr>
                                <td>
                                    <span class="order-id">
                                        #<?php echo (int)$order['order_id']; ?>
                                    </span>
                                </td>

                                <td>
                                    #<?php echo (int)$order['customer_id']; ?>
                                </td>

                                <td>
                                    <?php
                                    if (!empty($order['order_date'])) {
                                        echo htmlspecialchars(
                                            date(
                                                'd M Y',
                                                strtotime($order['order_date'])
                                            )
                                        );
                                    } else {
                                        echo '-';
                                    }
                                    ?>
                                </td>

                                <td>
                                    ₹<?php echo number_format(
                                        (float)($order['total_amount'] ?? 0),
                                        2
                                    ); ?>
                                </td>

                                <td>
                                    <span class="status status-<?php echo htmlspecialchars($status_class); ?>">
                                        <?php echo htmlspecialchars($order['order_status'] ?? '-'); ?>
                                    </span>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                        </tbody>
                    </table>

                <?php else: ?>

                    <div style="padding:40px;text-align:center;color:#777;">
                        No orders available.
                    </div>

                <?php endif; ?>

            </div>
        </div>

        <div class="panel">

            <div class="panel-header">
                <h2>⚡ Quick Actions</h2>
            </div>

            <div class="quick-actions">

                <a href="customers.php" class="action">
                    <div class="action-icon">👥</div>
                    <div class="action-title">Customers</div>
                    <div class="action-text">Manage customer accounts</div>
                </a>

                <a href="suppliers.php" class="action">
                    <div class="action-icon">🚚</div>
                    <div class="action-title">Suppliers</div>
                    <div class="action-text">Manage suppliers</div>
                </a>

                <a href="categories.php" class="action">
                    <div class="action-icon">🌱</div>
                    <div class="action-title">Categories</div>
                    <div class="action-text">Manage plant categories</div>
                </a>

                <a href="plants.php" class="action">
                    <div class="action-icon">🪴</div>
                    <div class="action-title">Plants</div>
                    <div class="action-text">Manage plants</div>
                </a>

                <a href="offers.php" class="action">
                    <div class="action-icon">🏷️</div>
                    <div class="action-title">Offers</div>
                    <div class="action-text">Manage offers</div>
                </a>

                <a href="orders.php" class="action">
                    <div class="action-icon">📦</div>
                    <div class="action-title">Orders</div>
                    <div class="action-text">Manage orders</div>
                </a>

                <a href="bills.php" class="action">
                    <div class="action-icon">🧾</div>
                    <div class="action-title">Bills</div>
                    <div class="action-text">Manage billing</div>
                </a>

                <a href="reviews.php" class="action">
                    <div class="action-icon">⭐</div>
                    <div class="action-title">Reviews</div>
                    <div class="action-text">Manage reviews</div>
                </a>

            </div>
        </div>

    </div>

</div>

</body>
</html>
