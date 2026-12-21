<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../database.php';

if (
    !isset($_SESSION['login_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'supplier'
) {
    header("Location: ../login.php");
    exit();
}

function clean($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$login_id = (int)$_SESSION['login_id'];

$stmt = mysqli_prepare(
    $conn,
    "SELECT supplier_id FROM supplier WHERE login_id = ? LIMIT 1"
);
mysqli_stmt_bind_param($stmt, "i", $login_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$supplier = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$supplier) {
    die("Supplier profile not found.");
}

$supplier_id = (int)$supplier['supplier_id'];

$error = "";
$success = "";

$category_id = "";
$offer_id = "";
$plant_name = "";
$description = "";
$price = "";
$stock_quantity = "";
$status = "Available";

/* GET ACTIVE CATEGORIES */

$category_sql = "
    SELECT category_id, category_name
    FROM plant_categories
    WHERE status = 'Active'
    ORDER BY category_name
";

$category_result = mysqli_query($conn, $category_sql);

if (!$category_result) {
    die("Category error: " . mysqli_error($conn));
}

/* GET CURRENTLY ACTIVE OFFERS */

$offer_sql = "
    SELECT offer_id, offer_name, discount_type, discount_value
    FROM offers
    WHERE status = 'Active'
      AND (start_date IS NULL OR start_date <= CURDATE())
      AND (end_date IS NULL OR end_date >= CURDATE())
    ORDER BY offer_name
";

$offer_result = mysqli_query($conn, $offer_sql);

if (!$offer_result) {
    die("Offer error: " . mysqli_error($conn));
}

/* FORM SUBMISSION */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $category_id = trim($_POST['category_id'] ?? '');
    $offer_id = trim($_POST['offer_id'] ?? '');
    $plant_name = trim($_POST['plant_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price = trim($_POST['price'] ?? '');
    $stock_quantity = trim($_POST['stock_quantity'] ?? '');
    $status = $_POST['status'] ?? 'Available';

    if (
        $category_id === '' ||
        $plant_name === '' ||
        $price === '' ||
        $stock_quantity === ''
    ) {
        $error = "Please fill in all required fields.";
    } elseif (!ctype_digit($category_id)) {
        $error = "Please select a valid category.";
    } elseif ($offer_id !== '' && !ctype_digit($offer_id)) {
        $error = "Please select a valid offer.";
    } elseif (strlen($plant_name) > 100) {
        $error = "Plant name cannot exceed 100 characters.";
    } elseif (!is_numeric($price) || (float)$price <= 0) {
        $error = "Please enter a valid price greater than zero.";
    } elseif (!ctype_digit($stock_quantity)) {
        $error = "Please enter a valid stock quantity.";
    } elseif (!in_array($status, ['Available', 'Unavailable'], true)) {
        $error = "Invalid plant status.";
    }

    /* CHECK CATEGORY */

    if ($error === '') {

        $category_value = (int)$category_id;

        $check = mysqli_prepare(
            $conn,
            "SELECT category_id FROM plant_categories
             WHERE category_id = ? AND status = 'Active' LIMIT 1"
        );

        mysqli_stmt_bind_param($check, "i", $category_value);
        mysqli_stmt_execute($check);

        $category_check = mysqli_stmt_get_result($check);

        if (mysqli_num_rows($category_check) !== 1) {
            $error = "Selected category is not active.";
        }

        mysqli_stmt_close($check);
    }

    /* CHECK OFFER */

    $offer_value = null;

    if ($error === '' && $offer_id !== '') {

        $offer_value = (int)$offer_id;

        $check_offer = mysqli_prepare(
            $conn,
            "SELECT offer_id
             FROM offers
             WHERE offer_id = ?
               AND status = 'Active'
               AND (start_date IS NULL OR start_date <= CURDATE())
               AND (end_date IS NULL OR end_date >= CURDATE())
             LIMIT 1"
        );

        mysqli_stmt_bind_param($check_offer, "i", $offer_value);
        mysqli_stmt_execute($check_offer);

        $offer_check = mysqli_stmt_get_result($check_offer);

        if (mysqli_num_rows($offer_check) !== 1) {
            $error = "This offer is not currently active or has expired.";
            $offer_value = null;
        }

        mysqli_stmt_close($check_offer);
    }

    /* IMAGE UPLOAD */

    $image_name = null;

    if (
        $error === '' &&
        isset($_FILES['image']) &&
        $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            $error = "Image upload failed.";
        } elseif ($_FILES['image']['size'] > 5 * 1024 * 1024) {
            $error = "Image must be smaller than 5 MB.";
        } else {

            $extension = strtolower(
                pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION)
            );

            $allowed = ['jpg', 'jpeg', 'png', 'webp'];

            if (!in_array($extension, $allowed, true)) {
                $error = "Only JPG, JPEG, PNG and WEBP images are allowed.";
            } elseif (getimagesize($_FILES['image']['tmp_name']) === false) {
                $error = "Please select a valid image.";
            } else {

                $upload_dir = '../uploads/plants/';

                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }

                $image_name = uniqid('plant_', true) . '.' . $extension;

                if (!move_uploaded_file(
                    $_FILES['image']['tmp_name'],
                    $upload_dir . $image_name
                )) {
                    $error = "Unable to save image.";
                    $image_name = null;
                }
            }
        }
    }

    /* INSERT PLANT */

    if ($error === '') {

        $category_value = (int)$category_id;
        $price_value = (float)$price;
        $stock_value = (int)$stock_quantity;

        $insert_sql = "
            INSERT INTO plant
            (
                supplier_id,
                category_id,
                offer_id,
                plant_name,
                description,
                price,
                stock_quantity,
                image,
                status
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";

        $insert = mysqli_prepare($conn, $insert_sql);

        if (!$insert) {
            $error = "Database error: " . mysqli_error($conn);
        } else {

            mysqli_stmt_bind_param(
                $insert,
                "iiissdiss",
                $supplier_id,
                $category_value,
                $offer_value,
                $plant_name,
                $description,
                $price_value,
                $stock_value,
                $image_name,
                $status
            );

            if (mysqli_stmt_execute($insert)) {

                $success = "Plant added successfully!";

                $category_id = "";
                $offer_id = "";
                $plant_name = "";
                $description = "";
                $price = "";
                $stock_quantity = "";
                $status = "Available";

            } else {

                if ($image_name !== null) {
                    @unlink('../uploads/plants/' . $image_name);
                }

                $error = "Unable to add plant: " .
                    mysqli_stmt_error($insert);
            }

            mysqli_stmt_close($insert);
        }
    }
}

/* RELOAD OFFERS AFTER SUBMISSION */

mysqli_data_seek($offer_result, 0);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>UPVAN - Add Plant</title>

<style>
* { box-sizing: border-box; }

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

.logo { font-size: 25px; font-weight: bold; }

.header-right { display: flex; gap: 18px; align-items: center; }

.header-right a {
    color: #2e7d32;
    background: white;
    padding: 8px 15px;
    border-radius: 6px;
    text-decoration: none;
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

.container {
    max-width: 900px;
    margin: 40px auto;
    padding: 0 20px;
}

.card {
    background: white;
    padding: 35px;
    border-radius: 15px;
    box-shadow: 0 5px 20px rgba(0,0,0,.08);
}

h1 { color: #2e7d32; margin-top: 0; }

.subtitle { color: #777; margin-bottom: 28px; }

.error, .success, .note {
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.error { background: #ffebee; color: #c62828; }
.success { background: #e8f5e9; color: #2e7d32; }
.note { background: #e8f5e9; color: #2e7d32; }

.form-group { margin-bottom: 20px; }

.form-group label {
    display: block;
    margin-bottom: 7px;
    font-weight: bold;
}

.required { color: #d32f2f; }

.form-group input,
.form-group textarea,
.form-group select {
    width: 100%;
    padding: 12px;
    border: 1px solid #ccc;
    border-radius: 7px;
    font-size: 15px;
    background: white;
}

.form-group textarea { min-height: 120px; resize: vertical; }

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}

.submit-btn {
    background: #2e7d32;
    color: white;
    border: none;
    padding: 13px 25px;
    border-radius: 7px;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
}

.cancel-btn {
    display: inline-block;
    margin-left: 10px;
    padding: 12px 22px;
    border-radius: 7px;
    background: #eee;
    color: #333;
    text-decoration: none;
}

@media(max-width:650px) {
    .header { flex-direction: column; gap: 12px; }
    .form-row { grid-template-columns: 1fr; gap: 0; }
    .card { padding: 25px 20px; }
    .nav a { display: inline-block; margin-bottom: 8px; }
}
</style>
</head>

<body>

<header class="header">
    <div class="logo">UPVAN</div>
    <div class="header-right">
        <span>Supplier</span>
        <a href="../logout.php">Logout</a>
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
<div class="card">

<h1>Add New Plant</h1>
<p class="subtitle">Add a new plant to your UPVAN inventory.</p>

<?php if ($error !== ''): ?>
    <div class="error"><?php echo clean($error); ?></div>
<?php endif; ?>

<?php if ($success !== ''): ?>
    <div class="success"><?php echo clean($success); ?></div>
<?php endif; ?>

<div class="note">
    Select an active offer if you want to give a discount on this plant.
    Leave the offer empty if no discount applies.
</div>

<form method="POST" enctype="multipart/form-data">

<div class="form-row">

<div class="form-group">
<label>Category <span class="required">*</span></label>
<select name="category_id" required>
<option value="">-- Select Category --</option>

<?php while ($category = mysqli_fetch_assoc($category_result)): ?>
<option value="<?php echo (int)$category['category_id']; ?>"
    <?php echo ((string)$category_id === (string)$category['category_id']) ? 'selected' : ''; ?>>
    <?php echo clean($category['category_name']); ?>
</option>
<?php endwhile; ?>

</select>
</div>

<div class="form-group">
<label>Offer</label>
<select name="offer_id">
<option value="">-- No Offer --</option>

<?php while ($offer = mysqli_fetch_assoc($offer_result)): ?>
<option value="<?php echo (int)$offer['offer_id']; ?>"
    <?php echo ((string)$offer_id === (string)$offer['offer_id']) ? 'selected' : ''; ?>>

    <?php
    echo clean($offer['offer_name']) . ' - ';

    if ($offer['discount_type'] === 'Percentage') {
        echo clean($offer['discount_value']) . '% OFF';
    } elseif ($offer['discount_type'] === 'Fixed') {
        echo '₹' . clean($offer['discount_value']) . ' OFF';
    } else {
        echo clean($offer['discount_type']);
    }
    ?>
</option>
<?php endwhile; ?>

</select>
<small>Only currently active offers are displayed.</small>
</div>

</div>

<div class="form-group">
<label>Plant Name <span class="required">*</span></label>
<input type="text" name="plant_name" maxlength="100"
value="<?php echo clean($plant_name); ?>" required>
</div>

<div class="form-group">
<label>Description</label>
<textarea name="description"><?php echo clean($description); ?></textarea>
</div>

<div class="form-row">

<div class="form-group">
<label>Price (₹) <span class="required">*</span></label>
<input type="number" name="price" min="0.01" step="0.01"
value="<?php echo clean($price); ?>" required>
</div>

<div class="form-group">
<label>Stock Quantity <span class="required">*</span></label>
<input type="number" name="stock_quantity" min="0"
value="<?php echo clean($stock_quantity); ?>" required>
</div>

</div>

<div class="form-group">
<label>Plant Image</label>
<input type="file" name="image" accept=".jpg,.jpeg,.png,.webp">
<small>JPG, JPEG, PNG or WEBP. Maximum 5 MB.</small>
</div>

<div class="form-group">
<label>Status</label>
<select name="status">
<option value="Available" <?php echo $status === 'Available' ? 'selected' : ''; ?>>Available</option>
<option value="Unavailable" <?php echo $status === 'Unavailable' ? 'selected' : ''; ?>>Unavailable</option>
</select>
</div>

<button type="submit" class="submit-btn">Add Plant</button>
<a href="dashboard.php" class="cancel-btn">Cancel</a>

</form>
</div>
</div>

</body>
</html>