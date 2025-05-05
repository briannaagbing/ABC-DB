<?php

echo '<pre>'; // Use <pre> tags for better formatting if running in a browser

// --- Configuration ---
// Ensure UserTypeID 1 corresponds to 'Admin' in your UserTypes table
$adminUserTypeId = 1;

// --- Admin Data ---
// Define plain text passwords HERE ONLY for hashing. DO NOT store these elsewhere.
$adminData = [
    [
        'username' => 'brianna',
        'email' => 'briannapaula.agbing@letran.edu.ph',
        'password' => 'briannaAdmin', // Temporary plain text for hashing
        'first_name' => 'Brianna',
        'last_name' => 'Agbing',
        'contact_number' => null,
        'is_active' => true
    ],
    [
        'username' => 'jewelynn',
        'email' => 'jewelynn.baldesancho@letran.edu.ph',
        'password' => 'jewelynnAdmin', // Temporary plain text for hashing
        'first_name' => 'Jewelynn',
        'last_name' => 'Baldesancho',
        'contact_number' => '09614608514', // Ensure this is unique if needed
        'is_active' => true
    ],
    [
        'username' => 'adrienne',
        'email' => 'adriennerei.cabristante@letran.edu.ph',
        'password' => 'adrienneAdmin',    // Temporary plain text for hashing
        'first_name' => 'Adrienne',
        'last_name' => 'Cabristante',
        'contact_number' => null, // Ensure this is unique if needed
        'is_active' => true
    ]
    // Add more admin definitions here if needed
];

// --- SQL Generation ---
$sqlBase = "INSERT INTO Users (UserTypeID, Username, Email, Password_hash, First_name, Last_name, Contact_number, IsActive) VALUES \n";
$valueStrings = []; // Array to hold each VALUES(...) part

// Using a generic database connection variable name for escaping context
// In a real app, you'd use your actual DB connection (e.g., $mysqli, $pdo)
// For this script output, we'll use addslashes as a basic precaution.
function escapeSqlString($value) {
    // Basic escaping for generating SQL string output.
    // USE PREPARED STATEMENTS in real applications connected to a DB!
    return $value === null ? 'NULL' : "'" . addslashes($value) . "'";
}

foreach ($adminData as $admin) {
    // ** Generate the secure password hash **
    // PASSWORD_DEFAULT uses bcrypt currently and is recommended. It includes the salt.
    $hashedPassword = password_hash($admin['password'], PASSWORD_DEFAULT);

    // Prepare values for SQL, handling NULLs and booleans
    $usernameSql = escapeSqlString($admin['username']);
    $emailSql = escapeSqlString($admin['email']);
    $passwordHashSql = escapeSqlString($hashedPassword); // Hash itself is safe, just need SQL quotes
    $firstNameSql = escapeSqlString($admin['first_name']);
    $lastNameSql = escapeSqlString($admin['last_name']);
    $contactNumberSql = escapeSqlString($admin['contact_number']);
    $isActiveSql = $admin['is_active'] ? 'TRUE' : 'FALSE'; // SQL boolean literals

    // Construct the VALUES part for this admin
    $valueStrings[] = "({$adminUserTypeId}, {$usernameSql}, {$emailSql}, {$passwordHashSql}, {$firstNameSql}, {$lastNameSql}, {$contactNumberSql}, {$isActiveSql})";
}

// Combine into the final SQL statement
$finalSql = $sqlBase . implode(",\n", $valueStrings) . ";";

// --- Output ---
echo "--- Generated SQL for Admin Users ---" . PHP_EOL;
echo "-- Run this SQL in your database client (e.g., phpMyAdmin, MySQL Workbench)" . PHP_EOL;
echo "-- IMPORTANT: The plain text passwords defined in the PHP script are NOT stored." . PHP_EOL;
echo "-- Only the generated secure hashes below are inserted into the database." . PHP_EOL . PHP_EOL;
echo $finalSql . PHP_EOL;

echo '</pre>'; // Close <pre> tag

?>