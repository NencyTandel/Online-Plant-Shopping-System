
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

/* GET ORDER ID */
$order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;

if ($order_id <= 0) {
    die("Invalid order ID.");
}

/* GET ORDER + CUSTOMER
   CORRECT TABLE: order_mast
*/
$order_sql = "
    SELECT
        om.order_id,
        om.customer_id,
        om.order_date,
        om.total_amount,
        om.shipping_address,
        om.order_status,
        c.name AS customer_name,
        c.email AS customer_email,
        c.phone AS customer_phone,
        c.address AS customer_address
    FROM order_mast om
    LEFT JOIN customer c
        ON om.customer_id = c.customer_id
    WHERE om.order_id = ?
    LIMIT 1
";

$order_stmt = mysqli_prepare($conn, $order_sql);

if (!$order_stmt) {
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($order_stmt, "i", $order_id);

if (!mysqli_stmt_execute($order_stmt)) {
    die("Database error: " . mysqli_stmt_error($order_stmt));
}

$order_result = mysqli_stmt_get_result($order_stmt);

if (!$order_result || mysqli_num_rows($order_result) !== 1) {
    mysqli_stmt_close($order_stmt);
    die("Order not found.");
}

$order = mysqli_fetch_assoc($order_result);
mysqli_stmt_close($order_stmt);

/* GET ORDER DETAILS */
$details_sql = "
    SELECT
        od.order_detail_id,
        od.order_id,
        od.plant_id,
        od.supplier_id,
        od.quantity,
        od.price,
        od.subtotal,
        p.plant_name,
        p.image,
        s.name AS supplier_name,
        s.email AS supplier_email,
        s.phone AS supplier_phone
    FROM order_detail od
    LEFT JOIN plant p
        ON od.plant_id = p.plant_id
    LEFT JOIN supplier s
        ON od.supplier_id = s.supplier_id
    WHERE od.order_id = ?
    ORDER BY od.order_detail_id ASC
";

$details_stmt = mysqli_prepare($conn, $details_sql);

if (!$details_stmt) {
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($details_stmt, "i", $order_id);

if (!mysqli_stmt_execute($details_stmt)) {
    die("Database error: " . mysqli_stmt_error($details_stmt));
}

$details_result = mysqli_stmt_get_result($details_stmt);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>UPVAN - Order Details</title>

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
    max-width: 1200px;
    margin: 35px auto;
    padding: 0 20px;
}

.back-button {
    display: inline-block;
    margin-bottom: 20px;
    background: #eeeeee;
    color: #333;
    padding: 10px 16px;
    border-radius: 7px;
    text-decoration: none;
    font-weight: bold;
}

.back-button:hover {
    background: #dddddd;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 25px;
    flex-wrap: wrap;
    gap: 15px;
}

.page-header h1 {
    margin: 0;
    color: #2e7d32;
}

.order-number {
    color: #777;
    margin-top: 7px;
}

.status {
    display: inline-block;
    padding: 8px 14px;
    border-radius: 20px;
    font-size: 13px;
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

.card {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
    margin-bottom: 25px;
}

.card h2 {
    margin-top: 0;
    margin-bottom: 20px;
    color: #2e7d32;
    font-size: 20px;
}

.customer-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
}

.info-item {
    padding: 14px;
    background: #f8fbf8;
    border-radius: 8px;
    border-left: 4px solid #2e7d32;
}

.info-label {
    color: #777;
    font-size: 13px;
    margin-bottom: 5px;
}

.info-value {
    font-weight: bold;
    color: #333;
    word-break: break-word;
}

.order-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
}

.order-info {
    background: #f8fbf8;
    padding: 15px;
    border-radius: 8px;
}

.table-wrapper {
    overflow-x: auto;
}

.order-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

.order-table th {
    background: #2e7d32;
    color: white;
    padding: 13px;
    text-align: left;
}

.order-table td {
    padding: 13px;
    border-bottom: 1px solid #eee;
    vertical-align: middle;
}

.order-table tr:hover {
    background: #f8fcf8;
}

.plant-image {
    width: 65px;
    height: 65px;
    object-fit: cover;
    border-radius: 8px;
    border: 1px solid #ddd;
}

.no-image {
    width: 65px;
    height: 65px;
    background: #eeeeee;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #888;
    font-size: 12px;
}

.plant-name {
    font-weight: bold;
    color: #2e7d32;
}

.supplier-name {
    font-weight: bold;
}

.supplier-contact {
    color: #777;
    font-size: 12px;
    margin-top: 4px;
}

.price {
    color: #555;
}

.subtotal {
    font-weight: bold;
    color: #2e7d32;
}

.total-box {
    display: flex;
    justify-content: flex-end;
    margin-top: 20px;
}

.total-inner {
    min-width: 300px;
    background: #e8f5e9;
    padding: 18px;
    border-radius: 8px;
}

.total-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 6px 0;
}

.total-label {
    color: #555;
    font-weight: bold;
}

.total-value {
    color: #2e7d32;
    font-size: 23px;
    font-weight: bold;
}

.address-box {
    background: #f8fbf8;
    padding: 15px;
    border-radius: 8px;
    line-height: 1.6;
}

.empty {
    text-align: center;
    padding: 30px;
    color: #777;
}

@media(max-width: 800px) {
    .customer-grid,
    .order-grid {
        grid-template-columns: 1fr;
    }

    .page-header {
        flex-direction: column;
        align-items: flex-start;
    }
}

