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

if (
    !isset($_SESSION['login_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'customer'
) {
    header("Location: ../login.php");
    exit();
}

$login_id = (int)$_SESSION['login_id'];

/* =========================================
   GET CUSTOMER DETAILS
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

mysqli_stmt_bind_param($customer_stmt, "i", $login_id);
mysqli_stmt_execute($customer_stmt);

$customer_result = mysqli_stmt_get_result($customer_stmt);

if (!$customer_result || mysqli_num_rows($customer_result) !== 1) {
    mysqli_stmt_close($customer_stmt);
    session_destroy();
    header("Location: ../login.php");
    exit();
}

$customer = mysqli_fetch_assoc($customer_result);
$customer_id = (int)$customer['customer_id'];

mysqli_stmt_close($customer_stmt);


/* =========================================
   VARIABLES
========================================= */

$message = "";
$message_type = "";
$new_order_id = 0;


/* =========================================
   PLACE COD ORDER
========================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['place_order'])
) {

    /* =====================================
       GET CART + CURRENT ACTIVE OFFER
    ===================================== */

    $cart_sql = "
        SELECT
            cd.cart_detail_id,
            cd.plant_id,
            cd.quantity,
            cd.price AS cart_price,
            cd.subtotal,

            p.plant_name,
            p.price AS original_price,
            p.stock_quantity,
            p.status,
            p.supplier_id,

            o.discount_type,
            o.discount_value

        FROM cart_mast cm

        INNER JOIN cart_detail cd
            ON cm.cart_id = cd.cart_id

        INNER JOIN plant p
            ON cd.plant_id = p.plant_id

        LEFT JOIN offers o
            ON p.offer_id = o.offer_id
            AND o.status = 'Active'
            AND CURDATE() BETWEEN o.start_date AND o.end_date

        WHERE cm.customer_id = ?
          AND cm.status = 'Active'

        ORDER BY cd.cart_detail_id ASC
    ";

    $cart_stmt = mysqli_prepare($conn, $cart_sql);

    if (!$cart_stmt) {

        $message = "Database error: " . mysqli_error($conn);
        $message_type = "error";

    } else {

        mysqli_stmt_bind_param($cart_stmt, "i", $customer_id);
        mysqli_stmt_execute($cart_stmt);

        $cart_result = mysqli_stmt_get_result($cart_stmt);
        $cart_items = [];

        if ($cart_result) {
            while ($row = mysqli_fetch_assoc($cart_result)) {
                $cart_items[] = $row;
            }
        }

        mysqli_stmt_close($cart_stmt);


        /* =================================
           CHECK CART
        ================================= */

        if (count($cart_items) === 0) {

            $message = "Your cart is empty.";
            $message_type = "error";

        } else {

            $valid_order = true;
            $order_total = 0;

            /* =================================
               CALCULATE FINAL PRICE
            ================================= */

            foreach ($cart_items as $index => $item) {

                if ($item['status'] !== 'Available') {

                    $valid_order = false;
                    $message = $item['plant_name'] . " is currently unavailable.";
                    break;
                }

                if (
                    !isset($item['supplier_id']) ||
                    (int)$item['supplier_id'] <= 0
                ) {

                    $valid_order = false;
                    $message = "Supplier information is missing for " .
                               $item['plant_name'] . ".";
                    break;
                }

                $quantity = (int)$item['quantity'];

                if ($quantity <= 0) {

                    $valid_order = false;
                    $message = "Invalid quantity for " .
                               $item['plant_name'] . ".";
                    break;
                }

                if ((int)$item['stock_quantity'] < $quantity) {

                    $valid_order = false;
                    $message = "Not enough stock available for " .
                               $item['plant_name'] . ".";
                    break;
                }

                $original_price = (float)$item['original_price'];
                $selling_price = $original_price;

                /* APPLY OFFER */

                if (
                    !empty($item['discount_type']) &&
                    isset($item['discount_value'])
                ) {

                    $discount_value = (float)$item['discount_value'];

                    if ($item['discount_type'] === 'Percentage') {

                        $selling_price =
                            $original_price -
                            ($original_price * $discount_value / 100);

                    } elseif (
                        in_array(
                            $item['discount_type'],
                            ['Fixed', 'Amount', 'Flat'],
                            true
                        )
                    ) {

                        $selling_price = $original_price - $discount_value;
                    }
                }

                if ($selling_price < 0) {
                    $selling_price = 0;
                }

                $selling_price = round($selling_price, 2);

                $item_subtotal = round(
                    $selling_price * $quantity,
                    2
                );

                $cart_items[$index]['selling_price'] = $selling_price;
                $cart_items[$index]['subtotal'] = $item_subtotal;

                $order_total += $item_subtotal;
            }

            $order_total = round($order_total, 2);


            /* =================================
               CREATE ORDER
            ================================= */

            if ($valid_order) {

                mysqli_begin_transaction($conn);

                try {

                    /* =================================
                       1. CREATE ORDER MASTER

                       Actual table: order_mast
                    ================================= */

                    $order_master_sql = "
                        INSERT INTO order_mast
                        (
                            customer_id,
                            order_date,
                            total_amount,
                            shipping_address
                        )
                        VALUES (?, NOW(), ?, ?)
                    ";

                    $order_master_stmt = mysqli_prepare(
                        $conn,
                        $order_master_sql
                    );

                    if (!$order_master_stmt) {
                        throw new Exception(mysqli_error($conn));
                    }

                    $shipping_address = trim(
                        isset($customer['address'])
                            ? $customer['address']
                            : ''
                    );

                    if ($shipping_address === '') {
                        $shipping_address = 'Not Provided';
                    }

                    mysqli_stmt_bind_param(
                        $order_master_stmt,
                        "ids",
                        $customer_id,
                        $order_total,
                        $shipping_address
                    );

                    if (!mysqli_stmt_execute($order_master_stmt)) {
                        throw new Exception(
                            mysqli_stmt_error($order_master_stmt)
                        );
                    }

                    $new_order_id = mysqli_insert_id($conn);

                    mysqli_stmt_close($order_master_stmt);

                    if ($new_order_id <= 0) {
                        throw new Exception("Unable to create order ID.");
                    }


                    /* =================================
                       2. PREPARE ORDER DETAIL
                    ================================= */

                    $detail_sql = "
                        INSERT INTO order_detail
                        (
                            order_id,
                            plant_id,
                            supplier_id,
                            quantity,
                            price,
                            subtotal
                        )
                        VALUES (?, ?, ?, ?, ?, ?)
                    ";

                    $detail_stmt = mysqli_prepare($conn, $detail_sql);

                    if (!$detail_stmt) {
                        throw new Exception(mysqli_error($conn));
                    }


                    /* =================================
                       3. PREPARE STOCK UPDATE
                    ================================= */

                    $stock_sql = "
                        UPDATE plant
                        SET stock_quantity = stock_quantity - ?
                        WHERE plant_id = ?
                          AND stock_quantity >= ?
                    ";

                    $stock_stmt = mysqli_prepare($conn, $stock_sql);

                    if (!$stock_stmt) {
                        throw new Exception(mysqli_error($conn));
                    }


                    /* =================================
                       4. INSERT ORDER ITEMS + REDUCE STOCK
                    ================================= */

                    foreach ($cart_items as $item) {

                        $plant_id = (int)$item['plant_id'];
                        $supplier_id = (int)$item['supplier_id'];
                        $quantity = (int)$item['quantity'];
                        $price = (float)$item['selling_price'];
                        $subtotal = (float)$item['subtotal'];

                        /* INSERT ORDER DETAIL */

                        mysqli_stmt_bind_param(
                            $detail_stmt,
                            "iiiidd",
                            $new_order_id,
                            $plant_id,
                            $supplier_id,
                            $quantity,
                            $price,
                            $subtotal
                        );

                        if (!mysqli_stmt_execute($detail_stmt)) {
                            throw new Exception(
                                mysqli_stmt_error($detail_stmt)
                            );
                        }

                        /* REDUCE STOCK */

                        mysqli_stmt_bind_param(
                            $stock_stmt,
                            "iii",
                            $quantity,
                            $plant_id,
                            $quantity
                        );

                        if (!mysqli_stmt_execute($stock_stmt)) {
                            throw new Exception(
                                mysqli_stmt_error($stock_stmt)
                            );
                        }

                        if (mysqli_stmt_affected_rows($stock_stmt) <= 0) {
                            throw new Exception(
                                "Stock could not be updated for " .
                                $item['plant_name'] . "."
                            );
                        }
                    }

                    mysqli_stmt_close($detail_stmt);
                    mysqli_stmt_close($stock_stmt);


                    /* =================================
                       5. BILL CALCULATION
                    ================================= */

                    $subtotal = round($order_total, 2);
                    $discount_amount = 0.00;
                    $delivery_charge = 0.00;

                    $total_amount = round(
                        $subtotal - $discount_amount + $delivery_charge,
                        2
                    );


                    /* =================================
                       6. ADMIN COMMISSION = 20%
                    ================================= */

                    $admin_commission = round(
                        $total_amount * 0.20,
                        2
                    );

                    /* SUPPLIER = 80% */

                    $supplier_amount = round(
                        $total_amount * 0.80,
                        2
                    );

                    $amount_check = round(
                        $supplier_amount + $admin_commission,
                        2
                    );

                    if ($amount_check != round($total_amount, 2)) {
                        throw new Exception("Bill amount calculation failed.");
                    }


                    /* =================================
                       7. CREATE BILL
                    ================================= */

                    $bill_sql = "
                        INSERT INTO bill
                        (
                            order_id,
                            customer_id,
                            bill_date,
                            subtotal,
                            discount_amount,
                            delivery_charge,
                            total_amount,
                            supplier_amount,
                            admin_commission,
                            supplier_payment_status,
                            supplier_payment_date
                        )
                        VALUES
                        (
                            ?,
                            ?,
                            NOW(),
                            ?,
                            ?,
                            ?,
                            ?,
                            ?,
                            ?,
                            'Pending',
                            NULL
                        )
                    ";

                    $bill_stmt = mysqli_prepare($conn, $bill_sql);

                    if (!$bill_stmt) {
                        throw new Exception(mysqli_error($conn));
                    }

                    mysqli_stmt_bind_param(
                        $bill_stmt,
                        "iidddddd",
                        $new_order_id,
                        $customer_id,
                        $subtotal,
                        $discount_amount,
                        $delivery_charge,
                        $total_amount,
                        $supplier_amount,
                        $admin_commission
                    );

                    if (!mysqli_stmt_execute($bill_stmt)) {
                        throw new Exception(mysqli_stmt_error($bill_stmt));
                    }

                    mysqli_stmt_close($bill_stmt);


                    /* =================================
                       8. CLEAR CART DETAILS
                    ================================= */

                    $clear_cart_sql = "
                        DELETE cd
                        FROM cart_detail cd

                        INNER JOIN cart_mast cm
                            ON cd.cart_id = cm.cart_id

                        WHERE cm.customer_id = ?
                          AND cm.status = 'Active'
                    ";

                    $clear_cart_stmt = mysqli_prepare(
                        $conn,
                        $clear_cart_sql
                    );

                    if (!$clear_cart_stmt) {
                        throw new Exception(mysqli_error($conn));
                    }

                    mysqli_stmt_bind_param(
                        $clear_cart_stmt,
                        "i",
                        $customer_id
                    );

                    if (!mysqli_stmt_execute($clear_cart_stmt)) {
                        throw new Exception(
                            mysqli_stmt_error($clear_cart_stmt)
                        );
                    }

                    mysqli_stmt_close($clear_cart_stmt);


                    /* =================================
                       9. COMMIT TRANSACTION
                    ================================= */

                    if (!mysqli_commit($conn)) {
                        throw new Exception(
                            "Unable to complete order transaction."
                        );
                    }

                    $message =
                        "COD order placed successfully! Your Order ID is #" .
                        $new_order_id .
                        ". Bill generated successfully.";

                    $message_type = "success";

                } catch (Exception $e) {

                    mysqli_rollback($conn);

                    $new_order_id = 0;

                    $message = "Unable to place order: " . $e->getMessage();
                    $message_type = "error";
                }
            }
        }
    }
}


/* =========================================
   GET CURRENT CART TOTAL
========================================= */

$cart_count = 0;
$cart_total = 0;

$cart_total_sql = "
    SELECT
        COALESCE(SUM(cd.quantity), 0) AS total_items,
        COALESCE(SUM(cd.subtotal), 0) AS total_amount

    FROM cart_mast cm

    LEFT JOIN cart_detail cd
        ON cm.cart_id = cd.cart_id

    WHERE cm.customer_id = ?
      AND cm.status = 'Active'
";

$cart_total_stmt = mysqli_prepare($conn, $cart_total_sql);

if (!$cart_total_stmt) {
    die("Cart database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($cart_total_stmt, "i", $customer_id);
mysqli_stmt_execute($cart_total_stmt);

$cart_total_result = mysqli_stmt_get_result($cart_total_stmt);

if ($cart_total_result) {

    $cart_data = mysqli_fetch_assoc($cart_total_result);

    $cart_count = (int)$cart_data['total_items'];
    $cart_total = (float)$cart_data['total_amount'];
}

mysqli_stmt_close($cart_total_stmt);


/* =========================================
   GET CUSTOMER ORDERS

   Actual table: order_mast
========================================= */

$orders_sql = "
    SELECT
        order_id,
        order_date,
        total_amount,
        order_status

    FROM order_mast

    WHERE customer_id = ?

    ORDER BY order_id DESC
";

$orders_stmt = mysqli_prepare($conn, $orders_sql);

if (!$orders_stmt) {
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($orders_stmt, "i", $customer_id);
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

    <title>UPVAN - My Orders</title>

    <link rel="stylesheet" href="../style.css">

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

        .cart-button {
            background: #2e7d32;
            color: white;
            text-decoration: none;
            padding: 11px 18px;
            border-radius: 7px;
            font-weight: bold;
        }

        .place-order-box {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            margin-bottom: 30px;
        }

        .place-order-box h2 {
            color: #2e7d32;
            margin-bottom: 10px;
        }

        .place-order-box p {
            color: #666;
        }

        .cod-box {
            background: #fff8e1;
            color: #795548;
            border-left: 5px solid #ff9800;
            padding: 12px 15px;
            border-radius: 6px;
            margin: 15px 0;
        }

        .commission-info {
            background: #f1f8f3;
            padding: 12px 15px;
            border-radius: 7px;
            color: #555;
            font-size: 13px;
            margin-bottom: 15px;
        }

        .order-total {
            font-size: 22px;
            font-weight: bold;
            color: #2e7d32;
            margin: 15px 0;
        }

        .place-order-btn {
            border: none;
            background: #2e7d32;
            color: white;
            padding: 13px 25px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }

        .place-order-btn:hover {
            background: #1b5e20;
        }

        .orders-box {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .orders-box h2 {
            color: #2e7d32;
            margin-bottom: 20px;
        }

        .order-table {
            width: 100%;
            border-collapse: collapse;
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
        }

        .order-table tr:hover {
            background: #f5faf5;
        }

        .order-status {
            display: inline-block;
            background: #e8f5e9;
            color: #2e7d32;
            padding: 6px 10px;
            border-radius: 15px;
            font-size: 13px;
            font-weight: bold;
        }

        .view-order {
            display: inline-block;
            background: #e8f5e9;
            color: #2e7d32;
            padding: 7px 11px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: bold;
            font-size: 13px;
        }

        .empty-orders {
            text-align: center;
            padding: 45px;
            color: #777;
        }

        .empty-orders-icon {
            font-size: 55px;
            margin-bottom: 12px;
        }

        .success-message {
            background: #e8f5e9;
            color: #2e7d32;
            padding: 14px 18px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .error-message {
            background: #ffebee;
            color: #c62828;
            padding: 14px 18px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        @media (max-width: 700px) {

            .customer-header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }

            .page-heading {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }

            .customer-nav a {
                display: inline-block;
                margin-bottom: 8px;
            }

            .orders-box {
                overflow-x: auto;
            }
        }

    </style>

</head>

<body>

<header class="customer-header">

    <div class="customer-logo">
        🌿 UPVAN
    </div>

    <div class="customer-user">

        <span>
            Welcome,
            <?php echo htmlspecialchars($customer['name']); ?>
        </span>

        <a href="../logout.php" class="logout-btn">
            Logout
        </a>

    </div>

</header>


<nav class="customer-nav">

    <a href="dashboard.php">Dashboard</a>
    <a href="plants.php">Browse Plants</a>
    <a href="cart.php">Cart (<?php echo $cart_count; ?>)</a>
    <a href="orders.php">My Orders</a>
    <a href="bills.php">My Bills</a>
    <a href="reviews.php">My Reviews</a>

</nav>


<main class="container">

    <div class="page-heading">

        <h1>
            📦 My Orders
        </h1>

        <a href="cart.php" class="cart-button">
            🛒 Cart
        </a>

    </div>


    <?php if ($message !== ""): ?>

        <div class="<?php
            echo $message_type === 'success'
                ? 'success-message'
                : 'error-message';
        ?>">

            <?php echo htmlspecialchars($message); ?>

        </div>

    <?php endif; ?>


    <?php if ($cart_count > 0): ?>

        <div class="place-order-box">

            <h2>
                Ready to Place Your Order?
            </h2>

            <p>
                You currently have
                <strong><?php echo $cart_count; ?></strong>
                item(s) in your cart.
            </p>

            <div class="cod-box">

                <strong>
                    💵 Payment Method: Cash on Delivery (COD)
                </strong>

                <br>

                Pay when your order is delivered.

            </div>

            <div class="commission-info">

                <strong>Order Billing:</strong>

                Your order will generate a bill automatically.
                The supplier receives 80% and the admin commission
                is 20%.

            </div>

            <div class="order-total">

                Total:
                ₹<?php echo number_format($cart_total, 2); ?>

            </div>

            <form method="POST">

                <button
                    type="submit"
                    name="place_order"
                    class="place-order-btn"
                    onclick="return confirm('Are you sure you want to place this COD order?');"
                >
                    Place COD Order
                </button>

            </form>

        </div>

    <?php endif; ?>


    <div class="orders-box">

        <h2>
            Order History
        </h2>

        <?php if (
            $orders_result &&
            mysqli_num_rows($orders_result) > 0
        ): ?>

            <table class="order-table">

                <thead>

                    <tr>
                        <th>Order ID</th>
                        <th>Date</th>
                        <th>Total</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                    <?php while (
                        $order = mysqli_fetch_assoc($orders_result)
                    ): ?>

                        <tr>

                            <td>
                                #<?php echo (int)$order['order_id']; ?>
                            </td>

                            <td>
                                <?php
                                echo date(
                                    'd-m-Y',
                                    strtotime($order['order_date'])
                                );
                                ?>
                            </td>

                            <td>
                                ₹<?php
                                echo number_format(
                                    (float)$order['total_amount'],
                                    2
                                );
                                ?>
                            </td>

                            <td>

                                <span style="
                                    display:inline-block;
                                    background:#fff8e1;
                                    color:#e65100;
                                    padding:6px 10px;
                                    border-radius:15px;
                                    font-size:13px;
                                    font-weight:bold;
                                ">
                                    COD
                                </span>

                            </td>

                            <td>

                                <span class="order-status">
                                    <?php
                                    echo htmlspecialchars(
                                        $order['order_status'] ?? 'Pending'
                                    );
                                    ?>
                                </span>

                            </td>

                            <td>

                                <a
                                    href="order_details.php?order_id=<?php echo (int)$order['order_id']; ?>"
                                    class="view-order"
                                >
                                    View Details
                                </a>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                </tbody>

            </table>

        <?php else: ?>

            <div class="empty-orders">

                <div class="empty-orders-icon">
                    📦
                </div>

                <h3>
                    No Orders Yet
                </h3>

                <p>
                    Your placed orders will appear here.
                </p>

                <br>

                <a href="plants.php" class="cart-button">
                    Browse Plants
                </a>

            </div>

        <?php endif; ?>

    </div>

</main>

</body>
</html>

<?php

if (isset($orders_stmt)) {
    mysqli_stmt_close($orders_stmt);
}

?>

