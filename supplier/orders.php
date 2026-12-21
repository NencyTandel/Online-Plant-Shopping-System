
<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../database.php';

/* =========================================
   CHECK SUPPLIER LOGIN
========================================= */

if (
    !isset($_SESSION['login_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'supplier'
) {
    header("Location: ../login.php");
    exit();
}

$login_id = (int) $_SESSION['login_id'];

/* =========================================
   GET SUPPLIER
========================================= */

$sql = "
    SELECT supplier_id, name
    FROM supplier
    WHERE login_id = ?
    LIMIT 1
";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($stmt, "i", $login_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

if (!$result || mysqli_num_rows($result) !== 1) {
    mysqli_stmt_close($stmt);
    session_destroy();
    header("Location: ../login.php");
    exit();
}

$supplier = mysqli_fetch_assoc($result);
$supplier_id = (int) $supplier['supplier_id'];

mysqli_stmt_close($stmt);

/* =========================================
   UPDATE ORDER STATUS
========================================= */

$message = '';
$error = '';

$allowed_statuses = [
    'Pending',
    'Confirmed',
    'Processing',
    'Shipped',
    'Delivered',
    'Cancelled'
];

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['update_status'])
) {

    $order_id = (int) ($_POST['order_id'] ?? 0);
    $new_status = trim($_POST['order_status'] ?? '');

    if ($order_id <= 0) {

        $error = "Invalid order.";

    } elseif (!in_array($new_status, $allowed_statuses, true)) {

        $error = "Invalid order status.";

    } else {

        /* CHECK SUPPLIER OWNS ORDER */

        $check_sql = "
            SELECT order_detail_id
            FROM order_detail
            WHERE order_id = ?
            AND supplier_id = ?
            LIMIT 1
        ";

        $check_stmt = mysqli_prepare($conn, $check_sql);

        if (!$check_stmt) {

            $error = "Database error: " . mysqli_error($conn);

        } else {

            mysqli_stmt_bind_param(
                $check_stmt,
                "ii",
                $order_id,
                $supplier_id
            );

            mysqli_stmt_execute($check_stmt);

            $check_result = mysqli_stmt_get_result($check_stmt);

            if (
                !$check_result ||
                mysqli_num_rows($check_result) !== 1
            ) {
                $error = "You cannot update this order.";
            }

            mysqli_stmt_close($check_stmt);
        }

        /* UPDATE ORDER */

        if ($error === '') {

            $update_sql = "
                UPDATE order_mast
                SET order_status = ?
                WHERE order_id = ?
            ";

            $update_stmt = mysqli_prepare($conn, $update_sql);

            if (!$update_stmt) {

                $error = "Database error: " . mysqli_error($conn);

            } else {

                mysqli_stmt_bind_param(
                    $update_stmt,
                    "si",
                    $new_status,
                    $order_id
                );

                if (mysqli_stmt_execute($update_stmt)) {

                    $message = "Order status updated successfully.";

                } else {

                    $error = "Unable to update order status: " .
                             mysqli_stmt_error($update_stmt);
                }

                mysqli_stmt_close($update_stmt);
            }
        }
    }
}

/* =========================================
   SEARCH
========================================= */

$search = trim($_GET['search'] ?? '');

/* =========================================
   STATUS FILTER
========================================= */

$status_filter = trim($_GET['status'] ?? '');

if (
    $status_filter !== '' &&
    !in_array($status_filter, $allowed_statuses, true)
) {
    $status_filter = '';
}

/* =========================================
   GET SUPPLIER ORDERS
========================================= */

$order_sql = "
    SELECT DISTINCT
        om.order_id,
        om.customer_id,
        om.order_date,
        om.total_amount,
        om.shipping_address,
        om.order_status

    FROM order_mast om

    INNER JOIN order_detail od
        ON om.order_id = od.order_id

    INNER JOIN plant p
        ON od.plant_id = p.plant_id

    WHERE od.supplier_id = ?
