<?php
// Assuming you've got the login form and have retrieved $email and $password from POST

// Connect to the database
$conn = new mysqli($host, $user, $password, $database);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$email = $_POST['email'];
$password = $_POST['password'];  // Plain password from user input

// Check if the email exists in the database
$check_sql = "SELECT * FROM UserTable WHERE Email = ?";
$stmt = $conn->prepare($check_sql);
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    // Fetch user data
    $user = $result->fetch_assoc();
    
    // Verify the password
    if (password_verify($password, $user['Password'])) {
        // Password is correct
        echo "Login successful!";
    } else {
        // Incorrect password
        echo "Incorrect password.";
    }
} else {
    // Email not found
    echo "Email not registered.";
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ABC |DB - Home</title>
    <style>
        body {
            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            height: 100vh;
            margin: 0;
            background-color: #5f6c5a;
        }
        footer { 
            bottom: 0; 
            padding: 3px 0; 
            background-color: #5f6c5a;
            color: white;
            text-align: center;
            position: fixed;
            left: 0;
            width: 100%;
            z-index: 1000;
        }
    </style>
</head>

<body>
    

    <footer>
        <p>&copy; 2023 ABC|DB. All rights reserved.</p>
    </footer>
</body>
</html>