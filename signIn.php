<?php
session_start();

$host = "localhost";
$db = "ABC_DB";
$user = "root";
$pass = "";


if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = 0;
}

if ($_SESSION['login_attempts'] >= 10) {
    die("Too many failed attempts. Please try again later.");
}

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $error = "";

    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        $username = $_POST['username'];
        $raw_password = $_POST['password'];

        // Check AdminTable
        $stmt = $pdo->prepare("SELECT * FROM AdminTable WHERE Admin_username = ?");
        $stmt->execute([$username]);

        if ($stmt->rowCount() === 1) {
            $admin = $stmt->fetch();
            if ($raw_password === $admin['Admin_password']) {
                $_SESSION['admin_id'] = $admin['Admin_ID'];
                $_SESSION['admin_username'] = $admin['Admin_username'];
                $_SESSION['login_attempts'] = 0;
                header("Location: adminHome.php");
                exit();
            } else {
                $error = "Incorrect admin password.";
            }
        } else {
            // Check UserTable
            $stmt = $pdo->prepare("SELECT * FROM UserTable WHERE Username = ?");
            $stmt->execute([$username]);

            if ($stmt->rowCount() === 1) {
                $user = $stmt->fetch();
                if (password_verify($raw_password, $user['Password'])) {
                    $_SESSION['user_id'] = $user['User_ID'];
                    $_SESSION['username'] = $user['Username'];
                    $_SESSION['login_attempts'] = 0;
                    header("Location: page1.php");
                    exit();
                } else {
                    $error = "Incorrect password.";
                }
            } else {
                $error = "Username not found.";
            }
        }

        $_SESSION['login_attempts']++;
    }
} catch (PDOException $e) {
    $error = "Database error: " . $e->getMessage();
}
?>



<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>ABC|DB - Sign In</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
        body {
            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background-color: #5f6c5a;
            margin: 0;
            padding: 0;
            height: 100vh;
            font-size: 18px;
        }

        h2 {
            text-align: center;
            color: white;
         }

        .container {
            background-color: white;
            width: 30%;
            margin: 80px auto;
            padding: 30px;
            border-radius: 20px;
            text-align: center;
        }

        .signup {
            transition: transform 0.3s ease, font-size 0.3s ease;
            display: inline-block; /* needed for transform to apply correctly */
            font-size: 18px;
            padding: 5px 10px;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            font-weight: bold;
            background-color: #5f6c5a;
            border: solid 2px rgb(255, 255, 255);
            border-radius: 25px;
            color: white;
            }

        .signup:hover {
            background-color: rgba(255, 255, 255, 0.44);
            cursor: pointer;

            }
        label {
            display: block;
            margin-bottom: 10px;
            text-align: left;
        }

        input[type="text"], input[type="password"] {
            width: 95%;
            padding: 10px;
            margin-bottom: 20px;
            font-size: 18px;
            border-radius: 10px;
            border: 1px solid #ccc;
            font-size: 18px;
        }

        input[type="submit"] {
            background-color: #5f6c5a;
            color: white;
            border: none;
            padding: 10px 25px;
            font-size: 18px;
            border-radius: 12px;
            cursor: pointer;
        }

        input[type="submit"]:hover {
            background-color: #475345;
        }

        .error {
            color: red;
            margin-bottom: 15px;
        }

        .top-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding: 0 20px;
        }
        .back-button {
        margin-left: 20px;
        margin-top: 10px;
        padding: 8px 16px;
        font-size: 16px;
        background-color: white;
        color: #5f6c5a;
        border: 2px solid #5f6c5a;
        border-radius: 10px;
        cursor: pointer;
        font-weight: bold;
        transition: background-color 0.2s, color 0.2s;
    }
    .back-button:hover {
        background-color: #5f6c5a;
        color: white;
    }
    </style>
</head>
<body>
    <header class="top-header">
        <a href="Home2.php"><button class="back-button">Home</button></a> 
    </header>
    <h2>Welcome Back! Sign In!</h2>
    <h2>Doesn't have an account yet?
      <a href="signUp.php" >
        <button class="signup">Sign Up!</button>
      </a>
    </h2>
    <div class="container">
        
        <?php if (!empty($error)) echo "<div class='error'>$error</div>"; ?>

        <form method="POST" action="signin.php">
            <label for="username">Username:</label>
            <input type="text" name="username" required>

            <label for="password">Password:</label>
            <input type="password" name="password" required>

            <input type="submit" value="Sign In">
        </form>
    </div>

</body>
</html>
