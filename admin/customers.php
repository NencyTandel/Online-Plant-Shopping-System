<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../database.php';

/* ADMIN LOGIN CHECK */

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

/* DELETE CUSTOMER */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['delete_customer'])
) {

    $customer_id = (int)((isset($_POST['customer_id']) ? $_POST['customer_id'] : 0));

    if ($customer_id <= 0) {

        $error = "Invalid customer.";

    } else {

        /* GET LOGIN ID */

        $stmt = mysqli_prepare(
            $conn,
            "SELECT login_id
             FROM customer
             WHERE customer_id = ?
             LIMIT 1"
        );

        $login_id = null;

        if ($stmt) {

            mysqli_stmt_bind_param(
                $stmt,
                "i",
                $customer_id
            );

            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);

            if ($result && mysqli_num_rows($result) > 0) {

                $customer = mysqli_fetch_assoc($result);

                $login_id = !empty($customer['login_id'])
                    ? (int)$customer['login_id']
                    : null;
            }

            mysqli_stmt_close($stmt);
        }

        /* DELETE CUSTOMER */

        $stmt = mysqli_prepare(
            $conn,
            "DELETE FROM customer
             WHERE customer_id = ?"
        );

        if ($stmt) {

            mysqli_stmt_bind_param(
                $stmt,
                "i",
                $customer_id
            );

            if (mysqli_stmt_execute($stmt)) {

                /* DELETE LOGIN ONLY IF AVAILABLE */

                if ($login_id !== null) {

                    $login_stmt = mysqli_prepare(
                        $conn,
                        "DELETE FROM login
                         WHERE login_id = ?
                         AND role = 'customer'"
                    );

                    if ($login_stmt) {

                        mysqli_stmt_bind_param(
                            $login_stmt,
                            "i",
                            $login_id
                        );

                        mysqli_stmt_execute($login_stmt);

                        mysqli_stmt_close($login_stmt);
                    }
                }

                $message = "Customer deleted successfully.";

            } else {

                $error = "Unable to delete customer.";
            }

            mysqli_stmt_close($stmt);

        } else {

            $error = "Database error.";
        }
    }
}

/* SEARCH */

$search = trim((isset($_GET['search']) ? $_GET['search'] : ''));

/* CUSTOMER QUERY */

$sql = "
    SELECT
        c.customer_id,
        c.name,
        c.email,
        c.phone,
        c.address,
        c.login_id
    FROM customer c
    WHERE 1 = 1
";

$types = '';
$params = [];

if ($search !== '') {

    $sql .= "
        AND (
            CAST(c.customer_id AS CHAR) LIKE ?
            OR c.name LIKE ?
            OR c.email LIKE ?
            OR c.phone LIKE ?
            OR c.address LIKE ?
        )
    ";

    $value = '%' . $search . '%';

    $types = 'sssss';

    $params = [
        $value,
        $value,
        $value,
        $value,
        $value
    ];
}

$sql .= "
    ORDER BY c.customer_id DESC
";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die("Database error: " . mysqli_error($conn));
}

if (!empty($params)) {

    $bind = [];
    $bind[] = $types;

    foreach ($params as $key => $value) {
        $bind[] = &$params[$key];
    }

    call_user_func_array(
        [$stmt, 'bind_param'],
        $bind
    );
}

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

/* TOTAL */

$total_customers = 0;

$count_result = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total FROM customer"
);

if ($count_result) {

    $count_row = mysqli_fetch_assoc(
        $count_result
    );

    $total_customers =
        (int)(isset($count_row['total']) ? $count_row['total'] : 0);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>UPVAN - Customers</title>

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

/* NAV */

.nav {
    background: #1b5e20;
    padding: 13px 6%;
    display: flex;
    flex-wrap: wrap;
    gap: 25px;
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

.page-top h1 {
    color: #2e7d32;
    margin-bottom: 8px;
}

.page-top p {
    color: #777;
}

/* MESSAGE */

.message {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 5px solid #2e7d32;
    padding: 13px;
    border-radius: 6px;
    margin: 20px 0;
}

.error {
    background: #ffebee;
    color: #c62828;
    border-left: 5px solid #c62828;
    padding: 13px;
    border-radius: 6px;
    margin: 20px 0;
}

/* SUMMARY */

.summary {
    display: grid;
    grid-template-columns: repeat(3,1fr);
    gap: 18px;
    margin: 25px 0;
}

.summary-card {
    background: white;
    padding: 20px;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,.07);
}

.summary-card h3 {
    margin: 0 0 10px;
    color: #777;
    font-size: 14px;
}

.summary-number {
    font-size: 28px;
    font-weight: bold;
    color: #2e7d32;
}

/* SEARCH */

.filter-box {
    background: white;
    padding: 20px;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,.07);
    margin-bottom: 22px;
}

