<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../database.php';

/* CHECK ADMIN LOGIN */
if (
    !isset($_SESSION['login_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../login.php");
    exit();
}

/* MESSAGE */
$message = "";
$message_type = "";

/* DELETE REVIEW */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['delete_review'])
) {
    $review_id = isset($_POST['review_id'])
        ? (int)$_POST['review_id']
        : 0;

    if ($review_id <= 0) {
        $message = "Invalid review.";
        $message_type = "error";
    } else {
        $delete_sql = "
            DELETE FROM review
            WHERE review_id = ?
        ";

        $delete_stmt = mysqli_prepare(
            $conn,
            $delete_sql
        );

        if (!$delete_stmt) {
            $message = "Database error: " . mysqli_error($conn);
            $message_type = "error";
        } else {
            mysqli_stmt_bind_param(
                $delete_stmt,
                "i",
                $review_id
            );

            if (mysqli_stmt_execute($delete_stmt)) {
                $message = "Review deleted successfully.";
                $message_type = "success";
            } else {
                $message =
                    "Unable to delete review: " .
                    mysqli_stmt_error($delete_stmt);
                $message_type = "error";
            }

            mysqli_stmt_close($delete_stmt);
        }
    }
}

/* SEARCH */
$search = trim(
    isset($_GET['search']) ? $_GET['search'] : ''
);

/* GET REVIEWS */
$reviews_sql = "
    SELECT
        r.review_id,
        r.customer_id,
        r.plant_id,
        r.order_id,
        r.rating,
        r.comment,
        r.review_date,
        c.name AS customer_name,
        c.email AS customer_email,
        p.plant_name
    FROM review r
    INNER JOIN customer c
        ON r.customer_id = c.customer_id
    INNER JOIN plant p
        ON r.plant_id = p.plant_id
    WHERE 1 = 1
";

$types = "";
$params = [];

if ($search !== '') {
    $reviews_sql .= "
        AND (
            CAST(r.review_id AS CHAR) LIKE ?
            OR CAST(r.order_id AS CHAR) LIKE ?
            OR c.name LIKE ?
            OR c.email LIKE ?
            OR p.plant_name LIKE ?
            OR r.comment LIKE ?
        )
    ";

    $search_value = '%' . $search . '%';

    $types = "ssssss";

    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;
}

$reviews_sql .= "
    ORDER BY r.review_id DESC
";

$reviews_stmt = mysqli_prepare(
    $conn,
    $reviews_sql
);

if (!$reviews_stmt) {
    die(
        "Database error: " .
        mysqli_error($conn)
    );
}

/* BIND SEARCH PARAMETERS */
if ($types !== '') {
    $bind_values = [];
    $bind_values[] = $types;

    foreach ($params as $key => $value) {
        $bind_values[] = &$params[$key];
    }

    call_user_func_array(
        [
            $reviews_stmt,
            'bind_param'
        ],
        $bind_values
    );
}

/* EXECUTE */
if (!mysqli_stmt_execute($reviews_stmt)) {
    die(
        "Database error: " .
        mysqli_stmt_error($reviews_stmt)
    );
}

$reviews_result = mysqli_stmt_get_result(
    $reviews_stmt
);

/* REVIEW COUNT */
$count_sql = "
    SELECT COUNT(*) AS total
    FROM review
";

$count_result = mysqli_query(
    $conn,
    $count_sql
);

$total_reviews = 0;

