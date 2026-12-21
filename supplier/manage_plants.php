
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
$supplier = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

if (!$supplier) {
    session_destroy();
    header("Location: ../login.php");
    exit();
}

$supplier_id = (int)$supplier['supplier_id'];

/* =========================================
   DELETE PLANT
========================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['delete_plant'])
) {

    $delete_id = (int)($_POST['plant_id'] ?? 0);

    if ($delete_id > 0) {

        $image_sql = "
            SELECT image
            FROM plant
            WHERE plant_id = ?
            AND supplier_id = ?
            LIMIT 1
        ";

        $image_stmt = mysqli_prepare($conn, $image_sql);

        if (!$image_stmt) {
            die("Database error: " . mysqli_error($conn));
        }

        mysqli_stmt_bind_param(
            $image_stmt,
            "ii",
            $delete_id,
            $supplier_id
        );

        mysqli_stmt_execute($image_stmt);

        $image_result = mysqli_stmt_get_result($image_stmt);
        $image_data = mysqli_fetch_assoc($image_result);

        mysqli_stmt_close($image_stmt);

        if ($image_data) {

            $delete_sql = "
                DELETE FROM plant
                WHERE plant_id = ?
                AND supplier_id = ?
            ";

            $delete_stmt = mysqli_prepare($conn, $delete_sql);

            if (!$delete_stmt) {
                die("Database error: " . mysqli_error($conn));
            }

            mysqli_stmt_bind_param(
                $delete_stmt,
                "ii",
                $delete_id,
                $supplier_id
            );

            if (mysqli_stmt_execute($delete_stmt)) {

                if (mysqli_stmt_affected_rows($delete_stmt) > 0) {

                    if (!empty($image_data['image'])) {

                        $image_path =
                            '../uploads/plants/' .
                            basename($image_data['image']);

                        if (file_exists($image_path)) {
                            @unlink($image_path);
                        }
                    }

                    $_SESSION['plant_message'] =
                        "Plant deleted successfully.";

                } else {

                    $_SESSION['plant_message'] =
                        "Unable to delete plant.";
                }

            } else {

                $_SESSION['plant_message'] =
                    "Delete failed: " .
                    mysqli_stmt_error($delete_stmt);
            }

            mysqli_stmt_close($delete_stmt);

        } else {

            $_SESSION['plant_message'] =
                "Plant not found or unauthorized.";
        }

    } else {

        $_SESSION['plant_message'] =
            "Invalid plant selected.";
    }

    header("Location: manage_plants.php");
    exit();
}

/* =========================================
   SUCCESS / ERROR MESSAGE
========================================= */

$message = '';

if (isset($_SESSION['plant_message'])) {
    $message = $_SESSION['plant_message'];
    unset($_SESSION['plant_message']);
}

/* =========================================
   SEARCH
========================================= */

$search = trim($_GET['search'] ?? '');

/* =========================================
   GET PLANTS
========================================= */

$plant_sql = "
    SELECT
        p.plant_id,
        p.plant_name,
        p.description,
        p.price,
        p.stock_quantity,
        p.image,
        p.status,
        c.category_name,
        o.offer_name,
        o.discount_type,
        o.discount_value

    FROM plant p

    INNER JOIN plant_categories c
        ON p.category_id = c.category_id

    LEFT JOIN offers o
        ON p.offer_id = o.offer_id

    WHERE p.supplier_id = ?
";

if ($search !== '') {

    $plant_sql .= "
        AND (
            p.plant_name LIKE ?
            OR c.category_name LIKE ?
        )
    ";
}

$plant_sql .= " ORDER BY p.plant_id DESC";

$stmt = mysqli_prepare($conn, $plant_sql);

if (!$stmt) {
    die("Database error: " . mysqli_error($conn));
}

if ($search !== '') {

    $search_value = '%' . $search . '%';

    mysqli_stmt_bind_param(
        $stmt,
        "iss",
        $supplier_id,
        $search_value,
        $search_value
    );

} else {

    mysqli_stmt_bind_param(
        $stmt,
        "i",
        $supplier_id
    );
}

mysqli_stmt_execute($stmt);

$plants_result = mysqli_stmt_get_result($stmt);

if (!$plants_result) {
    die("Unable to load plants: " . mysqli_stmt_error($stmt));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>UPVAN - Manage Plants</title>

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

.page-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 25px;
    gap: 20px;
}

.page-top h1 {
    margin: 0;
    color: #2e7d32;
}

.add-btn {
    background: #2e7d32;
    color: white;
    text-decoration: none;
    padding: 12px 18px;
    border-radius: 7px;
    font-weight: bold;
}

.add-btn:hover {
    background: #1b5e20;
}

.message {
    background: #e8f5e9;
    color: #2e7d32;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
}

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

.table-box {
    background: white;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
    overflow-x: auto;
}

.plant-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 950px;
}

.plant-table th {
    background: #2e7d32;
    color: white;
    padding: 13px;
    text-align: left;
    white-space: nowrap;
}

.plant-table td {
    padding: 13px;
    border-bottom: 1px solid #eee;
    vertical-align: middle;
}

.plant-table tr:hover {
    background: #f9fff9;
}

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
    background: #e8f5e9;
    border-radius: 8px;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 14px;
}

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

.offer {
    background: #fff8e1;
    color: #e65100;
    padding: 5px 9px;
    border-radius: 5px;
    font-size: 12px;
}

.edit-btn {
    display: inline-block;
    background: #1565c0;
    color: white;
    padding: 7px 12px;
    border-radius: 5px;
    text-decoration: none;
    font-size: 13px;
    margin-bottom: 5px;
}

