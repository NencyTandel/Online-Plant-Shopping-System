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
   GET SUPPLIER DETAILS
   ========================================= */

$supplier_sql = "
    SELECT supplier_id, name, email
    FROM supplier
    WHERE login_id = ?
    LIMIT 1
";

$supplier_stmt = mysqli_prepare(
    $conn,
    $supplier_sql
);

if (!$supplier_stmt) {
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param(
    $supplier_stmt,
    "i",
    $login_id
);

mysqli_stmt_execute(
    $supplier_stmt
);

$supplier_result = mysqli_stmt_get_result(
    $supplier_stmt
);

if (
    !$supplier_result ||
    mysqli_num_rows($supplier_result) !== 1
) {
    mysqli_stmt_close($supplier_stmt);
    session_destroy();
    header("Location: ../login.php");
    exit();
}

$supplier = mysqli_fetch_assoc(
    $supplier_result
);

$supplier_id = (int)$supplier['supplier_id'];

mysqli_stmt_close($supplier_stmt);


/* =========================================
   TOTAL PLANTS
   ========================================= */

$plant_count = 0;

$sql = "
    SELECT COUNT(*) AS total
    FROM plant
    WHERE supplier_id = ?
";

$stmt = mysqli_prepare($conn, $sql);

if ($stmt) {

    mysqli_stmt_bind_param(
        $stmt,
        "i",
        $supplier_id
    );

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    if ($result) {

        $data = mysqli_fetch_assoc($result);

        $plant_count = (int)$data['total'];
    }

    mysqli_stmt_close($stmt);
}


/* =========================================
   AVAILABLE PLANTS
   ========================================= */

$available_count = 0;

$sql = "
    SELECT COUNT(*) AS total
    FROM plant
    WHERE supplier_id = ?
    AND status = 'Available'
";

$stmt = mysqli_prepare($conn, $sql);

if ($stmt) {

    mysqli_stmt_bind_param(
        $stmt,
        "i",
        $supplier_id
    );

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    if ($result) {

        $data = mysqli_fetch_assoc($result);

        $available_count = (int)$data['total'];
    }

    mysqli_stmt_close($stmt);
}


/* =========================================
   UNAVAILABLE PLANTS
   ========================================= */

$unavailable_count = 0;

$sql = "
    SELECT COUNT(*) AS total
    FROM plant
    WHERE supplier_id = ?
    AND status = 'Unavailable'
";

$stmt = mysqli_prepare($conn, $sql);

if ($stmt) {

    mysqli_stmt_bind_param(
        $stmt,
        "i",
        $supplier_id
    );

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    if ($result) {

        $data = mysqli_fetch_assoc($result);

        $unavailable_count = (int)$data['total'];
    }

    mysqli_stmt_close($stmt);
}


/* =========================================
   TOTAL STOCK
   ========================================= */

$total_stock = 0;

$sql = "
    SELECT COALESCE(SUM(stock_quantity), 0) AS total
    FROM plant
    WHERE supplier_id = ?
";

$stmt = mysqli_prepare($conn, $sql);

if ($stmt) {

    mysqli_stmt_bind_param(
        $stmt,
        "i",
        $supplier_id
    );

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    if ($result) {

        $data = mysqli_fetch_assoc($result);

        $total_stock = (int)$data['total'];
    }

    mysqli_stmt_close($stmt);
}


/* =========================================
   RECENT PLANTS
   ========================================= */

$plants_sql = "
    SELECT
        plant_id,
        plant_name,
        price,
        stock_quantity,
        status
    FROM plant
    WHERE supplier_id = ?
    ORDER BY plant_id DESC
    LIMIT 5
";

$plants_stmt = mysqli_prepare(
    $conn,
    $plants_sql
);

if (!$plants_stmt) {
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param(
    $plants_stmt,
    "i",
    $supplier_id
);

mysqli_stmt_execute(
    $plants_stmt
);

$plants_result = mysqli_stmt_get_result(
    $plants_stmt
);

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>
    UPVAN - Supplier Dashboard
</title>

<link
    rel="stylesheet"
    href="../style.css"
>

<style>

/* =========================================
   HEADER
   ========================================= */

.supplier-header {
    background: #2e7d32;
    color: white;
    padding: 18px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.supplier-logo {
    font-size: 25px;
    font-weight: bold;
}

.supplier-user {
    display: flex;
    align-items: center;
    gap: 15px;
}

.logout-btn {
    background: white;
    color: #2e7d32;
    padding: 9px 17px;
    border-radius: 7px;
    text-decoration: none;
    font-weight: bold;
}

.logout-btn:hover {
    background: #e8f5e9;
}


/* =========================================
   NAVIGATION
   ========================================= */

.supplier-nav {
    background: #1b5e20;
    padding: 13px 6%;
}

.supplier-nav a {
    color: white;
    text-decoration: none;
    margin-right: 24px;
    font-size: 14px;
}

.supplier-nav a:hover {
    color: #c8e6c9;
}


/* =========================================
   PAGE HEADING
   ========================================= */

.page-heading {
    margin-bottom: 25px;
}

.page-heading h1 {
    color: #2e7d32;
    margin-bottom: 6px;
}

.page-heading p {
    color: #666;
}


/* =========================================
   STATISTICS
   ========================================= */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    padding: 23px;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
    border-left: 5px solid #2e7d32;
}

.stat-icon {
    font-size: 30px;
    margin-bottom: 10px;
}

.stat-title {
    color: #777;
    font-size: 14px;
}

.stat-number {
    color: #2e7d32;
    font-size: 28px;
    font-weight: bold;
    margin-top: 5px;
}


/* =========================================
   QUICK ACTIONS
   ========================================= */

.quick-actions {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 30px;
}

.action-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
    text-decoration: none;
    color: #333;
    text-align: center;
    transition: 0.2s;
}

.action-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 7px 20px rgba(0,0,0,0.12);
}

