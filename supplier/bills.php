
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

$login_id = (int)$_SESSION['login_id'];


/* =========================================
   GET SUPPLIER DETAILS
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

$supplier_id = (int)$supplier['supplier_id'];

mysqli_stmt_close($stmt);


/* =========================================
   SEARCH
========================================= */

$search = trim($_GET['search'] ?? '');


/* =========================================
   PAYMENT STATUS FILTER
========================================= */

$payment_status = trim($_GET['payment_status'] ?? '');

$allowed_payment_statuses = [
    'Pending',
    'Paid'
];

if (
    $payment_status !== '' &&
    !in_array($payment_status, $allowed_payment_statuses, true)
) {
    $payment_status = '';
}


/* =========================================
   GET SUPPLIER BILLS

   bill:
       bill_id
       order_id
       customer_id
       bill_date
       subtotal
       discount_amount
       delivery_charge
       total_amount
       payment_method
       transaction_id
       payment_date
       payment_status

   order_detail:
       order_detail_id
       order_id
       plant_id
       supplier_id
       quantity
       price
       subtotal
       supplier_payment_status
       supplier_payment_date
       supplier_transaction_id

   Supplier amount is calculated using
   order_detail.subtotal.
========================================= */

$bill_sql = "
    SELECT

        b.bill_id,
        b.order_id,
        b.customer_id,
        b.bill_date,
        b.subtotal,
        b.discount_amount,
        b.delivery_charge,
        b.total_amount,
        b.payment_method,
        b.transaction_id,
        b.payment_date,
        b.payment_status,

        SUM(od.subtotal) AS supplier_amount,

        CASE
            WHEN SUM(
                CASE
                    WHEN COALESCE(
                        od.supplier_payment_status,
                        'Pending'
                    ) <> 'Paid'
                    THEN 1
                    ELSE 0
                END
            ) = 0
            THEN 'Paid'
            ELSE 'Pending'
        END AS supplier_payment_status,

        MAX(od.supplier_payment_date)
            AS supplier_payment_date

    FROM bill b

    INNER JOIN order_detail od
        ON b.order_id = od.order_id

    WHERE od.supplier_id = ?
";

$types = "i";

$params = [
    $supplier_id
];


/* =========================================
   SEARCH CONDITION
========================================= */

if ($search !== '') {

    $bill_sql .= "
        AND (
            CAST(b.bill_id AS CHAR) LIKE ?
            OR CAST(b.order_id AS CHAR) LIKE ?
            OR CAST(b.customer_id AS CHAR) LIKE ?
        )
    ";

    $search_value = '%' . $search . '%';

    $types .= "sss";

    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;
}


/* =========================================
   GROUP BY BILL
========================================= */

$bill_sql .= "

    GROUP BY
        b.bill_id,
        b.order_id,
        b.customer_id,
        b.bill_date,
        b.subtotal,
        b.discount_amount,
        b.delivery_charge,
        b.total_amount,
        b.payment_method,
        b.transaction_id,
        b.payment_date,
        b.payment_status
";


/* =========================================
   PAYMENT STATUS FILTER
========================================= */

if ($payment_status !== '') {

    $bill_sql .= "
        HAVING supplier_payment_status = ?
    ";

    $types .= "s";

    $params[] = $payment_status;
}


$bill_sql .= "
    ORDER BY b.bill_id DESC
";


/* =========================================
   PREPARE BILL QUERY
========================================= */

$bill_stmt = mysqli_prepare($conn, $bill_sql);

if (!$bill_stmt) {
    die("Database error: " . mysqli_error($conn));
}


/* =========================================
   DYNAMIC PARAMETER BINDING
========================================= */

$bind_values = [];

$bind_values[] = $types;

foreach ($params as $key => $value) {
    $bind_values[] = &$params[$key];
}

call_user_func_array(
    [$bill_stmt, 'bind_param'],
    $bind_values
);

mysqli_stmt_execute($bill_stmt);

$bills_result = mysqli_stmt_get_result($bill_stmt);


/* =========================================
   SUMMARY
========================================= */

