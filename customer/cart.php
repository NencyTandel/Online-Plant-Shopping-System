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
    SELECT customer_id, name, email
    FROM customer
    WHERE login_id = ?
    LIMIT 1
";

$customer_stmt = mysqli_prepare($conn, $customer_sql);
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

$message = "";
$message_type = "";

/* =========================================
   UPDATE CART QUANTITY
   cart_detail_id identifies one plant row.
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_cart'])) {

    $cart_detail_id = (int)($_POST['cart_detail_id'] ?? 0);
    $quantity = (int)($_POST['quantity'] ?? 1);

    if ($cart_detail_id <= 0) {
        $message = "Invalid cart item.";
        $message_type = "error";
    } elseif ($quantity < 1) {
        $message = "Quantity must be at least 1.";
        $message_type = "error";
    } else {

        $stock_sql = "
            SELECT
                cd.cart_detail_id,
                cd.cart_id,
                cd.plant_id,
                p.price AS original_price,
                p.stock_quantity,
                p.status,
                p.offer_id,
                o.offer_name,
                o.discount_type,
                o.discount_value,
                o.start_date,
                o.end_date,
                o.status AS offer_status
            FROM cart_mast cm
            INNER JOIN cart_detail cd
                ON cm.cart_id = cd.cart_id
            INNER JOIN plant p
                ON cd.plant_id = p.plant_id
            LEFT JOIN offers o
                ON p.offer_id = o.offer_id
            WHERE cd.cart_detail_id = ?
              AND cm.customer_id = ?
              AND cm.status = 'Active'
            LIMIT 1
        ";

        $stock_stmt = mysqli_prepare($conn, $stock_sql);
        mysqli_stmt_bind_param($stock_stmt, "ii", $cart_detail_id, $customer_id);
        mysqli_stmt_execute($stock_stmt);

        $stock_result = mysqli_stmt_get_result($stock_stmt);

        if (!$stock_result || mysqli_num_rows($stock_result) !== 1) {
            $message = "Cart item not found.";
            $message_type = "error";
        } else {

            $item = mysqli_fetch_assoc($stock_result);

            if ($item['status'] !== 'Available') {
                $message = "This plant is currently unavailable.";
                $message_type = "error";

            } elseif ($quantity > (int)$item['stock_quantity']) {
                $message = "Only " . (int)$item['stock_quantity'] . " item(s) are available.";
                $message_type = "error";

            } else {

                $original_price = (float)$item['original_price'];
                $selling_price = $original_price;
                $offer_applied = false;
                $today = date('Y-m-d');

                if (
                    !empty($item['offer_id']) &&
                    $item['offer_status'] === 'Active' &&
                    !empty($item['start_date']) &&
                    !empty($item['end_date']) &&
                    $today >= $item['start_date'] &&
                    $today <= $item['end_date']
                ) {
                    $discount_type = $item['discount_type'];
                    $discount_value = (float)$item['discount_value'];

                    if ($discount_type === 'Percentage') {
                        $selling_price = $original_price -
                            (($original_price * $discount_value) / 100);
                        $offer_applied = true;

                    } elseif ($discount_type === 'Fixed') {
                        $selling_price = $original_price - $discount_value;
                        $offer_applied = true;
                    }

                    if ($selling_price < 0) {
                        $selling_price = 0;
                    }
                }

                $selling_price = round($selling_price, 2);
                $subtotal = round($selling_price * $quantity, 2);

                $update_sql = "
                    UPDATE cart_detail
                    SET quantity = ?, price = ?, subtotal = ?
                    WHERE cart_detail_id = ?
                      AND cart_id = ?
                ";

                $update_stmt = mysqli_prepare($conn, $update_sql);

                mysqli_stmt_bind_param(
                    $update_stmt,
                    "iddii",
                    $quantity,
                    $selling_price,
                    $subtotal,
                    $cart_detail_id,
                    $item['cart_id']
                );

                if (mysqli_stmt_execute($update_stmt)) {
                    $message = $offer_applied
                        ? "Cart updated successfully. Offer price applied."
                        : "Cart updated successfully.";
                    $message_type = "success";
                } else {
                    $message = "Unable to update cart.";
                    $message_type = "error";
                }

                mysqli_stmt_close($update_stmt);
            }
        }

        mysqli_stmt_close($stock_stmt);
    }
}

/* =========================================
   REMOVE CART ITEM
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_cart'])) {

    $cart_detail_id = (int)($_POST['cart_detail_id'] ?? 0);

    if ($cart_detail_id > 0) {

        $delete_sql = "
            DELETE cd
            FROM cart_detail cd
            INNER JOIN cart_mast cm
                ON cd.cart_id = cm.cart_id
            WHERE cd.cart_detail_id = ?
              AND cm.customer_id = ?
              AND cm.status = 'Active'
        ";

        $delete_stmt = mysqli_prepare($conn, $delete_sql);
        mysqli_stmt_bind_param($delete_stmt, "ii", $cart_detail_id, $customer_id);

        if (mysqli_stmt_execute($delete_stmt)) {
            if (mysqli_stmt_affected_rows($delete_stmt) > 0) {
                $message = "Item removed from cart.";
                $message_type = "success";
            } else {
                $message = "Cart item not found.";
                $message_type = "error";
            }
        } else {
            $message = "Unable to remove item.";
            $message_type = "error";
        }

        mysqli_stmt_close($delete_stmt);

    } else {
        $message = "Invalid cart item.";
        $message_type = "error";
    }
}

/* =========================================
   GET CART ITEMS
========================================= */

