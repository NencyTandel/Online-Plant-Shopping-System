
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

$search = trim($_GET['search'] ?? '');

/* =========================================
   HANDLE SUPPLIER STATUS CHANGE
========================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['change_status'])
) {

    $supplier_id = (int)($_POST['supplier_id'] ?? 0);

    $new_status = trim($_POST['new_status'] ?? '');

    $allowed_statuses = [
        'Approved',
        'Rejected',
        'Inactive'
    ];

    if ($supplier_id <= 0) {

        $error = "Invalid supplier.";

    } elseif (!in_array($new_status, $allowed_statuses, true)) {

        $error = "Invalid supplier status.";

    } else {

        $sql = "
            UPDATE login
            INNER JOIN supplier
                ON login.login_id = supplier.login_id
            SET login.status = ?
            WHERE supplier.supplier_id = ?
            AND login.role = 'supplier'
        ";

        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {

            $error = "Database error: " . mysqli_error($conn);

        } else {

            mysqli_stmt_bind_param(
                $stmt,
                "si",
                $new_status,
                $supplier_id
            );

            if (mysqli_stmt_execute($stmt)) {

                if (mysqli_stmt_affected_rows($stmt) > 0) {

                    if ($new_status === 'Approved') {
                        $message = "Supplier approved successfully! The supplier can now log in.";
                    } elseif ($new_status === 'Rejected') {
                        $message = "Supplier registration rejected successfully.";
                    } else {
                        $message = "Supplier deactivated successfully.";
                    }

                } else {

                    // Check whether supplier exists even if status was unchanged.
                    $check_sql = "
                        SELECT supplier_id
                        FROM supplier
                        WHERE supplier_id = ?
                        LIMIT 1
                    ";

                    $check_stmt = mysqli_prepare($conn, $check_sql);

                    mysqli_stmt_bind_param(
                        $check_stmt,
                        "i",
                        $supplier_id
                    );

                    mysqli_stmt_execute($check_stmt);

                    $check_result = mysqli_stmt_get_result($check_stmt);

                    if ($check_result && mysqli_num_rows($check_result) > 0) {
                        $message = "Supplier status is already " . $new_status . ".";
                    } else {
                        $error = "Supplier not found.";
                    }

                    mysqli_stmt_close($check_stmt);
                }

            } else {

                $error = "Unable to update supplier: " .
                    mysqli_stmt_error($stmt);
            }

            mysqli_stmt_close($stmt);
        }
    }
}

/* =========================================
   HANDLE REACTIVATION
========================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['activate_supplier'])
) {

    $supplier_id = (int)($_POST['supplier_id'] ?? 0);

    if ($supplier_id <= 0) {

        $error = "Invalid supplier.";

    } else {

        $sql = "
            UPDATE login
            INNER JOIN supplier
                ON login.login_id = supplier.login_id
            SET login.status = 'Approved'
            WHERE supplier.supplier_id = ?
            AND login.role = 'supplier'
            AND login.status = 'Inactive'
        ";

        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {

            $error = "Database error: " . mysqli_error($conn);

        } else {

            mysqli_stmt_bind_param(
                $stmt,
                "i",
                $supplier_id
            );

            if (mysqli_stmt_execute($stmt)) {

                if (mysqli_stmt_affected_rows($stmt) > 0) {
                    $message = "Supplier activated successfully.";
                } else {
                    $error = "Supplier not found or already active.";
                }

            } else {

                $error = "Unable to activate supplier: " .
                    mysqli_stmt_error($stmt);
            }

            mysqli_stmt_close($stmt);
        }
    }
}

/* =========================================
   GET SUPPLIERS
========================================= */

$supplier_sql = "
    SELECT
        s.supplier_id,
        s.login_id,
        s.name,
        s.email,
        s.phone,
        s.address,
        l.status AS login_status
    FROM supplier s
    INNER JOIN login l
        ON s.login_id = l.login_id
    WHERE l.role = 'supplier'
";

if ($search !== '') {

    $supplier_sql .= "
        AND (
            CAST(s.supplier_id AS CHAR) LIKE ?
            OR s.name LIKE ?
            OR s.email LIKE ?
            OR s.phone LIKE ?
            OR s.address LIKE ?
        )
    ";
}

$supplier_sql .= "
    ORDER BY
        CASE
            WHEN l.status = 'Pending' THEN 1
            WHEN l.status = 'Active' THEN 2
            WHEN l.status = 'Approved' THEN 3
            WHEN l.status = 'Rejected' THEN 4
            ELSE 5
        END,
        s.supplier_id DESC
";

$supplier_stmt = mysqli_prepare(
    $conn,
    $supplier_sql
);

if (!$supplier_stmt) {
    die("Database error: " . mysqli_error($conn));
}