$summary_sql = "

    SELECT

        COUNT(*) AS total_bills,

        SUM(
            CASE
                WHEN supplier_payment_status = 'Pending'
                THEN 1
                ELSE 0
            END
        ) AS pending_bills,

        SUM(
            CASE
                WHEN supplier_payment_status = 'Paid'
                THEN 1
                ELSE 0
            END
        ) AS paid_bills,

        COALESCE(
            SUM(supplier_amount),
            0
        ) AS total_supplier_amount,

        COALESCE(
            SUM(
                CASE
                    WHEN supplier_payment_status = 'Paid'
                    THEN supplier_amount
                    ELSE 0
                END
            ),
            0
        ) AS paid_amount

    FROM (

        SELECT

            b.bill_id,

            SUM(od.subtotal) AS supplier_amount,

            CASE
                WHEN SUM(
                    CASE
                        WHEN COALESCE(
                            od.supplier_payment_status,
                            'Pending'
                        ) <> 'Paid'
                        THEN 1
                        ELSE 0
                    END
                ) = 0
                THEN 'Paid'
                ELSE 'Pending'
            END AS supplier_payment_status

        FROM bill b

        INNER JOIN order_detail od
            ON b.order_id = od.order_id

        WHERE od.supplier_id = ?

        GROUP BY b.bill_id

    ) AS supplier_bills
";


$summary_stmt = mysqli_prepare($conn, $summary_sql);