$cart_sql = "
    SELECT
        cd.cart_detail_id,
        cd.cart_id,
        cd.plant_id,
        cd.quantity,
        cd.price AS cart_price,
        cd.subtotal,

        p.plant_name,
        p.image,
        p.stock_quantity,
        p.status,
        p.price AS original_price,
        p.offer_id,

        cat.category_name,

        o.offer_name,
        o.discount_type,
        o.discount_value,
        o.start_date,
        o.end_date,
        o.status AS offer_status

    FROM cart_mast cm

    INNER JOIN cart_detail cd
        ON cm.cart_id = cd.cart_id

    INNER JOIN plant p
        ON cd.plant_id = p.plant_id

    LEFT JOIN plant_categories cat
        ON p.category_id = cat.category_id

    LEFT JOIN offers o
        ON p.offer_id = o.offer_id

    WHERE cm.customer_id = ?
      AND cm.status = 'Active'

    ORDER BY cd.cart_detail_id DESC
";

$cart_stmt = mysqli_prepare($conn, $cart_sql);

if (!$cart_stmt) {
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($cart_stmt, "i", $customer_id);
mysqli_stmt_execute($cart_stmt);

$cart_result = mysqli_stmt_get_result($cart_stmt);

/* =========================================
   CALCULATE CART TOTAL
========================================= */

$cart_total = 0;
$cart_items = [];
$total_discount = 0;

if ($cart_result) {

    while ($row = mysqli_fetch_assoc($cart_result)) {

        $original_price = (float)$row['original_price'];
        $effective_price = $original_price;
        $offer_applied = false;
        $discount_amount = 0;
        $today = date('Y-m-d');

        if (
            !empty($row['offer_id']) &&
            $row['offer_status'] === 'Active' &&
            !empty($row['start_date']) &&
            !empty($row['end_date']) &&
            $today >= $row['start_date'] &&
            $today <= $row['end_date']
        ) {

            $discount_type = $row['discount_type'];
            $discount_value = (float)$row['discount_value'];

            if ($discount_type === 'Percentage') {
                $effective_price = $original_price -
                    (($original_price * $discount_value) / 100);
                $offer_applied = true;

            } elseif ($discount_type === 'Fixed') {
                $effective_price = $original_price - $discount_value;
                $offer_applied = true;
            }

            if ($effective_price < 0) {
                $effective_price = 0;
            }

            $effective_price = round($effective_price, 2);
            $discount_amount = round($original_price - $effective_price, 2);
        }

        $quantity = (int)$row['quantity'];
        $calculated_subtotal = round($effective_price * $quantity, 2);

        $row['display_price'] = $effective_price;
        $row['original_display_price'] = $original_price;
        $row['offer_applied'] = $offer_applied;
        $row['discount_amount'] = $discount_amount;
        $row['display_subtotal'] = $calculated_subtotal;

        $cart_items[] = $row;
        $cart_total += $calculated_subtotal;

        if ($offer_applied) {
            $total_discount += $discount_amount * $quantity;
        }
    }
}

mysqli_stmt_close($cart_stmt);

$cart_count = 0;

foreach ($cart_items as $item) {
    $cart_count += (int)$item['quantity'];
}

$cart_total = round($cart_total, 2);
$total_discount = round($total_discount, 2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>UPVAN - My Cart</title>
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

        .container {
            max-width: 1200px;
            margin: 35px auto;
            padding: 0 20px;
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

        .continue-shopping {
            background: #2e7d32;
            color: white;
            padding: 11px 18px;
            border-radius: 7px;
            text-decoration: none;
            font-weight: bold;
        }

        .cart-layout {
            display: grid;
            grid-template-columns: 1fr 330px;
            gap: 25px;
            align-items: start;
        }

        .cart-list, .cart-summary, .empty-cart {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .cart-list {
            overflow: hidden;
        }

        .cart-item {
            display: grid;
            grid-template-columns: 110px 1fr auto;
            gap: 20px;
            padding: 20px;
            border-bottom: 1px solid #eee;
            align-items: center;
        }

        .cart-item:last-child {
            border-bottom: none;
        }

        .cart-image, .no-image {
            width: 110px;
            height: 100px;
            object-fit: cover;
            border-radius: 8px;
        }

        .no-image {
            background: #e8f5e9;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 40px;
        }

        .cart-info h3 {
            color: #2e7d32;
            margin-bottom: 6px;
        }

        .cart-category {
            color: #777;
            font-size: 13px;
            margin-bottom: 8px;
        }

        .price-original {
            color: #888;
            text-decoration: line-through;
            font-size: 14px;
            margin-right: 8px;
        }

        .price-offer {
            color: #d32f2f;
            font-weight: bold;
            font-size: 18px;
        }

        .price-normal {
            color: #333;
            font-weight: bold;
            font-size: 16px;
        }

        .offer-badge {
            display: inline-block;
            background: #e8f5e9;
            color: #2e7d32;
            padding: 5px 9px;
            border-radius: 15px;
            font-size: 12px;
            font-weight: bold;
            margin-top: 7px;
        }

        .discount-text {
            color: #d32f2f;
            font-size: 12px;
            font-weight: bold;
            margin-top: 4px;
        }

        .cart-actions {
            text-align: right;
        }

        .quantity-form {
            display: flex;
            align-items: center;
            gap: 7px;
            margin-bottom: 10px;
        }

        .quantity-input {
            width: 65px;
            padding: 9px;
            border: 1px solid #ccc;
            border-radius: 6px;
            text-align: center;
        }

        .update-btn {
            border: none;
            background: #2e7d32;
            color: white;
            padding: 9px 12px;
            border-radius: 6px;
            cursor: pointer;
        }

        .remove-btn {
            border: none;
            background: #ffebee;
            color: #c62828;
            padding: 8px 12px;
            border-radius: 6px;
            cursor: pointer;
        }

        .item-total {
            font-weight: bold;
            font-size: 17px;
            color: #2e7d32;
            margin-bottom: 10px;
        }

        .stock-warning {
            color: #c62828;
            font-size: 12px;
            margin-top: 7px;
        }

        .cart-summary {
            padding: 25px;
            position: sticky;
            top: 20px;
        }

        .cart-summary h2 {
            color: #2e7d32;
            margin-bottom: 20px;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            color: #555;
        }

        .discount-summary {
            color: #d32f2f;
            font-weight: bold;
        }

        .summary-total {
            display: flex;
            justify-content: space-between;
            border-top: 1px solid #ddd;
            margin-top: 10px;
            padding-top: 15px;
            font-size: 20px;
            font-weight: bold;
            color: #2e7d32;
        }

        .empty-cart {
            padding: 60px 30px;
            text-align: center;
        }

        .empty-cart-icon {
            font-size: 65px;
            margin-bottom: 15px;
        }

        .empty-cart h2 {
            color: #2e7d32;
            margin-bottom: 10px;
        }

        .empty-cart p {
            color: #777;
            margin-bottom: 25px;
        }

        .alert {
            padding: 14px 18px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .alert.success {
            background: #e8f5e9;
            color: #2e7d32;
        }

        .alert.error {
            background: #ffebee;
            color: #c62828;
        }

        @media (max-width: 850px) {
            .cart-layout {
                grid-template-columns: 1fr;
            }

            .cart-summary {
                position: static;
            }
        }

        @media (max-width: 600px) {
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

            .cart-item {
                grid-template-columns: 80px 1fr;
            }

            .cart-image, .no-image {
                width: 80px;
                height: 80px;
            }

            .cart-actions {
                grid-column: 1 / -1;
                text-align: left;
            }
        }
    </style>
</head>

<body>

<header class="customer-header">
    <div class="customer-logo">🌿 UPVAN</div>

    <div class="customer-user">
        <span>
            Welcome, <?php echo htmlspecialchars($customer['name']); ?>
        </span>

        <a href="../logout.php" class="logout-btn">Logout</a>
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
        <h1>🛒 My Cart</h1>

        <a href="plants.php" class="continue-shopping">
            ← Continue Shopping
        </a>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert <?php echo htmlspecialchars($message_type); ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <?php if (count($cart_items) === 0): ?>

        <div class="empty-cart">
            <div class="empty-cart-icon">🛒</div>
            <h2>Your Cart is Empty</h2>
            <p>You haven't added any plants to your cart yet.</p>

            <a href="plants.php" class="continue-shopping">
                Browse Plants
            </a>
        </div>

    <?php else: ?>

        <div class="cart-layout">

            <div class="cart-list">

                <?php foreach ($cart_items as $item): ?>

                    <div class="cart-item">

                        <div>
                            <?php if (!empty($item['image'])): ?>
                                <img
                                    src="../uploads/plants/<?php echo htmlspecialchars($item['image']); ?>"
                                    alt="<?php echo htmlspecialchars($item['plant_name']); ?>"
                                    class="cart-image"
                                >
                            <?php else: ?>
                                <div class="no-image">🌱</div>
                            <?php endif; ?>
                        </div>

                        <div class="cart-info">

                            <h3>
                                <?php echo htmlspecialchars($item['plant_name']); ?>
                            </h3>

                            <div class="cart-category">
                                Category:
                                <?php echo htmlspecialchars($item['category_name'] ?? 'Uncategorized'); ?>
                            </div>

                            <?php if ($item['offer_applied']): ?>

                                <div>
                                    <span class="price-original">
                                        ₹<?php echo number_format($item['original_display_price'], 2); ?>
                                    </span>

                                    <span class="price-offer">
                                        ₹<?php echo number_format($item['display_price'], 2); ?>
                                    </span>
                                </div>

                                <div class="offer-badge">
                                    🎉 <?php echo htmlspecialchars($item['offer_name']); ?>
                                </div>

                                <div class="discount-text">
                                    You save ₹<?php echo number_format($item['discount_amount'], 2); ?>
                                    per item
                                </div>

                            <?php else: ?>

                                <div class="price-normal">
                                    ₹<?php echo number_format($item['display_price'], 2); ?>
                                </div>

                            <?php endif; ?>

                            <div style="margin-top:7px;color:#555;font-size:14px;">
                                Quantity: <?php echo (int)$item['quantity']; ?>
                            </div>

                            <?php if (
                                $item['status'] !== 'Available' ||
                                (int)$item['stock_quantity'] < (int)$item['quantity']
                            ): ?>
                                <div class="stock-warning">
                                    ⚠ Stock availability has changed. Please update your quantity.
                                </div>
                            <?php endif; ?>

                        </div>

                        <div class="cart-actions">

                            <div class="item-total">
                                ₹<?php echo number_format($item['display_subtotal'], 2); ?>
                            </div>

                            <form method="POST" class="quantity-form">

                                <input
                                    type="hidden"
                                    name="cart_detail_id"
                                    value="<?php echo (int)$item['cart_detail_id']; ?>"
                                >

                                <input
                                    type="number"
                                    name="quantity"
                                    class="quantity-input"
                                    min="1"
                                    max="<?php echo max(1, (int)$item['stock_quantity']); ?>"
                                    value="<?php echo (int)$item['quantity']; ?>"
                                    required
                                >

                                <button
                                    type="submit"
                                    name="update_cart"
                                    class="update-btn"
                                >
                                    Update
                                </button>

                            </form>

                            <form method="POST">

                                <input
                                    type="hidden"
                                    name="cart_detail_id"
                                    value="<?php echo (int)$item['cart_detail_id']; ?>"
                                >

                                <button
                                    type="submit"
                                    name="remove_cart"
                                    class="remove-btn"
                                    onclick="return confirm('Remove this plant from your cart?');"
                                >
                                    Remove
                                </button>

                            </form>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

            <div class="cart-summary">

                <h2>Order Summary</h2>

                <div class="summary-row">
                    <span>Items</span>
                    <span><?php echo $cart_count; ?></span>
                </div>

                <div class="summary-row">
                    <span>Subtotal</span>
                    <span>₹<?php echo number_format($cart_total, 2); ?></span>
                </div>

                <?php if ($total_discount > 0): ?>
                    <div class="summary-row discount-summary">
                        <span>Offer Discount</span>
                        <span>-₹<?php echo number_format($total_discount, 2); ?></span>
                    </div>
                <?php endif; ?>

                <div class="summary-total">
                    <span>Total</span>
                    <span>₹<?php echo number_format($cart_total, 2); ?></span>
                </div>

            </div>

        </div>

    <?php endif; ?>

</main>

</body>
</html>

