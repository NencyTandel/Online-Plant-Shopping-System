
<?php
session_start();
include '../database.php';

if (!isset($_SESSION['login_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../login.php");
    exit();
}

$message = "";
$error = "";

/* Search */
$search = isset($_GET['search']) ? trim($_GET['search']) : "";

/* Payment filter */
$payment_status = isset($_GET['payment_status']) ? $_GET['payment_status'] : "";

/* Get bills */
$sql = "SELECT b.*, c.name AS customer_name, c.email AS customer_email
        FROM bill b
        LEFT JOIN customer c ON b.customer_id = c.customer_id
        WHERE 1=1";

if ($search != "") {
    $safe_search = mysqli_real_escape_string($conn, $search);

    $sql .= " AND (
        b.bill_id LIKE '%$safe_search%'
        OR b.order_id LIKE '%$safe_search%'
        OR b.customer_id LIKE '%$safe_search%'
        OR c.name LIKE '%$safe_search%'
        OR c.email LIKE '%$safe_search%'
    )";
}

if ($payment_status == "Pending" || $payment_status == "Paid") {
    $safe_status = mysqli_real_escape_string($conn, $payment_status);
    $sql .= " AND b.payment_status = '$safe_status'";
}

$sql .= " ORDER BY b.bill_id DESC";

$result = mysqli_query($conn, $sql);

/* Summary */
$q1 = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bill");
$r1 = mysqli_fetch_assoc($q1);
$total_bills = $r1['total'] ?? 0;

$q2 = mysqli_query($conn, "SELECT SUM(total_amount) AS total FROM bill");
$r2 = mysqli_fetch_assoc($q2);
$total_sales = $r2['total'] ?? 0;

$q3 = mysqli_query($conn, "SELECT SUM(subtotal) AS total FROM bill");
$r3 = mysqli_fetch_assoc($q3);
$total_subtotal = $r3['total'] ?? 0;

$q4 = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total
     FROM bill
     WHERE payment_status = 'Pending'"
);
$r4 = mysqli_fetch_assoc($q4);
$pending_bills = $r4['total'] ?? 0;
?>