";

$types = "i";

$params = [$supplier_id];

/* SEARCH CONDITION */

if ($search !== '') {

    $order_sql .= "
        AND (
            CAST(om.order_id AS CHAR) LIKE ?
            OR CAST(om.customer_id AS CHAR) LIKE ?
            OR om.shipping_address LIKE ?
            OR p.plant_name LIKE ?
        )
    ";

    $search_value = '%' . $search . '%';

    $types .= "ssss";

    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;
}

/* STATUS FILTER */

if ($status_filter !== '') {

    $order_sql .= "
        AND om.order_status = ?
    ";

    $types .= "s";
    $params[] = $status_filter;
}

/* ORDER BY */

$order_sql .= "
    ORDER BY om.order_id DESC
";

$order_stmt = mysqli_prepare($conn, $order_sql);

if (!$order_stmt) {
    die("Database error: " . mysqli_error($conn));
}

/* DYNAMIC PARAMETER BINDING */

$bind_values = [];
$bind_values[] = $types;

foreach ($params as $key => $value) {
    $bind_values[] = &$params[$key];
}

call_user_func_array(
    [$order_stmt, 'bind_param'],
    $bind_values
);

/* EXECUTE */

mysqli_stmt_execute($order_stmt);

$orders_result = mysqli_stmt_get_result($order_stmt);

if (!$orders_result) {
    die("Unable to fetch orders: " . mysqli_stmt_error($order_stmt));
}

/* =========================================
   ORDER SUMMARY
========================================= */

$summary_sql = "
    SELECT

        COUNT(DISTINCT od.order_id) AS total_orders,

        COUNT(
            DISTINCT CASE
                WHEN om.order_status = 'Pending'
                THEN od.order_id
            END
        ) AS pending_orders,

        COUNT(
            DISTINCT CASE
                WHEN om.order_status = 'Processing'
                THEN od.order_id
            END
        ) AS processing_orders,

        COUNT(
            DISTINCT CASE
                WHEN om.order_status = 'Delivered'
                THEN od.order_id
            END
        ) AS delivered_orders

    FROM order_mast om

    INNER JOIN order_detail od
        ON om.order_id = od.order_id

    WHERE od.supplier_id = ?
";

$summary_stmt = mysqli_prepare($conn, $summary_sql);

if ($summary_stmt) {

    mysqli_stmt_bind_param(
        $summary_stmt,
        "i",
        $supplier_id
    );

    mysqli_stmt_execute($summary_stmt);

    $summary_result = mysqli_stmt_get_result($summary_stmt);

    $summary = mysqli_fetch_assoc($summary_result);

    mysqli_stmt_close($summary_stmt);

} else {

    $summary = [
        'total_orders' => 0,
        'pending_orders' => 0,
        'processing_orders' => 0,
        'delivered_orders' => 0
    ];
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>UPVAN - Orders</title>

<style>

/* GENERAL */

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f1f8f3;
    color: #333;
}

/* HEADER */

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

/* NAVIGATION */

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

/* CONTAINER */

.container {
    max-width: 1250px;
    margin: 35px auto;
    padding: 0 20px;
}

/* PAGE TOP */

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

/* MESSAGES */

.message {
    background: #e8f5e9;
    color: #2e7d32;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.error {
    background: #ffebee;
    color: #c62828;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
}

/* SUMMARY */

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
    font-size: 28px;
    font-weight: bold;
    color: #2e7d32;
}

/* FILTER BOX */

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

.filter-form input,
.filter-form select {
    padding: 11px;
    border: 1px solid #ccc;
    border-radius: 7px;
    font-size: 14px;
}

.search-input {
    flex: 1;
    min-width: 220px;
}

.filter-form button {
    background: #2e7d32;
    color: white;
    border: none;
    padding: 11px 20px;
    border-radius: 7px;
    cursor: pointer;
    font-weight: bold;
}

.filter-form button:hover {
    background: #1b5e20;
}

