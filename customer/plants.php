
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../database.php';

/* =========================================
   CUSTOMER LOGIN CHECK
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

/* HELPER FUNCTION */

function clean($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* =========================================
   GET CUSTOMER DETAILS
========================================= */

$customer_sql = "
    SELECT customer_id
    FROM customer
    WHERE login_id = ?
    LIMIT 1
";

$customer_stmt = mysqli_prepare($conn, $customer_sql);

if (!$customer_stmt) {
    die("Customer query error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($customer_stmt, "i", $login_id);
mysqli_stmt_execute($customer_stmt);

$customer_result = mysqli_stmt_get_result($customer_stmt);
$customer = mysqli_fetch_assoc($customer_result);

mysqli_stmt_close($customer_stmt);

if (!$customer) {
    die("Customer profile not found. Please contact administrator.");
}

$customer_id = (int)$customer['customer_id'];

$message = "";
$message_type = "";

/* =========================================
   ADD TO CART WITH DISCOUNT
========================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['add_to_cart'])
) {

    $plant_id = isset($_POST['plant_id'])
        ? (int)$_POST['plant_id']
        : 0;

    $quantity = isset($_POST['quantity'])
        ? (int)$_POST['quantity']
        : 0;

    if ($plant_id <= 0 || $quantity < 1) {

        $message = "Please enter valid plant and quantity.";
        $message_type = "error";

    } else {

        mysqli_begin_transaction($conn);

        try {

            /* GET PLANT AND CURRENT ACTIVE OFFER */

            $check_sql = "
                SELECT
                    p.plant_id,
                    p.price,
                    p.stock_quantity,
                    o.discount_type,
                    o.discount_value
                FROM plant p

                LEFT JOIN offers o
                    ON p.offer_id = o.offer_id
                    AND o.status = 'Active'
                    AND (
                        o.start_date IS NULL
                        OR o.start_date <= CURDATE()
                    )
                    AND (
                        o.end_date IS NULL
                        OR o.end_date >= CURDATE()
                    )

                WHERE p.plant_id = ?
                AND p.status = 'Available'
                AND p.stock_quantity > 0

                FOR UPDATE
            ";

            $check_stmt = mysqli_prepare($conn, $check_sql);

            if (!$check_stmt) {
                throw new Exception(mysqli_error($conn));
            }

            mysqli_stmt_bind_param($check_stmt, "i", $plant_id);
            mysqli_stmt_execute($check_stmt);

            $plant_result = mysqli_stmt_get_result($check_stmt);
            $plant = mysqli_fetch_assoc($plant_result);

            mysqli_stmt_close($check_stmt);

            if (!$plant) {
                throw new Exception("This plant is not available.");
            }

            $available_stock = (int)$plant['stock_quantity'];

            if ($quantity > $available_stock) {
                throw new Exception(
                    "Only " . $available_stock . " plants are available."
                );
            }

            /* =================================
               CALCULATE DISCOUNTED PRICE
            ================================= */

            $original_price = (float)$plant['price'];
            $price = $original_price;

            if (
                $plant['discount_value'] !== null &&
                (float)$plant['discount_value'] > 0
            ) {

                $discount = (float)$plant['discount_value'];

                if ($plant['discount_type'] === 'Percentage') {

                    $price = $original_price -
                        ($original_price * $discount / 100);

                } elseif ($plant['discount_type'] === 'Fixed') {

                    $price = $original_price - $discount;
                }

                $price = max(0, $price);
            }

            $price = round($price, 2);

            /* FIND ACTIVE CART */

            $cart_sql = "
                SELECT cart_id
                FROM cart_mast
                WHERE customer_id = ?
                AND status = 'Active'
                ORDER BY cart_id DESC
                LIMIT 1
                FOR UPDATE
            ";

            $cart_stmt = mysqli_prepare($conn, $cart_sql);

            if (!$cart_stmt) {
                throw new Exception(mysqli_error($conn));
            }

            mysqli_stmt_bind_param($cart_stmt, "i", $customer_id);
            mysqli_stmt_execute($cart_stmt);

            $cart_result = mysqli_stmt_get_result($cart_stmt);
            $cart = mysqli_fetch_assoc($cart_result);

            mysqli_stmt_close($cart_stmt);

            /* CREATE CART IF NOT AVAILABLE */

            if (!$cart) {

                $create_sql = "
                    INSERT INTO cart_mast
                    (customer_id, cart_date, status)
                    VALUES (?, CURDATE(), 'Active')
                ";

                $create_stmt = mysqli_prepare($conn, $create_sql);

                if (!$create_stmt) {
                    throw new Exception(mysqli_error($conn));
                }

                mysqli_stmt_bind_param(
                    $create_stmt,
                    "i",
                    $customer_id
                );

                mysqli_stmt_execute($create_stmt);

                $cart_id = mysqli_insert_id($conn);

                mysqli_stmt_close($create_stmt);

            } else {

                $cart_id = (int)$cart['cart_id'];
            }

            /* CHECK EXISTING PLANT IN CART */

            $existing_sql = "
                SELECT cart_detail_id, quantity
                FROM cart_detail
                WHERE cart_id = ?
                AND plant_id = ?
                LIMIT 1
            ";

            $existing_stmt = mysqli_prepare($conn, $existing_sql);

            if (!$existing_stmt) {
                throw new Exception(mysqli_error($conn));
            }

            mysqli_stmt_bind_param(
                $existing_stmt,
                "ii",
                $cart_id,
                $plant_id
            );

            mysqli_stmt_execute($existing_stmt);

            $existing_result = mysqli_stmt_get_result($existing_stmt);
            $existing = mysqli_fetch_assoc($existing_result);

            mysqli_stmt_close($existing_stmt);

            $total_quantity = $quantity;

            if ($existing) {
                $total_quantity += (int)$existing['quantity'];
            }

            /* CHECK TOTAL STOCK */

            if ($total_quantity > $available_stock) {
                throw new Exception(
                    "Total cart quantity exceeds available stock."
                );
            }

            $subtotal = round($price * $total_quantity, 2);

            /* UPDATE EXISTING CART ITEM */

            if ($existing) {

                $detail_id = (int)$existing['cart_detail_id'];

                $update_sql = "
                    UPDATE cart_detail
                    SET quantity = ?,
                        price = ?,
                        subtotal = ?
                    WHERE cart_detail_id = ?
                ";

                $update_stmt = mysqli_prepare($conn, $update_sql);

                if (!$update_stmt) {
                    throw new Exception(mysqli_error($conn));
                }

                mysqli_stmt_bind_param(
                    $update_stmt,
                    "iddi",
                    $total_quantity,
                    $price,
                    $subtotal,
                    $detail_id
                );

                mysqli_stmt_execute($update_stmt);
                mysqli_stmt_close($update_stmt);

            } else {

                /* INSERT NEW CART ITEM */

                $insert_sql = "
                    INSERT INTO cart_detail
                    (cart_id, plant_id, quantity, price, subtotal)
                    VALUES (?, ?, ?, ?, ?)
                ";

                $insert_stmt = mysqli_prepare($conn, $insert_sql);

                if (!$insert_stmt) {
                    throw new Exception(mysqli_error($conn));
                }

                mysqli_stmt_bind_param(
                    $insert_stmt,
                    "iiidd",
                    $cart_id,
                    $plant_id,
                    $quantity,
                    $price,
                    $subtotal
                );

                mysqli_stmt_execute($insert_stmt);
                mysqli_stmt_close($insert_stmt);
            }

            mysqli_commit($conn);

            $message = "Plant added to cart successfully!";
            $message_type = "success";

        } catch (Throwable $e) {

            mysqli_rollback($conn);

            $message = $e->getMessage();
            $message_type = "error";
        }
    }
}

