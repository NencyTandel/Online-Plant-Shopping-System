
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../database.php';

/* CHECK SUPPLIER LOGIN */

if (
    !isset($_SESSION['login_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'supplier'
) {
    header("Location: ../login.php");
    exit();
}

$login_id = (int)$_SESSION['login_id'];

/* GET SUPPLIER */

$sql = "SELECT supplier_id, name
        FROM supplier
        WHERE login_id = ?
        LIMIT 1";

$stmt = mysqli_prepare($conn, $sql);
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

/* GET PLANT ID */

$plant_id = (int)($_GET['id'] ?? $_POST['plant_id'] ?? 0);

if ($plant_id <= 0) {
    header("Location: manage_plants.php");
    exit();
}

/* GET SUPPLIER PLANT */

$plant_sql = "
    SELECT *
    FROM plant
    WHERE plant_id = ?
    AND supplier_id = ?
    LIMIT 1
";

$plant_stmt = mysqli_prepare($conn, $plant_sql);
mysqli_stmt_bind_param($plant_stmt, "ii", $plant_id, $supplier_id);
mysqli_stmt_execute($plant_stmt);

$plant_result = mysqli_stmt_get_result($plant_stmt);
$plant = mysqli_fetch_assoc($plant_result);
mysqli_stmt_close($plant_stmt);

if (!$plant) {
    die("Plant not found or you are not authorized to edit this plant.");
}

/* FORM VALUES */

$category_id = (string)$plant['category_id'];
$offer_id = $plant['offer_id'] === null ? '' : (string)$plant['offer_id'];
$plant_name = $plant['plant_name'];
$description = $plant['description'] ?? '';
$price = $plant['price'];
$stock_quantity = $plant['stock_quantity'];
$status = $plant['status'];
$old_image = $plant['image'] ?? '';

$error = '';
$success = '';

/* UPDATE PLANT */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $category_id = trim($_POST['category_id'] ?? '');
    $offer_id = trim($_POST['offer_id'] ?? '');
    $plant_name = trim($_POST['plant_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price = trim($_POST['price'] ?? '');
    $stock_quantity = trim($_POST['stock_quantity'] ?? '');
    $status = $_POST['status'] ?? '';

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
    } elseif (!is_numeric($price) || (float)$price < 0) {
        $error = "Please enter a valid price.";
    } elseif (!ctype_digit($stock_quantity) || (int)$stock_quantity < 0) {
        $error = "Enter a valid stock quantity.";
    } elseif (!in_array($status, ['Available', 'Unavailable'], true)) {
        $error = "Invalid plant status.";
    }

    /* CHECK CATEGORY */

    if ($error === '') {

        $category_value = (int)$category_id;

        $check_category_sql = "
            SELECT category_id
            FROM plant_categories
            WHERE category_id = ?
            AND status = 'Active'
            LIMIT 1
        ";

        $check_category_stmt = mysqli_prepare($conn, $check_category_sql);
        mysqli_stmt_bind_param($check_category_stmt, "i", $category_value);
        mysqli_stmt_execute($check_category_stmt);

        $category_check = mysqli_stmt_get_result($check_category_stmt);

        if (mysqli_num_rows($category_check) !== 1) {
            $error = "Selected category is not available.";
        }

        mysqli_stmt_close($check_category_stmt);
    }

    /* CHECK OFFER */

    if ($error === '' && $offer_id !== '') {

        $offer_value = (int)$offer_id;

        $check_offer_sql = "
            SELECT offer_id
            FROM offers
            WHERE offer_id = ?
            AND status = 'Active'
            LIMIT 1
        ";

        $check_offer_stmt = mysqli_prepare($conn, $check_offer_sql);
        mysqli_stmt_bind_param($check_offer_stmt, "i", $offer_value);
        mysqli_stmt_execute($check_offer_stmt);

        $offer_check = mysqli_stmt_get_result($check_offer_stmt);

        if (mysqli_num_rows($offer_check) !== 1) {
            $error = "Selected offer is not available.";
        }

        mysqli_stmt_close($check_offer_stmt);
    }

    /* IMAGE UPLOAD */

    $new_image = $old_image;
    $new_image_uploaded = false;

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

            $tmp_name = $_FILES['image']['tmp_name'];

            $extension = strtolower(
                pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION)
            );

            $allowed = ['jpg', 'jpeg', 'png', 'webp'];
            $image_info = @getimagesize($tmp_name);

            if (!in_array($extension, $allowed, true) || !$image_info) {
                $error = "Only valid JPG, JPEG, PNG and WEBP images are allowed.";
            } else {

                $upload_dir = '../uploads/plants/';

                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }

                $new_image = 'plant_' . bin2hex(random_bytes(8)) . '.' . $extension;

                if (move_uploaded_file($tmp_name, $upload_dir . $new_image)) {
                    $new_image_uploaded = true;
                } else {
                    $error = "Unable to save the uploaded image.";
                    $new_image = $old_image;
                }
            }
        }
    }

    /* UPDATE DATABASE */

    if ($error === '') {

        $category_value = (int)$category_id;
        $offer_value = ($offer_id === '') ? null : (int)$offer_id;

        $price_value = (float)$price;
        $stock_value = (int)$stock_quantity;

        $update_sql = "
            UPDATE plant
            SET
                category_id = ?,
                offer_id = ?,
                plant_name = ?,
                description = ?,
                price = ?,
                stock_quantity = ?,
                image = ?,
                status = ?
            WHERE plant_id = ?
            AND supplier_id = ?
        ";

        $update_stmt = mysqli_prepare($conn, $update_sql);

        if (!$update_stmt) {

            if ($new_image_uploaded) {
                @unlink('../uploads/plants/' . $new_image);
            }

            $error = "Database error: " . mysqli_error($conn);

        } else {

            mysqli_stmt_bind_param(
                $update_stmt,
                "iissdissii",
                $category_value,
                $offer_value,
                $plant_name,
                $description,
                $price_value,
                $stock_value,
                $new_image,
                $status,
                $plant_id,
                $supplier_id
            );

            if (mysqli_stmt_execute($update_stmt)) {

                if (
                    $new_image_uploaded &&
                    !empty($old_image) &&
                    $old_image !== $new_image
                ) {
                    $old_path = '../uploads/plants/' . $old_image;

                    if (file_exists($old_path)) {
                        @unlink($old_path);
                    }
                }

                $old_image = $new_image;
                $success = "Plant updated successfully!";

            } else {

                if ($new_image_uploaded) {
                    @unlink('../uploads/plants/' . $new_image);
                }

                $error = "Unable to update plant: " . mysqli_stmt_error($update_stmt);
            }

            mysqli_stmt_close($update_stmt);
        }
    }
}