if ($search !== '') {

    $search_value = '%' . $search . '%';

    mysqli_stmt_bind_param(
        $supplier_stmt,
        "sssss",
        $search_value,
        $search_value,
        $search_value,
        $search_value,
        $search_value
    );
}

mysqli_stmt_execute($supplier_stmt);

$suppliers_result = mysqli_stmt_get_result(
    $supplier_stmt
);

/* =========================================
   SUPPLIER COUNTS
========================================= */

$total_suppliers = 0;
$pending_suppliers = 0;
$approved_suppliers = 0;
$rejected_suppliers = 0;

$count_sql = "
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending,
        SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) AS approved,
        SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) AS rejected
    FROM supplier s
    INNER JOIN login l
        ON s.login_id = l.login_id
    WHERE l.role = 'supplier'
";

$count_result = mysqli_query($conn, $count_sql);

if ($count_result) {

    $count_row = mysqli_fetch_assoc($count_result);

    $total_suppliers = (int)$count_row['total'];
    $pending_suppliers = (int)$count_row['pending'];
    $approved_suppliers = (int)$count_row['approved'];
    $rejected_suppliers = (int)$count_row['rejected'];
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>UPVAN - Manage Suppliers</title>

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
    max-width: 1300px;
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
    grid-template-columns: repeat(4, 1fr);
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

.summary-card.pending {
    border-left-color: #f9a825;
}

.summary-card.approved {
    border-left-color: #2e7d32;
}

.summary-card.rejected {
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

.pending .summary-number {
    color: #f9a825;
}

.approved .summary-number {
    color: #2e7d32;
}

.rejected .summary-number {
    color: #c62828;
}

/* SEARCH */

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
}

.filter-form input {
    flex: 1;
    padding: 11px;
    border: 1px solid #ccc;
    border-radius: 7px;
    font-size: 14px;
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

.supplier-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1050px;
}

.supplier-table th {
    background: #2e7d32;
    color: white;
    padding: 14px;
    text-align: left;
}

.supplier-table td {
    padding: 14px;
    border-bottom: 1px solid #eee;
    vertical-align: middle;
}

.supplier-table tr:hover {
    background: #f9fff9;
}

.supplier-id {
    color: #2e7d32;
    font-weight: bold;
}

/* STATUS */

.status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 15px;
    font-size: 12px;
    font-weight: bold;
}

.status-pending {
    background: #fff8e1;
    color: #ef8f00;
}

.status-approved,
.status-active {
    background: #e8f5e9;
    color: #2e7d32;
}

.status-rejected,
.status-inactive {
    background: #ffebee;
    color: #c62828;
}

/* ACTION BUTTONS */

.action-form {
    display: inline-block;
    margin: 3px;
}

.status-btn {
    border: none;
    padding: 9px 12px;
    border-radius: 6px;
    cursor: pointer;
    font-weight: bold;
    font-size: 12px;
}

.approve-btn {
    background: #2e7d32;
    color: white;
}

.reject-btn {
    background: #c62828;
    color: white;
}

.deactivate-btn {
    background: #ffebee;
    color: #c62828;
}

.activate-btn {
    background: #e8f5e9;
    color: #2e7d32;
}

.status-btn:hover {
    opacity: 0.85;
}

/* EMPTY */

.empty {
    text-align: center;
    padding: 60px 20px;
    color: #777;
}

.empty-icon {
    font-size: 50px;
}

/* MOBILE */

