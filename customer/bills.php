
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
    SELECT customer_id, name, email, phone, address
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
   CART COUNT
   ========================================= */

$cart_count = 0;

$cart_sql = "
    SELECT COALESCE(SUM(cd.quantity), 0) AS total
    FROM cart_mast cm
    INNER JOIN cart_detail cd
        ON cd.cart_id = cm.cart_id
    WHERE cm.customer_id = ?
    AND cm.status = 'Active'
";

$cart_stmt = mysqli_prepare($conn, $cart_sql);

if ($cart_stmt) {

    mysqli_stmt_bind_param(
        $cart_stmt,
        "i",
        $customer_id
    );

    mysqli_stmt_execute($cart_stmt);

    $cart_result = mysqli_stmt_get_result($cart_stmt);

    if ($cart_result) {

        $cart_data = mysqli_fetch_assoc($cart_result);

        $cart_count = (int)$cart_data['total'];
    }

    mysqli_stmt_close($cart_stmt);
}


/* =========================================
   GET ALL CUSTOMER ORDERS
   ========================================= */

$orders_sql = "
    SELECT
        order_id,
        order_date,
        total_amount
    FROM order_mast
    WHERE customer_id = ?
    ORDER BY order_id DESC
";

$orders_stmt = mysqli_prepare($conn, $orders_sql);