.clear-btn {
    padding: 11px 18px;
    background: #eeeeee;
    color: #333;
    text-decoration: none;
    border-radius: 7px;
}

/* TABLE */

.table-box {
    background: white;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
    overflow-x: auto;
}

.order-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1050px;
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

/* ORDER ID */

.order-id {
    font-weight: bold;
    color: #2e7d32;
}

/* STATUS */

.status {
    display: inline-block;
    padding: 6px 10px;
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

/* STATUS FORM */

.status-form {
    display: flex;
    gap: 7px;
    align-items: center;
}

.status-form select {
    padding: 8px;
    border: 1px solid #ccc;
    border-radius: 6px;
    background: white;
}

.status-btn {
    background: #2e7d32;
    color: white;
    border: none;
    padding: 8px 12px;
    border-radius: 6px;
    cursor: pointer;
    font-weight: bold;
}

.status-btn:hover {
    background: #1b5e20;
}

/* VIEW BUTTON */

.view-btn {
    display: inline-block;
    background: #1565c0;
    color: white;
    padding: 8px 12px;
    border-radius: 6px;
    text-decoration: none;
    font-size: 13px;
}

.view-btn:hover {
    background: #0d47a1;
}

/* EMPTY */

.empty {
    text-align: center;
    padding: 60px 20px;
    color: #777;
}

.empty-icon {
    font-size: 55px;
}

/* MOBILE */

@media(max-width: 800px) {

    .summary {
        grid-template-columns: repeat(2, 1fr);
    }

}

@media(max-width: 600px) {

    .header {
        flex-direction: column;
        gap: 12px;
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

    .filter-form button,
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

<!-- HEADER -->

<header class="header">

    <div class="logo">
        🌿 UPVAN
    </div>

    <div class="header-right">

        <span>
            <?php echo htmlspecialchars($supplier['name']); ?>
        </span>

        <a href="../logout.php" class="logout">
            Logout
        </a>

    </div>

</header>

<!-- NAVIGATION -->

<nav class="nav">

    <a href="dashboard.php">Dashboard</a>

    <a href="add_plant.php">Add Plant</a>

    <a href="manage_plants.php">Manage Plants</a>

    <a href="stock.php">Stock</a>

    <a href="orders.php">Orders</a>

    <a href="bills.php">Bills</a>

</nav>

<!-- MAIN -->

<div class="container">

    <!-- PAGE TITLE -->

    <div class="page-top">

        <h1>🛒 Orders</h1>

        <p>
            View and manage orders containing your plants.
        </p>

    </div>

    <!-- MESSAGES -->

    <?php if ($message !== ''): ?>

        <div class="message">
            <?php echo htmlspecialchars($message); ?>
        </div>

    <?php endif; ?>

    <?php if ($error !== ''): ?>

        <div class="error">
            <?php echo htmlspecialchars($error); ?>
        </div>

    <?php endif; ?>

    <!-- SUMMARY -->

    <div class="summary">

        <div class="summary-card">

            <h3>Total Orders</h3>

            <div class="summary-number">
                <?php echo (int) $summary['total_orders']; ?>
            </div>

        </div>

        <div class="summary-card">

            <h3>Pending</h3>

            <div class="summary-number" style="color:#e65100;">
                <?php echo (int) $summary['pending_orders']; ?>
            </div>

        </div>

        <div class="summary-card">

            <h3>Processing</h3>

            <div class="summary-number" style="color:#4527a0;">
                <?php echo (int) $summary['processing_orders']; ?>
            </div>

        </div>

        <div class="summary-card">

            <h3>Delivered</h3>

            <div class="summary-number" style="color:#2e7d32;">
                <?php echo (int) $summary['delivered_orders']; ?>
            </div>

        </div>

    </div>

    <!-- SEARCH / FILTER -->

    <div class="filter-box">

        <form method="GET" class="filter-form">

            <input
                type="text"
                name="search"
                class="search-input"
                placeholder="Search order ID, customer ID, address or plant..."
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

            <button type="submit">
                Search
            </button>

            <?php if ($search !== '' || $status_filter !== ''): ?>

                <a href="orders.php" class="clear-btn">
                    Clear
                </a>

            <?php endif; ?>

        </form>

    </div>

    <!-- ORDERS TABLE -->

    <div class="table-box">

        <?php if (
            $orders_result &&
            mysqli_num_rows($orders_result) > 0
        ): ?>

            <table class="order-table">

                <thead>

                    <tr>

                        <th>Order</th>
                        <th>Date</th>
                        <th>Customer ID</th>
                        <th>Shipping Address</th>
                        <th>Order Total</th>
                        <th>Status</th>
                        <th>Update Status</th>
                        <th>Details</th>

                    </tr>

                </thead>

                <tbody>

                    <?php while ($order = mysqli_fetch_assoc($orders_result)): ?>

                        <tr>

                            <!-- ORDER ID -->

                            <td>

                                <span class="order-id">

                                    #
                                    <?php echo (int) $order['order_id']; ?>

                                </span>

                            </td>

                            <!-- DATE -->

                            <td>

                                <?php

                                if (!empty($order['order_date'])) {

                                    echo htmlspecialchars(
                                        date(
                                            'd M Y, h:i A',
                                            strtotime($order['order_date'])
                                        )
                                    );

                                } else {

                                    echo '-';

                                }

                                ?>

                            </td>

                            <!-- CUSTOMER -->

                            <td>

                                Customer #
                                <?php echo (int) $order['customer_id']; ?>

                            </td>

                            <!-- SHIPPING ADDRESS -->

                            <td>

                                <?php

                                echo nl2br(
                                    htmlspecialchars(
                                        $order['shipping_address'] ?? ''
                                    )
                                );

                                ?>

                            </td>

                            <!-- TOTAL -->

                            <td>

                                <strong>

                                    ₹<?php

                                    echo number_format(
                                        (float) $order['total_amount'],
                                        2
                                    );

                                    ?>

                                </strong>

                            </td>

                            <!-- STATUS -->

                            <td>

                                <?php

                                $status_class = strtolower(
                                    $order['order_status'] ?? ''
                                );

                                $status_class = str_replace(
                                    ' ',
                                    '-',
                                    $status_class
                                );

                                ?>

                                <span class="status status-<?php echo htmlspecialchars($status_class); ?>">

                                    <?php echo htmlspecialchars($order['order_status'] ?? ''); ?>

                                </span>

                            </td>

                            <!-- UPDATE STATUS -->

                            <td>

                                <form method="POST" class="status-form">

                                    <input
                                        type="hidden"
                                        name="order_id"
                                        value="<?php echo (int) $order['order_id']; ?>"
                                    >

                                    <select name="order_status">

                                        <?php foreach ($allowed_statuses as $status_option): ?>

                                            <option
                                                value="<?php echo htmlspecialchars($status_option); ?>"
                                                <?php echo ($order['order_status'] === $status_option) ? 'selected' : ''; ?>
                                            >
                                                <?php echo htmlspecialchars($status_option); ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <button
                                        type="submit"
                                        name="update_status"
                                        class="status-btn"
                                    >
                                        Update
                                    </button>

                                </form>

                            </td>

                            <!-- DETAILS -->

                            <td>

                                <a
                                    href="order_details.php?id=<?php echo (int) $order['order_id']; ?>"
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

                <div class="empty-icon">
                    🛒
                </div>

                <h2>No Orders Found</h2>

                <?php if ($search !== '' || $status_filter !== ''): ?>

                    <p>
                        No orders matched your search/filter.
                    </p>

                    <a href="orders.php" class="clear-btn">
                        View All Orders
                    </a>

                <?php else: ?>

                    <p>
                        You don't have any orders containing
                        your plants yet.
                    </p>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>