<!DOCTYPE html>
<html>
<head>
    <title>Bills & Payments</title>

    <style>
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f5f7f5;
        }

        .header {
            background: #2e7d32;
            color: white;
            padding: 18px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            font-size: 24px;
            font-weight: bold;
        }

        .logout {
            color: white;
            text-decoration: none;
            margin-left: 20px;
        }

        .nav {
            background: white;
            padding: 15px;
            text-align: center;
            box-shadow: 0 2px 5px #ccc;
        }

        .nav a {
            text-decoration: none;
            color: #333;
            margin: 0 12px;
            font-weight: bold;
        }

        .container {
            padding: 30px;
        }

        .page-top h1 {
            margin-bottom: 5px;
        }

        .page-top p {
            color: #666;
        }

        .summary {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin: 25px 0;
        }

        .summary-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px #ddd;
        }

        .summary-card h3 {
            margin-top: 0;
        }

        .summary-number {
            font-size: 24px;
            font-weight: bold;
        }

        .filter-box {
            background: white;
            padding: 20px;
            margin-bottom: 20px;
            border-radius: 8px;
        }

        .filter-form {
            display: flex;
            gap: 10px;
        }

        .search-input,
        select {
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 5px;
        }

        .search-input {
            width: 300px;
        }

        .search-btn,
        .clear-btn {
            padding: 10px 18px;
            border: none;
            border-radius: 5px;
            text-decoration: none;
            cursor: pointer;
        }

        .search-btn {
            background: #2e7d32;
            color: white;
        }

        .clear-btn {
            background: #777;
            color: white;
        }

        .table-box {
            background: white;
            padding: 20px;
            overflow-x: auto;
            border-radius: 8px;
        }

        .bill-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
        }

        .bill-table th,
        .bill-table td {
            padding: 12px;
            border-bottom: 1px solid #ddd;
            text-align: left;
        }

        .bill-table th {
            background: #2e7d32;
            color: white;
        }

        .bill-table tr:hover {
            background: #f5f5f5;
        }

        .total-amount {
            color: #2e7d32;
            font-weight: bold;
        }

        .payment-status {
            padding: 6px 10px;
            border-radius: 15px;
            font-weight: bold;
            display: inline-block;
        }

        .payment-pending {
            background: #fff3cd;
            color: #856404;
        }

        .payment-paid {
            background: #d4edda;
            color: #155724;
        }

        .empty {
            text-align: center;
            padding: 50px;
            color: #777;
        }

        @media (max-width: 900px) {
            .summary {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 600px) {
            .summary {
                grid-template-columns: 1fr;
            }

            .filter-form {
                flex-direction: column;
            }

            .search-input {
                width: auto;
            }

            .header {
                flex-direction: column;
                gap: 10px;
            }

            .container {
                padding: 15px;
            }

            .nav a {
                display: inline-block;
                margin: 6px;
            }
        }
    </style>
</head>

<body>

<header class="header">
    <div class="logo">🌿 UPVAN</div>

    <div>
        Admin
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
        <h1>🧾 Bills & Payments</h1>
        <p>View customer bills, sales and payment status.</p>
    </div>

    <div class="summary">

        <div class="summary-card">
            <h3>Total Bills</h3>
            <div class="summary-number">
                <?php echo $total_bills; ?>
            </div>
        </div>

        <div class="summary-card">
            <h3>Total Sales</h3>
            <div class="summary-number">
                ₹<?php echo number_format((float)$total_sales, 2); ?>
            </div>
        </div>

        <div class="summary-card">
            <h3>Total Subtotal</h3>
            <div class="summary-number">
                ₹<?php echo number_format((float)$total_subtotal, 2); ?>
            </div>
        </div>

        <div class="summary-card">
            <h3>Pending Payments</h3>
            <div class="summary-number">
                <?php echo $pending_bills; ?>
            </div>
        </div>

    </div>

    <div class="filter-box">

        <form method="GET" class="filter-form">

            <input
                type="text"
                name="search"
                class="search-input"
                placeholder="Search Bill ID, Order ID, Customer..."
                value="<?php echo htmlspecialchars($search); ?>"
            >

            <select name="payment_status">
                <option value="">All Payment Status</option>

                <option value="Pending"
                    <?php if ($payment_status == "Pending") echo "selected"; ?>>
                    Pending
                </option>

                <option value="Paid"
                    <?php if ($payment_status == "Paid") echo "selected"; ?>>
                    Paid
                </option>
            </select>

            <button type="submit" class="search-btn">Search</button>

            <?php if ($search != "" || $payment_status != "") { ?>
                <a href="bills.php" class="clear-btn">Clear</a>
            <?php } ?>

        </form>

    </div>

    <div class="table-box">

        <?php if ($result && mysqli_num_rows($result) > 0) { ?>

            <table class="bill-table">

                <thead>
                    <tr>
                        <th>Bill ID</th>
                        <th>Order</th>
                        <th>Customer</th>
                        <th>Bill Date</th>
                        <th>Subtotal</th>
                        <th>Discount</th>
                        <th>Delivery</th>
                        <th>Total Amount</th>
                        <th>Payment Method</th>
                        <th>Transaction ID</th>
                        <th>Payment Date</th>
                        <th>Payment Status</th>
                    </tr>
                </thead>

                <tbody>

                    <?php while ($bill = mysqli_fetch_assoc($result)) { ?>

                        <tr>

                            <td>
                                <?php echo (int)$bill['bill_id']; ?>
                            </td>

                            <td>
                                Order #<?php echo (int)$bill['order_id']; ?>
                            </td>

                            <td>
                                <?php
                                echo !empty($bill['customer_name'])
                                    ? htmlspecialchars($bill['customer_name'])
                                    : "Customer #" . (int)$bill['customer_id'];
                                ?>

                                <br>

                                <small>
                                    <?php echo htmlspecialchars($bill['customer_email'] ?? ''); ?>
                                </small>
                            </td>

                            <td>
                                <?php
                                echo !empty($bill['bill_date'])
                                    ? date("d M Y", strtotime($bill['bill_date']))
                                    : "-";
                                ?>
                            </td>

                            <td>
                                ₹<?php echo number_format((float)$bill['subtotal'], 2); ?>
                            </td>

                            <td>
                                ₹<?php echo number_format((float)$bill['discount_amount'], 2); ?>
                            </td>

                            <td>
                                ₹<?php echo number_format((float)$bill['delivery_charge'], 2); ?>
                            </td>

                            <td>
                                <span class="total-amount">
                                    ₹<?php echo number_format((float)$bill['total_amount'], 2); ?>
                                </span>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($bill['payment_method'] ?? '-'); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($bill['transaction_id'] ?? '-'); ?>
                            </td>

                            <td>
                                <?php
                                echo !empty($bill['payment_date'])
                                    ? date("d M Y", strtotime($bill['payment_date']))
                                    : "-";
                                ?>
                            </td>

                            <td>
                                <?php if (($bill['payment_status'] ?? '') == "Paid") { ?>

                                    <span class="payment-status payment-paid">
                                        Paid
                                    </span>

                                <?php } else { ?>

                                    <span class="payment-status payment-pending">
                                        <?php echo htmlspecialchars($bill['payment_status'] ?? 'Pending'); ?>
                                    </span>

                                <?php } ?>
                            </td>

                        </tr>

                    <?php } ?>

                </tbody>

            </table>

        <?php } else { ?>

            <div class="empty">
                <h2>🧾 No Bills Found</h2>

                <?php if ($search != "" || $payment_status != "") { ?>

                    <p>No bills matched your search or filter.</p>

                    <a href="bills.php" class="clear-btn">
                        View All Bills
                    </a>

                <?php } else { ?>

                    <p>No bills have been generated yet.</p>

                <?php } ?>
            </div>

        <?php } ?>

    </div>

</div>

</body>
</html>