/* =========================================
   GET ACTIVE CATEGORIES
========================================= */

$categories_sql = "
    SELECT category_id, category_name
    FROM plant_categories
    WHERE status = 'Active'
    ORDER BY category_name
";

$categories_result = mysqli_query($conn, $categories_sql);

if (!$categories_result) {
    die("Category error: " . mysqli_error($conn));
}

/* =========================================
   CATEGORY FILTER
========================================= */

$selected_category = isset($_GET['category'])
    ? (int)$_GET['category']
    : 0;

/* =========================================
   SEARCH
========================================= */

$search = isset($_GET['search'])
    ? trim($_GET['search'])
    : '';

/* =========================================
   GET AVAILABLE PLANTS AND ACTIVE OFFERS
========================================= */

$plants_sql = "
    SELECT
        p.plant_id,
        p.plant_name,
        p.description,
        p.price,
        p.stock_quantity,
        p.image,

        c.category_name,

        o.offer_name,
        o.discount_type,
        o.discount_value

    FROM plant p

    INNER JOIN plant_categories c
        ON p.category_id = c.category_id

    LEFT JOIN offers o
        ON p.offer_id = o.offer_id
        AND o.status = 'Active'
        AND (o.start_date IS NULL OR o.start_date <= CURDATE())
        AND (o.end_date IS NULL OR o.end_date >= CURDATE())

    WHERE p.status = 'Available'
    AND p.stock_quantity > 0
    AND c.status = 'Active'
