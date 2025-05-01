<?php
// Database connection details (replace with yours)
$host = "localhost";
$db = "ABC_DB";
$user = "root";
$pass = "";

// Admin data to insert
$admins = [
    ['username' => 'brianna', 'email' => 'briannapaula.agbing@letran.edu.ph', 'password' => 'admin1'],
    ['username' => 'jewelynn', 'email' => 'jewelynn.baldesancho@letran.edu.ph', 'password' => 'admin2'],
    ['username' => 'adrienne', 'email' => 'adriennerei.cabristante@letran.edu.ph', 'password' => 'admin3']
];

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // SQL to insert data
    $sql = "INSERT INTO AdminTable (Admin_username, Admin_email, Admin_password_hash) VALUES (:username, :email, :hash)";
    $stmt = $pdo->prepare($sql);

    echo "Hashing and inserting admin data...<br>";

    foreach ($admins as $admin) {
        // Hash the password securely
        $hashedPassword = password_hash($admin['password'], PASSWORD_DEFAULT);

        if ($hashedPassword === false) {
            echo "Error hashing password for " . htmlspecialchars($admin['username']) . "<br>";
            continue; // Skip this user if hashing fails
        }

        try {
            // Execute the insert statement
            $stmt->execute([
                ':username' => $admin['username'],
                ':email' => $admin['email'],
                ':hash' => $hashedPassword
            ]);
            echo "Successfully inserted admin: " . htmlspecialchars($admin['username']) . "<br>";
        } catch (PDOException $e) {
            // Catch potential duplicate entry errors
            echo "Error inserting admin " . htmlspecialchars($admin['username']) . ": " . $e->getMessage() . "<br>";
        }
    }

    echo "Admin data processing complete.<br>";

} catch (PDOException $e) {
    die("Database connection or preparation failed: " . $e->getMessage());
}

?>