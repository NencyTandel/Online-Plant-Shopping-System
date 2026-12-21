
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
include '../database.php';

/* ADMIN LOGIN CHECK */
if (!isset($_SESSION['login_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../login.php");
    exit();
}

$message = '';
$error = '';
$search = trim(isset($_GET['search']) ? $_GET['search'] : '');

/* ADD CATEGORY */
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_category'])) {

    $category_name = trim(isset($_POST['category_name']) ? $_POST['category_name'] : '');
    $description = trim(isset($_POST['description']) ? $_POST['description'] : '');

    if ($category_name == '') {
        $error = "Category name is required.";
    } elseif (strlen($category_name) > 15) {
        $error = "Category name cannot exceed 15 characters.";
    } elseif (strlen($description) > 50) {
        $error = "Description cannot exceed 50 characters.";
    } else {

        /* CHECK DUPLICATE CATEGORY */
        $check_stmt = mysqli_prepare(
            $conn,
            "SELECT category_id FROM plant_categories WHERE category_name = ?"
        );

        mysqli_stmt_bind_param($check_stmt, "s", $category_name);
        mysqli_stmt_execute($check_stmt);

        $check_result = mysqli_stmt_get_result($check_stmt);

        if (mysqli_num_rows($check_result) > 0) {
            $error = "This category already exists.";
        }

        mysqli_stmt_close($check_stmt);
    }

    /* SAVE CATEGORY */
    if ($error == '') {

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO plant_categories (category_name, description, status)
             VALUES (?, ?, 'Active')"
        );

        mysqli_stmt_bind_param($stmt, "ss", $category_name, $description);

        if (mysqli_stmt_execute($stmt)) {
            $message = "Category added successfully.";
        } else {
            $error = "Unable to add category.";
        }

        mysqli_stmt_close($stmt);
    }
}

/* CHANGE CATEGORY STATUS */
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_status'])) {

    $category_id = (int)(isset($_POST['category_id']) ? $_POST['category_id'] : 0);
    $new_status = isset($_POST['new_status']) ? $_POST['new_status'] : '';

    if ($category_id <= 0) {
        $error = "Invalid category.";
    } elseif (!in_array($new_status, ['Active', 'Inactive'])) {
        $error = "Invalid category status.";
    } else {

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE plant_categories SET status = ? WHERE category_id = ?"
        );

        mysqli_stmt_bind_param($stmt, "si", $new_status, $category_id);

        if (mysqli_stmt_execute($stmt)) {
            $message = "Category status updated successfully.";
        } else {
            $error = "Unable to update category status.";
        }

        mysqli_stmt_close($stmt);
    }
}

/* GET CATEGORIES */
$sql = "SELECT category_id, category_name, description, status
        FROM plant_categories";

$params = [];
$types = "";

if ($search != '') {

    $sql .= " WHERE category_id LIKE ?
              OR category_name LIKE ?
              OR description LIKE ?";

    $search_value = "%" . $search . "%";

    $params = [$search_value, $search_value, $search_value];
    $types = "sss";
}

$sql .= " ORDER BY category_id DESC";

$stmt = mysqli_prepare($conn, $sql);

if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);

$categories_result = mysqli_stmt_get_result($stmt);

/* COUNTS */
$count_result = mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END) AS active,
        SUM(CASE WHEN status = 'Inactive' THEN 1 ELSE 0 END) AS inactive
     FROM plant_categories"
);

$counts = mysqli_fetch_assoc($count_result);

$total_categories = $counts['total'] ?? 0;
$active_categories = $counts['active'] ?? 0;
$inactive_categories = $counts['inactive'] ?? 0;

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>UPVAN - Categories</title>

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

.logout {
    background: white;
    color: #2e7d32;
    padding: 8px 15px;
    border-radius: 6px;
    text-decoration: none;
    font-weight: bold;
}

.nav {
    background: #1b5e20;
    padding: 13px 6%;
    display: flex;
    flex-wrap: wrap;
    gap: 24px;
}

.nav a {
    color: white;
    text-decoration: none;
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
    margin-bottom: 25px;
}

