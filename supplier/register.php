
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../database.php';

$error = '';
$success = '';

$name = '';
$email = '';
$phone = '';
$address = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');

    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if ($name === '' || $email === '' || $password === '') {
        $error = "Please fill in all required fields.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";

    } elseif (strlen($name) > 15) {
        $error = "Name cannot exceed 15 characters.";

    } elseif (strlen($email) > 30) {
        $error = "Email cannot exceed 30 characters.";

    } elseif (strlen($phone) > 10) {
        $error = "Phone number cannot exceed 10 characters.";

    } elseif (strlen($address) > 50) {
        $error = "Address cannot exceed 50 characters.";

    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters.";

    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";

    } else {

        $check_sql = "SELECT login_id FROM login WHERE email = ? LIMIT 1";
        $check_stmt = mysqli_prepare($conn, $check_sql);

        if (!$check_stmt) {
            $error = "Database error: " . mysqli_error($conn);
        } else {

            mysqli_stmt_bind_param($check_stmt, "s", $email);
            mysqli_stmt_execute($check_stmt);

            $result = mysqli_stmt_get_result($check_stmt);

            if (mysqli_num_rows($result) > 0) {
                $error = "This email address is already registered.";
            }

            mysqli_stmt_close($check_stmt);
        }

        if ($error === '') {

            mysqli_begin_transaction($conn);

            try {

                $hashed_password = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // Create login account with Pending status.
                $login_sql = "
                    INSERT INTO login
                    (email, password, role, status)
                    VALUES (?, ?, 'supplier', 'Pending')
                ";

                $login_stmt = mysqli_prepare($conn, $login_sql);

                if (!$login_stmt) {
                    throw new Exception(mysqli_error($conn));
                }

                mysqli_stmt_bind_param(
                    $login_stmt,
                    "ss",
                    $email,
                    $hashed_password
                );

                if (!mysqli_stmt_execute($login_stmt)) {
                    throw new Exception(mysqli_stmt_error($login_stmt));
                }

                $login_id = mysqli_insert_id($conn);

                mysqli_stmt_close($login_stmt);

                // Save supplier details.
                $supplier_sql = "
                    INSERT INTO supplier
                    (name, email, phone, address, login_id)
                    VALUES (?, ?, ?, ?, ?)
                ";

                $supplier_stmt = mysqli_prepare($conn, $supplier_sql);

                if (!$supplier_stmt) {
                    throw new Exception(mysqli_error($conn));
                }

                mysqli_stmt_bind_param(
                    $supplier_stmt,
                    "ssssi",
                    $name,
                    $email,
                    $phone,
                    $address,
                    $login_id
                );

                if (!mysqli_stmt_execute($supplier_stmt)) {
                    throw new Exception(mysqli_stmt_error($supplier_stmt));
                }

                mysqli_stmt_close($supplier_stmt);

                mysqli_commit($conn);

                $success = "Registration submitted successfully! Your account is waiting for admin approval. You can log in only after your account is approved.";

                $name = '';
                $email = '';
                $phone = '';
                $address = '';

            } catch (Exception $e) {

                mysqli_rollback($conn);

                $error = "Registration failed: " . $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>UPVAN - Supplier Registration</title>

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
    padding: 18px 7%;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.logo {
    font-size: 26px;
    font-weight: bold;
}

.login-link {
    color: white;
    text-decoration: none;
    font-weight: bold;
}

.login-link:hover {
    text-decoration: underline;
}

.page {
    min-height: calc(100vh - 70px);
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 40px 20px;
}

.register-card {
    width: 100%;
    max-width: 600px;
    background: white;
    padding: 35px;
    border-radius: 15px;
    box-shadow: 0 5px 25px rgba(0,0,0,0.10);
}

.register-card h1 {
    margin-top: 0;
    margin-bottom: 8px;
    color: #2e7d32;
    text-align: center;
}

.subtitle {
    text-align: center;
    color: #777;
    margin-bottom: 28px;
}

.form-group {
    margin-bottom: 18px;
}

.form-group label {
    display: block;
    margin-bottom: 7px;
    font-weight: bold;
    color: #444;
}

.required {
    color: #d32f2f;
}

.form-group input,
.form-group textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #ccc;
    border-radius: 7px;
    font-size: 15px;
    outline: none;
}

.form-group input:focus,
.form-group textarea:focus {
    border-color: #2e7d32;
    box-shadow: 0 0 0 2px rgba(46,125,50,0.10);
}

.form-group textarea {
    min-height: 90px;
    resize: vertical;
}

.register-btn {
    width: 100%;
    border: none;
    background: #2e7d32;
    color: white;
    padding: 13px;
    border-radius: 7px;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
}

.register-btn:hover {
    background: #1b5e20;
}

.error {
    background: #ffebee;
    color: #c62828;
    padding: 12px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.success {
    background: #e8f5e9;
    color: #2e7d32;
    padding: 12px;
    border-radius: 7px;
    margin-bottom: 20px;
    line-height: 1.6;
}

.bottom-link {
    text-align: center;
    margin-top: 20px;
    color: #666;
}

.bottom-link a {
    color: #2e7d32;
    font-weight: bold;
    text-decoration: none;
}

.bottom-link a:hover {
    text-decoration: underline;
}

@media (max-width: 600px) {
    .header {
        padding: 16px 20px;
    }

    .logo {
        font-size: 22px;
    }

    .register-card {
        padding: 25px 20px;
    }
}
</style>

</head>

<body>

<header class="header">

    <div class="logo">
        🌿 UPVAN
    </div>

    <a href="../login.php" class="login-link">
        Login
    </a>

</header>

<div class="page">

    <div class="register-card">

        <h1>Supplier Registration</h1>

        <p class="subtitle">
            Create your UPVAN supplier account
        </p>

        <?php if ($error !== ''): ?>
            <div class="error">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <?php if ($success !== ''): ?>
            <div class="success">
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">

            <div class="form-group">
                <label>Name <span class="required">*</span></label>
                <input
                    type="text"
                    name="name"
                    maxlength="15"
                    value="<?php echo htmlspecialchars($name); ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label>Email <span class="required">*</span></label>
                <input
                    type="email"
                    name="email"
                    maxlength="30"
                    value="<?php echo htmlspecialchars($email); ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label>Phone</label>
                <input
                    type="text"
                    name="phone"
                    maxlength="10"
                    value="<?php echo htmlspecialchars($phone); ?>"
                >
            </div>

            <div class="form-group">
                <label>Address</label>
                <textarea
                    name="address"
                    maxlength="50"
                ><?php echo htmlspecialchars($address); ?></textarea>
            </div>

            <div class="form-group">
                <label>Password <span class="required">*</span></label>
                <input
                    type="password"
                    name="password"
                    required
                >
            </div>

            <div class="form-group">
                <label>Confirm Password <span class="required">*</span></label>
                <input
                    type="password"
                    name="confirm_password"
                    required
                >
            </div>

            <button type="submit" class="register-btn">
                Register as Supplier
            </button>

        </form>

        <div class="bottom-link">
            Already have an account?
            <a href="../login.php">Login here</a>
        </div>

    </div>

</div>

</body>
</html>
