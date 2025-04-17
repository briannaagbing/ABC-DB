<?php
session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: signIn.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
        body {
            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            text-align: center;
            padding-top: 100px;
        }

        h1 {
            color: #5f6c5a;
        }

        .button {
            margin: 20px;
            padding: 15px 40px;
            font-size: 20px;
            background-color: #5f6c5a;
            color: white;
            border: none;
            border-radius: 10px;
            cursor: pointer;
        }

        .button:hover {
            background-color: #4a5946;
        }
    </style>
</head>
<body>
    <h1>Welcome, Admin <?php echo $_SESSION['admin_username']; ?>!</h1>

    <a href="adminUser.php"><button class="button">Users</button></a>
    <a href="adminProduct.php"><button class="button">Products</button></a>
    <a href="adminLogout.php"><button class="button">Logout</button></a>
</body>
</html>