";

/* CATEGORY FILTER */

if ($selected_category > 0) {
    $plants_sql .= " AND p.category_id = ?";
}

/* SEARCH FILTER */

if ($search !== '') {
    $plants_sql .= "
        AND (
            p.plant_name LIKE ?
            OR p.description LIKE ?
        )
    ";
}

$plants_sql .= " ORDER BY p.plant_id DESC";

$plants_stmt = mysqli_prepare($conn, $plants_sql);

if (!$plants_stmt) {
    die("Plant query error: " . mysqli_error($conn));
}

/* BIND FILTER PARAMETERS */

if ($selected_category > 0 && $search !== '') {

    $search_value = "%" . $search . "%";

    mysqli_stmt_bind_param(
        $plants_stmt,
        "iss",
        $selected_category,
        $search_value,
        $search_value
    );

} elseif ($selected_category > 0) {

    mysqli_stmt_bind_param(
        $plants_stmt,
        "i",
        $selected_category
    );

} elseif ($search !== '') {

    $search_value = "%" . $search . "%";

    mysqli_stmt_bind_param(
        $plants_stmt,
        "ss",
        $search_value,
        $search_value
    );
}

mysqli_stmt_execute($plants_stmt);

$plants_result = mysqli_stmt_get_result($plants_stmt);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>UPVAN - Browse Plants</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #f5f7f2;
    color: #263b2d;
}

