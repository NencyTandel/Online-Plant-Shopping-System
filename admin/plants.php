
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

$message = "";
$message_type = "";

/* HANDLE PLANT STATUS CHANGE */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_status'])) {

    $plant_id = intval($_POST['plant_id']);
    $new_status = $_POST['new_status'];

    if (in_array($new_status, ['Available', 'Unavailable'])) {

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE plant SET status = ? WHERE plant_id = ?"
        );

        mysqli_stmt_bind_param($stmt, "si", $new_status, $plant_id);

        if (mysqli_stmt_execute($stmt)) {
            $message = "Plant status updated successfully!";
            $message_type = "success";
        } else {
            $message = "Unable to update plant status.";
            $message_type = "error";
        }

        mysqli_stmt_close($stmt);
    }
}

/* SEARCH AND FILTER */
$search = trim($_GET['search'] ?? '');
$category_filter = $_GET['category'] ?? '';
$status_filter = $_GET['status'] ?? '';

/* GET CATEGORIES */
$categories = [];

$category_result = mysqli_query(
    $conn,
    "SELECT category_id, category_name
     FROM plant_categories
     ORDER BY category_name ASC"
);

if ($category_result) {
    while ($category = mysqli_fetch_assoc($category_result)) {
        $categories[] = $category;
    }
}

/* BUILD PLANT QUERY */
$sql = "
    SELECT
        p.*,
        s.name AS supplier_name,
        c.category_name
    FROM plant p
    LEFT JOIN supplier s
        ON p.supplier_id = s.supplier_id
    LEFT JOIN plant_categories c
        ON p.category_id = c.category_id
    WHERE 1=1
";

$params = [];
$types = "";

/* SEARCH FILTER */
if ($search !== '') {

    $sql .= "
        AND (
            p.plant_id LIKE ?
            OR p.plant_name LIKE ?
            OR p.description LIKE ?
            OR s.name LIKE ?
            OR c.category_name LIKE ?
        )
    ";

    $search_value = "%" . $search . "%";

    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;

    $types .= "sssss";
}

/* CATEGORY FILTER */
if ($category_filter !== '') {

    $sql .= " AND p.category_id = ? ";

    $params[] = intval($category_filter);
    $types .= "i";
}

/* STATUS FILTER */
if ($status_filter !== '') {

    $sql .= " AND p.status = ? ";

    $params[] = $status_filter;
    $types .= "s";
}

$sql .= " ORDER BY p.plant_id DESC";

/* EXECUTE PLANT QUERY */
$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die("Plant query error: " . htmlspecialchars(mysqli_error($conn)));
}

if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);

$plant_result = mysqli_stmt_get_result($stmt);

$plants = [];

while ($row = mysqli_fetch_assoc($plant_result)) {
    $plants[] = $row;
}

mysqli_stmt_close($stmt);

/* DASHBOARD COUNTS */
$total_plants = count($plants);
$available_plants = 0;
$unavailable_plants = 0;
$total_stock = 0;