if (!$summary_stmt) {
    die("Summary database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param(
    $summary_stmt,
    "i",
    $supplier_id
);

mysqli_stmt_execute($summary_stmt);

$summary_result = mysqli_stmt_get_result($summary_stmt);

$summary = mysqli_fetch_assoc($summary_result);

mysqli_stmt_close($summary_stmt);


/* =========================================
   DEFAULT SUMMARY
========================================= */

if (!$summary) {
    $summary = [
        'total_bills' => 0,
        'pending_bills' => 0,
        'paid_bills' => 0,
        'total_supplier_amount' => 0,
        'paid_amount' => 0
    ];
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>UPVAN - Supplier Bills</title>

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


/* TITLE */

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


/* SUMMARY */

.summary {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 15px;
    margin-bottom: 25px;
}

.summary-card {
    background: white;
    padding: 18px;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.07);
}

.summary-card h3 {
    margin: 0 0 8px;
    font-size: 13px;
    color: #777;
}

.summary-number {
    font-size: 24px;
    font-weight: bold;
    color: #2e7d32;
}


/* FILTER */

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

.clear-btn {
    display: inline-block;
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

.bill-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1100px;
}

.bill-table th {
    background: #2e7d32;
    color: white;
    padding: 14px;
    text-align: left;
}

.bill-table td {
    padding: 14px;
    border-bottom: 1px solid #eee;
    vertical-align: middle;
}

.bill-table tr:hover {
    background: #f9fff9;
}


/* BILL ID */

.bill-id {
    font-weight: bold;
    color: #2e7d32;
}


/* AMOUNTS */

.amount {
    font-weight: bold;
}

.supplier-money {
    color: #2e7d32;
    font-weight: bold;
}


/* STATUS */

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

.status-paid {
    background: #e8f5e9;
    color: #2e7d32;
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

@media(max-width: 1050px) {

    .summary {
        grid-template-columns: repeat(3, 1fr);
    }

}

@media(max-width: 700px) {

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
        UPVAN
    </div>

    <div class="header-right">

        <span>
            <?php
            echo htmlspecialchars($supplier['name']);
            ?>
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

        <h1>Bills & Payments</h1>

        <p>
            View your bill amounts and supplier payment status.
        </p>

    </div>


    <!-- SUMMARY -->

    <div class="summary">


        <div class="summary-card">

            <h3>Total Bills</h3>

            <div class="summary-number">

                <?php
                echo (int)$summary['total_bills'];
                ?>

            </div>

        </div>


        <div class="summary-card">

            <h3>Pending Payments</h3>

            <div class="summary-number" style="color:#e65100;">

                <?php
                echo (int)$summary['pending_bills'];
                ?>

            </div>

        </div>


        <div class="summary-card">

            <h3>Paid Payments</h3>

            <div class="summary-number" style="color:#2e7d32;">

                <?php
                echo (int)$summary['paid_bills'];
                ?>

            </div>

        </div>


        <div class="summary-card">

            <h3>Total Supplier Amount</h3>

            <div class="summary-number" style="font-size:20px;">

                ₹<?php
                echo number_format(
                    (float)$summary['total_supplier_amount'],
                    2
                );
                ?>

            </div>

        </div>


        <div class="summary-card">

            <h3>Amount Paid</h3>

            <div class="summary-number"
                 style="font-size:20px;color:#1565c0;">

                ₹<?php
                echo number_format(
                    (float)$summary['paid_amount'],
                    2
                );
                ?>

            </div>

        </div>


    </div>


    <!-- SEARCH AND FILTER -->

    <div class="filter-box">

        <form method="GET" class="filter-form">


            <input
                type="text"
                name="search"
                class="search-input"
                placeholder="Search bill ID, order ID or customer ID..."
                value="<?php
                echo htmlspecialchars($search);
                ?>"
            >


            <select name="payment_status">

                <option value="">
                    All Payment Status
                </option>

                <?php foreach ($allowed_payment_statuses as $status): ?>

                    <option
                        value="<?php echo htmlspecialchars($status); ?>"
                        <?php
                        echo $payment_status === $status
                            ? 'selected'
                            : '';
                        ?>
                    >

                        <?php echo htmlspecialchars($status); ?>

                    </option>

                <?php endforeach; ?>

            </select>


            <button type="submit">
                Search
            </button>


            <?php if ($search !== '' || $payment_status !== ''): ?>

                <a href="bills.php" class="clear-btn">
                    Clear
                </a>

            <?php endif; ?>


        </form>

    </div>


    <!-- BILL TABLE -->

    <div class="table-box">


        <?php if (
            $bills_result &&
            mysqli_num_rows($bills_result) > 0
        ): ?>


            <table class="bill-table">


                <thead>

                    <tr>

                        <th>Bill ID</th>

                        <th>Order ID</th>

                        <th>Customer ID</th>

                        <th>Bill Date</th>

                        <th>Bill Total</th>

                        <th>Supplier Amount</th>

                        <th>Payment Method</th>

                        <th>Payment Status</th>

                        <th>Payment Date</th>

                        <th>Details</th>

                    </tr>

                </thead>


                <tbody>


                    <?php while ($bill = mysqli_fetch_assoc($bills_result)): ?>


                        <tr>


                            <!-- BILL ID -->

                            <td>

                                <span class="bill-id">

                                    #

                                    <?php
                                    echo (int)$bill['bill_id'];
                                    ?>

                                </span>

                            </td>


                            <!-- ORDER ID -->

                            <td>

                                #

                                <?php
                                echo (int)$bill['order_id'];
                                ?>

                            </td>


                            <!-- CUSTOMER ID -->

                            <td>

                                Customer #

                                <?php
                                echo (int)$bill['customer_id'];
                                ?>

                            </td>


                            <!-- BILL DATE -->

                            <td>

                                <?php

                                if (!empty($bill['bill_date'])) {

                                    echo htmlspecialchars(
                                        date(
                                            'd M Y',
                                            strtotime($bill['bill_date'])
                                        )
                                    );

                                } else {

                                    echo '-';

                                }

                                ?>

                            </td>


                            <!-- BILL TOTAL -->

                            <td>

                                <span class="amount">

                                    ₹<?php
                                    echo number_format(
                                        (float)$bill['total_amount'],
                                        2
                                    );
                                    ?>

                                </span>

                            </td>


                            <!-- SUPPLIER AMOUNT -->

                            <td>

                                <span class="supplier-money">

                                    ₹<?php
                                    echo number_format(
                                        (float)$bill['supplier_amount'],
                                        2
                                    );
                                    ?>

                                </span>

                            </td>


                            <!-- PAYMENT METHOD -->

                            <td>

                                <?php

                                echo !empty($bill['payment_method'])
                                    ? htmlspecialchars($bill['payment_method'])
                                    : '-';

                                ?>

                            </td>


                            <!-- SUPPLIER PAYMENT STATUS -->

                            <td>

                                <?php

                                $status = $bill['supplier_payment_status'];

                                $status_class = strtolower($status);

                                ?>

                                <span class="status status-<?php
                                    echo htmlspecialchars($status_class);
                                ?>">

                                    <?php
                                    echo htmlspecialchars($status);
                                    ?>

                                </span>

                            </td>


                            <!-- SUPPLIER PAYMENT DATE -->

                            <td>

                                <?php

                                if (!empty($bill['supplier_payment_date'])) {

                                    echo htmlspecialchars(
                                        date(
                                            'd M Y',
                                            strtotime(
                                                $bill['supplier_payment_date']
                                            )
                                        )
                                    );

                                } else {

                                    echo '-';

                                }

                                ?>

                            </td>


                            <!-- DETAILS -->

                            <td>

                                <a
                                    href="order_details.php?id=<?php
                                    echo (int)$bill['order_id'];
                                    ?>"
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
                    💰
                </div>

                <h2>No Bills Found</h2>


                <?php if ($search !== '' || $payment_status !== ''): ?>

                    <p>
                        No bills matched your search or filter.
                    </p>

                    <a href="bills.php" class="clear-btn">
                        View All Bills
                    </a>

                <?php else: ?>

                    <p>
                        You don't have any bills yet.
                    </p>

                <?php endif; ?>


            </div>


        <?php endif; ?>


    </div>


</div>


</body>
</html>


<?php

mysqli_stmt_close($bill_stmt);

?>