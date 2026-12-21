
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../database.php';

/* CHECK ADMIN LOGIN */
if (
    !isset($_SESSION['login_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../login.php");
    exit();
}

/* SEARCH */
$search = trim($_GET['search'] ?? '');

/* STATUS FILTER */
$status_filter = trim($_GET['status'] ?? '');

$allowed_statuses = [
    'Pending',
    'Confirmed',
    'Processing',
    'Shipped',
    'Delivered',
    'Cancelled'
];

if (
    $status_filter !== '' &&
    !in_array($status_filter, $allowed_statuses, true)
) {
    $status_filter = '';
}

/* GET ORDERS - CORRECT TABLE: order_mast */
$sql = "
    SELECT
        om.order_id,
        om.customer_id,
        om.order_date,
        om.total_amount,
        om.shipping_address,
        om.order_status,
        c.name AS customer_name,
        c.email AS customer_email
    FROM order_mast om
    LEFT JOIN customer c
        ON om.customer_id = c.customer_id
    WHERE 1 = 1
";

$types = "";
$params = [];

if ($search !== '') {
    $sql .= "
        AND (
            CAST(om.order_id AS CHAR) LIKE ?
            OR CAST(om.customer_id AS CHAR) LIKE ?
            OR om.shipping_address LIKE ?
            OR c.name LIKE ?
            OR c.email LIKE ?
        )
    ";

    $search_value = '%' . $search . '%';

    $types .= "sssss";

    for ($i = 0; $i < 5; $i++) {
        $params[] = $search_value;
    }
}

if ($status_filter !== '') {
    $sql .= " AND om.order_status = ? ";
    $types .= "s";
    $params[] = $status_filter;
}

$sql .= " ORDER BY om.order_id DESC";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die("Database error: " . mysqli_error($conn));
}

if (!empty($params)) {
    $bind_values = [$types];

    foreach ($params as $key => $value) {
        $bind_values[] = &$params[$key];
    }

    call_user_func_array(
        [$stmt, 'bind_param'],
        $bind_values
    );
}

if (!mysqli_stmt_execute($stmt)) {
    die("Database error: " . mysqli_stmt_error($stmt));
}

$result = mysqli_stmt_get_result($stmt);

/* ORDER SUMMARY - CORRECT TABLE: order_mast */
$summary_sql = "
    SELECT
        COUNT(*) AS total_orders,
        SUM(CASE WHEN order_status = 'Pending' THEN 1 ELSE 0 END) AS pending_orders,
        SUM(CASE WHEN order_status = 'Confirmed' THEN 1 ELSE 0 END) AS confirmed_orders,
        SUM(CASE WHEN order_status = 'Processing' THEN 1 ELSE 0 END) AS processing_orders,
        SUM(CASE WHEN order_status = 'Shipped' THEN 1 ELSE 0 END) AS shipped_orders,
        SUM(CASE WHEN order_status = 'Delivered' THEN 1 ELSE 0 END) AS delivered_orders,
        SUM(CASE WHEN order_status = 'Cancelled' THEN 1 ELSE 0 END) AS cancelled_orders
    FROM order_mast
";

$summary_result = mysqli_query($conn, $summary_sql);

$summary = $summary_result
    ? mysqli_fetch_assoc($summary_result)
    : [
        'total_orders' => 0,
        'pending_orders' => 0,
        'confirmed_orders' => 0,
        'processing_orders' => 0,
        'shipped_orders' => 0,
        'delivered_orders' => 0,
        'cancelled_orders' => 0
    ];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>UPVAN - Manage Orders</title>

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

.header-right a {
    color: white;
    text-decoration: none;
}

.logout {
    background: white;
    color: #2e7d32 !important;
    padding: 8px 15px;
    border-radius: 6px;
    font-weight: bold;
}

.nav {
    background: #1b5e20;
    padding: 13px 6%;
}

.nav a {
    color: white;
    text-decoration: none;
    margin-right: 25px;
    font-size: 14px;
}

.nav a:hover {
    color: #c8e6c9;
}

.container {
    max-width: 1300px;
    margin: 35px auto;
    padding: 0 20px;
}

.page-top {
    margin-bottom: 25px;
}

.page-top h1 {
    margin: 0;
    color: #2e7d32;
}

.page-top p {
    color: #777;
}

.summary {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.summary-card {
    background: white;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.07);
}

.summary-card h3 {
    margin: 0 0 8px;
    font-size: 14px;
    color: #777;
}

.summary-number {
    font-size: 27px;
    font-weight: bold;
    color: #2e7d32;
}

.filter-box {
    background: white;
    padding: 18px;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.07);
    margin-bottom: 25px;
}

