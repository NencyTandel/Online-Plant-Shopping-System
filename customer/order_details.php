<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../database.php';


/* =========================================
   CHECK CUSTOMER LOGIN
   ========================================= */

if (!isset($_SESSION['login_id']) || $_SESSION['role'] !== 'customer') {
    header("Location: ../login.php");
    exit();
}

$login_id = $_SESSION['login_id'];


/* =========================================
   GET CUSTOMER
   ========================================= */

$customer_sql = "
    SELECT customer_id, name, email
    FROM customer
    WHERE login_id = ?
    LIMIT 1
";

$customer_stmt = mysqli_prepare($conn, $customer_sql);

if (!$customer_stmt) {
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param(
    $customer_stmt,
    "i",
    $login_id
);

mysqli_stmt_execute($customer_stmt);

$customer_result = mysqli_stmt_get_result($customer_stmt);

if (mysqli_num_rows($customer_result) !== 1) {
    session_destroy();
    header("Location: ../login.php");
    exit();
}

$customer = mysqli_fetch_assoc($customer_result);

$customer_id = $customer['customer_id'];

mysqli_stmt_close($customer_stmt);


/* =========================================
   GET ORDER ID
   ========================================= */

$order_id = isset($_GET['order_id'])
    ? (int)$_GET['order_id']
    : 0;


if ($order_id <= 0) {
    header("Location: orders.php");
    exit();
}


/* =========================================
   GET ORDER MASTER
   ========================================= */

$order_sql = "
    SELECT
        order_id,
        customer_id,
        order_date,
        total_amount
    FROM order_master
    WHERE order_id = ?
      AND customer_id = ?
    LIMIT 1
";

$order_stmt = mysqli_prepare(
    $conn,
    $order_sql
);

if (!$order_stmt) {
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param(
    $order_stmt,
    "ii",
    $order_id,
    $customer_id
);

mysqli_stmt_execute($order_stmt);

$order_result = mysqli_stmt_get_result(
    $order_stmt
);


if (mysqli_num_rows($order_result) !== 1) {

    mysqli_stmt_close($order_stmt);

    header("Location: orders.php");
    exit();
}

$order = mysqli_fetch_assoc($order_result);

mysqli_stmt_close($order_stmt);


/* =========================================
   GET ORDER DETAILS
   ========================================= */

$detail_sql = "
    SELECT
        od.order_detail_id,
        od.order_id,
        od.plant_id,
        od.quantity,
        od.price,
        od.subtotal,
        p.plant_name,
        p.image
    FROM order_detail od

    INNER JOIN plant p
        ON od.plant_id = p.plant_id

    WHERE od.order_id = ?

    ORDER BY od.order_detail_id ASC
";

$detail_stmt = mysqli_prepare(
    $conn,
    $detail_sql
);

if (!$detail_stmt) {
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param(
    $detail_stmt,
    "i",
    $order_id
);

mysqli_stmt_execute($detail_stmt);

$detail_result = mysqli_stmt_get_result(
    $detail_stmt
);

$order_items = [];

while ($row = mysqli_fetch_assoc($detail_result)) {
    $order_items[] = $row;
}

mysqli_stmt_close($detail_stmt);


/* =========================================
   CART COUNT
   ========================================= */

$cart_count = 0;

$cart_count_sql = "
    SELECT COALESCE(SUM(quantity), 0) AS total
    FROM cart
    WHERE customer_id = ?
";

$cart_count_stmt = mysqli_prepare(
    $conn,
    $cart_count_sql
);

mysqli_stmt_bind_param(
    $cart_count_stmt,
    "i",
    $customer_id
);

mysqli_stmt_execute($cart_count_stmt);

$cart_count_result =
    mysqli_stmt_get_result(
        $cart_count_stmt
    );

if ($cart_count_result) {

    $cart_data =
        mysqli_fetch_assoc(
            $cart_count_result
        );

    $cart_count =
        (int)$cart_data['total'];
}

mysqli_stmt_close($cart_count_stmt);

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

    <link
        rel="stylesheet"
        href="../style.css"
    >

    <style>

        .customer-header {
            background: #2e7d32;
            color: white;
            padding: 18px 6%;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .customer-logo {
            font-size: 25px;
            font-weight: bold;
        }

        .customer-user {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .logout-btn {
            background: white;
            color: #2e7d32;
            padding: 9px 17px;
            border-radius: 7px;
            text-decoration: none;
            font-weight: bold;
        }

        .customer-nav {
            background: #1b5e20;
            padding: 13px 6%;
        }

        .customer-nav a {
            color: white;
            text-decoration: none;
            margin-right: 25px;
            font-size: 14px;
        }

        .customer-nav a:hover {
            color: #c8e6c9;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        .page-heading h1 {
            color: #2e7d32;
        }

        .back-button {
            background: #2e7d32;
            color: white;
            padding: 10px 17px;
            border-radius: 7px;
            text-decoration: none;
            font-weight: bold;
        }

        .order-info {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            margin-bottom: 25px;
        }

        .order-info h2 {
            color: #2e7d32;
            margin-bottom: 20px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }

        .info-item {
            background: #f5faf5;
            padding: 15px;
            border-radius: 8px;
        }

        .info-label {
            color: #777;
            font-size: 13px;
            margin-bottom: 5px;
        }

        .info-value {
            color: #333;
            font-size: 16px;
            font-weight: bold;
        }

        .order-items {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .order-items h2 {
            color: #2e7d32;
            margin-bottom: 20px;
        }

        .item-table {
            width: 100%;
            border-collapse: collapse;
        }

        .item-table th {
            background: #2e7d32;
            color: white;
            padding: 13px;
            text-align: left;
        }

        .item-table td {
            padding: 13px;
            border-bottom: 1px solid #eee;
            vertical-align: middle;
        }

        .item-image {
            width: 65px;
            height: 60px;
            object-fit: cover;
            border-radius: 7px;
        }

        .no-image {
            width: 65px;
            height: 60px;
            background: #e8f5e9;
            display: flex;
            justify-content: center;
            align-items: center;
            border-radius: 7px;
            font-size: 28px;
        }

        .plant-name {
            color: #2e7d32;
            font-weight: bold;
        }

        .order-total-row {
            display: flex;
            justify-content: flex-end;
            padding-top: 20px;
        }

        .total-box {
            background: #e8f5e9;
            padding: 15px 25px;
            border-radius: 8px;
            font-size: 20px;
            font-weight: bold;
            color: #2e7d32;
        }

        .empty-items {
            text-align: center;
            color: #777;
            padding: 30px;
        }

        @media (max-width: 700px) {

            .customer-header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }

            .customer-nav a {
                display: inline-block;
                margin-bottom: 8px;
            }

            .page-heading {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }

            .info-grid {
                grid-template-columns: 1fr;
            }

            .order-items {
                overflow-x: auto;
            }

        }

    </style>

</head>

<body>


<!-- =========================================
     HEADER
     ========================================= -->

<header class="customer-header">

    <div class="customer-logo">
        🌿 UPVAN
    </div>

    <div class="customer-user">

        <span>

            Welcome,
            <?php
            echo htmlspecialchars(
                $customer['name']
            );
            ?>

        </span>

        <a
            href="../logout.php"
            class="logout-btn"
        >
            Logout
        </a>

    </div>

</header>


<!-- =========================================
     NAVIGATION
     ========================================= -->

<nav class="customer-nav">

    <a href="dashboard.php">
        Dashboard
    </a>

    <a href="plants.php">
        Browse Plants
    </a>

    <a href="cart.php">
        Cart (<?php echo $cart_count; ?>)
    </a>

    <a href="orders.php">
        My Orders
    </a>

    <a href="bills.php">
        My Bills
    </a>

    <a href="reviews.php">
        My Reviews
    </a>

</nav>


<!-- =========================================
     MAIN
     ========================================= -->

<main class="container">


    <!-- PAGE HEADING -->

    <div class="page-heading">

        <h1>
            📦 Order Details
        </h1>

        <a
            href="orders.php"
            class="back-button"
        >
            ← Back to Orders
        </a>

    </div>


    <!-- =====================================
         ORDER INFORMATION
         ===================================== -->

    <div class="order-info">

        <h2>
            Order #<?php echo $order['order_id']; ?>
        </h2>


        <div class="info-grid">


            <div class="info-item">

                <div class="info-label">
                    Order ID
                </div>

                <div class="info-value">
                    #<?php
                    echo $order['order_id'];
                    ?>
                </div>

            </div>


            <div class="info-item">

                <div class="info-label">
                    Order Date
                </div>

                <div class="info-value">

                    <?php
                    echo date(
                        'd-m-Y H:i',
                        strtotime(
                            $order['order_date']
                        )
                    );
                    ?>

                </div>

            </div>


            <div class="info-item">

                <div class="info-label">
                    Customer
                </div>

                <div class="info-value">

                    <?php
                    echo htmlspecialchars(
                        $customer['name']
                    );
                    ?>

                </div>

            </div>

        </div>

    </div>


    <!-- =====================================
         ORDER ITEMS
         ===================================== -->

    <div class="order-items">

        <h2>
            Ordered Plants
        </h2>


        <?php if (count($order_items) > 0): ?>


            <table class="item-table">

                <thead>

                    <tr>

                        <th>
                            Plant
                        </th>

                        <th>
                            Plant Name
                        </th>

                        <th>
                            Price
                        </th>

                        <th>
                            Quantity
                        </th>

                        <th>
                            Subtotal
                        </th>

                    </tr>

                </thead>


                <tbody>


                    <?php foreach (
                        $order_items as $item
                    ): ?>


                        <tr>


                            <!-- IMAGE -->

                            <td>

                                <?php
                                if (
                                    !empty(
                                        $item['image']
                                    )
                                ):
                                ?>

                                    <img
                                        src="../uploads/plants/<?php
                                        echo htmlspecialchars(
                                            $item['image']
                                        );
                                        ?>"
                                        alt="<?php
                                        echo htmlspecialchars(
                                            $item['plant_name']
                                        );
                                        ?>"
                                        class="item-image"
                                    >

                                <?php else: ?>

                                    <div class="no-image">
                                        🌱
                                    </div>

                                <?php endif; ?>

                            </td>


                            <!-- NAME -->

                            <td>

                                <span class="plant-name">

                                    <?php
                                    echo htmlspecialchars(
                                        $item['plant_name']
                                    );
                                    ?>

                                </span>

                            </td>


                            <!-- PRICE -->

                            <td>

                                ₹<?php
                                echo number_format(
                                    (float)$item['price'],
                                    2
                                );
                                ?>

                            </td>


                            <!-- QUANTITY -->

                            <td>

                                <?php
                                echo (int)$item['quantity'];
                                ?>

                            </td>


                            <!-- SUBTOTAL -->

                            <td>

                                <strong>

                                    ₹<?php
                                    echo number_format(
                                        (float)$item['subtotal'],
                                        2
                                    );
                                    ?>

                                </strong>

                            </td>


                        </tr>


                    <?php endforeach; ?>


                </tbody>

            </table>


            <!-- TOTAL -->

            <div class="order-total-row">

                <div class="total-box">

                    Total:

                    ₹<?php
                    echo number_format(
                        (float)$order['total_amount'],
                        2
                    );
                    ?>

                </div>

            </div>


        <?php else: ?>


            <div class="empty-items">

                No items found for this order.

            </div>


        <?php endif; ?>


    </div>


</main>

</body>

</html>


