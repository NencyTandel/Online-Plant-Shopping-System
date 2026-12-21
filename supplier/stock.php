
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
$supplier_id = (int)$supplier['supplier_id'];

mysqli_stmt_close($stmt);


/* =========================================
   UPDATE STOCK
   ========================================= */

$message = '';
$error = '';

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['update_stock'])
) {

    $plant_id = (int)(isset($_POST['plant_id']) ? $_POST['plant_id'] : 0);

    $stock_quantity = trim(
        isset($_POST['stock_quantity']) ? $_POST['stock_quantity'] : ''
    );

    if ($plant_id <= 0) {

        $error = "Invalid plant.";

    } elseif (
        $stock_quantity === '' ||
        !ctype_digit($stock_quantity)
    ) {

        $error = "Stock quantity must be a valid non-negative number.";

    } else {

        $stock_value = (int)$stock_quantity;

        /* CHECK PLANT BELONGS TO SUPPLIER */

        $check_sql = "
            SELECT plant_id
            FROM plant
            WHERE plant_id = ?
            AND supplier_id = ?
            LIMIT 1
        ";

        $check_stmt = mysqli_prepare($conn, $check_sql);

        if (!$check_stmt) {

            $error = "Database error: " . mysqli_error($conn);

        } else {

            mysqli_stmt_bind_param(
                $check_stmt,
                "ii",
                $plant_id,
                $supplier_id
            );

            mysqli_stmt_execute($check_stmt);

            $check_result = mysqli_stmt_get_result($check_stmt);

            if (
                !$check_result ||
                mysqli_num_rows($check_result) !== 1
            ) {
                $error = "You cannot update this plant.";
            }

            mysqli_stmt_close($check_stmt);
        }

        /* UPDATE STOCK */

        if ($error === '') {

            if ($stock_value === 0) {
                $new_status = 'Unavailable';
            } else {
                $new_status = 'Available';
            }

            $update_sql = "
                UPDATE plant
                SET
                    stock_quantity = ?,
                    status = ?
                WHERE plant_id = ?
                AND supplier_id = ?
            ";

            $update_stmt = mysqli_prepare($conn, $update_sql);

            if (!$update_stmt) {

                $error = "Database error: " . mysqli_error($conn);

            } else {

                mysqli_stmt_bind_param(
                    $update_stmt,
                    "isii",
                    $stock_value,
                    $new_status,
                    $plant_id,
                    $supplier_id
                );

                if (mysqli_stmt_execute($update_stmt)) {

                    $message = "Stock updated successfully.";

                } else {

                    $error = "Unable to update stock: " .
                        mysqli_stmt_error($update_stmt);
                }

                mysqli_stmt_close($update_stmt);
            }
        }
    }
}


/* =========================================
   SEARCH
   ========================================= */

$search = trim(
    isset($_GET['search']) ? $_GET['search'] : ''
);


/* =========================================
   GET PLANTS
   ========================================= */

if ($search !== '') {

    $plant_sql = "
        SELECT
            p.plant_id,
            p.plant_name,
            p.price,
            p.stock_quantity,
            p.status,
            p.image,
            c.category_name
        FROM plant p
        INNER JOIN plant_categories c
            ON p.category_id = c.category_id
        WHERE p.supplier_id = ?
        AND (
            p.plant_name LIKE ?
            OR c.category_name LIKE ?
        )
        ORDER BY p.plant_id DESC
    ";

    $plant_stmt = mysqli_prepare($conn, $plant_sql);

    if (!$plant_stmt) {
        die("Database error: " . mysqli_error($conn));
    }

    $search_value = '%' . $search . '%';

    mysqli_stmt_bind_param(
        $plant_stmt,
        "iss",
        $supplier_id,
        $search_value,
        $search_value
    );

} else {

    $plant_sql = "
        SELECT
            p.plant_id,
            p.plant_name,
            p.price,
            p.stock_quantity,
            p.status,
            p.image,
            c.category_name
        FROM plant p
        INNER JOIN plant_categories c
            ON p.category_id = c.category_id
        WHERE p.supplier_id = ?
        ORDER BY p.plant_id DESC
    ";

    $plant_stmt = mysqli_prepare($conn, $plant_sql);

    if (!$plant_stmt) {
        die("Database error: " . mysqli_error($conn));
    }

    mysqli_stmt_bind_param(
        $plant_stmt,
        "i",
        $supplier_id
    );
}

mysqli_stmt_execute($plant_stmt);

$plants_result = mysqli_stmt_get_result($plant_stmt);


/* =========================================
   STOCK SUMMARY
   ========================================= */

$summary_sql = "
    SELECT
        COUNT(*) AS total_plants,

        COALESCE(
            SUM(stock_quantity),
            0
        ) AS total_stock,

        SUM(
            CASE
                WHEN stock_quantity = 0
                THEN 1
                ELSE 0
            END
        ) AS out_of_stock,

        SUM(
            CASE
                WHEN stock_quantity > 0
                AND stock_quantity <= 5
                THEN 1
                ELSE 0
            END
        ) AS low_stock

    FROM plant
    WHERE supplier_id = ?