if (!$orders_stmt) {
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param(
    $orders_stmt,
    "i",
    $customer_id
);

mysqli_stmt_execute($orders_stmt);

$orders_result = mysqli_stmt_get_result($orders_stmt);

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>UPVAN - My Bills</title>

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

        .bill-box {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            margin-bottom: 30px;
        }

        .bill-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #e8f5e9;
            padding-bottom: 20px;
            margin-bottom: 20px;
        }

        .bill-logo {
            color: #2e7d32;
            font-size: 27px;
            font-weight: bold;
        }

        .bill-title {
            text-align: right;
        }

        .bill-title h2 {
            color: #333;
            margin-bottom: 5px;
        }

        .bill-title p {
            color: #777;
            margin: 0;
        }

        .customer-details {
            background: #f5faf5;
            padding: 18px;
            border-radius: 8px;
            margin-bottom: 25px;
        }

        .customer-details h3 {
            color: #2e7d32;
            margin-bottom: 12px;
        }

        .customer-details p {
            margin: 5px 0;
            color: #555;
        }

        .bill-table {
            width: 100%;
            border-collapse: collapse;
        }

        .bill-table th {
            background: #2e7d32;
            color: white;
            padding: 13px;
            text-align: left;
        }

        .bill-table td {
            padding: 13px;
            border-bottom: 1px solid #eee;
        }

        .bill-total {
            display: flex;
            justify-content: flex-end;
            margin-top: 20px;
        }

        .total-box {
            background: #e8f5e9;
            color: #2e7d32;
            padding: 15px 25px;
            border-radius: 8px;
            font-size: 21px;
            font-weight: bold;
        }

        .print-button {
            border: none;
            background: #2e7d32;
            color: white;
            padding: 11px 20px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: bold;
            margin-top: 20px;
        }

        .print-button:hover {
            background: #1b5e20;
        }

        .empty-bills {
            background: white;
            padding: 60px 20px;
            text-align: center;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            color: #777;
        }

        .empty-icon {
            font-size: 55px;
            margin-bottom: 15px;
        }

        .back-button {
            display: inline-block;
            background: #2e7d32;
            color: white;
            padding: 10px 18px;
            border-radius: 7px;
            text-decoration: none;
            font-weight: bold;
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

            .bill-header {
                flex-direction: column;
                gap: 15px;
            }

            .bill-title {
                text-align: left;
            }

            .bill-box {
                overflow-x: auto;
            }

        }

        @media print {

            .customer-header,
            .customer-nav,
            .page-heading,
            .print-button {
                display: none;
            }

            body {
                background: white;
            }

            .bill-box {
                box-shadow: none;
                margin: 0;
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
            echo htmlspecialchars($customer['name']);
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

    <div class="page-heading">

        <h1>
            🧾 My Bills
        </h1>

        <a
            href="orders.php"
            class="back-button"
        >
            ← My Orders
        </a>

    </div>


    <?php if (
        $orders_result
        &&
        mysqli_num_rows($orders_result) > 0
    ): ?>


        <?php while (
            $order = mysqli_fetch_assoc($orders_result)
        ): ?>


            <?php

            /* =================================
               GET ITEMS FOR THIS ORDER
               ================================= */

            $detail_sql = "
                SELECT
                    od.quantity,
                    od.price,
                    od.subtotal,
                    p.plant_name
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
                $order['order_id']
            );

            mysqli_stmt_execute($detail_stmt);

            $detail_result =
                mysqli_stmt_get_result(
                    $detail_stmt
                );

            ?>


            <!-- =================================
                 BILL
                 ================================= -->

            <div class="bill-box">


                <div class="bill-header">

                    <div>

                        <div class="bill-logo">
                            🌿 UPVAN
                        </div>

                        <p>
                            Plant Nursery
                        </p>

                    </div>


                    <div class="bill-title">

                        <h2>
                            BILL
                        </h2>

                        <p>
                            Order #<?php
                            echo $order['order_id'];
                            ?>
                        </p>

                        <p>

                            <?php
                            echo date(
                                'd-m-Y',
                                strtotime(
                                    $order['order_date']
                                )
                            );
                            ?>

                        </p>

                    </div>

                </div>


                <!-- CUSTOMER -->

                <div class="customer-details">

                    <h3>
                        Customer Details
                    </h3>

                    <p>

                        <strong>Name:</strong>

                        <?php
                        echo htmlspecialchars(
                            $customer['name']
                        );
                        ?>

                    </p>


                    <p>

                        <strong>Email:</strong>

                        <?php
                        echo htmlspecialchars(
                            $customer['email']
                        );
                        ?>

                    </p>


                    <?php if (!empty($customer['phone'])): ?>

                        <p>

                            <strong>Phone:</strong>

                            <?php
                            echo htmlspecialchars(
                                $customer['phone']
                            );
                            ?>

                        </p>

                    <?php endif; ?>


                    <?php if (!empty($customer['address'])): ?>

                        <p>

                            <strong>Address:</strong>

                            <?php
                            echo htmlspecialchars(
                                $customer['address']
                            );
                            ?>

                        </p>

                    <?php endif; ?>

                </div>


                <!-- BILL ITEMS -->

                <table class="bill-table">

                    <thead>

                        <tr>

                            <th>
                                #
                            </th>

                            <th>
                                Plant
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

                        <?php

                        $number = 1;

                        while (
                            $item =
                            mysqli_fetch_assoc(
                                $detail_result
                            )
                        ):

                        ?>

                            <tr>

                                <td>
                                    <?php
                                    echo $number++;
                                    ?>
                                </td>

                                <td>

                                    <?php
                                    echo htmlspecialchars(
                                        $item['plant_name']
                                    );
                                    ?>

                                </td>

                                <td>

                                    <?php
                                    echo (int)$item['quantity'];
                                    ?>

                                </td>

                                <td>

                                    ₹<?php
                                    echo number_format(
                                        (float)$item['price'],
                                        2
                                    );
                                    ?>

                                </td>

                                <td>

                                    ₹<?php
                                    echo number_format(
                                        (float)$item['subtotal'],
                                        2
                                    );
                                    ?>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    </tbody>

                </table>


                <!-- TOTAL -->

                <div class="bill-total">

                    <div class="total-box">

                        Total Amount:

                        ₹<?php
                        echo number_format(
                            (float)$order['total_amount'],
                            2
                        );
                        ?>

                    </div>

                </div>


                <button
                    type="button"
                    class="print-button"
                    onclick="window.print();"
                >
                    🖨 Print Bill
                </button>


            </div>


            <?php

            mysqli_stmt_close($detail_stmt);

            ?>


        <?php endwhile; ?>


    <?php else: ?>


        <div class="empty-bills">

            <div class="empty-icon">
                🧾
            </div>

            <h2>
                No Bills Available
            </h2>

            <p>
                Your bill will appear here after you place an order.
            </p>

            <br>

            <a
                href="plants.php"
                class="back-button"
            >
                Browse Plants
            </a>

        </div>


    <?php endif; ?>


</main>

</body>

</html>


