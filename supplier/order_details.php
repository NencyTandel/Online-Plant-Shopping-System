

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
   GET ORDER ID
   ========================================= */

$order_id = (int) ((isset($_GET['id']) ? $_GET['id'] : 0));

if ($order_id <= 0) {
    header("Location: orders.php");
    exit();
}


/* =========================================
   GET ORDER MASTER
   ========================================= */

$order_sql = "
    SELECT
        om.order_id,
        om.customer_id,
        om.order_date,
        om.total_amount,
        om.shipping_address,
        om.order_status

    FROM order_master om

    INNER JOIN order_detail od
        ON om.order_id = od.order_id

    WHERE om.order_id = ?
    AND od.supplier_id = ?

    LIMIT 1
";

$order_stmt = mysqli_prepare(
    $conn,
    $order_sql
);

if (!$order_stmt) {
    die(
        "Database error: " .
        mysqli_error($conn)
    );
}

mysqli_stmt_bind_param(
    $order_stmt,
    "ii",
    $order_id,
    $supplier_id
);

mysqli_stmt_execute($order_stmt);

$order_result = mysqli_stmt_get_result(
    $order_stmt
);

if (
    !$order_result ||
    mysqli_num_rows($order_result) !== 1
) {
    mysqli_stmt_close($order_stmt);

    header("Location: orders.php");
    exit();
}

$order = mysqli_fetch_assoc(
    $order_result
);

mysqli_stmt_close($order_stmt);


/* =========================================
   GET ORDER DETAILS
   ========================================= */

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
        p.image

    FROM order_detail od

    INNER JOIN plant p
        ON od.plant_id = p.plant_id

    WHERE od.order_id = ?
    AND od.supplier_id = ?

    ORDER BY od.order_detail_id ASC
";

$details_stmt = mysqli_prepare(
    $conn,
    $details_sql
);

if (!$details_stmt) {
    die(
        "Database error: " .
        mysqli_error($conn)
    );
}

mysqli_stmt_bind_param(
    $details_stmt,
    "ii",
    $order_id,
    $supplier_id
);

mysqli_stmt_execute($details_stmt);

$details_result = mysqli_stmt_get_result(
    $details_stmt
);


/* =========================================
   SUPPLIER TOTAL
   ========================================= */

$supplier_total = 0;
$total_quantity = 0;

$items = [];

while (
    $item = mysqli_fetch_assoc(
        $details_result
    )
) {

    $items[] = $item;

    $supplier_total +=
        (float) $item['subtotal'];

    $total_quantity +=
        (int) $item['quantity'];
}

mysqli_stmt_close($details_stmt);


/* =========================================
   STATUS CLASS
   ========================================= */

$status_class = strtolower(
    $order['order_status']
);

$status_class = str_replace(
    ' ',
    '-',
    $status_class
);

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>
    UPVAN - Order Details
</title>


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


/* =========================================
   HEADER
   ========================================= */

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


/* =========================================
   NAVIGATION
   ========================================= */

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


/* =========================================
   CONTAINER
   ========================================= */

.container {
    max-width: 1200px;

    margin: 35px auto;

    padding: 0 20px;
}


/* =========================================
   BACK BUTTON
   ========================================= */

.back-btn {
    display: inline-block;

    margin-bottom: 20px;

    color: #2e7d32;

    text-decoration: none;

    font-weight: bold;
}

.back-btn:hover {
    text-decoration: underline;
}


/* =========================================
   PAGE TITLE
   ========================================= */

.page-title {
    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 20px;

    margin-bottom: 25px;
}

.page-title h1 {
    margin: 0;

    color: #2e7d32;
}

.order-number {
    color: #777;

    margin-top: 7px;
}


/* =========================================
   STATUS
   ========================================= */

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


/* =========================================
   INFO GRID
   ========================================= */

.info-grid {
    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 18px;

    margin-bottom: 25px;
}

.info-card {
    background: white;

    padding: 20px;

    border-radius: 10px;

    box-shadow:
        0 3px 12px
        rgba(0,0,0,0.07);
}

.info-card h3 {
    margin: 0 0 10px;

    color: #777;

    font-size: 14px;
}

.info-value {
    font-size: 18px;

    font-weight: bold;

    color: #333;
}


/* =========================================
   ADDRESS
   ========================================= */

.address-card {
    background: white;

    padding: 20px;

    border-radius: 10px;

    box-shadow:
        0 3px 12px
        rgba(0,0,0,0.07);

    margin-bottom: 25px;
}

