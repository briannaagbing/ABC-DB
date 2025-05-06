<?php
session_start();
header('Content-Type: application/json'); // Always send JSON response

// --- Basic Configuration & DB Connection ---
$host = "localhost"; // Or your actual host
$db_user = "root";   // Your DB user
$db_pass = "";       // Your DB password
$database = "ABC_DB"; // Your DB name
$pdo = null;

$response = ['success' => false, 'message' => 'An unknown error occurred.'];

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $db_user, $db_pass, $options);

    // --- Authentication & Authorization ---
    if (!isset($_SESSION['user_id'])) {
        throw new Exception("User not authenticated. Please log in.");
    }
    if (!isset($_SESSION['user_type_id']) || (int)$_SESSION['user_type_id'] !== 2) {
        throw new Exception("User not authorized for this action.");
    }
    $user_id = $_SESSION['user_id'];

    // --- Action Handling ---
    $action = $_POST['action'] ?? null;

    if ($action === 'update_item') {
        $product_id = $_POST['product_id'] ?? null;
        $quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : null;

        if (!$product_id || $quantity === null || $quantity < 0) { // Quantity can be 0 to remove, but usually 1 is min
            throw new Exception("Invalid product ID or quantity for update.");
        }
         if ($quantity === 0) { // If quantity is 0, treat as delete
              $stmt = $pdo->prepare("DELETE FROM CartTable WHERE UserID = :user_id AND Product_ID = :product_id");
              $stmt->execute([':user_id' => $user_id, ':product_id' => $product_id]);
              $response = ['success' => true, 'message' => 'Item removed from cart (quantity set to 0).'];
         } else {
             // Check stock before updating
             $stmtStock = $pdo->prepare("SELECT StockQuantity FROM ProductTable WHERE Product_ID = :product_id AND IsActive = TRUE");
             $stmtStock->execute([':product_id' => $product_id]);
             $product = $stmtStock->fetch();

             if (!$product) {
                 throw new Exception("Product not found or is inactive.");
             }
             if ($quantity > $product['StockQuantity']) {
                 throw new Exception("Requested quantity (" . $quantity . ") exceeds available stock (" . $product['StockQuantity'] . "). Max quantity set.");
                 // Optionally, you could set quantity to max stock here instead of throwing error,
                 // and return a specific message. For now, strict error.
             }

             // UPSERT logic: Update if exists, Insert if not (though items should exist if updating from cart page)
             // More commonly for cart from product page:
             // For cart update, usually just UPDATE or DELETE if quantity is 0.
             // An item should already be in the cart to be updated from the cart page.
             $stmt = $pdo->prepare("
                 UPDATE CartTable SET Quantity = :quantity
                 WHERE UserID = :user_id AND Product_ID = :product_id
             ");
             $stmt->execute([
                 ':quantity'   => $quantity,
                 ':user_id'    => $user_id,
                 ':product_id' => $product_id
             ]);

             if ($stmt->rowCount() > 0) {
                 $response = ['success' => true, 'message' => 'Cart quantity updated successfully.'];
             } else {
                 // Could mean item wasn't in cart, or quantity was same.
                 // Check if item exists to give more specific message.
                 $checkStmt = $pdo->prepare("SELECT Quantity FROM CartTable WHERE UserID = :user_id AND Product_ID = :product_id");
                 $checkStmt->execute([':user_id' => $user_id, ':product_id' => $product_id]);
                 if ($checkStmt->fetch()) {
                      $response = ['success' => true, 'message' => 'Quantity is the same, no update needed or item not found to update.'];
                 } else {
                      throw new Exception('Item not found in cart to update.');
                 }
             }
         }

    } elseif ($action === 'delete_item') {
        // JavaScript sends 'product_id' based on my correction in the JS section
        $product_id_to_delete = $_POST['product_id'] ?? null;

        if (!$product_id_to_delete) {
            throw new Exception("Invalid product ID for deletion.");
        }

        $stmt = $pdo->prepare("DELETE FROM CartTable WHERE UserID = :user_id AND Product_ID = :product_id");
        $stmt->execute([
            ':user_id'    => $user_id,
            ':product_id' => $product_id_to_delete
        ]);

        if ($stmt->rowCount() > 0) {
            $response = ['success' => true, 'message' => 'Item removed from cart successfully.'];
        } else {
            throw new Exception('Item not found in cart or already removed.');
        }

    } else {
        throw new Exception("Invalid action specified.");
    }

} catch (PDOException $e) {
    error_log("Database Error in updateCartAjax.php: " . $e->getMessage());
    $response['message'] = "A database error occurred: " . $e->getMessage(); // More detailed for debugging
} catch (Exception $e) {
    error_log("Error in updateCartAjax.php: " . $e->getMessage());
    $response['message'] = $e->getMessage();
} finally {
    if ($pdo) { $pdo = null; }
    echo json_encode($response);
    exit();
}
?>