/* GET CATEGORIES */

$category_sql = "
    SELECT category_id, category_name
    FROM plant_categories
    WHERE status = 'Active'
    ORDER BY category_name ASC
";

$category_result = mysqli_query($conn, $category_sql);

if (!$category_result) {
    die("Category error: " . mysqli_error($conn));
}

/* GET OFFERS */

$offer_sql = "
    SELECT offer_id, offer_name, discount_type, discount_value
    FROM offers
    WHERE status = 'Active'
    ORDER BY offer_name ASC
";

$offer_result = mysqli_query($conn, $offer_sql);

if (!$offer_result) {
    die("Offer error: " . mysqli_error($conn));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>UPVAN - Edit Plant</title>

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
    max-width: 900px;
    margin: 40px auto;
    padding: 0 20px;
}

.card {
    background: white;
    padding: 35px;
    border-radius: 15px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.08);
}

.card h1 {
    margin-top: 0;
    color: #2e7d32;
}

.subtitle {
    color: #777;
    margin-bottom: 28px;
}

.error, .success, .note {
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.error {
    background: #ffebee;
    color: #c62828;
}

.success, .note {
    background: #e8f5e9;
    color: #2e7d32;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 7px;
    font-weight: bold;
}

.required {
    color: #d32f2f;
}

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

.form-group textarea {
    min-height: 120px;
    resize: vertical;
}

.form-group input:focus,
.form-group textarea:focus,
.form-group select:focus {
    outline: none;
    border-color: #2e7d32;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}

.current-image {
    margin-top: 10px;
}

.current-image img {
    width: 150px;
    height: 150px;
    object-fit: cover;
    border-radius: 10px;
    border: 1px solid #ddd;
}

.no-image {
    width: 150px;
    height: 150px;
    background: #e8f5e9;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.update-btn {
    background: #2e7d32;
    color: white;
    border: none;
    padding: 13px 25px;
    border-radius: 7px;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
}

.update-btn:hover {
    background: #1b5e20;
}

.cancel-btn {
    display: inline-block;
    margin-left: 10px;
    padding: 12px 22px;
    border-radius: 7px;
    background: #eeeeee;
    color: #333;
    text-decoration: none;
}

@media(max-width: 650px) {
    .header {
        flex-direction: column;
        gap: 12px;
    }

    .form-row {
        grid-template-columns: 1fr;
        gap: 0;
    }

    .card {
        padding: 25px 20px;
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
        <span><?php echo htmlspecialchars($supplier['name']); ?></span>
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
<div class="card">

<h1>Edit Plant</h1>
<p class="subtitle">Update your plant information.</p>

<?php if ($error !== ''): ?>
    <div class="error"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<?php if ($success !== ''): ?>
    <div class="success"><?php echo htmlspecialchars($success); ?></div>
<?php endif; ?>

<div class="note">
    You can only edit plants belonging to your supplier account.
</div>

<!-- IMPORTANT: Correct filename is edit_plants.php -->

<form method="POST"
      action="edit_plants.php?id=<?php echo $plant_id; ?>"
      enctype="multipart/form-data">

    <input type="hidden" name="plant_id" value="<?php echo $plant_id; ?>">

    <div class="form-row">
        <div class="form-group">
            <label>Category <span class="required">*</span></label>

            <select name="category_id" required>
                <option value="">-- Select Category --</option>

                <?php while ($category = mysqli_fetch_assoc($category_result)): ?>
                    <option
                        value="<?php echo (int)$category['category_id']; ?>"
                        <?php echo ((string)$category_id === (string)$category['category_id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($category['category_name']); ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>

        <div class="form-group">
            <label>Offer</label>

            <select name="offer_id">
                <option value="">-- No Offer --</option>

                <?php while ($offer = mysqli_fetch_assoc($offer_result)): ?>
                    <option
                        value="<?php echo (int)$offer['offer_id']; ?>"
                        <?php echo ((string)$offer_id === (string)$offer['offer_id']) ? 'selected' : ''; ?>>

                        <?php
                        echo htmlspecialchars($offer['offer_name']) . ' - ';

                        if ($offer['discount_type'] === 'Percentage') {
                            echo number_format((float)$offer['discount_value'], 2) . '%';
                        } else {
                            echo '₹' . number_format((float)$offer['discount_value'], 2);
                        }
                        ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
    </div>

    <div class="form-group">
        <label>Plant Name <span class="required">*</span></label>

        <input type="text"
               name="plant_name"
               maxlength="100"
               value="<?php echo htmlspecialchars($plant_name); ?>"
               required>
    </div>

    <div class="form-group">
        <label>Description</label>

        <textarea name="description"><?php echo htmlspecialchars($description); ?></textarea>
    </div>

    <div class="form-row">
        <div class="form-group">
            <label>Price <span class="required">*</span></label>

            <input type="number"
                   name="price"
                   min="0"
                   step="0.01"
                   value="<?php echo htmlspecialchars((string)$price); ?>"
                   required>
        </div>

        <div class="form-group">
            <label>Stock Quantity <span class="required">*</span></label>

            <input type="number"
                   name="stock_quantity"
                   min="0"
                   value="<?php echo htmlspecialchars((string)$stock_quantity); ?>"
                   required>
        </div>
    </div>

    <div class="form-group">
        <label>Current Image</label>

        <div class="current-image">
            <?php if (!empty($old_image)): ?>
                <img
                    src="../uploads/plants/<?php echo rawurlencode($old_image); ?>"
                    alt="Current Plant Image">
            <?php else: ?>
                <div class="no-image">No Image</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="form-group">
        <label>Replace Image</label>

        <input type="file"
               name="image"
               accept=".jpg,.jpeg,.png,.webp">

        <small>Leave empty to keep the current image. Maximum 5 MB.</small>
    </div>

    <div class="form-group">
        <label>Status <span class="required">*</span></label>

        <select name="status" required>
            <option value="Available"
                <?php echo $status === 'Available' ? 'selected' : ''; ?>>
                Available
            </option>

            <option value="Unavailable"
                <?php echo $status === 'Unavailable' ? 'selected' : ''; ?>>
                Unavailable
            </option>
        </select>
    </div>

    <button type="submit" class="update-btn">Update Plant</button>

    <a href="manage_plants.php" class="cancel-btn">Cancel</a>

</form>

</div>
</div>

</body>
</html>