.address-card h3 {
    margin-top: 0;

    color: #2e7d32;
}

.address {
    color: #555;

    line-height: 1.6;
}


/* =========================================
   TABLE
   ========================================= */

.table-box {
    background: white;

    border-radius: 12px;

    box-shadow:
        0 4px 15px
        rgba(0,0,0,0.08);

    overflow-x: auto;

    margin-bottom: 25px;
}

.order-table {
    width: 100%;

    border-collapse: collapse;

    min-width: 850px;
}

.order-table th {
    background: #2e7d32;

    color: white;

    padding: 14px;

    text-align: left;
}

.order-table td {
    padding: 14px;

    border-bottom:
        1px solid #eee;

    vertical-align: middle;
}

.order-table tr:hover {
    background: #f9fff9;
}


/* =========================================
   PLANT IMAGE
   ========================================= */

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

    display: flex;

    align-items: center;

    justify-content: center;

    background: #e8f5e9;

    border-radius: 8px;

    font-size: 28px;
}


/* =========================================
   PLANT NAME
   ========================================= */

.plant-name {
    font-weight: bold;

    color: #2e7d32;
}


/* =========================================
   SUMMARY
   ========================================= */

.summary-box {
    background: white;

    border-radius: 12px;

    box-shadow:
        0 4px 15px
        rgba(0,0,0,0.08);

    padding: 25px;

    display: flex;

    justify-content: flex-end;
}

.summary-content {
    width: 350px;
}

.summary-row {
    display: flex;

    justify-content: space-between;

    padding: 10px 0;

    color: #555;
}

.summary-total {
    border-top:
        2px solid #2e7d32;

    margin-top: 8px;

    padding-top: 15px;

    font-size: 20px;

    font-weight: bold;

    color: #2e7d32;
}


/* =========================================
   EMPTY
   ========================================= */

.empty {
    text-align: center;

    padding: 50px;

    color: #777;
}


/* =========================================
   MOBILE
   ========================================= */

@media(max-width: 800px) {

    .info-grid {
        grid-template-columns: 1fr;
    }

    .page-title {
        flex-direction: column;

        align-items: flex-start;
    }

}

@media(max-width: 600px) {

    .header {
        flex-direction: column;

        gap: 12px;
    }

    .summary-content {
        width: 100%;
    }

    .nav a {
        display: inline-block;

        margin-bottom: 8px;
    }

}

</style>

</head>


<body>


<!-- =========================================
     HEADER
     ========================================= -->

<header class="header">

    <div class="logo">
        🌿 UPVAN
    </div>

    <div class="header-right">

        <span>

            <?php
            echo htmlspecialchars(
                $supplier['name']
            );
            ?>

        </span>

        <a
            href="../logout.php"
            class="logout"
        >
            Logout
        </a>

    </div>

</header>


<!-- =========================================
     NAVIGATION
     ========================================= -->

<nav class="nav">

    <a href="dashboard.php">
        Dashboard
    </a>

    <a href="add_plant.php">
        Add Plant
    </a>

    <a href="manage_plants.php">
        Manage Plants
    </a>

    <a href="stock.php">
        Stock
    </a>

    <a href="orders.php">
        Orders
    </a>

    <a href="payments.php">
        Payments
    </a>

</nav>


<!-- =========================================
     MAIN
     ========================================= -->

