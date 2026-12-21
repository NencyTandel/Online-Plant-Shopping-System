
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

mysqli_stmt_bind_param($customer_stmt, "i", $login_id);
mysqli_stmt_execute($customer_stmt);

$customer_result = mysqli_stmt_get_result($customer_stmt);

if (mysqli_num_rows($customer_result) !== 1) {
    mysqli_stmt_close($customer_stmt);
    session_destroy();
    header("Location: ../login.php");
    exit();
}

$customer = mysqli_fetch_assoc($customer_result);
$customer_id = (int)$customer['customer_id'];

mysqli_stmt_close($customer_stmt);


/* =========================================
   MESSAGE
   ========================================= */

$message = "";
$message_type = "";


/* =========================================
   SUBMIT REVIEW
   ========================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['submit_review'])
) {

    $plant_id = isset($_POST['plant_id'])
        ? (int)$_POST['plant_id']
        : 0;

    $order_id = isset($_POST['order_id'])
        ? (int)$_POST['order_id']
        : 0;

    $rating = isset($_POST['rating'])
        ? (int)$_POST['rating']
        : 0;

    $comment = isset($_POST['comment'])
        ? trim($_POST['comment'])
        : "";


    /* =====================================
       VALIDATION
       ===================================== */

    if ($plant_id <= 0) {

        $message = "Please select a plant.";
        $message_type = "error";

    } elseif ($order_id <= 0) {

        $message = "Please select a valid order.";
        $message_type = "error";

    } elseif ($rating < 1 || $rating > 5) {

        $message = "Please select a rating between 1 and 5.";
        $message_type = "error";

    } elseif ($comment === "") {

        $message = "Please enter your review.";
        $message_type = "error";

    } else {


        /* =================================
           CHECK ORDER BELONGS TO CUSTOMER
           AND PLANT EXISTS IN ORDER
           ================================= */

        $purchase_sql = "
            SELECT od.plant_id
            FROM order_detail od

            INNER JOIN order_mast om
                ON od.order_id = om.order_id

            WHERE om.order_id = ?
              AND om.customer_id = ?
              AND od.plant_id = ?

            LIMIT 1
        ";

        $purchase_stmt = mysqli_prepare(
            $conn,
            $purchase_sql
        );

        if (!$purchase_stmt) {
            die("Database error: " . mysqli_error($conn));
        }

        mysqli_stmt_bind_param(
            $purchase_stmt,
            "iii",
            $order_id,
            $customer_id,
            $plant_id
        );

        mysqli_stmt_execute($purchase_stmt);

        $purchase_result = mysqli_stmt_get_result(
            $purchase_stmt
        );

        $purchased = mysqli_num_rows($purchase_result) > 0;

        mysqli_stmt_close($purchase_stmt);


        if (!$purchased) {

            $message = "You can review only plants from your own orders.";
            $message_type = "error";

        } else {


            /* =================================
               CHECK EXISTING REVIEW
               ================================= */

            $existing_sql = "
                SELECT review_id
                FROM review
                WHERE customer_id = ?
                  AND plant_id = ?
                  AND order_id = ?
                LIMIT 1
            ";

            $existing_stmt = mysqli_prepare(
                $conn,
                $existing_sql
            );

            if (!$existing_stmt) {
                die("Database error: " . mysqli_error($conn));
            }

            mysqli_stmt_bind_param(
                $existing_stmt,
                "iii",
                $customer_id,
                $plant_id,
                $order_id
            );

            mysqli_stmt_execute($existing_stmt);

            $existing_result = mysqli_stmt_get_result(
                $existing_stmt
            );

            $already_reviewed = mysqli_num_rows(
                $existing_result
            ) > 0;

            mysqli_stmt_close($existing_stmt);


            if ($already_reviewed) {

                $message = "You have already reviewed this plant for this order.";
                $message_type = "error";

            } else {


                /* =================================
                   INSERT REVIEW
                   ================================= */

                $insert_sql = "
                    INSERT INTO review
                    (
                        customer_id,
                        plant_id,
                        order_id,
                        rating,
                        comment
                    )
                    VALUES (?, ?, ?, ?, ?)
                ";

                $insert_stmt = mysqli_prepare(
                    $conn,
                    $insert_sql
                );

                if (!$insert_stmt) {
                    die("Database error: " . mysqli_error($conn));
                }

                mysqli_stmt_bind_param(
                    $insert_stmt,
                    "iiiis",
                    $customer_id,
                    $plant_id,
                    $order_id,
                    $rating,
                    $comment
                );

                if (mysqli_stmt_execute($insert_stmt)) {

                    $message = "Review submitted successfully.";
                    $message_type = "success";

                } else {

                    $message = "Unable to submit review: " .
                        mysqli_stmt_error($insert_stmt);

                    $message_type = "error";
                }

                mysqli_stmt_close($insert_stmt);
            }
        }
    }
}


