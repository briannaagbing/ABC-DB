<?php
// Ensures no stray output before JSON header
ob_start();
session_start(); // Start session to access user ID

// Set header for JSON response *before* any output
header('Content-Type: application/json');

// --- Configuration ---
// IMPORTANT: Use environment variables or a secure config file for credentials in production
$host = "localhost";
$db = "ABC_DB"; // Your database name
$user = "root"; // Your database username
$pass = "";     // Your database password
// --- End Configuration ---

// --- Check User Login ---
if (!isset($_SESSION['user_id'])) {
    // Use http_response_code for clearer error status if desired
    http_response_code(401); // Unauthorized
    echo json_encode(["success" => false, "error" => "User not logged in."]);
    exit;
}
// Ensure UserID is treated as an integer
$userId = (int)$_SESSION['user_id'];

// --- Check Request Method ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); // Method Not Allowed
    echo json_encode(["success" => false, "error" => "Invalid request method. Only POST is allowed."]);
    exit;
}

// --- Get and Validate Input ---

// Product ID (VARCHAR) - basic validation
$productId = trim($_POST['product_id'] ?? ''); // Trim whitespace
if (empty($productId)) {
     http_response_code(400); // Bad Request
     echo json_encode(["success" => false, "error" => "Product ID is required."]);
     exit;
}
// Optional: Add more validation like checking Product ID format/length
// if (!preg_match('/^[A-Z0-9]{1,10}$/i', $productId)) { // Example: Alphanumeric, 1-10 chars
//     http_response_code(400);
//     echo json_encode(["success" => false, "error" => "Invalid Product ID format."]);
//     exit;
// }


// Quantity (INT)
$quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
// Default quantity to 1 if not provided or invalid positive integer
if ($quantity === false || $quantity === null || $quantity <= 0) {
    $quantity = 1;
}


// --- Database Operation ---
$pdo = null; // Initialize PDO variable
try {
    // Establish PDO connection
    $dsn = "mysql:host=$host;dbname=$db;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false, // Recommended for security and performance
    ];
    $pdo = new PDO($dsn, $user, $pass, $options);

    // --- Check if Product Exists and Get Stock (Optional but Recommended) ---
    $stmtCheck = $pdo->prepare("SELECT StockQuantity FROM ProductTable WHERE Product_ID = :productId AND IsActive = TRUE");
    $stmtCheck->bindParam(':productId', $productId, PDO::PARAM_STR);
    $stmtCheck->execute();
    $productInfo = $stmtCheck->fetch();

    if (!$productInfo) {
         http_response_code(404); // Not Found
         echo json_encode(["success" => false, "error" => "Product not found or is inactive."]);
         exit;
    }

    // --- Prepare the SQL statement using ON DUPLICATE KEY UPDATE ---
    $sql = "INSERT INTO CartTable (UserID, Product_ID, Quantity, Added_Date)
            VALUES (:userId, :productId, :quantity, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                Quantity = Quantity + VALUES(Quantity),
                Added_Date = CURRENT_TIMESTAMP";

    $stmt = $pdo->prepare($sql);

    // Bind parameters
    $stmt->bindParam(':userId', $userId, PDO::PARAM_INT);
    $stmt->bindParam(':productId', $productId, PDO::PARAM_STR);
    $stmt->bindParam(':quantity', $quantity, PDO::PARAM_INT);

    // Execute the statement
    $success = $stmt->execute();

    if ($success) {
         $message = ($stmt->rowCount() == 1) ? "Product added to cart." : "Product quantity updated in cart.";
         echo json_encode(["success" => true, "message" => $message]);
    } else {
         http_response_code(500);
         echo json_encode(["success" => false, "error" => "Could not update the cart."]);
    }

} catch (PDOException $e) {
    // Log the detailed error securely
    error_log("Database Error in addToCart.php for User {$userId}, Product {$productId}: " . $e->getMessage());

    // Send a generic error message to the client
    http_response_code(500);
    if ($e->getCode() == '23000') { // Integrity constraint violation (e.g., foreign key)
        echo json_encode(["success" => false, "error" => "Could not add product. Please ensure the product exists."]);
    } else {
        echo json_encode(["success" => false, "error" => "A database error occurred while updating the cart."]);
    }
} finally {
    // Close connection
    $pdo = null;
}

ob_end_flush(); // Send output buffer
exit; // Ensure script terminates properly
?>