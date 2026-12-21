
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../database.php';

/* =========================================
   CHECK ADMIN LOGIN
========================================= */

if (
    !isset($_SESSION['login_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../login.php");
    exit();
}

$message = '';
$error = '';

$allowed_discount_types = ['Percentage', 'Fixed'];
$allowed_statuses = ['Active', 'Inactive'];

/* =========================================
   ADD / EDIT OFFER
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_offer'])) {

    $offer_id = (int)($_POST['offer_id'] ?? 0);
    $offer_name = trim($_POST['offer_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $discount_type = trim($_POST['discount_type'] ?? '');
    $discount_value = (float)($_POST['discount_value'] ?? 0);
    $start_date = trim($_POST['start_date'] ?? '');
    $end_date = trim($_POST['end_date'] ?? '');
    $status = trim($_POST['status'] ?? 'Active');

    if ($offer_name === '') {
        $error = "Offer name is required.";
    } elseif (strlen($offer_name) > 100) {
        $error = "Offer name cannot exceed 100 characters.";
    } elseif (!in_array($discount_type, $allowed_discount_types, true)) {
        $error = "Invalid discount type.";
    } elseif ($discount_value <= 0) {
        $error = "Discount value must be greater than 0.";
    } elseif ($discount_type === 'Percentage' && $discount_value > 100) {
        $error = "Percentage discount cannot exceed 100%.";
    } elseif ($start_date === '' || $end_date === '') {
        $error = "Both start date and end date are required.";
    } elseif ($end_date < $start_date) {
        $error = "End date cannot be before start date.";
    } elseif (!in_array($status, $allowed_statuses, true)) {
        $error = "Invalid status.";
    } elseif (strlen($description) > 255) {
        $error = "Description cannot exceed 255 characters.";
    } else {

        if ($offer_id > 0) {

            /* UPDATE OFFER */

            $sql = "
                UPDATE offers
                SET
                    offer_name = ?,
                    description = ?,
                    discount_type = ?,
                    discount_value = ?,
                    start_date = ?,
                    end_date = ?,
                    status = ?
                WHERE offer_id = ?
            ";

            $stmt = mysqli_prepare($conn, $sql);

            if (!$stmt) {
                $error = "Database error: " . mysqli_error($conn);
            } else {

                mysqli_stmt_bind_param(
                    $stmt,
                    "sssdsssi",
                    $offer_name,
                    $description,
                    $discount_type,
                    $discount_value,
                    $start_date,
                    $end_date,
                    $status,
                    $offer_id
                );

                if (mysqli_stmt_execute($stmt)) {
                    $message = "Offer updated successfully.";
                } else {
                    $error = "Unable to update offer: " . mysqli_stmt_error($stmt);
                }

                mysqli_stmt_close($stmt);
            }

        } else {

            /* INSERT OFFER */

            $sql = "
                INSERT INTO offers
                (
                    offer_name,
                    description,
                    discount_type,
                    discount_value,
                    start_date,
                    end_date,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ";

            $stmt = mysqli_prepare($conn, $sql);

            if (!$stmt) {
                $error = "Database error: " . mysqli_error($conn);
            } else {

                mysqli_stmt_bind_param(
                    $stmt,
                    "sssdsss",
                    $offer_name,
                    $description,
                    $discount_type,
                    $discount_value,
                    $start_date,
                    $end_date,
                    $status
                );

                if (mysqli_stmt_execute($stmt)) {
                    $message = "Offer added successfully.";
                } else {
                    $error = "Unable to add offer: " . mysqli_stmt_error($stmt);
                }

                mysqli_stmt_close($stmt);
            }
        }
    }
}

/* =========================================
   DELETE OFFER
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_offer'])) {

    $offer_id = (int)($_POST['offer_id'] ?? 0);

    if ($offer_id <= 0) {
        $error = "Invalid offer.";
    } else {

        /* CHECK WHETHER OFFER IS ASSIGNED TO PLANTS */

        $check_sql = "
            SELECT COUNT(*) AS total
            FROM plant
            WHERE offer_id = ?
        ";

        $check_stmt = mysqli_prepare($conn, $check_sql);

        if (!$check_stmt) {
            $error = "Database error: " . mysqli_error($conn);
        } else {

            mysqli_stmt_bind_param($check_stmt, "i", $offer_id);
            mysqli_stmt_execute($check_stmt);

            $check_result = mysqli_stmt_get_result($check_stmt);
            $check_row = mysqli_fetch_assoc($check_result);

            mysqli_stmt_close($check_stmt);

            if ((int)$check_row['total'] > 0) {

                $error = "This offer is assigned to one or more plants. Remove the offer from those plants before deleting it.";

            } else {

                $delete_sql = "
                    DELETE FROM offers
                    WHERE offer_id = ?
                ";

                $delete_stmt = mysqli_prepare($conn, $delete_sql);

                if (!$delete_stmt) {
                    $error = "Database error: " . mysqli_error($conn);
                } else {

                    mysqli_stmt_bind_param($delete_stmt, "i", $offer_id);

                    if (mysqli_stmt_execute($delete_stmt)) {
                        $message = "Offer deleted successfully.";
                    } else {
                        $error = "Unable to delete offer: " . mysqli_stmt_error($delete_stmt);
                    }

                    mysqli_stmt_close($delete_stmt);
                }
            }
        }
    }
}