@media (max-width: 850px) {

    .summary {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 600px) {

    .header {
        flex-direction: column;
        gap: 12px;
    }

    .summary {
        grid-template-columns: 1fr;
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

<!-- MAIN CONTENT -->

<div class="container">

    <div class="page-top">

        <h1>Manage Suppliers</h1>

        <p>
            Review supplier registrations and manage supplier accounts.
        </p>

    </div>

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

            <h3>Total Suppliers</h3>

            <div class="summary-number">
                <?php echo $total_suppliers; ?>
            </div>

        </div>

        <div class="summary-card pending">

            <h3>Pending Approvals</h3>

            <div class="summary-number">
                <?php echo $pending_suppliers; ?>
            </div>

        </div>

        <div class="summary-card approved">

            <h3>Approved Suppliers</h3>

            <div class="summary-number">
                <?php echo $approved_suppliers; ?>
            </div>

        </div>

        <div class="summary-card rejected">

            <h3>Rejected Suppliers</h3>

            <div class="summary-number">
                <?php echo $rejected_suppliers; ?>
            </div>

        </div>

    </div>

    <!-- SEARCH -->

    <div class="filter-box">

        <form method="GET" class="filter-form">

            <input
                type="text"
                name="search"
                placeholder="Search supplier ID, name, email, phone or address..."
                value="<?php echo htmlspecialchars($search); ?>"
            >

            <button type="submit">
                Search
            </button>

            <?php if ($search !== ''): ?>

                <a href="suppliers.php" class="clear-btn">
                    Clear
                </a>

            <?php endif; ?>

        </form>

    </div>

    <!-- SUPPLIER TABLE -->

    <div class="table-box">

        <?php if (
            $suppliers_result &&
            mysqli_num_rows($suppliers_result) > 0
        ): ?>

            <table class="supplier-table">

                <thead>

                    <tr>

                        <th>Supplier ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Address</th>
                        <th>Status</th>
                        <th>Action</th>

                    </tr>

                </thead>

                <tbody>

                    <?php while (
                        $supplier = mysqli_fetch_assoc($suppliers_result)
                    ): ?>

                        <?php
                        $supplier_status = $supplier['login_status'];

                        $status_class = strtolower($supplier_status);
                        ?>

                        <tr>

                            <td>

                                <span class="supplier-id">

                                    #<?php
                                    echo (int)$supplier['supplier_id'];
                                    ?>

                                </span>

                            </td>

                            <td>

                                <strong>
                                    <?php
                                    echo htmlspecialchars($supplier['name']);
                                    ?>
                                </strong>

                            </td>

                            <td>
                                <?php
                                echo htmlspecialchars($supplier['email']);
                                ?>
                            </td>

                            <td>
                                <?php
                                echo !empty($supplier['phone'])
                                    ? htmlspecialchars($supplier['phone'])
                                    : '-';
                                ?>
                            </td>

                            <td>
                                <?php
                                echo !empty($supplier['address'])
                                    ? nl2br(htmlspecialchars($supplier['address']))
                                    : '-';
                                ?>
                            </td>

                            <td>

                                <span class="status status-<?php
                                    echo htmlspecialchars($status_class);
                                ?>">

                                    <?php
                                    echo htmlspecialchars($supplier_status);
                                    ?>

                                </span>

                            </td>

                            <td>

                                <?php if (
                                    $supplier_status === 'Pending' ||
                                    $supplier_status === 'Rejected' ||
                                    $supplier_status === 'Active'
                                ): ?>

                                    <!-- APPROVE -->

                                    <form
                                        method="POST"
                                        class="action-form"
                                        onsubmit="return confirm('Are you sure you want to approve this supplier?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="supplier_id"
                                            value="<?php echo (int)$supplier['supplier_id']; ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="new_status"
                                            value="Approved"
                                        >

                                        <button
                                            type="submit"
                                            name="change_status"
                                            class="status-btn approve-btn"
                                        >
                                            Approve
                                        </button>

                                    </form>

                                    <?php if ($supplier_status === 'Pending'): ?>

                                        <!-- REJECT -->

                                        <form
                                            method="POST"
                                            class="action-form"
                                            onsubmit="return confirm('Are you sure you want to reject this supplier?');"
                                        >

                                            <input
                                                type="hidden"
                                                name="supplier_id"
                                                value="<?php echo (int)$supplier['supplier_id']; ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="new_status"
                                                value="Rejected"
                                            >

                                            <button
                                                type="submit"
                                                name="change_status"
                                                class="status-btn reject-btn"
                                            >
                                                Reject
                                            </button>

                                        </form>

                                    <?php endif; ?>

                                <?php elseif ($supplier_status === 'Approved'): ?>

                                    <!-- DEACTIVATE -->

                                    <form
                                        method="POST"
                                        class="action-form"
                                        onsubmit="return confirm('Are you sure you want to deactivate this supplier?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="supplier_id"
                                            value="<?php echo (int)$supplier['supplier_id']; ?>"
                                        >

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

                                    </form>

                                <?php elseif ($supplier_status === 'Inactive'): ?>

                                    <!-- ACTIVATE -->

                                    <form
                                        method="POST"
                                        class="action-form"
                                        onsubmit="return confirm('Are you sure you want to activate this supplier?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="supplier_id"
                                            value="<?php echo (int)$supplier['supplier_id']; ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="activate_supplier"
                                            class="status-btn activate-btn"
                                        >
                                            Activate
                                        </button>

                                    </form>

                                <?php else: ?>

                                    No action available

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                </tbody>

            </table>

        <?php else: ?>

            <div class="empty">

                <div class="empty-icon">
                    🏪
                </div>

                <h2>No Suppliers Found</h2>

                <?php if ($search !== ''): ?>

                    <p>
                        No suppliers matched your search.
                    </p>

                    <a href="suppliers.php" class="clear-btn">
                        View All Suppliers
                    </a>

                <?php else: ?>

                    <p>
                        There are no registered suppliers yet.
                    </p>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </div>

</div>

</body>

</html>

<?php

mysqli_stmt_close($supplier_stmt);

?>