.filter-form {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.search-input {
    flex: 1;
    min-width: 250px;
    padding: 11px;
    border: 1px solid #ccc;
    border-radius: 7px;
    font-size: 14px;
}

.filter-form select {
    padding: 11px;
    border: 1px solid #ccc;
    border-radius: 7px;
    background: white;
    font-size: 14px;
}

.search-btn {
    background: #2e7d32;
    color: white;
    border: none;
    padding: 11px 20px;
    border-radius: 7px;
    cursor: pointer;
    font-weight: bold;
}

.search-btn:hover {
    background: #1b5e20;
}

.clear-btn {
    padding: 11px 18px;
    background: #eeeeee;
    color: #333;
    text-decoration: none;
    border-radius: 7px;
}

.table-box {
    background: white;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
    overflow-x: auto;
}

.order-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1150px;
}

.order-table th {
    background: #2e7d32;
    color: white;
    padding: 14px;
    text-align: left;
}

.order-table td {
    padding: 14px;
    border-bottom: 1px solid #eee;
    vertical-align: top;
}

.order-table tr:hover {
    background: #f9fff9;
}

.order-id {
    font-weight: bold;
    color: #2e7d32;
}

.customer-name {
    font-weight: bold;
}

.customer-email {
    color: #777;
    font-size: 13px;
    margin-top: 4px;
}

.status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 15px;
    font-size: 12px;
    font-weight: bold;
}

.status-pending {
    background: #fff8e1;
    color: #e65100;
}

.status-confirmed {
    background: #e3f2fd;
    color: #1565c0;
}

.status-processing {
    background: #ede7f6;
    color: #4527a0;
}

.status-shipped {
    background: #e0f7fa;
    color: #00838f;
}

.status-delivered {
    background: #e8f5e9;
    color: #2e7d32;
}

.status-cancelled {
    background: #ffebee;
    color: #c62828;
}

.amount {
    font-weight: bold;
    color: #2e7d32;
}

.view-btn {
    display: inline-block;
    background: #1565c0;
    color: white;
    padding: 8px 13px;
    border-radius: 6px;
    text-decoration: none;
    font-size: 13px;
    font-weight: bold;
}

.view-btn:hover {
    background: #0d47a1;
}

.empty {
    text-align: center;
    padding: 60px 20px;
    color: #777;
}

.empty-icon {
    font-size: 55px;
}