/* =========================================
   CHANGE OFFER STATUS
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_status'])) {

    $offer_id = (int)($_POST['offer_id'] ?? 0);
    $new_status = trim($_POST['new_status'] ?? '');

    if ($offer_id <= 0) {
        $error = "Invalid offer.";
    } elseif (!in_array($new_status, $allowed_statuses, true)) {
        $error = "Invalid status.";
    } else {

        $sql = "
            UPDATE offers
            SET status = ?
            WHERE offer_id = ?
        ";

        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            $error = "Database error: " . mysqli_error($conn);
        } else {

            mysqli_stmt_bind_param($stmt, "si", $new_status, $offer_id);

            if (mysqli_stmt_execute($stmt)) {
                $message = "Offer status updated successfully.";
            } else {
                $error = "Unable to update status: " . mysqli_stmt_error($stmt);
            }

            mysqli_stmt_close($stmt);
        }
    }
}

/* =========================================
   SEARCH / FILTER
========================================= */

$search = trim($_GET['search'] ?? '');
$status_filter = trim($_GET['status'] ?? '');

if (!in_array($status_filter, ['', 'Active', 'Inactive'], true)) {
    $status_filter = '';
}

/* =========================================
   GET OFFERS
========================================= */

$sql = "
    SELECT
        o.offer_id,
        o.offer_name,
        o.description,
        o.discount_type,
        o.discount_value,
        o.start_date,
        o.end_date,
        o.status,
        COUNT(p.plant_id) AS plant_count

    FROM offers o

    LEFT JOIN plant p
        ON o.offer_id = p.offer_id

    WHERE 1 = 1
";

$types = '';
$params = [];

if ($search !== '') {

    $sql .= "
        AND (
            CAST(o.offer_id AS CHAR) LIKE ?
            OR o.offer_name LIKE ?
            OR o.description LIKE ?
        )
    ";

    $search_value = '%' . $search . '%';

    $types .= "sss";

    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;
}

if ($status_filter !== '') {

    $sql .= " AND o.status = ? ";

    $types .= "s";
    $params[] = $status_filter;
}

$sql .= "
    GROUP BY
        o.offer_id,
        o.offer_name,
        o.description,
        o.discount_type,
        o.discount_value,
        o.start_date,
        o.end_date,
        o.status

    ORDER BY o.offer_id DESC
";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die("Database error: " . mysqli_error($conn));
}

if (!empty($params)) {

    $bind_values = [];
    $bind_values[] = $types;

    foreach ($params as $key => $value) {
        $bind_values[] = &$params[$key];
    }

    call_user_func_array(
        [$stmt, 'bind_param'],
        $bind_values
    );
}

mysqli_stmt_execute($stmt);

$offers_result = mysqli_stmt_get_result($stmt);

/* =========================================
   SUMMARY
========================================= */

$total_offers = 0;
$active_offers = 0;
$inactive_offers = 0;

$summary_sql = "
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'Active'), 0) AS active,
        COALESCE(SUM(status = 'Inactive'), 0) AS inactive
    FROM offers
";

$summary_result = mysqli_query($conn, $summary_sql);

if ($summary_result) {

    $summary = mysqli_fetch_assoc($summary_result);

    $total_offers = (int)$summary['total'];
    $active_offers = (int)$summary['active'];
    $inactive_offers = (int)$summary['inactive'];
}

/* =========================================
   EDIT DATA
========================================= */

$edit_offer = null;