.page-top h1 {
    margin: 0 0 8px;
    color: #2e7d32;
}

.page-top p {
    margin: 0;
    color: #777;
}

.message,
.error {
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.message {
    background: #e8f5e9;
    color: #2e7d32;
}

.error {
    background: #ffebee;
    color: #c62828;
}

/* SUMMARY */

.summary {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.summary-card {
    background: white;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.07);
    border-left: 5px solid #2e7d32;
}

.summary-card.active {
    border-left-color: #1565c0;
}

.summary-card.inactive {
    border-left-color: #c62828;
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

.active .summary-number {
    color: #1565c0;
}

.inactive .summary-number {
    color: #c62828;
}

/* ADD CATEGORY */

.add-box,
.filter-box {
    background: white;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.07);
    margin-bottom: 25px;
}

.add-box {
    padding: 22px;
}

.add-box h2 {
    margin-top: 0;
    color: #2e7d32;
}

.category-form {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.form-group.full {
    grid-column: 1 / -1;
}

.form-group label {
    font-size: 14px;
    font-weight: bold;
}

.form-group input,
.form-group textarea {
    padding: 11px;
    border: 1px solid #ccc;
    border-radius: 7px;
    font-family: Arial;
    font-size: 14px;
}

.form-group textarea {
    resize: vertical;
    min-height: 80px;
}

.add-btn,
.filter-form button {
    background: #2e7d32;
    color: white;
    border: none;
    padding: 11px 20px;
    border-radius: 7px;
    cursor: pointer;
    font-weight: bold;
}

.add-btn {
    width: fit-content;
}

.add-btn:hover,
.filter-form button:hover {
    background: #1b5e20;
}

/* SEARCH */

.filter-box {
    padding: 18px;
}

.filter-form {
    display: flex;
    gap: 10px;
}

.filter-form input {
    flex: 1;
    padding: 11px;
    border: 1px solid #ccc;
    border-radius: 7px;
    font-size: 14px;
}

.clear-btn {
    padding: 11px 18px;
    background: #eee;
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

.category-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

.category-table th {
    background: #2e7d32;
    color: white;
    padding: 14px;
    text-align: left;
}

.category-table td {
    padding: 16px 14px;
    border-bottom: 1px solid #eee;
    vertical-align: middle;
}

.category-table tr:hover {
    background: #f9fff9;
}

.category-id {
    color: #2e7d32;
    font-weight: bold;
}

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 15px;
    font-size: 12px;
    font-weight: bold;
}

.status-active {
    background: #e8f5e9;
    color: #2e7d32;
}

.status-inactive {
    background: #ffebee;
    color: #c62828;
}

.status-btn {
    border: none;
    padding: 8px 12px;
    border-radius: 6px;
    cursor: pointer;
    font-weight: bold;
}

.deactivate-btn {
    background: #ffebee;
    color: #c62828;
}

.activate-btn {
    background: #e8f5e9;
    color: #2e7d32;
}

.empty {
    text-align: center;
    padding: 60px 20px;
    color: #777;
}

.empty-icon {
    font-size: 50px;
}

@media(max-width: 700px) {

    .header {
        flex-direction: column;
        gap: 12px;
    }

    .summary,
    .category-form {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .filter-form {
        flex-direction: column;
    }

    .nav {
        padding: 13px 20px;
        gap: 12px;
    }
}

</style>

</head>

<body>

<header class="header">

    <div class="logo">🌿 UPVAN</div>

    <div class="header-right">
        <span>👤 Admin</span>
        <a href="../logout.php" class="logout">Logout</a>
    </div>

</header>

<nav class="nav">

    <a href="dashboard.php">Dashboard</a>
    <a href="customers.php">Customers</a>
    <a href="suppliers.php">Suppliers</a>
    <a href="categories.php">Categories</a>
    <a href="plants.php">Plants</a>
    <a href="offers.php">Offers</a>
    <a href="orders.php">Orders</a>
    <a href="bills.php">Bills</a>
    <a href="reviews.php">Reviews</a>

</nav>

<div class="container">

    <div class="page-top">
        <h1>🌱 Categories</h1>
        <p>Create and manage plant categories.</p>
    </div>

    <?php if ($message != ''): ?>
        <div class="message">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <?php if ($error != ''): ?>
        <div class="error">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <!-- SUMMARY -->

    <div class="summary">

        <div class="summary-card">
            <h3>Total Categories</h3>
            <div class="summary-number">
                <?php echo $total_categories; ?>
            </div>
        </div>

        <div class="summary-card active">
            <h3>Active Categories</h3>
            <div class="summary-number">
                <?php echo $active_categories; ?>
            </div>
        </div>

        <div class="summary-card inactive">
            <h3>Inactive Categories</h3>
            <div class="summary-number">
                <?php echo $inactive_categories; ?>
            </div>
        </div>

    </div>

    <!-- ADD CATEGORY -->

    <div class="add-box">

        <h2>➕ Add New Category</h2>

        <form method="POST" class="category-form">

            <div class="form-group">

                <label>Category Name *</label>

                <input
                    type="text"
                    name="category_name"
                    maxlength="15"
                    placeholder="Enter category name"
                    required
                >

            </div>

            <div class="form-group">

                <label>Description</label>

                <input
                    type="text"
                    name="description"
                    maxlength="50"
                    placeholder="Enter category description"
                >

            </div>

            <div class="form-group full">

                <button type="submit" name="add_category" class="add-btn">
                    Add Category
                </button>

            </div>

        </form>

    </div>

    <!-- SEARCH -->

    <div class="filter-box">

        <form method="GET" class="filter-form">

            <input
                type="text"
                name="search"
                placeholder="Search category ID, name or description..."
                value="<?php echo htmlspecialchars($search); ?>"
            >

            <button type="submit">Search</button>

            <?php if ($search != ''): ?>
                <a href="categories.php" class="clear-btn">Clear</a>
            <?php endif; ?>

        </form>

    </div>

    <!-- CATEGORY TABLE -->

    <div class="table-box">

        <?php if ($categories_result && mysqli_num_rows($categories_result) > 0): ?>

            <table class="category-table">

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Category Name</th>
                        <th>Description</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                <?php while ($category = mysqli_fetch_assoc($categories_result)): ?>

                    <tr>

                        <td>
                            <span class="category-id">
                                #<?php echo htmlspecialchars($category['category_id']); ?>
                            </span>
                        </td>

                        <td>
                            <strong>
                                <?php echo htmlspecialchars($category['category_name']); ?>
                            </strong>
                        </td>

                        <td>
                            <?php
                            echo !empty($category['description'])
                                ? htmlspecialchars($category['description'])
                                : '-';
                            ?>
                        </td>

                        <td>

                            <span class="status status-<?php echo strtolower(htmlspecialchars($category['status'])); ?>">
                                <?php echo htmlspecialchars($category['status']); ?>
                            </span>

                        </td>

                        <td>

                            <form method="POST">

                                <input
                                    type="hidden"
                                    name="category_id"
                                    value="<?php echo htmlspecialchars($category['category_id']); ?>"
                                >

                                <?php if ($category['status'] == 'Active'): ?>

                                    <input
                                        type="hidden"
                                        name="new_status"
                                        value="Inactive"
                                    >

                                    <button
                                        type="submit"
                                        name="change_status"
                                        class="status-btn deactivate-btn"
                                    >
                                        Deactivate
                                    </button>

                                <?php else: ?>

                                    <input
                                        type="hidden"
                                        name="new_status"
                                        value="Active"
                                    >

                                    <button
                                        type="submit"
                                        name="change_status"
                                        class="status-btn activate-btn"
                                    >
                                        Activate
                                    </button>

                                <?php endif; ?>

                            </form>

                        </td>

                    </tr>

                <?php endwhile; ?>

                </tbody>

            </table>

        <?php else: ?>

            <div class="empty">

                <div class="empty-icon">🌱</div>

                <h2>No Categories Found</h2>

                <?php if ($search != ''): ?>

                    <p>No categories matched your search.</p>

                    <a href="categories.php" class="clear-btn">
                        View All Categories
                    </a>

                <?php else: ?>

                    <p>No categories have been added yet.</p>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