if ($count_result) {
    $count_data = mysqli_fetch_assoc(
        $count_result
    );

    $total_reviews = (int)$count_data['total'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>
<title>UPVAN - Reviews</title>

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

.container {
    max-width: 1250px;
    margin: 35px auto;
    padding: 0 20px;
}

.page-heading {
    margin-bottom: 25px;
}

.page-heading h1 {
    margin: 0;
    color: #2e7d32;
}

.page-heading p {
    color: #777;
}

.alert {
    padding: 13px 16px;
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

.summary {
    background: white;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.07);
    margin-bottom: 25px;
}

.summary h3 {
    margin: 0 0 8px;
    color: #777;
    font-size: 14px;
}

.summary-number {
    font-size: 28px;
    font-weight: bold;
    color: #2e7d32;
}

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

.search-input {
    flex: 1;
    min-width: 250px;
    padding: 11px;
    border: 1px solid #ccc;
    border-radius: 7px;
    font-size: 14px;
}

.search-btn {
    background: #2e7d32;
    color: white;
    border: none;
    padding: 11px 20px;
    border-radius: 7px;
    cursor: pointer;
    font-weight: bold;
}

.search-btn:hover {
    background: #1b5e20;
}

.clear-btn {
    padding: 11px 18px;
    background: #eeeeee;
    color: #333;
    text-decoration: none;
    border-radius: 7px;
}

.table-box {
    background: white;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
    overflow-x: auto;
}

.review-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1100px;
}

.review-table th {
    background: #2e7d32;
    color: white;
    padding: 14px;
    text-align: left;
}

.review-table td {
    padding: 14px;
    border-bottom: 1px solid #eee;
    vertical-align: top;
}

.review-table tr:hover {
    background: #f9fff9;
}

.review-id {
    font-weight: bold;
    color: #2e7d32;
}

.customer-name {
    font-weight: bold;
    color: #333;
    margin-bottom: 4px;
}

.customer-email {
    color: #777;
    font-size: 12px;
}

.plant-name {
    font-weight: bold;
    color: #2e7d32;
}

.rating {
    color: #f5b301;
    font-size: 20px;
    letter-spacing: 2px;
    white-space: nowrap;
}

.rating-number {
    color: #777;
    font-size: 12px;
    margin-top: 3px;
}

.comment {
    max-width: 300px;
    line-height: 1.5;
    color: #555;
    word-wrap: break-word;
}

.review-date {
    color: #777;
    font-size: 13px;
    white-space: nowrap;
}

.delete-btn {
    background: #c62828;
    color: white;
    border: none;
    padding: 8px 13px;
    border-radius: 6px;
    cursor: pointer;
    font-weight: bold;
}

.delete-btn:hover {
    background: #b71c1c;
}

.empty {
    text-align: center;
    padding: 60px 20px;
    color: #777;
}

.empty-icon {
    font-size: 55px;
    margin-bottom: 10px;
}

@media(max-width: 700px) {
    .header {
        flex-direction: column;
        gap: 12px;
        text-align: center;
    }

    .filter-form {
        flex-direction: column;
    }

    .search-input {
        width: 100%;
        min-width: 0;
    }

    .search-btn,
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

<header class="header">
    <div class="logo">
        🌿 UPVAN
    </div>

    <div class="header-right">
        <span>
            Admin
        </span>

        <a
            href="../logout.php"
            class="logout"
        >
            Logout
        </a>
    </div>
</header>

<nav class="nav">
    <a href="dashboard.php">Dashboard</a>
    <a href="categories.php">Categories</a>
    <a href="plants.php">Plants</a>
    <a href="suppliers.php">Suppliers</a>
    <a href="customers.php">Customers</a>
    <a href="offers.php">Offers</a>
    <a href="reviews.php">Reviews</a>
</nav>

<div class="container">

    <div class="page-heading">
        <h1>
            ⭐ Customer Reviews
        </h1>

        <p>
            View and manage customer reviews.
        </p>
    </div>

    <?php if ($message !== ''): ?>

        <div
            class="alert <?php
            echo htmlspecialchars($message_type);
            ?>"
        >
            <?php
            echo htmlspecialchars($message);
            ?>
        </div>

    <?php endif; ?>

    <div class="summary">

        <h3>
            Total Reviews
        </h3>

        <div class="summary-number">
            <?php
            echo $total_reviews;
            ?>
        </div>

    </div>

    <div class="filter-box">

        <form
            method="GET"
            class="filter-form"
        >

            <input
                type="text"
                name="search"
                class="search-input"
                placeholder="Search review ID, customer, plant, order or comment..."
                value="<?php
                echo htmlspecialchars($search);
                ?>"
            >

            <button
                type="submit"
                class="search-btn"
            >
                Search
            </button>

            <?php if ($search !== ''): ?>

                <a
                    href="reviews.php"
                    class="clear-btn"
                >
                    Clear
                </a>

            <?php endif; ?>

        </form>

    </div>

    <div class="table-box">

        <?php if (
            $reviews_result &&
            mysqli_num_rows($reviews_result) > 0
        ): ?>

            <table class="review-table">

                <thead>

                    <tr>
                        <th>Review</th>
                        <th>Customer</th>
                        <th>Plant</th>
                        <th>Order</th>
                        <th>Rating</th>
                        <th>Comment</th>
                        <th>Date</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                <?php while (
                    $review =
                    mysqli_fetch_assoc(
                        $reviews_result
                    )
                ): ?>

                    <tr>

                        <td>
                            <span class="review-id">
                                #
                                <?php
                                echo (int)$review['review_id'];
                                ?>
                            </span>
                        </td>

                        <td>

                            <div class="customer-name">
                                <?php
                                echo htmlspecialchars(
                                    $review['customer_name']
                                );
                                ?>
                            </div>

                            <div class="customer-email">
                                <?php
                                echo htmlspecialchars(
                                    $review['customer_email']
                                );
                                ?>
                            </div>

                        </td>

                        <td>

                            <div class="plant-name">
                                🌱
                                <?php
                                echo htmlspecialchars(
                                    $review['plant_name']
                                );
                                ?>
                            </div>

                        </td>

                        <td>
                            #
                            <?php
                            echo (int)$review['order_id'];
                            ?>
                        </td>

                        <td>

                            <?php
                            $rating =
                                (int)$review['rating'];

                            if ($rating < 0) {
                                $rating = 0;
                            }

                            if ($rating > 5) {
                                $rating = 5;
                            }
                            ?>

                            <div class="rating">

                                <?php
                                for (
                                    $i = 1;
                                    $i <= 5;
                                    $i++
                                ) {
                                    echo $i <= $rating
                                        ? '★'
                                        : '☆';
                                }
                                ?>

                            </div>

                            <div class="rating-number">
                                <?php
                                echo $rating;
                                ?>
                                / 5
                            </div>

                        </td>

                        <td>

                            <div class="comment">

                                <?php
                                if (
                                    !empty(
                                        $review['comment']
                                    )
                                ) {
                                    echo nl2br(
                                        htmlspecialchars(
                                            $review['comment']
                                        )
                                    );
                                } else {
                                    echo '<span style="color:#999;">No comment</span>';
                                }
                                ?>

                            </div>

                        </td>

                        <td>

                            <div class="review-date">

                                <?php
                                if (
                                    !empty(
                                        $review['review_date']
                                    )
                                ) {
                                    echo htmlspecialchars(
                                        date(
                                            'd M Y, h:i A',
                                            strtotime(
                                                $review['review_date']
                                            )
                                        )
                                    );
                                } else {
                                    echo '-';
                                }
                                ?>

                            </div>

                        </td>

                        <td>

                            <form
                                method="POST"
                                onsubmit="return confirm('Are you sure you want to delete this review?');"
                            >

                                <input
                                    type="hidden"
                                    name="review_id"
                                    value="<?php
                                    echo (int)$review['review_id'];
                                    ?>"
                                >

                                <button
                                    type="submit"
                                    name="delete_review"
                                    class="delete-btn"
                                >
                                    Delete
                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endwhile; ?>

                </tbody>

            </table>

        <?php else: ?>

            <div class="empty">

                <div class="empty-icon">
                    ⭐
                </div>

                <h2>
                    No Reviews Found
                </h2>

                <?php if ($search !== ''): ?>

                    <p>
                        No reviews matched your search.
                    </p>

                    <a
                        href="reviews.php"
                        class="clear-btn"
                    >
                        View All Reviews
                    </a>

                <?php else: ?>

                    <p>
                        Customer reviews will appear here.
                    </p>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>

<?php
mysqli_stmt_close($reviews_stmt);
?>