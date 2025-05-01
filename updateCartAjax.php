<?php
session_start();
header('Content-Type: application/json'); // Essential for JS to parse response

// --- Basic Security & Setup ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(["success" => false, "message" => "Invalid request method."]);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["success" => false, "message" => "User not logged in."]);
    exit;
}

$userId = (int)$_SESSION['user_id'];
$productId = trim($_POST['product_id'] ?? '');
$quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);

// --- Input Validation ---
if (empty($productId)) {
    echo json_encode(["success" => false, "message" => "Product ID missing."]);
    exit;
}
if ($quantity === false || $quantity === null || $quantity < 1) {
    // Allow deleting item? If quantity is 0, maybe trigger delete instead?
    // For now, enforce quantity >= 1 as per input min attribute.
    // Or you could handle quantity 0 as a request to remove the item.
     echo json_encode(["success" => false, "message" => "Invalid quantity provided (must be 1 or more)."]);
     exit;
     // If handling 0 as delete: if ($quantity <= 0) { /* delete logic */ }
}

// --- Database Connection ---
$host = "localhost";
$db_user = "root";
$db_pass = "";
$database = "ABC_DB";
$pdo = null;

try {
    $pdo = new PDO("mysql:host=$host;dbname=$database;charset=utf8mb4", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    // *** CRITICAL: Server-Side Stock Check ***
    $stmtStock = $pdo->prepare("SELECT Stock FROM ProductTable WHERE Product_ID = ?");
    $stmtStock->execute([$productId]);
    $product = $stmtStock->fetch(PDO::FETCH_ASSOC);

    if (!$product) {
        echo json_encode(["success" => false, "message" => "Product not found."]);
        exit;
    }

    $availableStock = $product['Stock'] ?? 0;

    if ($quantity > $availableStock) {
        echo json_encode([
            "success" => false,
            "message" => "Update failed: Only {$availableStock} items are available in stock.",
            "newQuantity" => $availableStock // Optionally suggest the max available
        ]);
        exit;
    }

    // --- Update CartTable ---
    // Assumes Product_ID is VARCHAR based on previous context
    $stmtUpdate = $pdo->prepare("
        UPDATE CartTable
        SET Quantity = :quantity, Added_Date = CURRENT_TIMESTAMP
        WHERE User_ID = :userId AND Product_ID = :productId
    ");

    $stmtUpdate->bindParam(':quantity', $quantity, PDO::PARAM_INT);
    $stmtUpdate->bindParam(':userId', $userId, PDO::PARAM_INT);
    $stmtUpdate->bindParam(':productId', $productId, PDO::PARAM_STR); // Use PARAM_STR if Product_ID is VARCHAR

    $stmtUpdate->execute();

    // Check if the update was successful (optional, execute() throws exception on failure)
    if ($stmtUpdate->rowCount() > 0) {
        echo json_encode(["success" => true, "message" => "Cart quantity updated successfully!"]);
    } else {
        // This might happen if the quantity sent was the same as already in DB
         echo json_encode(["success" => true, "message" => "Quantity is already set to this value."]);
        // Or could indicate item wasn't in cart for that user, though less likely if called from cart page
        // echo json_encode(["success" => false, "message" => "Item not found in cart or quantity unchanged."]);
    }

} catch (PDOException $e) {
    error_log("Update Cart AJAX Error: " . $e->getMessage()); // Log error
    echo json_encode(["success" => false, "message" => "Database error during cart update."]);
} finally {
    $pdo = null; // Close connection
}

exit;
?>