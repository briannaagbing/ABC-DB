<?php
session_start();
header('Content-Type: application/json'); // Set header for JSON response

// --- Database Configuration ---
// IMPORTANT: Use secure practices for credentials in production
$host = "localhost";
$db = "ABC_DB"; // Make sure this is your correct database name
$user = "root";
$pass = ""; // Use a strong password
// --- End Configuration ---

// --- Check User Login ---
if (!isset($_SESSION['user_id'])) {
    // Send error response and exit if user is not logged in
    echo json_encode(["success" => false, "message" => "You must be logged in to add items to the cart."]);
    exit;
}
// Ensure User_ID is treated as an integer
$userId = (int)$_SESSION['user_id'];

// --- Check Request Method ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    // Only allow POST requests
    echo json_encode(["success" => false, "message" => "Invalid request method."]);
    exit;
}

// --- Get and Validate Input ---

// Product ID (VARCHAR) - basic validation (non-empty, maybe length)
$productId = trim($_POST['product_id'] ?? ''); // Trim whitespace
if (empty($productId)) { // Check if empty after trimming
     echo json_encode(["success" => false, "message" => "Product ID is required."]);
     exit;
}
// Optional: Add length check if useful (e.g., if it must be exactly 8 chars)
// if (strlen($productId) > 8) {
//     echo json_encode(["success" => false, "message" => "Product ID is too long."]);
//     exit;
// }

// Quantity (INT)
$quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
// Default quantity to 1 if not provided or invalid positive integer
if ($quantity === false || $quantity === null || $quantity <= 0) {
    $quantity = 1;
}


// --- Database Operation ---
try {
    // Establish PDO connection
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // Prepare the SQL statement using ON DUPLICATE KEY UPDATE
    // This leverages the UNIQUE KEY (User_ID, Product_ID) in your CartTable
    // We also update Added_Date on duplicate update.
    $sql = "INSERT INTO CartTable (User_ID, Product_ID, Quantity) -- Cart_ID is auto, Added_Date has default
            VALUES (:userId, :productId, :quantity)
            ON DUPLICATE KEY UPDATE
                Quantity = Quantity + VALUES(Quantity), -- Add the new quantity to existing
                Added_Date = CURRENT_TIMESTAMP";       

    $stmt = $pdo->prepare($sql);

    // Bind parameters - IMPORTANT: Use PARAM_STR for Product_ID as it's VARCHAR
    $stmt->bindParam(':userId', $userId, PDO::PARAM_INT);
    $stmt->bindParam(':productId', $productId, PDO::PARAM_STR); // Correct type for VARCHAR
    $stmt->bindParam(':quantity', $quantity, PDO::PARAM_INT);

    // Execute the statement
    $stmt->execute();

    //rowCount() returns 1 for INSERT, 2 for UPDATE in this scenario with MySQL/MariaDB due to how ON DUPLICATE works.
    // A value of 0 might mean nothing happened (e.g., trying to add 0 quantity to an existing item - though we default to 1).
    if ($stmt->rowCount() > 0) {
         echo json_encode(["success" => true, "message" => "Product quantity updated in cart!"]);
    } else {
         // This state is less common with the logic defaulting quantity to >= 1
         echo json_encode(["success" => false, "message" => "No changes were made to the cart."]);
    }


} catch (PDOException $e) {
    // Log the detailed error securely in a real application
    // Check your PHP error log file based on your server configuration
    error_log("Database Error in addToCart.php for User {$userId}, Product {$productId}: " . $e->getMessage());

    // Send a generic error message to the client
    // Avoid echoing $e->getMessage() directly in production for security
    echo json_encode(["success" => false, "message" => "A database error occurred while updating the cart."]);
}

exit; // Ensure script terminates properly
?>