<div class="container">


    <!-- BACK -->

    <a
        href="orders.php"
        class="back-btn"
    >
        ← Back to Orders
    </a>


    <!-- =====================================
         TITLE
         ===================================== -->

    <div class="page-title">

        <div>

            <h1>
                Order Details
            </h1>

            <div class="order-number">

                Order #

                <?php
                echo (int)
                    $order['order_id'];
                ?>

            </div>

        </div>


        <span
            class="status status-<?php
            echo htmlspecialchars(
                $status_class
            );
            ?>"
        >

            <?php
            echo htmlspecialchars(
                $order['order_status']
            );
            ?>

        </span>

    </div>


    <!-- =====================================
         ORDER INFORMATION
         ===================================== -->

    <div class="info-grid">


        <div class="info-card">

            <h3>
                Order ID
            </h3>

            <div class="info-value">

                #<?php
                echo (int)
                    $order['order_id'];
                ?>

            </div>

        </div>


        <div class="info-card">

            <h3>
                Customer ID
            </h3>

            <div class="info-value">

                #<?php
                echo (int)
                    $order['customer_id'];
                ?>

            </div>

        </div>


        <div class="info-card">

            <h3>
                Order Date
            </h3>

            <div class="info-value">

                <?php

                if (
                    !empty(
                        $order['order_date']
                    )
                ) {

                    echo htmlspecialchars(
                        date(
                            'd M Y, h:i A',
                            strtotime(
                                $order[
                                    'order_date'
                                ]
                            )
                        )
                    );

                } else {

                    echo '-';

                }

                ?>

            </div>

        </div>


    </div>


    <!-- =====================================
         SHIPPING ADDRESS
         ===================================== -->

    <div class="address-card">

        <h3>
            📍 Shipping Address
        </h3>

        <div class="address">

            <?php
            echo nl2br(
                htmlspecialchars(
                    $order[
                        'shipping_address'
                    ]
                )
            );
            ?>

        </div>

    </div>


    <!-- =====================================
         ITEMS
         ===================================== -->

    <div class="table-box">


        <?php if (
            count($items) > 0
        ): ?>


            <table class="order-table">


                <thead>

                    <tr>

                        <th>
                            Plant
                        </th>

                        <th>
                            Plant ID
                        </th>

                        <th>
                            Quantity
                        </th>

                        <th>
                            Price
                        </th>

                        <th>
                            Subtotal
                        </th>

                    </tr>

                </thead>


                <tbody>


                    <?php foreach (
                        $items as $item
                    ): ?>


                        <tr>


                            <!-- PLANT -->

                            <td>

                                <?php if (
                                    !empty(
                                        $item['image']
                                    )
                                ): ?>

                                    <img
                                        src="<?php
                                        echo htmlspecialchars(
                                            '../uploads/plants/' .
                                            $item['image']
                                        );
                                        ?>"
                                        alt="Plant"
                                        class="plant-image"
                                    >

                                <?php else: ?>

                                    <div class="no-image">
                                        🌱
                                    </div>

                                <?php endif; ?>


                                <div
                                    class="plant-name"
                                    style="margin-top:8px;"
                                >

                                    <?php
                                    echo htmlspecialchars(
                                        $item[
                                            'plant_name'
                                        ]
                                    );
                                    ?>

                                </div>

                            </td>


                            <!-- PLANT ID -->

                            <td>

                                #

                                <?php
                                echo (int)
                                    $item[
                                        'plant_id'
                                    ];
                                ?>

                            </td>


                            <!-- QUANTITY -->

                            <td>

                                <?php
                                echo (int)
                                    $item[
                                        'quantity'
                                    ];
                                ?>

                            </td>


                            <!-- PRICE -->

                            <td>

                                ₹<?php
                                echo number_format(
                                    (float)
                                    $item['price'],
                                    2
                                );
                                ?>

                            </td>


                            <!-- SUBTOTAL -->

                            <td>

                                <strong>

                                    ₹<?php
                                    echo number_format(
                                        (float)
                                        $item['subtotal'],
                                        2
                                    );
                                    ?>

                                </strong>

                            </td>


                        </tr>


                    <?php endforeach; ?>


                </tbody>

            </table>


        <?php else: ?>


            <div class="empty">

                <h2>
                    No Items Found
                </h2>

                <p>
                    No order details are available
                    for this supplier.
                </p>

            </div>


        <?php endif; ?>


    </div>


    <!-- =====================================
         SUMMARY
         ===================================== -->

    <div class="summary-box">

        <div class="summary-content">


            <div class="summary-row">

                <span>
                    Total Items
                </span>

                <strong>

                    <?php
                    echo count($items);
                    ?>

                </strong>

            </div>


            <div class="summary-row">

                <span>
                    Total Quantity
                </span>

                <strong>

                    <?php
                    echo $total_quantity;
                    ?>

                </strong>

            </div>


            <div class="summary-row">

                <span>
                    Overall Order Total
                </span>

                <strong>

                    ₹<?php
                    echo number_format(
                        (float)
                        $order[
                            'total_amount'
                        ],
                        2
                    );
                    ?>

                </strong>

            </div>


            <div class="summary-row summary-total">

                <span>
                    Your Total
                </span>

                <span>

                    ₹<?php
                    echo number_format(
                        $supplier_total,
                        2
                    );
                    ?>

                </span>

            </div>


        </div>

    </div>


</div>


</body>

</html>