if (isset($_GET['edit'])) {

    $edit_id = (int)$_GET['edit'];

    if ($edit_id > 0) {

        $edit_sql = "
            SELECT *
            FROM offers
            WHERE offer_id = ?
            LIMIT 1
        ";

        $edit_stmt = mysqli_prepare($conn, $edit_sql);

        if ($edit_stmt) {

            mysqli_stmt_bind_param($edit_stmt, "i", $edit_id);

            mysqli_stmt_execute($edit_stmt);

            $edit_result = mysqli_stmt_get_result($edit_stmt);

            if ($edit_result && mysqli_num_rows($edit_result) === 1) {
                $edit_offer = mysqli_fetch_assoc($edit_result);
            }

            mysqli_stmt_close($edit_stmt);
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>UPVAN - Offers</title>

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

.logout {
    background: white;
    color: #2e7d32;
    padding: 8px 15px;
    border-radius: 6px;
    text-decoration: none;
    font-weight: bold;
}

/* NAVIGATION */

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

/* CONTAINER */

.container {
    max-width: 1350px;
    margin: 35px auto;
    padding: 0 20px;
}

/* PAGE */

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

/* MESSAGES */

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
    color: #777;
    font-size: 14px;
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

/* FORM */

.form-box {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
    margin-bottom: 25px;
}

.form-box h2 {
    margin-top: 0;
    color: #2e7d32;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.form-group.full {
    grid-column: 1 / -1;
}

.form-group label {
    font-weight: bold;
    font-size: 14px;
}

.form-group input,
.form-group select,
.form-group textarea {
    padding: 11px;
    border: 1px solid #ccc;
    border-radius: 7px;
    font-size: 14px;
    font-family: Arial, sans-serif;
}

.form-group textarea {
    min-height: 90px;
    resize: vertical;
}

.form-actions {
    margin-top: 20px;
    display: flex;
    gap: 10px;
}

.save-btn {
    background: #2e7d32;
    color: white;
    border: none;
    padding: 11px 22px;
    border-radius: 7px;
    cursor: pointer;
    font-weight: bold;
}

.cancel-btn {
    background: #eeeeee;
    color: #333;
    padding: 11px 22px;
    border-radius: 7px;
    text-decoration: none;
}

/* FILTER */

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

.filter-form input,
.filter-form select {
    padding: 11px;
    border: 1px solid #ccc;
    border-radius: 7px;
    font-size: 14px;
}

.search-input {
    flex: 1;
    min-width: 250px;
}

.filter-form button {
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

.offer-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1150px;
}

.offer-table th {
    background: #2e7d32;
    color: white;
    padding: 14px;
    text-align: left;
}

.offer-table td {
    padding: 14px;
    border-bottom: 1px solid #eee;
    vertical-align: middle;
}

.offer-table tr:hover {
    background: #f9fff9;
}

.offer-id {
    color: #2e7d32;
    font-weight: bold;
}

/* DISCOUNT */

.discount {
    font-size: 18px;
    font-weight: bold;
    color: #e65100;
}

/* STATUS */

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

/* ACTIONS */

.actions {
    display: flex;
    gap: 7px;
    flex-wrap: wrap;
}

.edit-btn {
    background: #e3f2fd;
    color: #1565c0;
    padding: 8px 11px;
    border-radius: 6px;
    text-decoration: none;
    font-size: 12px;
    font-weight: bold;
}

.delete-btn {
    background: #ffebee;
    color: #c62828;
    border: none;
    padding: 8px 11px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 12px;
    font-weight: bold;
}

.enable-btn {
    background: #e8f5e9;
    color: #2e7d32;
    border: none;
    padding: 8px 11px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 12px;
    font-weight: bold;
}

.disable-btn {
    background: #fff3e0;
    color: #e65100;
    border: none;
    padding: 8px 11px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 12px;
    font-weight: bold;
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

/* FOOTER */

.footer {
    text-align: center;
    padding: 22px;
    margin-top: 35px;
    background: #1b5e20;
    color: white;
    font-size: 14px;
}

/* MOBILE */

@media(max-width: 800px) {

    .header {
        flex-direction: column;
        gap: 12px;
    }

    .summary {
        grid-template-columns: 1fr;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .filter-form {
        flex-direction: column;
    }

    .search-input {
        width: 100%;
    }

    .nav {
        padding: 13px 20px;
        gap: 12px;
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

        <span>👤 Admin</span>

        <a href="../logout.php" class="logout">
            Logout
        </a>

    </div>

</header>

<!-- NAVIGATION -->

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

<!-- MAIN -->

<div class="container">

    <div class="page-top">

        <h1>🎁 Offers</h1>

        <p>
            Create and manage promotional offers for plants.
        </p>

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

            <h3>Total Offers</h3>

            <div class="summary-number">
                <?php echo number_format($total_offers); ?>
            </div>

        </div>

        <div class="summary-card active">

            <h3>Active Offers</h3>

            <div class="summary-number">
                <?php echo number_format($active_offers); ?>
            </div>

        </div>

        <div class="summary-card inactive">

            <h3>Inactive Offers</h3>

            <div class="summary-number">
                <?php echo number_format($inactive_offers); ?>
            </div>

        </div>

    </div>

    <!-- ADD / EDIT FORM -->

    <div class="form-box">

        <h2>

            <?php if ($edit_offer): ?>

                ✏️ Edit Offer

            <?php else: ?>

                ➕ Add New Offer

            <?php endif; ?>

        </h2>

        <form method="POST">

            <input
                type="hidden"
                name="offer_id"
                value="<?php echo $edit_offer ? (int)$edit_offer['offer_id'] : 0; ?>"
            >

            <div class="form-grid">

                <!-- OFFER NAME -->

                <div class="form-group">

                    <label>Offer Name *</label>

                    <input
                        type="text"
                        name="offer_name"
                        maxlength="100"
                        required
                        placeholder="Example: Monsoon Sale"
                        value="<?php echo $edit_offer ? htmlspecialchars($edit_offer['offer_name']) : ''; ?>"
                    >

                </div>

                <!-- DISCOUNT TYPE -->

                <div class="form-group">

                    <label>Discount Type *</label>

                    <select name="discount_type" required>

                        <option
                            value="Percentage"
                            <?php echo (!$edit_offer || $edit_offer['discount_type'] === 'Percentage') ? 'selected' : ''; ?>
                        >
                            Percentage
                        </option>

                        <option
                            value="Fixed"
                            <?php echo ($edit_offer && $edit_offer['discount_type'] === 'Fixed') ? 'selected' : ''; ?>
                        >
                            Fixed
                        </option>

                    </select>

                </div>

                <!-- DISCOUNT VALUE -->

                <div class="form-group">

                    <label>Discount Value *</label>

                    <input
                        type="number"
                        name="discount_value"
                        min="0.01"
                        step="0.01"
                        required
                        placeholder="Example: 20"
                        value="<?php echo $edit_offer ? htmlspecialchars((string)$edit_offer['discount_value']) : ''; ?>"
                    >

                </div>

                <!-- START DATE -->

                <div class="form-group">

                    <label>Start Date *</label>

                    <input
                        type="date"
                        name="start_date"
                        required
                        value="<?php echo $edit_offer ? htmlspecialchars($edit_offer['start_date']) : ''; ?>"
                    >

                </div>

                <!-- END DATE -->

                <div class="form-group">

                    <label>End Date *</label>

                    <input
                        type="date"
                        name="end_date"
                        required
                        value="<?php echo $edit_offer ? htmlspecialchars($edit_offer['end_date']) : ''; ?>"
                    >

                </div>

                <!-- STATUS -->

                <div class="form-group">

                    <label>Status *</label>

                    <select name="status" required>

                        <option
                            value="Active"
                            <?php echo (!$edit_offer || $edit_offer['status'] === 'Active') ? 'selected' : ''; ?>
                        >
                            Active
                        </option>

                        <option
                            value="Inactive"
                            <?php echo ($edit_offer && $edit_offer['status'] === 'Inactive') ? 'selected' : ''; ?>
                        >
                            Inactive
                        </option>

                    </select>

                </div>

                <!-- DESCRIPTION -->

                <div class="form-group full">

                    <label>Description</label>

                    <textarea
                        name="description"
                        maxlength="255"
                        placeholder="Enter offer description..."
                    ><?php echo $edit_offer ? htmlspecialchars($edit_offer['description'] ?? '') : ''; ?></textarea>

                </div>

            </div>

            <div class="form-actions">

                <button
                    type="submit"
                    name="save_offer"
                    class="save-btn"
                >

                    <?php echo $edit_offer ? 'Update Offer' : 'Add Offer'; ?>

                </button>

                <?php if ($edit_offer): ?>

                    <a href="offers.php" class="cancel-btn">
                        Cancel
                    </a>

                <?php endif; ?>

            </div>

        </form>

    </div>

    <!-- FILTER -->

    <div class="filter-box">

        <form method="GET" class="filter-form">

            <input
                type="text"
                name="search"
                class="search-input"
                placeholder="Search offer..."
                value="<?php echo htmlspecialchars($search); ?>"
            >

            <select name="status">

                <option value="">All Statuses</option>

                <option
                    value="Active"
                    <?php echo $status_filter === 'Active' ? 'selected' : ''; ?>
                >
                    Active
                </option>

                <option
                    value="Inactive"
                    <?php echo $status_filter === 'Inactive' ? 'selected' : ''; ?>
                >
                    Inactive
                </option>

            </select>

            <button type="submit">
                Search
            </button>

            <?php if ($search !== '' || $status_filter !== ''): ?>

                <a href="offers.php" class="clear-btn">
                    Clear
                </a>

            <?php endif; ?>

        </form>

    </div>

    <!-- OFFERS TABLE -->

    <div class="table-box">

        <?php if ($offers_result && mysqli_num_rows($offers_result) > 0): ?>

            <table class="offer-table">

                <thead>

                    <tr>

                        <th>ID</th>
                        <th>Offer</th>
                        <th>Discount</th>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th>Plants</th>
                        <th>Status</th>
                        <th>Actions</th>

                    </tr>

                </thead>

                <tbody>

                    <?php while ($offer = mysqli_fetch_assoc($offers_result)): ?>

                        <tr>

                            <!-- ID -->

                            <td>

                                <span class="offer-id">
                                    #<?php echo (int)$offer['offer_id']; ?>
                                </span>

                            </td>

                            <!-- OFFER -->

                            <td>

                                <strong>
                                    <?php echo htmlspecialchars($offer['offer_name']); ?>
                                </strong>

                                <?php if (!empty($offer['description'])): ?>

                                    <div style="color:#777;font-size:12px;margin-top:5px;">

                                        <?php echo htmlspecialchars($offer['description']); ?>

                                    </div>

                                <?php endif; ?>

                            </td>

                            <!-- DISCOUNT -->

                            <td>

                                <span class="discount">

                                    <?php if ($offer['discount_type'] === 'Percentage'): ?>

                                        <?php echo number_format((float)$offer['discount_value'], 2); ?>%

                                    <?php else: ?>

                                        ₹<?php echo number_format((float)$offer['discount_value'], 2); ?>

                                    <?php endif; ?>

                                </span>

                            </td>

                            <!-- START DATE -->

                            <td>

                                <?php
                                echo htmlspecialchars(
                                    date('d M Y', strtotime($offer['start_date']))
                                );
                                ?>

                            </td>

                            <!-- END DATE -->

                            <td>

                                <?php
                                echo htmlspecialchars(
                                    date('d M Y', strtotime($offer['end_date']))
                                );
                                ?>

                            </td>

                            <!-- PLANTS -->

                            <td>
                                <?php echo number_format((int)$offer['plant_count']); ?>
                            </td>

                            <!-- STATUS -->

                            <td>

                                <span class="status status-<?php echo strtolower(htmlspecialchars($offer['status'])); ?>">

                                    <?php echo htmlspecialchars($offer['status']); ?>

                                </span>

                            </td>

                            <!-- ACTIONS -->

                            <td>

                                <div class="actions">

                                    <!-- EDIT -->

                                    <a
                                        href="offers.php?edit=<?php echo (int)$offer['offer_id']; ?>"
                                        class="edit-btn"
                                    >
                                        Edit
                                    </a>

                                    <!-- ENABLE / DISABLE -->

                                    <form method="POST" style="display:inline;">

                                        <input
                                            type="hidden"
                                            name="offer_id"
                                            value="<?php echo (int)$offer['offer_id']; ?>"
                                        >

                                        <?php if ($offer['status'] === 'Active'): ?>

                                            <input
                                                type="hidden"
                                                name="new_status"
                                                value="Inactive"
                                            >

                                            <button
                                                type="submit"
                                                name="change_status"
                                                class="disable-btn"
                                            >
                                                Disable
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
                                                class="enable-btn"
                                            >
                                                Enable
                                            </button>

                                        <?php endif; ?>

                                    </form>

                                    <!-- DELETE -->

                                    <form
                                        method="POST"
                                        style="display:inline;"
                                        onsubmit="return confirm('Are you sure you want to delete this offer?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="offer_id"
                                            value="<?php echo (int)$offer['offer_id']; ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="delete_offer"
                                            class="delete-btn"
                                        >
                                            Delete
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                </tbody>

            </table>

        <?php else: ?>

            <div class="empty">

                <div class="empty-icon">
                    🎁
                </div>

                <h2>No Offers Found</h2>

                <?php if ($search !== '' || $status_filter !== ''): ?>

                    <p>
                        No offers matched your search or filter.
                    </p>

                    <a href="offers.php" class="clear-btn">
                        View All Offers
                    </a>

                <?php else: ?>

                    <p>
                        No offers have been created yet.
                    </p>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </div>

</div>

<!-- FOOTER -->

<footer class="footer">
    © 2026 UPVAN. Plants for a Better Life.
</footer>

</body>
</html>

<?php
if (isset($stmt) && $stmt instanceof mysqli_stmt) {
    mysqli_stmt_close($stmt);
}
?>