.action-icon {
    font-size: 32px;
    margin-bottom: 10px;
}

.action-title {
    color: #2e7d32;
    font-weight: bold;
}


/* =========================================
   PLANT TABLE
   ========================================= */

.plants-box {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
}

.plants-box h2 {
    color: #2e7d32;
    margin-bottom: 20px;
}

.plant-table {
    width: 100%;
    border-collapse: collapse;
}

.plant-table th {
    background: #2e7d32;
    color: white;
    padding: 13px;
    text-align: left;
}

.plant-table td {
    padding: 13px;
    border-bottom: 1px solid #eee;
}

.plant-table tr:hover {
    background: #f9fff9;
}


/* =========================================
   STATUS BADGES
   ========================================= */

.badge {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 15px;
    font-size: 12px;
    font-weight: bold;
}

.badge-available {
    background: #e8f5e9;
    color: #2e7d32;
}

.badge-unavailable {
    background: #ffebee;
    color: #c62828;
}


/* =========================================
   STOCK
   ========================================= */

.stock-good {
    color: #2e7d32;
    font-weight: bold;
}

.stock-low {
    color: #e65100;
    font-weight: bold;
}


/* =========================================
   EMPTY
   ========================================= */

.no-plants {
    text-align: center;
    color: #777;
    padding: 35px;
}


/* =========================================
   RESPONSIVE
   ========================================= */

@media(max-width: 900px) {

    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .quick-actions {
        grid-template-columns: repeat(2, 1fr);
    }
}


@media(max-width: 600px) {

    .supplier-header {
        flex-direction: column;
        gap: 15px;
        text-align: center;
    }

    .supplier-nav a {
        display: inline-block;
        margin-bottom: 8px;
    }

    .stats-grid,
    .quick-actions {
        grid-template-columns: 1fr;
    }

    .plants-box {
        overflow-x: auto;
    }

}

</style>

</head>

<body>


<!-- =========================================
     HEADER
     ========================================= -->

<header class="supplier-header">

    <div class="supplier-logo">
        🌿 UPVAN
    </div>


    <div class="supplier-user">

        <span>

            Welcome,

            <?php
            echo htmlspecialchars(
                $supplier['name']
            );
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


<!-- =========================================
     NAVIGATION
     ========================================= -->

<nav class="supplier-nav">

    <a href="dashboard.php">
        Dashboard
    </a>

    <a href="add_plant.php">
        Add Plant
    </a>

    <a href="manage_plants.php">
        Manage Plants
    </a>

    <a href="stock.php">
        Stock
    </a>

    <a href="orders.php">
        Orders
    </a>

    <a href="bills.php">Bills</a>


</nav>


<!-- =========================================
     MAIN
     ========================================= -->

