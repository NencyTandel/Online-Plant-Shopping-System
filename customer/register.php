<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../database.php';

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim((isset($_POST['name']) ? $_POST['name'] : ''));
    $email = trim((isset($_POST['email']) ? $_POST['email'] : ''));
    $phone = trim((isset($_POST['phone']) ? $_POST['phone'] : ''));
    $address = trim((isset($_POST['address']) ? $_POST['address'] : ''));
    $password = (isset($_POST['password']) ? $_POST['password'] : '');
    $confirm_password = (isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '');

    if (
        $name === "" ||
        $email === "" ||
        $phone === "" ||
        $address === "" ||
        $password === "" ||
        $confirm_password === ""
    ) {

        $message = "Please fill in all fields.";
        $message_type = "error";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";
        $message_type = "error";

    } elseif ($password !== $confirm_password) {

        $message = "Passwords do not match.";
        $message_type = "error";

    } elseif (strlen($password) < 6) {

        $message = "Password must contain at least 6 characters.";
        $message_type = "error";

    } else {

        // Check whether email already exists
        $check_sql = "SELECT login_id FROM login WHERE email = ? LIMIT 1";

        $check_stmt = mysqli_prepare($conn, $check_sql);

        mysqli_stmt_bind_param($check_stmt, "s", $email);
        mysqli_stmt_execute($check_stmt);

        $check_result = mysqli_stmt_get_result($check_stmt);

        if (mysqli_num_rows($check_result) > 0) {

            $message = "This email address is already registered.";
            $message_type = "error";

        } else {

            // Create secure password hash
            $hashed_password = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Insert login record
            $login_sql = "
                INSERT INTO login
                (email, password, role, status)
                VALUES (?, ?, 'customer', 'Active')
            ";

            $login_stmt = mysqli_prepare($conn, $login_sql);

            mysqli_stmt_bind_param(
                $login_stmt,
                "ss",
                $email,
                $hashed_password
            );

            if (mysqli_stmt_execute($login_stmt)) {

                $login_id = mysqli_insert_id($conn);

                // Insert customer record
                $customer_sql = "
                    INSERT INTO customer
                    (login_id, name, email, phone, address)
                    VALUES (?, ?, ?, ?, ?)
                ";

                $customer_stmt = mysqli_prepare(
                    $conn,
                    $customer_sql
                );

                mysqli_stmt_bind_param(
                    $customer_stmt,
                    "issss",
                    $login_id,
                    $name,
                    $email,
                    $phone,
                    $address
                );

                if (mysqli_stmt_execute($customer_stmt)) {

                    $message = "Registration successful! You can now login.";
                    $message_type = "success";

                    // Clear form values
                    $_POST = [];

                } else {

                    // Remove login record if customer insertion fails
                    mysqli_query(
                        $conn,
                        "DELETE FROM login WHERE login_id = $login_id"
                    );

                    $message = "Registration failed. Please try again.";
                    $message_type = "error";
                }

                mysqli_stmt_close($customer_stmt);

            } else {

                $message = "Unable to create account. Please try again.";
                $message_type = "error";
            }

            mysqli_stmt_close($login_stmt);
        }

        mysqli_stmt_close($check_stmt);
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>UPVAN - Customer Registration</title>

    <link rel="stylesheet" href="../style.css">

    <style>

        .register-container {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 30px 15px;
            background: linear-gradient(
                135deg,
                #e8f5e9,
                #c8e6c9
            );
        }

        .register-card {
            width: 100%;
            max-width: 600px;
            background: #ffffff;
            padding: 35px;
            border-radius: 18px;
            box-shadow: 0 10px 35px rgba(0, 0, 0, 0.12);
        }

        .register-header {
            text-align: center;
            margin-bottom: 25px;
        }

        .register-logo {
            width: 65px;
            height: 65px;
            margin: 0 auto 12px;
            border-radius: 50%;
            background: #2e7d32;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
        }

        .register-header h1 {
            color: #2e7d32;
            margin-bottom: 5px;
        }

        .register-header p {
            color: #777;
            font-size: 14px;
        }

        .register-form {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0 18px;
        }

        .register-form .full-width {
            grid-column: 1 / -1;
        }

        .register-button {
            width: 100%;
            padding: 13px;
            border: none;
            border-radius: 8px;
            background: #2e7d32;
            color: white;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
        }

        .register-button:hover {
            background: #1b5e20;
        }

        .register-footer {
            text-align: center;
            margin-top: 22px;
            color: #777;
            font-size: 14px;
        }

        .register-footer a {
            color: #2e7d32;
            text-decoration: none;
            font-weight: bold;
        }

        .register-footer a:hover {
            text-decoration: underline;
        }

        @media (max-width: 600px) {

            .register-card {
                padding: 25px;
            }

            .register-form {
                grid-template-columns: 1fr;
            }

            .register-form .full-width {
                grid-column: auto;
            }
        }

    </style>

</head>

<body>

<div class="register-container">

    <div class="register-card">

        <div class="register-header">

            <div class="register-logo">
                🌿
            </div>

            <h1>UPVAN</h1>

            <p>Customer Registration</p>

        </div>


        <?php if ($message !== ""): ?>

            <div class="alert <?php echo $message_type; ?>">

                <?php echo htmlspecialchars($message); ?>

            </div>

        <?php endif; ?>


        <form method="POST" class="register-form">

            <div class="form-group">

                <label for="name">
                    Full Name
                </label>

                <input
                    type="text"
                    id="name"
                    name="name"
                    placeholder="Enter your name"
                    value="<?php echo htmlspecialchars((isset($_POST['name']) ? $_POST['name'] : '')); ?>"
                    required
                >

            </div>


            <div class="form-group">

                <label for="email">
                    Email
                </label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    placeholder="Enter your email"
                    value="<?php echo htmlspecialchars((isset($_POST['email']) ? $_POST['email'] : '')); ?>"
                    required
                >

            </div>


            <div class="form-group">

                <label for="phone">
                    Phone Number
                </label>

                <input
                    type="tel"
                    id="phone"
                    name="phone"
                    placeholder="Enter phone number"
                    value="<?php echo htmlspecialchars((isset($_POST['phone']) ? $_POST['phone'] : '')); ?>"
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
                    placeholder="Create password"
                    required
                >

            </div>


            <div class="form-group">

                <label for="confirm_password">
                    Confirm Password
                </label>

                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    placeholder="Confirm password"
                    required
                >

            </div>


            <div class="form-group full-width">

                <label for="address">
                    Address
                </label>

                <textarea
                    id="address"
                    name="address"
                    rows="3"
                    placeholder="Enter your address"
                    required
                ><?php echo htmlspecialchars((isset($_POST['address']) ? $_POST['address'] : '')); ?></textarea>

            </div>


            <div class="full-width">

                <button
                    type="submit"
                    class="register-button"
                >
                    Create Customer Account
                </button>

            </div>

        </form>


        <div class="register-footer">

            <p>
                Already have an account?
                <a href="../login.php">Login here</a>
            </p>

        </div>

    </div>

</div>

</body>

</html>