.navbar {
    background: #234b35;
    padding: 18px 7%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.logo {
    color: white;
    font-size: 25px;
    font-weight: bold;
}

.nav-links {
    display: flex;
    gap: 24px;
    flex-wrap: wrap;
}

.nav-links a {
    color: white;
    text-decoration: none;
    font-size: 14px;
}

.nav-links a:hover {
    color: #b5d6a0;
}

.container {
    width: 90%;
    max-width: 1200px;
    margin: 35px auto;
}

.heading {
    margin-bottom: 25px;
}

.heading h1 {
    color: #234b35;
    margin-bottom: 8px;
}

.heading p {
    color: #718074;
}

.message {
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.success {
    background: #dff3df;
    color: #216b35;
}

.error {
    background: #ffe2e2;
    color: #a32626;
}

.filters {
    display: flex;
    gap: 12px;
    margin-bottom: 25px;
    flex-wrap: wrap;
}

.filters input,
.filters select {
    padding: 12px;
    border: 1px solid #d5ded4;
    border-radius: 6px;
    background: white;
}

.filters input {
    flex: 1;
    min-width: 180px;
}

.btn {
    background: #234b35;
    color: white;
    padding: 12px 20px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    text-decoration: none;
}

.btn:hover {
    background: #356d49;
}

.plant-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 25px;
}

.plant-card {
    background: white;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 4px 15px rgba(0,0,0,0.07);
    transition: 0.3s;
}

.plant-card:hover {
    transform: translateY(-5px);
}

.plant-card img {
    width: 100%;
    height: 210px;
    object-fit: cover;
    background: #edf1e9;
}

.no-image {
    height: 210px;
    background: #e8f0e4;
    display: flex;
    justify-content: center;
    align-items: center;
    color: #52745a;
}

.plant-info {
    padding: 18px;
}

.plant-info h3 {
    color: #234b35;
    margin-bottom: 8px;
}

.category {
    color: #789078;
    font-size: 13px;
    margin-bottom: 10px;
}

.description {
    font-size: 13px;
    color: #667368;
    min-height: 38px;
    margin-bottom: 12px;
}

.price {
    color: #234b35;
    font-size: 21px;
    font-weight: bold;
    margin: 12px 0;
}

.offer {
    background: #e3f4df;
    color: #286b35;
    padding: 6px 9px;
    border-radius: 5px;
    font-size: 12px;
    display: inline-block;
    margin-bottom: 8px;
}

.stock {
    font-size: 13px;
    margin-bottom: 13px;
}

.cart-form {
    display: flex;
    gap: 8px;
}

.cart-form input {
    width: 65px;
    padding: 9px;
    border: 1px solid #ccd6ca;
    border-radius: 5px;
}

.cart-form button {
    flex: 1;
    font-size: 12px;
    padding: 10px;
}

.out-stock {
    color: #bd3636;
    font-weight: bold;
}

.empty {
    background: white;
    padding: 45px;
    text-align: center;
    border-radius: 10px;
    color: #718074;
    grid-column: 1 / -1;
}

footer {
    margin-top: 60px;
    padding: 22px;
    text-align: center;
    background: #234b35;
    color: white;
}

@media(max-width: 600px) {

    .navbar {
        justify-content: center;
    }

    .nav-links {
        justify-content: center;
    }

}

</style>

</head>

<body>

<!-- NAVIGATION -->

<nav class="navbar">

    <div class="logo">UPVAN</div>

    <div class="nav-links">

        <a href="dashboard.php">Dashboard</a>
        <a href="plants.php">Browse Plants</a>
        <a href="cart.php">My Cart</a>
        <a href="orders.php">My Orders</a>
        <a href="bills.php">My Bills</a>
        <a href="reviews.php">My Reviews</a>
        <a href="../logout.php">Logout</a>

    </div>

</nav>

<!-- MAIN CONTENT -->

<div class="container">

    <div class="heading">

        <h1>Browse Plants</h1>

        <p>
            Discover beautiful plants and bring nature into your home.
        </p>

    </div>

    <!-- MESSAGE -->

    <?php if ($message !== ""): ?>

        <div class="message <?php echo clean($message_type); ?>">

            <?php echo clean($message); ?>

        </div>

    <?php endif; ?>

    <!-- SEARCH AND CATEGORY FILTER -->

    <form method="GET" class="filters">

        <input
            type="text"
            name="search"
            placeholder="Search plants..."
            value="<?php echo clean($search); ?>"
        >

        <select name="category">

            <option value="0">All Categories</option>

            <?php while ($cat = mysqli_fetch_assoc($categories_result)): ?>

                <option
                    value="<?php echo (int)$cat['category_id']; ?>"
                    <?php
                    echo ($selected_category == $cat['category_id'])
                        ? 'selected'
                        : '';
                    ?>
                >

                    <?php echo clean($cat['category_name']); ?>

                </option>

            <?php endwhile; ?>

        </select>

        <button type="submit" class="btn">
            Search
        </button>

        <a href="plants.php" class="btn">
            Reset
        </a>

    </form>

    <!-- PLANT CARDS -->

    <div class="plant-grid">

        <?php if (mysqli_num_rows($plants_result) > 0): ?>

            <?php while ($plant = mysqli_fetch_assoc($plants_result)): ?>

                <?php

                $original_price = (float)$plant['price'];
                $final_price = $original_price;
                $offer_text = "";

                /* CALCULATE OFFER */

                if (
                    $plant['discount_value'] !== null &&
                    (float)$plant['discount_value'] > 0
                ) {

                    $discount = (float)$plant['discount_value'];

                    if ($plant['discount_type'] === 'Percentage') {

                        $final_price = max(
                            0,
                            $original_price -
                            ($original_price * $discount / 100)
                        );

                        $offer_text = $discount . "% OFF";

                    } elseif ($plant['discount_type'] === 'Fixed') {

                        $final_price = max(
                            0,
                            $original_price - $discount
                        );

                        $offer_text = "₹" . number_format(
                            $discount,
                            2
                        ) . " OFF";
                    }
                }

                $final_price = round($final_price, 2);

                /* IMAGE PATH */

                $image_name = basename((string)$plant['image']);

                $image_file = __DIR__ .
                    '/../uploads/plants/' . $image_name;

                $image_path = '../uploads/plants/' .
                    rawurlencode($image_name);

                $image_exists = (
                    !empty($image_name) &&
                    is_file($image_file)
                );

                ?>

                <div class="plant-card">

                    <!-- PLANT IMAGE -->

                    <?php if ($image_exists): ?>

                        <img
                            src="<?php echo clean($image_path); ?>"
                            alt="<?php echo clean($plant['plant_name']); ?>"
                        >

                    <?php else: ?>

                        <div class="no-image">
                            Plant Image
                        </div>

                    <?php endif; ?>

                    <div class="plant-info">

                        <h3>
                            <?php echo clean($plant['plant_name']); ?>
                        </h3>

                        <div class="category">

                            <?php echo clean($plant['category_name']); ?>

                        </div>

                        <p class="description">

                            <?php echo clean(
                                $plant['description'] ??
                                'Beautiful plant for your home.'
                            ); ?>

                        </p>

                        <!-- OFFER -->

                        <?php if ($offer_text !== ""): ?>

                            <span class="offer">

                                <?php echo clean($offer_text); ?>

                                <?php if (!empty($plant['offer_name'])): ?>

                                    - <?php echo clean($plant['offer_name']); ?>

                                <?php endif; ?>

                            </span>

                        <?php endif; ?>

                        <!-- PRICE -->

                        <div class="price">

                            <?php if ($final_price < $original_price): ?>

                                <del style="font-size:13px;color:#999;">

                                    ₹<?php echo number_format(
                                        $original_price,
                                        2
                                    ); ?>

                                </del>

                                <br>

                            <?php endif; ?>

                            ₹<?php echo number_format($final_price, 2); ?>

                        </div>

                        <!-- STOCK -->

                        <div class="stock">

                            Available Stock:
                            <?php echo (int)$plant['stock_quantity']; ?>

                        </div>

                        <!-- ADD TO CART -->

                        <?php if ($plant['stock_quantity'] > 0): ?>

                            <form method="POST" class="cart-form">

                                <input
                                    type="hidden"
                                    name="plant_id"
                                    value="<?php echo (int)$plant['plant_id']; ?>"
                                >

                                <input
                                    type="number"
                                    name="quantity"
                                    value="1"
                                    min="1"
                                    max="<?php echo (int)$plant['stock_quantity']; ?>"
                                    required
                                >

                                <button
                                    type="submit"
                                    name="add_to_cart"
                                    class="btn"
                                >
                                    Add to Cart
                                </button>

                            </form>

                        <?php endif; ?>

                    </div>

                </div>

            <?php endwhile; ?>

        <?php else: ?>

            <div class="empty">

                <h3>No Plants Found</h3>

                <p>
                    Try another search or category.
                </p>

            </div>

        <?php endif; ?>

    </div>

</div>

<!-- FOOTER -->

<footer>

    © <?php echo date("Y"); ?>
    UPVAN - Plant Nursery Management System

</footer>

</body>
</html>

<?php

mysqli_stmt_close($plants_stmt);
mysqli_close($conn);

?>