@media(max-width: 900px) {
    .summary {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 600px) {
    .header {
        flex-direction: column;
        gap: 12px;
        text-align: center;
    }

    .summary {
        grid-template-columns: 1fr;
    }

    .filter-form {
        flex-direction: column;
    }

    .search-input {
        width: 100%;
    }

    .search-btn,
    .clear-btn {
        text-align: center;
    }

    .nav a {
        display: inline-block;
        margin-bottom: 8px;
    }
}
</style>
</head>

<body>

<header class="header">
    <div class="logo">🌿 UPVAN</div>

    <div class="header-right">
        <span>Admin</span>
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
</nav>

<div class="container">

    <div class="page-top">
        <h1>🛒 Manage Orders</h1>
        <p>View and monitor all customer orders.</p>
    </div>

    <div class="summary">

        <div class="summary-card">
            <h3>Total Orders</h3>
            <div class="summary-number">
                <?php echo (int)($summary['total_orders'] ?? 0); ?>
            </div>
        </div>

        <div class="summary-card">
            <h3>Pending</h3>
            <div class="summary-number" style="color:#e65100;">
                <?php echo (int)($summary['pending_orders'] ?? 0); ?>
            </div>
        </div>

        <div class="summary-card">
            <h3>Processing</h3>
            <div class="summary-number" style="color:#4527a0;">
                <?php echo (int)($summary['processing_orders'] ?? 0); ?>
            </div>
        </div>

        <div class="summary-card">
            <h3>Delivered</h3>
            <div class="summary-number" style="color:#2e7d32;">
                <?php echo (int)($summary['delivered_orders'] ?? 0); ?>
            </div>
        </div>

    </div>

    <div class="filter-box">
        <form method="GET" class="filter-form">

            <input
                type="text"
                name="search"
                class="search-input"
                placeholder="Search Order ID, Customer, Email or Address..."
                value="<?php echo htmlspecialchars($search); ?>"
            >

            <select name="status">
                <option value="">All Statuses</option>

                <?php foreach ($allowed_statuses as $status_option): ?>
                    <option
                        value="<?php echo htmlspecialchars($status_option); ?>"
                        <?php echo $status_filter === $status_option ? 'selected' : ''; ?>
                    >
                        <?php echo htmlspecialchars($status_option); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="search-btn">Search</button>

            <?php if ($search !== '' || $status_filter !== ''): ?>
                <a href="orders.php" class="clear-btn">Clear</a>
            <?php endif; ?>

        </form>
    </div>

    <div class="table-box">

        <?php if ($result && mysqli_num_rows($result) > 0): ?>

            <table class="order-table">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Customer</th>
                        <th>Order Date</th>
                        <th>Shipping Address</th>
                        <th>Total Amount</th>
                        <th>Status</th>
                        <th>Details</th>
                    </tr>
                </thead>

                <tbody>

                <?php while ($order = mysqli_fetch_assoc($result)): ?>

                    <tr>
                        <td>
                            <span class="order-id">
                                #<?php echo (int)$order['order_id']; ?>
                            </span>
                        </td>

                        <td>
                            <div class="customer-name">
                                <?php
                                echo !empty($order['customer_name'])
                                    ? htmlspecialchars($order['customer_name'])
                                    : 'Customer #' . (int)$order['customer_id'];
                                ?>
                            </div>

                            <?php if (!empty($order['customer_email'])): ?>
                                <div class="customer-email">
                                    <?php echo htmlspecialchars($order['customer_email']); ?>
                                </div>
                            <?php endif; ?>

                            <small>
                                Customer #<?php echo (int)$order['customer_id']; ?>
                            </small>
                        </td>

                        <td>
                            <?php
                            echo !empty($order['order_date'])
                                ? htmlspecialchars(date('d M Y, h:i A', strtotime($order['order_date'])))
                                : '-';
                            ?>
                        </td>

                        <td>
                            <?php
                            echo !empty($order['shipping_address'])
                                ? nl2br(htmlspecialchars($order['shipping_address']))
                                : '-';
                            ?>
                        </td>

                        <td>
                            <span class="amount">
                                ₹<?php echo number_format((float)$order['total_amount'], 2); ?>
                            </span>
                        </td>

                        <td>
                            <?php
                            $current_status = $order['order_status'] ?? 'Pending';
                            $status_class = str_replace(' ', '-', strtolower($current_status));
                            ?>

                            <span class="status status-<?php echo htmlspecialchars($status_class); ?>">
                                <?php echo htmlspecialchars($current_status); ?>
                            </span>
                        </td>

                        <td>
                            <a
                                href="order_details.php?order_id=<?php echo (int)$order['order_id']; ?>"
                                class="view-btn"
                            >
                                View
                            </a>
                        </td>
                    </tr>

                <?php endwhile; ?>

                </tbody>
            </table>

        <?php else: ?>

            <div class="empty">
                <div class="empty-icon">🛒</div>
                <h2>No Orders Found</h2>

                <?php if ($search !== '' || $status_filter !== ''): ?>
                    <p>No orders matched your search or filter.</p>
                    <a href="orders.php" class="clear-btn">View All Orders</a>
                <?php else: ?>
                    <p>No customer orders have been placed yet.</p>
                <?php endif; ?>
            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>

<?php
mysqli_stmt_close($stmt);
?>
