
<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include 'database.php';

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === "" || $password === "") {

        $error = "Please enter email and password.";

    } else {

        $sql = "
            SELECT login_id, email, password, role, status
            FROM login
            WHERE email = ?
            LIMIT 1
        ";

        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {

            $error = "Database error: " . mysqli_error($conn);

        } else {

            mysqli_stmt_bind_param($stmt, "s", $email);

            if (!mysqli_stmt_execute($stmt)) {

                $error = "Database error: " . mysqli_stmt_error($stmt);

            } else {

                $result = mysqli_stmt_get_result($stmt);

                if (!$result) {

                    $error = "Unable to retrieve login details.";

                } elseif (mysqli_num_rows($result) === 0) {

                    $error = "Email address not registered.";

                } else {

                    $user = mysqli_fetch_assoc($result);

                    // Verify password first.
                    if (!password_verify($password, $user['password'])) {

                        $error = "Incorrect password.";

                    } 

                    // SUPPLIER APPROVAL CHECK
                    elseif ($user['role'] === 'supplier') {

                        if ($user['status'] === 'Pending') {

                            $error = "Your supplier registration is waiting for admin approval. Please try again after approval.";

                        } elseif ($user['status'] === 'Rejected') {

                            $error = "Your supplier registration has been rejected by the admin. You cannot log in.";

                        } elseif ($user['status'] !== 'Approved') {

                            $error = "Your supplier account is not approved.";

                        } else {

                            // Approved supplier login
                            session_regenerate_id(true);

                            $_SESSION['login_id'] = $user['login_id'];
                            $_SESSION['email'] = $user['email'];
                            $_SESSION['role'] = $user['role'];

                            header("Location: supplier/dashboard.php");
                            exit();
                        }
                    }

                    // CUSTOMER APPROVAL / STATUS CHECK
                    elseif ($user['role'] === 'customer') {

                        if ($user['status'] !== 'Active') {

                            $error = "Your customer account is inactive.";

                        } else {

                            session_regenerate_id(true);

                            $_SESSION['login_id'] = $user['login_id'];
                            $_SESSION['email'] = $user['email'];
                            $_SESSION['role'] = $user['role'];

                            header("Location: customer/dashboard.php");
                            exit();
                        }
                    }

                    // ADMIN STATUS CHECK
                    elseif ($user['role'] === 'admin') {

                        if ($user['status'] !== 'Active') {

                            $error = "Your admin account is inactive.";

                        } else {

                            session_regenerate_id(true);

                            $_SESSION['login_id'] = $user['login_id'];
                            $_SESSION['email'] = $user['email'];
                            $_SESSION['role'] = $user['role'];

                            header("Location: admin/dashboard.php");
                            exit();
                        }
                    }

                    else {

                        $error = "Invalid user role.";
                    }
                }
            }

            mysqli_stmt_close($stmt);
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>UPVAN - Login</title>

    <link rel="stylesheet" href="style.css">

</head>

<body>

    <div class="login-container">

        <div class="login-card">

            <div class="login-logo">
                🌿
            </div>

            <h1>UPVAN</h1>

            <p class="login-subtitle">
                Plant Nursery Management System
            </p>

            <h2>Login</h2>

            <?php if ($error !== ""): ?>

                <div class="alert error">
                    <?php echo htmlspecialchars($error); ?>
                </div>

            <?php endif; ?>

            <form method="POST" action="">

                <div class="form-group">

                    <label for="email">
                        Email
                    </label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="Enter your email"
                        value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label for="password">
                        Password
                    </label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        required
                    >

                </div>

                <button type="submit" class="btn-login">
                    Login
                </button>

            </form>

            <div class="login-footer">

                <p>
                    Don't have an account?
                </p>

                <a href="customer/register.php">
                    Register as Customer
                </a>

                <br><br>

                <a href="supplier/register.php">
                    Register as Supplier
                </a>

            </div>

        </div>

    </div>

</body>

</html>
