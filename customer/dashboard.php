
<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../database.php';

/* ================= CHECK LOGIN ================= */

if (!isset($_SESSION['login_id']) || $_SESSION['role'] !== 'customer') {
    header("Location: ../login.php");
    exit();
}

$login_id = $_SESSION['login_id'];

/* ================= GET CUSTOMER DETAILS ================= */

$sql = "SELECT customer_id, name, email
        FROM customer
        WHERE login_id = ?
        LIMIT 1";

$stmt = mysqli_prepare($conn, $sql);

mysqli_stmt_bind_param($stmt, "i", $login_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

if (mysqli_num_rows($result) == 1) {

    $customer = mysqli_fetch_assoc($result);

} else {

    mysqli_stmt_close($stmt);
    session_destroy();

    header("Location: ../login.php");
    exit();
}

mysqli_stmt_close($stmt);

$customer_id = $customer['customer_id'];


/* ================= COUNT CART ITEMS ================= */

$cart_count = 0;

$cart_sql = "
    SELECT COALESCE(SUM(cd.quantity), 0) AS total
    FROM cart_mast cm
    LEFT JOIN cart_detail cd
        ON cm.cart_id = cd.cart_id
    WHERE cm.customer_id = ?
      AND cm.status = 'Active'
";

$cart_stmt = mysqli_prepare($conn, $cart_sql);

mysqli_stmt_bind_param($cart_stmt, "i", $customer_id);
mysqli_stmt_execute($cart_stmt);

$cart_result = mysqli_stmt_get_result($cart_stmt);

if ($cart_result) {

    $cart_data = mysqli_fetch_assoc($cart_result);
    $cart_count = (int)$cart_data['total'];

}

mysqli_stmt_close($cart_stmt);


/* ================= COUNT ORDERS ================= */

$order_count = 0;

$order_sql = "
    SELECT COUNT(*) AS total
    FROM order_mast
    WHERE customer_id = ?
";

$order_stmt = mysqli_prepare($conn, $order_sql);

mysqli_stmt_bind_param($order_stmt, "i", $customer_id);
mysqli_stmt_execute($order_stmt);

$order_result = mysqli_stmt_get_result($order_stmt);

if ($order_result) {

    $order_data = mysqli_fetch_assoc($order_result);
    $order_count = (int)$order_data['total'];

}

mysqli_stmt_close($order_stmt);


/* ================= COUNT REVIEWS ================= */

$review_count = 0;

$review_sql = "
    SELECT COUNT(*) AS total
    FROM review
    WHERE customer_id = ?
";

$review_stmt = mysqli_prepare($conn, $review_sql);

mysqli_stmt_bind_param($review_stmt, "i", $customer_id);
mysqli_stmt_execute($review_stmt);

$review_result = mysqli_stmt_get_result($review_stmt);

if ($review_result) {

    $review_data = mysqli_fetch_assoc($review_result);
    $review_count = (int)$review_data['total'];

}

mysqli_stmt_close($review_stmt);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>UPVAN - Customer Dashboard</title>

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

        .customer-user span {
            font-size: 14px;
        }

        .logout-btn {
            background: #ffffff;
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

        .welcome-box {
            background: linear-gradient(
                135deg,
                #2e7d32,
                #43a047
            );
            color: white;
            padding: 35px;
            border-radius: 15px;
            margin-bottom: 30px;
        }

        .welcome-box h1 {
            margin-bottom: 10px;
        }

        .welcome-box p {
            opacity: 0.9;
        }

        .customer-cards {
            display: grid;
            grid-template-columns: repeat(
                auto-fit,
                minmax(200px, 1fr)
            );
            gap: 20px;
            margin-bottom: 35px;
        }

        .customer-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            text-decoration: none;
            color: #333;
            transition: 0.3s;
        }

        .customer-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.12);
        }

        .customer-card-icon {
            font-size: 35px;
            margin-bottom: 12px;
        }

        .customer-card h3 {
            color: #2e7d32;
            margin-bottom: 7px;
        }

        .customer-card p {
            color: #777;
            font-size: 14px;
        }

        .card-number {
            font-size: 27px;
            font-weight: bold;
            color: #333;
            margin-top: 8px;
        }

        .quick-section {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .quick-section h2 {
            color: #2e7d32;
            margin-bottom: 20px;
        }

        .quick-links {
            display: grid;
            grid-template-columns: repeat(
                auto-fit,
                minmax(180px, 1fr)
            );
            gap: 15px;
        }

        .quick-link {
            padding: 18px;
            background: #f4f8f4;
            border-radius: 8px;
            text-decoration: none;
            color: #2e7d32;
            font-weight: bold;
            text-align: center;
        }

        .quick-link:hover {
            background: #e8f5e9;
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

        }

    </style>

</head>

<body>

<!-- ================= HEADER ================= -->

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


<!-- ================= NAVIGATION ================= -->

<nav class="customer-nav">

    <a href="dashboard.php">Dashboard</a>

    <a href="plants.php">Browse Plants</a>

    <a href="cart.php">Cart</a>

    <a href="orders.php">My Orders</a>

    <a href="bills.php">My Bills</a>

    <a href="reviews.php">My Reviews</a>

</nav>


<!-- ================= MAIN ================= -->

<main class="container">

    <!-- WELCOME -->

    <div class="welcome-box">

        <h1>
            Welcome to UPVAN,
            <?php echo htmlspecialchars($customer['name']); ?>! 🌱
        </h1>

        <p>
            Discover beautiful plants, add them to your cart,
            place orders and share your experience.
        </p>

    </div>


    <!-- ================= DASHBOARD CARDS ================= -->

    <div class="customer-cards">

        <!-- BROWSE PLANTS -->

        <a href="plants.php" class="customer-card">

            <div class="customer-card-icon">
                🌿
            </div>

            <h3>Browse Plants</h3>

            <p>
                Explore plants available in our nursery.
            </p>

        </a>


        <!-- CART -->

        <a href="cart.php" class="customer-card">

            <div class="customer-card-icon">
                🛒
            </div>

            <h3>Cart</h3>

            <p>
                Items currently in your shopping cart.
            </p>

            <div class="card-number">
                <?php echo $cart_count; ?>
            </div>

        </a>


        <!-- ORDERS -->

        <a href="orders.php" class="customer-card">

            <div class="customer-card-icon">
                📦
            </div>

            <h3>My Orders</h3>

            <p>
                View and track your orders.
            </p>

            <div class="card-number">
                <?php echo $order_count; ?>
            </div>

        </a>


        <!-- REVIEWS -->

        <a href="reviews.php" class="customer-card">

            <div class="customer-card-icon">
                ⭐
            </div>

            <h3>My Reviews</h3>

            <p>
                Reviews you have submitted.
            </p>

            <div class="card-number">
                <?php echo $review_count; ?>
            </div>

        </a>

    </div>


    <!-- ================= QUICK ACTIONS ================= -->

    <div class="quick-section">

        <h2>Quick Actions</h2>

        <div class="quick-links">

            <a href="plants.php" class="quick-link">
                🌱 Browse Plants
            </a>

            <a href="cart.php" class="quick-link">
                🛒 View Cart
            </a>

            <a href="orders.php" class="quick-link">
                📦 View Orders
            </a>

            <a href="bills.php" class="quick-link">
                🧾 View Bills
            </a>

            <a href="reviews.php" class="quick-link">
                ⭐ View Reviews
            </a>

        </div>

    </div>

</main>

</body>

</html>