foreach ($plants as $plant) {

    if ($plant['status'] === 'Available') {
        $available_plants++;
    }

    if ($plant['status'] === 'Unavailable') {
        $unavailable_plants++;
    }

    $total_stock += intval($plant['stock_quantity']);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Plants | UPVAN Admin</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f5f7ef;
            color: #234b35;
        }

        .main-content {
            padding: 30px;
            width: 100%;
        }

        .page-header {
            margin-bottom: 25px;
        }

        .breadcrumb {
            font-size: 13px;
            color: #78917d;
            margin-bottom: 10px;
            letter-spacing: 1px;
        }

        .page-header h1 {
            font-size: 28px;
            color: #234b35;
            margin-bottom: 8px;
        }

        .page-header p {
            color: #718477;
            font-size: 14px;
        }

        .message {
            padding: 13px 18px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .success {
            background: #e2f3e4;
            color: #236b36;
        }

        .error {
            background: #ffe5e5;
            color: #a52b2b;
        }

        .stats-container {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 10px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.04);
            border-left: 4px solid #78a77c;
        }

        .stat-card h3 {
            font-size: 14px;
            color: #718477;
            margin-bottom: 12px;
            font-weight: normal;
        }

        .stat-card h2 {
            font-size: 27px;
            color: #234b35;
        }

        .filter-container {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 22px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.04);
        }

        .filter-form {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .filter-form input,
        .filter-form select {
            padding: 11px 13px;
            border: 1px solid #dce5dc;
            border-radius: 6px;
            outline: none;
            font-size: 14px;
            background: white;
        }

        .filter-form input {
            flex: 1;
            min-width: 200px;
        }

        .filter-form select {
            min-width: 160px;
        }

        .filter-form button,
        .reset-btn {
            padding: 11px 20px;
            border: none;
            border-radius: 6px;
            background: #234b35;
            color: white;
            cursor: pointer;
            font-size: 14px;
            text-decoration: none;
        }

        .filter-form button:hover,
        .reset-btn:hover {
            background: #356b49;
        }

        .table-container {
            background: white;
            border-radius: 10px;
            padding: 22px;
            overflow-x: auto;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.04);
        }

        .table-header {
            margin-bottom: 20px;
        }

        .table-header h2 {
            font-size: 19px;
            color: #234b35;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
        }

        thead {
            background: #f1f6ef;
        }

        th {
            padding: 15px 12px;
            text-align: left;
            color: #234b35;
            font-size: 13px;
            white-space: nowrap;
        }

        td {
            padding: 14px 12px;
            border-bottom: 1px solid #edf1eb;
            font-size: 13px;
            color: #52685a;
            vertical-align: middle;
        }

        tbody tr:hover {
            background: #fafcf8;
        }

        .plant-image {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 7px;
            border: 1px solid #e1e9df;
        }

        .no-image {
            width: 60px;
            height: 60px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f1f5ef;
            color: #829385;
            border-radius: 7px;
            font-size: 11px;
        }

        .status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .status-available {
            background: #e0f3e4;
            color: #28713b;
        }

        .status-unavailable {
            background: #ffe7e7;
            color: #b13a3a;
        }

        .no-offer {
            color: #9aa69c;
        }

        .action-form {
            display: inline-block;
        }

        .action-btn {
            padding: 8px 12px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 12px;
            font-weight: bold;
        }

        .enable-btn {
            background: #e0f3e4;
            color: #28713b;
        }

        .disable-btn {
            background: #ffe7e7;
            color: #b13a3a;
        }

        .empty-message {
            text-align: center;
            padding: 35px;
            color: #849487;
        }

        .footer {
            text-align: center;
            padding: 25px 10px 10px;
            color: #849487;
            font-size: 12px;
        }

        @media (max-width: 900px) {
            .stats-container {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 550px) {
            .main-content {
                padding: 15px;
            }

            .stats-container {
                grid-template-columns: 1fr;
            }

            .filter-form {
                flex-direction: column;
            }

            .filter-form input,
            .filter-form select {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<div class="main-content">

    <div class="page-header">
        <div class="breadcrumb">ADMINISTRATION / MANAGE PLANTS</div>
        <h1>Manage Plants</h1>
        <p>View and manage all plants available in UPVAN.</p>
    </div>

    <?php if ($message !== "") { ?>
        <div class="message <?php echo htmlspecialchars($message_type); ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php } ?>

    <!-- SUMMARY CARDS -->

    <div class="stats-container">

        <div class="stat-card">
            <h3>Total Plants</h3>
            <h2><?php echo $total_plants; ?></h2>
        </div>

        <div class="stat-card">
            <h3>Available Plants</h3>
            <h2><?php echo $available_plants; ?></h2>
        </div>

        <div class="stat-card">
            <h3>Unavailable Plants</h3>
            <h2><?php echo $unavailable_plants; ?></h2>
        </div>

        <div class="stat-card">
            <h3>Total Stock</h3>
            <h2><?php echo $total_stock; ?></h2>
        </div>

    </div>

    <!-- SEARCH AND FILTER -->

    <div class="filter-container">

        <form method="GET" class="filter-form">

            <input
                type="text"
                name="search"
                placeholder="Search plants..."
                value="<?php echo htmlspecialchars($search); ?>"
            >

            <select name="category">

                <option value="">All Categories</option>

                <?php foreach ($categories as $category) { ?>

                    <option
                        value="<?php echo $category['category_id']; ?>"
                        <?php echo ($category_filter == $category['category_id']) ? 'selected' : ''; ?>
                    >
                        <?php echo htmlspecialchars($category['category_name']); ?>
                    </option>

                <?php } ?>

            </select>

            <select name="status">

                <option value="">All Status</option>

                <option value="Available"
                    <?php echo ($status_filter === 'Available') ? 'selected' : ''; ?>>
                    Available
                </option>

                <option value="Unavailable"
                    <?php echo ($status_filter === 'Unavailable') ? 'selected' : ''; ?>>
                    Unavailable
                </option>

            </select>

            <button type="submit">Search</button>

            <a href="plants.php" class="reset-btn">Reset</a>

        </form>

    </div>

    <!-- PLANTS TABLE -->

    <div class="table-container">

        <div class="table-header">
            <h2>Plant List</h2>
        </div>

        <table>

            <thead>
                <tr>
                    <th>Plant ID</th>
                    <th>Image</th>
                    <th>Plant Name</th>
                    <th>Supplier</th>
                    <th>Category</th>
                    <th>Price</th>
                    <th>Stock</th>
                    <th>Offer</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

            <?php if (count($plants) > 0) { ?>

                <?php foreach ($plants as $plant) { ?>

                    <tr>

                        <td>
                            <?php echo htmlspecialchars($plant['plant_id']); ?>
                        </td>

                        <td>

                            <?php if (!empty($plant['image'])) { ?>

                                <img
                                    src="../uploads/plants/<?php echo htmlspecialchars($plant['image']); ?>"
                                    class="plant-image"
                                    alt="Plant Image"
                                >

                            <?php } else { ?>

                                <div class="no-image">No Image</div>

                            <?php } ?>

                        </td>

                        <td>
                            <strong>
                                <?php echo htmlspecialchars($plant['plant_name']); ?>
                            </strong>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($plant['supplier_name'] ?? 'N/A'); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($plant['category_name'] ?? 'N/A'); ?>
                        </td>

                        <td>
                            ₹<?php echo number_format((float)$plant['price'], 2); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($plant['stock_quantity']); ?>
                        </td>

                        <td>
                            <span class="no-offer">No Offer</span>
                        </td>

                        <td>

                            <?php if ($plant['status'] === 'Available') { ?>

                                <span class="status status-available">
                                    Available
                                </span>

                            <?php } else { ?>

                                <span class="status status-unavailable">
                                    Unavailable
                                </span>

                            <?php } ?>

                        </td>

                        <td>

                            <form method="POST" class="action-form">

                                <input
                                    type="hidden"
                                    name="plant_id"
                                    value="<?php echo htmlspecialchars($plant['plant_id']); ?>"
                                >

                                <?php if ($plant['status'] === 'Available') { ?>

                                    <input
                                        type="hidden"
                                        name="new_status"
                                        value="Unavailable"
                                    >

                                    <button
                                        type="submit"
                                        name="change_status"
                                        class="action-btn disable-btn"
                                    >
                                        Disable
                                    </button>

                                <?php } else { ?>

                                    <input
                                        type="hidden"
                                        name="new_status"
                                        value="Available"
                                    >

                                    <button
                                        type="submit"
                                        name="change_status"
                                        class="action-btn enable-btn"
                                    >
                                        Enable
                                    </button>

                                <?php } ?>

                            </form>

                        </td>

                    </tr>

                <?php } ?>

            <?php } else { ?>

                <tr>
                    <td colspan="10" class="empty-message">
                        No plants found.
                    </td>
                </tr>

            <?php } ?>

            </tbody>

        </table>

    </div>

    <div class="footer">
        © 2026 UPVAN. Plants for a Better Life.
    </div>

</div>

</body>
</html>