<main class="container">


    <div class="page-heading">

        <h1>
            🌱 Supplier Dashboard
        </h1>

        <p>
            Manage your plants, stock and orders.
        </p>

    </div>


    <!-- =====================================
         STATISTICS
         ===================================== -->

    <div class="stats-grid">


        <div class="stat-card">

            <div class="stat-icon">
                🌿
            </div>

            <div class="stat-title">
                Total Plants
            </div>

            <div class="stat-number">
                <?php
                echo $plant_count;
                ?>
            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon">
                ✅
            </div>

            <div class="stat-title">
                Available Plants
            </div>

            <div class="stat-number">
                <?php
                echo $available_count;
                ?>
            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon">
                ❌
            </div>

            <div class="stat-title">
                Unavailable Plants
            </div>

            <div class="stat-number">
                <?php
                echo $unavailable_count;
                ?>
            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon">
                📦
            </div>

            <div class="stat-title">
                Total Stock
            </div>

            <div class="stat-number">
                <?php
                echo $total_stock;
                ?>
            </div>

        </div>


    </div>


    <!-- =====================================
         QUICK ACTIONS
         ===================================== -->

    <div class="quick-actions">


        <a
            href="add_plant.php"
            class="action-card"
        >

            <div class="action-icon">
                ➕
            </div>

            <div class="action-title">
                Add New Plant
            </div>

        </a>


        <a
            href="manage_plants.php"
            class="action-card"
        >

            <div class="action-icon">
                🌱
            </div>

            <div class="action-title">
                Manage Plants
            </div>

        </a>


        <a
            href="stock.php"
            class="action-card"
        >

            <div class="action-icon">
                📦
            </div>

            <div class="action-title">
                Manage Stock
            </div>

        </a>


        <a
            href="orders.php"
            class="action-card"
        >

            <div class="action-icon">
                📋
            </div>

            <div class="action-title">
                Manage Orders
            </div>

        </a>


    </div>


    <!-- =====================================
         RECENT PLANTS
         ===================================== -->

    <div class="plants-box">

        <h2>
            Your Recent Plants
        </h2>


        <?php if (
            $plants_result &&
            mysqli_num_rows($plants_result) > 0
        ): ?>


            <table class="plant-table">

                <thead>

                    <tr>

                        <th>
                            Plant
                        </th>

                        <th>
                            Price
                        </th>

                        <th>
                            Stock
                        </th>

                        <th>
                            Status
                        </th>

                    </tr>

                </thead>


                <tbody>


                    <?php while (
                        $plant =
                        mysqli_fetch_assoc(
                            $plants_result
                        )
                    ): ?>


                        <tr>


                            <td>

                                <strong>

                                    <?php
                                    echo htmlspecialchars(
                                        $plant['plant_name']
                                    );
                                    ?>

                                </strong>

                            </td>


                            <td>

                                ₹<?php
                                echo number_format(
                                    (float)$plant['price'],
                                    2
                                );
                                ?>

                            </td>


                            <td>

                                <?php

                                $stock =
                                    (int)$plant[
                                        'stock_quantity'
                                    ];

                                if ($stock <= 5):

                                ?>

                                    <span class="stock-low">

                                        <?php
                                        echo $stock;
                                        ?>

                                    </span>

                                <?php else: ?>

                                    <span class="stock-good">

                                        <?php
                                        echo $stock;
                                        ?>

                                    </span>

                                <?php endif; ?>

                            </td>


                            <td>

                                <?php

                                if (
                                    $plant['status']
                                    === 'Available'
                                ):

                                ?>

                                    <span
                                        class="badge badge-available"
                                    >
                                        Available
                                    </span>

                                <?php else: ?>

                                    <span
                                        class="badge badge-unavailable"
                                    >
                                        Unavailable
                                    </span>

                                <?php endif; ?>

                            </td>


                        </tr>


                    <?php endwhile; ?>


                </tbody>

            </table>


        <?php else: ?>


            <div class="no-plants">

                <div style="font-size:45px;">
                    🌱
                </div>

                <h3>
                    No Plants Added Yet
                </h3>

                <p>
                    Start by adding your first plant.
                </p>

                <br>

                <a
                    href="add_plant.php"
                    class="btn btn-primary"
                >
                    Add Plant
                </a>

            </div>


        <?php endif; ?>


    </div>


</main>


</body>

</html>

<?php

mysqli_stmt_close($plants_stmt);

?>