.search-form {
    display: flex;
    gap: 10px;
}

.search-input {
    flex: 1;
    padding: 11px;
    border: 1px solid #ccc;
    border-radius: 6px;
    font-size: 14px;
}

.search-btn {
    background: #2e7d32;
    color: white;
    border: none;
    padding: 11px 20px;
    border-radius: 6px;
    cursor: pointer;
    font-weight: bold;
}

.clear-btn {
    background: #777;
    color: white;
    padding: 11px 18px;
    border-radius: 6px;
    text-decoration: none;
}

/* TABLE */

.table-box {
    background: white;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,.07);
    overflow-x: auto;
}

.customer-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 900px;
}

.customer-table th {
    background: #f5f9f5;
    padding: 14px;
    text-align: left;
    color: #555;
    font-size: 13px;
}

.customer-table td {
    padding: 14px;
    border-bottom: 1px solid #eee;
    font-size: 13px;
}

.customer-id {
    color: #2e7d32;
    font-weight: bold;
}

.customer-name {
    font-weight: bold;
}

.email {
    color: #1565c0;
}

.delete-btn {
    background: #c62828;
    color: white;
    border: none;
    padding: 7px 12px;
    border-radius: 5px;
    cursor: pointer;
}

.delete-btn:hover {
    background: #b71c1c;
}

.empty {
    text-align: center;
    padding: 50px;
    color: #777;
}

/* MOBILE */

@media(max-width:700px) {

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
            👤 Admin
        </span>

        <a href="../logout.php" class="logout">
            Logout
        </a>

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

        <h1>👥 Manage Customers</h1>

        <p>
            View and manage registered UPVAN customers.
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

    <div class="summary">

        <div class="summary-card">

            <h3>Total Customers</h3>

            <div class="summary-number">
                <?php echo $total_customers; ?>
            </div>

        </div>

        <div class="summary-card">

            <h3>Customer Table</h3>

            <div class="summary-number">
                Customer
            </div>

        </div>

        <div class="summary-card">

            <h3>Management</h3>

            <div class="summary-number">
                Admin
            </div>

        </div>

    </div>

    <div class="filter-box">

        <form method="GET" class="search-form">

            <input
                type="text"
                name="search"
                class="search-input"
                placeholder="Search by ID, name, email, phone or address..."
                value="<?php echo htmlspecialchars($search); ?>"
            >

            <button
                type="submit"
                class="search-btn"
            >
                Search
            </button>

            <?php if ($search !== ''): ?>

                <a
                    href="customers.php"
                    class="clear-btn"
                >
                    Clear
                </a>

            <?php endif; ?>

        </form>

    </div>

    <div class="table-box">

        <?php if (
            $result &&
            mysqli_num_rows($result) > 0
        ): ?>

        <table class="customer-table">

            <thead>

                <tr>

                    <th>Customer ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Address</th>
                    <th>Login ID</th>
                    <th>Action</th>

                </tr>

            </thead>

            <tbody>

            <?php while (
                $customer = mysqli_fetch_assoc($result)
            ): ?>

            <tr>

                <td>
                    <span class="customer-id">
                        #<?php
                        echo (int)$customer['customer_id'];
                        ?>
                    </span>
                </td>

                <td>
                    <span class="customer-name">
                        <?php
                        echo htmlspecialchars(
                            $customer['name']
                        );
                        ?>
                    </span>
                </td>

                <td>
                    <span class="email">
                        <?php
                        echo htmlspecialchars(
                            $customer['email']
                        );
                        ?>
                    </span>
                </td>

                <td>
                    <?php
                    echo htmlspecialchars(
                        (isset($customer['phone']) ? $customer['phone'] : '-')
                    );
                    ?>
                </td>

                <td>
                    <?php
                    echo htmlspecialchars(
                        (isset($customer['address']) ? $customer['address'] : '-')
                    );
                    ?>
                </td>

                <td>
                    <?php
                    echo !empty($customer['login_id'])
                        ? '#' . (int)$customer['login_id']
                        : '-';
                    ?>
                </td>

                <td>

                    <form
                        method="POST"
                        onsubmit="return confirm(
                            'Delete this customer?'
                        );"
                    >

                        <input
                            type="hidden"
                            name="customer_id"
                            value="<?php
                            echo (int)$customer['customer_id'];
                            ?>"
                        >

                        <button
                            type="submit"
                            name="delete_customer"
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
                No customers found.
            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>