/* =========================================
   CART COUNT
   ========================================= */

$cart_count = 0;


/* =========================================
   GET CUSTOMER ORDERS WITH PLANTS
   ========================================= */

$orders_sql = "
    SELECT
        om.order_id,
        om.order_date,
        p.plant_id,
        p.plant_name

    FROM order_mast om

    INNER JOIN order_detail od
        ON om.order_id = od.order_id

    INNER JOIN plant p
        ON od.plant_id = p.plant_id

    WHERE om.customer_id = ?

    ORDER BY om.order_id DESC
";

$orders_stmt = mysqli_prepare(
    $conn,
    $orders_sql
);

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


/* =========================================
   GET EXISTING REVIEWS
   ========================================= */

$reviews_sql = "
    SELECT
        r.review_id,
        r.plant_id,
        r.order_id,
        r.rating,
        r.comment,
        r.review_date,
        p.plant_name

    FROM review r

    INNER JOIN plant p
        ON r.plant_id = p.plant_id

    WHERE r.customer_id = ?

    ORDER BY r.review_id DESC
";

$reviews_stmt = mysqli_prepare(
    $conn,
    $reviews_sql
);

if (!$reviews_stmt) {
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param(
    $reviews_stmt,
    "i",
    $customer_id
);

mysqli_stmt_execute($reviews_stmt);

$reviews_result = mysqli_stmt_get_result($reviews_stmt);

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>UPVAN - My Reviews</title>

<link
    rel="stylesheet"
    href="../style.css"
>

<style>

.customer-header {
    background:#2e7d32;
    color:white;
    padding:18px 6%;
    display:flex;
    justify-content:space-between;
    align-items:center;
}

.customer-logo {
    font-size:25px;
    font-weight:bold;
}

.customer-user {
    display:flex;
    align-items:center;
    gap:15px;
}

.logout-btn {
    background:white;
    color:#2e7d32;
    padding:9px 17px;
    border-radius:7px;
    text-decoration:none;
    font-weight:bold;
}

.customer-nav {
    background:#1b5e20;
    padding:13px 6%;
}

.customer-nav a {
    color:white;
    text-decoration:none;
    margin-right:25px;
    font-size:14px;
}

.customer-nav a:hover {
    color:#c8e6c9;
}

.page-heading {
    margin-bottom:25px;
}

.page-heading h1 {
    color:#2e7d32;
}

.review-form-box,
.reviews-box {
    background:white;
    padding:25px;
    border-radius:12px;
    box-shadow:0 4px 15px rgba(0,0,0,0.08);
    margin-bottom:30px;
}

.review-form-box h2,
.reviews-box h2 {
    color:#2e7d32;
    margin-bottom:20px;
}

.form-group {
    margin-bottom:18px;
}

.form-group label {
    display:block;
    font-weight:bold;
    margin-bottom:7px;
    color:#444;
}

.form-group select,
.form-group textarea {
    width:100%;
    padding:11px;
    border:1px solid #ddd;
    border-radius:7px;
    font-family:inherit;
    box-sizing:border-box;
}

.form-group textarea {
    min-height:120px;
    resize:vertical;
}

.rating {
    display:flex;
    gap:5px;
    flex-direction:row-reverse;
    justify-content:flex-end;
}

.rating input {
    display:none;
}

.rating label {
    font-size:30px;
    color:#ccc;
    cursor:pointer;
    margin:0;
}

.rating label:hover,
.rating label:hover ~ label,
.rating input:checked ~ label {
    color:#f5b301;
}

.submit-review {
    border:none;
    background:#2e7d32;
    color:white;
    padding:12px 24px;
    border-radius:7px;
    font-weight:bold;
    cursor:pointer;
}

.submit-review:hover {
    background:#1b5e20;
}

.review-card {
    border:1px solid #e5e5e5;
    border-radius:10px;
    padding:18px;
    margin-bottom:15px;
}

.review-card:last-child {
    margin-bottom:0;
}

.review-plant {
    font-size:18px;
    font-weight:bold;
    color:#2e7d32;
    margin-bottom:7px;
}

.review-order {
    color:#777;
    font-size:13px;
    margin-bottom:7px;
}

.stars {
    color:#f5b301;
    font-size:20px;
    letter-spacing:2px;
    margin-bottom:10px;
}

.review-text {
    color:#555;
    line-height:1.6;
}

.review-date {
    color:#999;
    font-size:12px;
    margin-top:10px;
}

.alert {
    padding:13px 16px;
    border-radius:7px;
    margin-bottom:20px;
}

.alert.success {
    background:#e8f5e9;
    color:#2e7d32;
}

.alert.error {
    background:#ffebee;
    color:#c62828;
}

.empty-reviews {
    text-align:center;
    padding:40px;
    color:#777;
}

.empty-icon {
    font-size:50px;
    margin-bottom:12px;
}

@media(max-width:700px) {

    .customer-header {
        flex-direction:column;
        gap:15px;
        text-align:center;
    }

    .customer-nav a {
        display:inline-block;
        margin-bottom:8px;
    }

}

</style>

</head>

<body>


<!-- HEADER -->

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


<!-- NAVIGATION -->

<nav class="customer-nav">

    <a href="dashboard.php">Dashboard</a>

    <a href="plants.php">Browse Plants</a>

    <a href="cart.php">
        Cart (<?php echo $cart_count; ?>)
    </a>

    <a href="orders.php">My Orders</a>

    <a href="bills.php">My Bills</a>

    <a href="reviews.php">My Reviews</a>

</nav>


<!-- MAIN -->

<main class="container">


    <div class="page-heading">

        <h1>
            ⭐ My Reviews
        </h1>

        <p>
            Review plants that you have purchased.
        </p>

    </div>


    <!-- MESSAGE -->

    <?php if ($message !== ""): ?>

        <div class="alert <?php echo $message_type; ?>">

            <?php
            echo htmlspecialchars($message);
            ?>

        </div>

    <?php endif; ?>


    <!-- REVIEW FORM -->

    <div class="review-form-box">

        <h2>Write a Review</h2>


        <?php if (
            $orders_result &&
            mysqli_num_rows($orders_result) > 0
        ): ?>


            <form
                method="POST"
                action="reviews.php"
            >


                <!-- ORDER + PLANT -->

                <div class="form-group">

                    <label for="plant_id">
                        Select Order / Plant
                    </label>

                    <select
                        name="plant_id"
                        id="plant_id"
                        required
                    >

                        <option value="">
                            -- Select Plant --
                        </option>


                        <?php while (
                            $item = mysqli_fetch_assoc($orders_result)
                        ): ?>

                            <option
                                value="<?php echo $item['plant_id']; ?>"
                                data-order="<?php echo $item['order_id']; ?>"
                            >

                                Order #<?php echo $item['order_id']; ?>

                                -

                                <?php
                                echo htmlspecialchars($item['plant_name']);
                                ?>

                            </option>

                        <?php endwhile; ?>

                    </select>

                    <input
                        type="hidden"
                        name="order_id"
                        id="order_id"
                        value=""
                    >

                </div>


                <!-- RATING -->

                <div class="form-group">

                    <label>Rating</label>

                    <div class="rating">

                        <input
                            type="radio"
                            name="rating"
                            id="star5"
                            value="5"
                            required
                        >

                        <label for="star5" title="5 Stars">★</label>


                        <input
                            type="radio"
                            name="rating"
                            id="star4"
                            value="4"
                        >

                        <label for="star4" title="4 Stars">★</label>


                        <input
                            type="radio"
                            name="rating"
                            id="star3"
                            value="3"
                        >

                        <label for="star3" title="3 Stars">★</label>


                        <input
                            type="radio"
                            name="rating"
                            id="star2"
                            value="2"
                        >

                        <label for="star2" title="2 Stars">★</label>


                        <input
                            type="radio"
                            name="rating"
                            id="star1"
                            value="1"
                        >

                        <label for="star1" title="1 Star">★</label>

                    </div>

                </div>


                <!-- COMMENT -->

                <div class="form-group">

                    <label for="comment">
                        Your Review
                    </label>

                    <textarea
                        name="comment"
                        id="comment"
                        maxlength="500"
                        placeholder="Write your experience with this plant..."
                        required
                    ></textarea>

                </div>


                <button
                    type="submit"
                    name="submit_review"
                    class="submit-review"
                >
                    Submit Review
                </button>


            </form>


        <?php else: ?>


            <div class="empty-reviews">

                <div class="empty-icon">🌱</div>

                <h3>No Purchased Plants</h3>

                <p>
                    You can review a plant after purchasing it.
                </p>

            </div>


        <?php endif; ?>

    </div>


    <!-- MY REVIEWS -->

    <div class="reviews-box">

        <h2>My Submitted Reviews</h2>


        <?php if (
            $reviews_result &&
            mysqli_num_rows($reviews_result) > 0
        ): ?>


            <?php while (
                $review = mysqli_fetch_assoc($reviews_result)
            ): ?>


                <div class="review-card">


                    <div class="review-plant">

                        🌱

                        <?php
                        echo htmlspecialchars($review['plant_name']);
                        ?>

                    </div>


                    <div class="review-order">

                        Order #<?php echo $review['order_id']; ?>

                    </div>


                    <div class="stars">

                        <?php

                        $rating = (int)$review['rating'];

                        for ($i = 1; $i <= 5; $i++) {

                            echo $i <= $rating
                                ? '★'
                                : '☆';
                        }

                        ?>

                    </div>


                    <div class="review-text">

                        <?php
                        echo nl2br(
                            htmlspecialchars(
                                isset($review['comment'])
                                    ? $review['comment']
                                    : ''
                            )
                        );
                        ?>

                    </div>


                    <?php if (!empty($review['review_date'])): ?>

                        <div class="review-date">

                            Reviewed on:

                            <?php
                            echo date(
                                'd-m-Y H:i',
                                strtotime($review['review_date'])
                            );
                            ?>

                        </div>

                    <?php endif; ?>


                </div>


            <?php endwhile; ?>


        <?php else: ?>


            <div class="empty-reviews">

                <div class="empty-icon">⭐</div>

                <h3>No Reviews Yet</h3>

                <p>
                    Your submitted reviews will appear here.
                </p>

            </div>


        <?php endif; ?>


    </div>


</main>


<script>

/*
   When customer selects a plant,
   automatically use the corresponding order_id.
*/

document
    .getElementById('plant_id')
    .addEventListener('change', function () {

        const selected =
            this.options[this.selectedIndex];

        const orderId =
            selected.getAttribute('data-order');

        document.getElementById(
            'order_id'
        ).value = orderId || '';

    });

</script>


</body>

</html>

<?php

mysqli_stmt_close($orders_stmt);
mysqli_stmt_close($reviews_stmt);

?>