";

$summary_stmt = mysqli_prepare($conn, $summary_sql);

if ($summary_stmt) {

    mysqli_stmt_bind_param($summary_stmt, "i", $supplier_id);
    mysqli_stmt_execute($summary_stmt);

    $summary_result = mysqli_stmt_get_result($summary_stmt);
    $summary = mysqli_fetch_assoc($summary_result);

    mysqli_stmt_close($summary_stmt);

} else {

    $summary = [
        'total_plants' => 0,
        'total_stock' => 0,
        'out_of_stock' => 0,
        'low_stock' => 0
    ];
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>UPVAN - Stock Management</title>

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

/* NAV */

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
    max-width: 1200px;
    margin: 35px auto;
    padding: 0 20px;
}

/* PAGE TOP */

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

/* MESSAGE */

.message {
    background: #e8f5e9;
    color: #2e7d32;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.error {
    background: #ffebee;
    color: #c62828;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
}

/* SUMMARY */

.summary {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.summary-card {
    background: white;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.07);
}

.summary-card h3 {
    margin: 0 0 8px;
    font-size: 14px;
    color: #777;
}

.summary-number {
    font-size: 28px;
    font-weight: bold;
    color: #2e7d32;
}

.summary-card.warning .summary-number {
    color: #ef6c00;
}

.summary-card.danger .summary-number {
    color: #c62828;
}

/* SEARCH */

.search-box {
    background: white;
    padding: 18px;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.07);
    margin-bottom: 25px;
}

.search-form {
    display: flex;
    gap: 10px;
}

.search-form input {
    flex: 1;
    padding: 11px;
    border: 1px solid #ccc;
    border-radius: 7px;
    font-size: 15px;
}

.search-form button {
    background: #2e7d32;
    color: white;
    border: none;
    padding: 11px 20px;
    border-radius: 7px;
    cursor: pointer;
    font-weight: bold;
}

.clear-btn {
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

.stock-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 900px;
}

.stock-table th {
    background: #2e7d32;
    color: white;
    padding: 14px;
    text-align: left;
}

.stock-table td {
    padding: 14px;
    border-bottom: 1px solid #eee;
    vertical-align: middle;
}

.stock-table tr:hover {
    background: #f9fff9;
}

/* IMAGE */

.plant-image {
    width: 60px;
    height: 60px;
    object-fit: cover;
    border-radius: 8px;
    border: 1px solid #ddd;
}

.no-image {
    width: 60px;
    height: 60px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #e8f5e9;
    border-radius: 8px;
    font-size: 25px;
}

/* STOCK INPUT */

.stock-form {
    display: flex;
    align-items: center;
    gap: 7px;
}

.stock-input {
    width: 90px;
    padding: 9px;
    border: 1px solid #bbb;
    border-radius: 6px;
    font-size: 14px;
}

.stock-input:focus {
    outline: none;
    border-color: #2e7d32;
}

.update-btn {
    background: #2e7d32;
    color: white;
    border: none;
    padding: 9px 12px;
    border-radius: 6px;
    cursor: pointer;
    font-weight: bold;
}

.update-btn:hover {
    background: #1b5e20;
}

/* STOCK BADGES */

.stock-number {
    font-size: 18px;
    font-weight: bold;
}

.stock-good {
    color: #2e7d32;
}

.stock-low {
    color: #ef6c00;
}

.stock-out {
    color: #c62828;
}

/* STATUS */

.badge {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 15px;
    font-size: 12px;
    font-weight: bold;
}

.available {
    background: #e8f5e9;
    color: #2e7d32;
}

.unavailable {
    background: #ffebee;
    color: #c62828;
}

/* EDIT */