.edit-btn:hover {
    background: #0d47a1;
}

.delete-btn {
    background: #c62828;
    color: white;
    border: none;
    padding: 7px 12px;
    border-radius: 5px;
    cursor: pointer;
    font-size: 13px;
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
    font-size: 35px;
    margin-bottom: 10px;
}

@media(max-width: 700px) {

    .header {
        flex-direction: column;
        gap: 12px;
    }

    .page-top {
        flex-direction: column;
        align-items: flex-start;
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

<header class="header">

    <div class="logo">UPVAN</div>

    <div class="header-right">

        <span>
            <?php echo htmlspecialchars($supplier['name']); ?>
        </span>

        <a href="../logout.php" class="logout">Logout</a>

    </div>

</header>

<nav class="nav">

    <a href="dashboard.php">Dashboard</a>
    <a href="add_plant.php">Add Plant</a>
    <a href="manage_plants.php">Manage Plants</a>
    <a href="stock.php">Stock</a>
    <a href="orders.php">Orders</a>
    <a href="payments.php">Payments</a>

</nav>

<div class="container">

    <div class="page-top">

        <div>
            <h1>Manage Plants</h1>
            <p>View and manage your plants.</p>
        </div>

        <a href="add_plant.php" class="add-btn">
            + Add New Plant
        </a>

    </div>

    <?php if ($message !== ''): ?>

        <div class="message">
            <?php echo htmlspecialchars($message); ?>
        </div>

    <?php endif; ?>

    <div class="search-box">

        <form method="GET" action="manage_plants.php" class="search-form">

            <input
                type="text"
                name="search"
                placeholder="Search plant or category..."
                value="<?php echo htmlspecialchars($search); ?>"
            >

            <button type="submit">Search</button>

            <?php if ($search !== ''): ?>

                <a href="manage_plants.php" class="clear-btn">
                    Clear
                </a>

            <?php endif; ?>

        </form>

    </div>

    <div class="table-box">

        <?php if (mysqli_num_rows($plants_result) > 0): ?>

            <table class="plant-table">

                <thead>
                    <tr>
                        <th>Image</th>
                        <th>Plant</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Stock</th>
                        <th>Offer</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php while ($plant = mysqli_fetch_assoc($plants_result)): ?>

                        <tr>

                            <td>

                                <?php if (!empty($plant['image'])): ?>

                                    <img
                                        src="../uploads/plants/<?php echo rawurlencode(basename($plant['image'])); ?>"
                                        alt="Plant"
                                        class="plant-image"
                                    >

                                <?php else: ?>

                                    <div class="no-image">No Image</div>

                                <?php endif; ?>

                            </td>

                            <td>

                                <strong>
                                    <?php echo htmlspecialchars($plant['plant_name']); ?>
                                </strong>

                                <?php if (!empty($plant['description'])): ?>

                                    <br>

                                    <small style="color:#777;">

                                        <?php
                                        $short_description = $plant['description'];

                                        if (strlen($short_description) > 70) {
                                            $short_description =
                                                substr($short_description, 0, 70) . '...';
                                        }

                                        echo htmlspecialchars($short_description);
                                        ?>

                                    </small>

                                <?php endif; ?>

                            </td>

                            <td>
                                <?php echo htmlspecialchars($plant['category_name']); ?>
                            </td>

                            <td>
                                ₹<?php echo number_format((float)$plant['price'], 2); ?>
                            </td>

                            <td>
                                <?php echo (int)$plant['stock_quantity']; ?>
                            </td>

                            <td>

                                <?php if (!empty($plant['offer_name'])): ?>

                                    <span class="offer">

                                        <?php

                                        echo htmlspecialchars($plant['offer_name']);

                                        if ($plant['discount_type'] === 'Percentage') {

                                            echo ' (' .
                                                number_format(
                                                    (float)$plant['discount_value'],
                                                    2
                                                ) . '%)';

                                        } else {

                                            echo ' (₹' .
                                                number_format(
                                                    (float)$plant['discount_value'],
                                                    2
                                                ) . ')';
                                        }

                                        ?>

                                    </span>

                                <?php else: ?>

                                    <span style="color:#999;">No Offer</span>

                                <?php endif; ?>

                            </td>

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

                            <td>

                                <!-- CORRECT EDIT FILE NAME -->

                                <a
                                    href="edit_plants.php?id=<?php echo (int)$plant['plant_id']; ?>"
                                    class="edit-btn"
                                >
                                    Edit
                                </a>

                                <form
                                    method="POST"
                                    action="manage_plants.php"
                                    style="display:inline;"
                                    onsubmit="return confirm('Are you sure you want to delete this plant?');"
                                >

                                    <input
                                        type="hidden"
                                        name="plant_id"
                                        value="<?php echo (int)$plant['plant_id']; ?>"
                                    >

                                    <button
                                        type="submit"
                                        name="delete_plant"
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

                <div class="empty-icon">Plant</div>

                <h2>No Plants Found</h2>

                <?php if ($search !== ''): ?>

                    <p>
                        No plants matched
                        "<?php echo htmlspecialchars($search); ?>"
                    </p>

                    <a href="manage_plants.php" class="add-btn">
                        View All Plants
                    </a>

                <?php else: ?>

                    <p>You have not added any plants yet.</p>

                    <br>

                    <a href="add_plant.php" class="add-btn">
                        + Add Your First Plant
                    </a>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>

<?php
mysqli_stmt_close($stmt);
?>