@media(max-width: 600px) {
    .header {
        flex-direction: column;
        gap: 12px;
        text-align: center;
    }

    .nav a {
        display: inline-block;
        margin-bottom: 8px;
    }

    .container {
        padding: 0 12px;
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

    <a href="orders.php" class="back-button">
        ← Back to Orders
    </a>

    <div class="page-header">

        <div>
            <h1>📦 Order Details</h1>

            <div class="order-number">
                Order #<?php echo (int)$order['order_id']; ?>
            </div>
        </div>

        <?php
        $current_status = $order['order_status'] ?? 'Pending';
        $status_class = str_replace(' ', '-', strtolower($current_status));
        ?>

        <span class="status status-<?php echo htmlspecialchars($status_class); ?>">
            <?php echo htmlspecialchars($current_status); ?>
        </span>

    </div>

    <div class="card">
        <h2>👤 Customer Information</h2>

        <div class="customer-grid">

            <div class="info-item">
                <div class="info-label">Customer ID</div>
                <div class="info-value">
                    #<?php echo (int)$order['customer_id']; ?>
                </div>
            </div>

            <div class="info-item">
                <div class="info-label">Customer Name</div>
                <div class="info-value">
                    <?php echo htmlspecialchars($order['customer_name'] ?? '-'); ?>
                </div>
            </div>

            <div class="info-item">
                <div class="info-label">Email</div>
                <div class="info-value">
                    <?php echo htmlspecialchars($order['customer_email'] ?? '-'); ?>
                </div>
            </div>

            <div class="info-item">
                <div class="info-label">Phone</div>
                <div class="info-value">
                    <?php echo htmlspecialchars($order['customer_phone'] ?? '-'); ?>
                </div>
            </div>

            <div class="info-item">
                <div class="info-label">Customer Address</div>
                <div class="info-value">
                    <?php echo htmlspecialchars($order['customer_address'] ?? '-'); ?>
                </div>
            </div>

            <div class="info-item">
                <div class="info-label">Order Date</div>
                <div class="info-value">
                    <?php
                    echo !empty($order['order_date'])
                        ? htmlspecialchars(date('d M Y, h:i A', strtotime($order['order_date'])))
                        : '-';
                    ?>
                </div>
            </div>

        </div>
    </div>

    <div class="card">
        <h2>🧾 Order Information</h2>

        <div class="order-grid">

            <div class="order-info">
                <div class="info-label">Order ID</div>
                <div class="info-value">
                    #<?php echo (int)$order['order_id']; ?>
                </div>
            </div>

            <div class="order-info">
                <div class="info-label">Order Date</div>
                <div class="info-value">
                    <?php
                    echo !empty($order['order_date'])
                        ? htmlspecialchars(date('d M Y, h:i A', strtotime($order['order_date'])))
                        : '-';
                    ?>
                </div>
            </div>

            <div class="order-info">
                <div class="info-label">Order Status</div>
                <div class="info-value">
                    <?php echo htmlspecialchars($current_status); ?>
                </div>
            </div>

        </div>
    </div>

    <div class="card">
        <h2>📍 Shipping Address</h2>

        <div class="address-box">
            <?php
            echo !empty($order['shipping_address'])
                ? nl2br(htmlspecialchars($order['shipping_address']))
                : 'No shipping address available.';
            ?>
        </div>
    </div>

    <div class="card">
        <h2>🌱 Ordered Plants</h2>

        <?php if ($details_result && mysqli_num_rows($details_result) > 0): ?>

            <div class="table-wrapper">
                <table class="order-table">

                    <thead>
                        <tr>
                            <th>Image</th>
                            <th>Plant</th>
                            <th>Supplier</th>
                            <th>Quantity</th>
                            <th>Price</th>
                            <th>Subtotal</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php while ($item = mysqli_fetch_assoc($details_result)): ?>

                        <tr>

                            <td>
                                <?php if (!empty($item['image'])): ?>
                                    <img
                                        src="../<?php echo htmlspecialchars($item['image']); ?>"
                                        alt="Plant"
                                        class="plant-image"
                                    >
                                <?php else: ?>
                                    <div class="no-image">No Image</div>
                                <?php endif; ?>
                            </td>

                            <td>
                                <div class="plant-name">
                                    <?php
                                    echo htmlspecialchars(
                                        $item['plant_name'] ?? 'Unknown Plant'
                                    );
                                    ?>
                                </div>

                                <small>
                                    Plant #<?php echo (int)$item['plant_id']; ?>
                                </small>
                            </td>

                            <td>
                                <?php if (!empty($item['supplier_name'])): ?>

                                    <div class="supplier-name">
                                        <?php echo htmlspecialchars($item['supplier_name']); ?>
                                    </div>

                                    <?php if (!empty($item['supplier_email'])): ?>
                                        <div class="supplier-contact">
                                            <?php echo htmlspecialchars($item['supplier_email']); ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($item['supplier_phone'])): ?>
                                        <div class="supplier-contact">
                                            <?php echo htmlspecialchars($item['supplier_phone']); ?>
                                        </div>
                                    <?php endif; ?>

                                <?php else: ?>
                                    <span>Supplier not found</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?php echo (int)$item['quantity']; ?>
                            </td>

                            <td>
                                <span class="price">
                                    ₹<?php echo number_format((float)$item['price'], 2); ?>
                                </span>
                            </td>

                            <td>
                                <span class="subtotal">
                                    ₹<?php echo number_format((float)$item['subtotal'], 2); ?>
                                </span>
                            </td>

                        </tr>

                    <?php endwhile; ?>

                    </tbody>
                </table>
            </div>

            <div class="total-box">
                <div class="total-inner">
                    <div class="total-row">
                        <span class="total-label">Order Total</span>

                        <span class="total-value">
                            ₹<?php echo number_format((float)$order['total_amount'], 2); ?>
                        </span>
                    </div>
                </div>
            </div>

        <?php else: ?>

            <div class="empty">
                No items found for this order.
            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>

<?php
mysqli_stmt_close($details_stmt);
?>