.edit-btn {
    display: inline-block;
    background: #1565c0;
    color: white;
    padding: 8px 12px;
    border-radius: 6px;
    text-decoration: none;
    font-size: 13px;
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

@media(max-width: 800px) {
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

    .search-form {
        flex-direction: column;
    }

    .search-form button,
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
        🌿 UPVAN
    </div>

    <div class="header-right">

        <span>
            <?php echo htmlspecialchars($supplier['name']); ?>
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
    <a href="payments.php">Payments</a>

</nav>


<!-- MAIN -->

<div class="container">

    <div class="page-top">

        <h1>📦 Stock Management</h1>

        <p>Manage the stock quantity of your plants.</p>

    </div>


    <!-- MESSAGES -->

    <?php if ($message !== ''): ?>

        <div class="message">
            <?php echo htmlspecialchars($message); ?>
        </div>

    <?php endif; ?>


    <?php if ($error !== ''): ?>

        <div class="error">
            <?php echo htmlspecialchars($error); ?>
        </div>

    <?php endif; ?>


    <!-- SUMMARY -->

    <div class="summary">

        <div class="summary-card">

            <h3>Total Plants</h3>

            <div class="summary-number">
                <?php echo (int)$summary['total_plants']; ?>
            </div>

        </div>


        <div class="summary-card">

            <h3>Total Stock</h3>

            <div class="summary-number">
                <?php echo (int)$summary['total_stock']; ?>
            </div>

        </div>


        <div class="summary-card warning">

            <h3>Low Stock</h3>

            <div class="summary-number">
                <?php echo (int)$summary['low_stock']; ?>
            </div>

        </div>


        <div class="summary-card danger">

            <h3>Out of Stock</h3>

            <div class="summary-number">
                <?php echo (int)$summary['out_of_stock']; ?>
            </div>

        </div>

    </div>


    <!-- SEARCH -->

    <div class="search-box">

        <form method="GET" class="search-form">

            <input
                type="text"
                name="search"
                placeholder="Search plant or category..."
                value="<?php echo htmlspecialchars($search); ?>"
            >

            <button type="submit">
                Search
            </button>

            <?php if ($search !== ''): ?>

                <a href="stock.php" class="clear-btn">
                    Clear
                </a>

            <?php endif; ?>

        </form>

    </div>


    <!-- TABLE -->

    <div class="table-box">

        <?php if (
            $plants_result &&
            mysqli_num_rows($plants_result) > 0
        ): ?>

            <table class="stock-table">

                <thead>

                    <tr>
                        <th>Image</th>
                        <th>Plant</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Current Stock</th>
                        <th>Update Stock</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                    <?php while ($plant = mysqli_fetch_assoc($plants_result)): ?>

                        <tr>

                            <!-- IMAGE -->

                            <td>

                                <?php if (!empty($plant['image'])): ?>

                                    <img
                                        src="<?php
                                        echo htmlspecialchars(
                                            '../uploads/plants/' . $plant['image']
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

                            </td>


                            <!-- PLANT -->

                            <td>
                                <strong>
                                    <?php echo htmlspecialchars($plant['plant_name']); ?>
                                </strong>
                            </td>


                            <!-- CATEGORY -->

                            <td>
                                <?php echo htmlspecialchars($plant['category_name']); ?>
                            </td>


                            <!-- PRICE -->

                            <td>
                                ₹<?php echo number_format((float)$plant['price'], 2); ?>
                            </td>


                            <!-- CURRENT STOCK -->

                            <td>

                                <?php

                                $current_stock = (int)$plant['stock_quantity'];

                                if ($current_stock === 0) {
                                    $stock_class = 'stock-out';
                                } elseif ($current_stock <= 5) {
                                    $stock_class = 'stock-low';
                                } else {
                                    $stock_class = 'stock-good';
                                }

                                ?>

                                <span class="stock-number <?php echo $stock_class; ?>">
                                    <?php echo $current_stock; ?>
                                </span>

                                <?php if ($current_stock === 0): ?>

                                    <br>
                                    <small style="color:#c62828;">
                                        Out of stock
                                    </small>

                                <?php elseif ($current_stock <= 5): ?>

                                    <br>
                                    <small style="color:#ef6c00;">
                                        Low stock
                                    </small>

                                <?php endif; ?>

                            </td>


                            <!-- UPDATE STOCK -->

                            <td>

                                <form method="POST" class="stock-form">

                                    <input
                                        type="hidden"
                                        name="plant_id"
                                        value="<?php echo (int)$plant['plant_id']; ?>"
                                    >

                                    <input
                                        type="number"
                                        name="stock_quantity"
                                        class="stock-input"
                                        min="0"
                                        value="<?php echo $current_stock; ?>"
                                        required
                                    >

                                    <button
                                        type="submit"
                                        name="update_stock"
                                        class="update-btn"
                                    >
                                        Update
                                    </button>

                                </form>

                            </td>


                            <!-- STATUS -->

                            <td>

                                <?php if ($plant['status'] === 'Available'): ?>

                                    <span class="badge available">
                                        Available
                                    </span>

                                <?php else: ?>

                                    <span class="badge unavailable">
                                        Unavailable
                                    </span>

                                <?php endif; ?>

                            </td>


                            <!-- ACTION -->

                            <td>

                                <a
                                    href="edit_plant.php?id=<?php echo (int)$plant['plant_id']; ?>"
                                    class="edit-btn"
                                >
                                    Edit
                                </a>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                </tbody>

            </table>

        <?php else: ?>

            <div class="empty">

                <div class="empty-icon">
                    📦
                </div>

                <h2>No Plants Found</h2>

                <?php if ($search !== ''): ?>

                    <p>
                        No plants matched
                        "<?php echo htmlspecialchars($search); ?>"
                    </p>

                <?php else: ?>

                    <p>
                        You have not added any plants yet.
                    </p>

                    <br>

                    <a
                        href="add_plant.php"
                        class="update-btn"
                        style="text-decoration:none; display:inline-block;"
                    >
                        + Add Plant
                    </a>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>

<?php

mysqli_stmt_close($plant_stmt);

?>

