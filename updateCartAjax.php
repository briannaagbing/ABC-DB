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
$action = $_POST['action'] ?? null; // <-- GET THE ACTION

// --- Database Connection ---
$host = "localhost";
$db_user = "root";
$db_pass = "";
$database = "ABC_DB";
$pdo = null;
$response = ['success' => false, 'message' => 'Invalid action specified.']; // Default response

try {
    $pdo = new PDO("mysql:host=$host;dbname=$database;charset=utf8mb4", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    // --- Handle Actions ---
    if ($action === 'update_item') {
        // --- UPDATE QUANTITY LOGIC ---
        $productId = trim($_POST['product_id'] ?? ''); // Use product_id for update
        $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);

        if (empty($productId)) {
            $response['message'] = "Product ID missing for update.";
        } elseif ($quantity === false || $quantity === null || $quantity < 1) {
             $response['message'] = "Invalid quantity provided (must be 1 or more).";
        } else {
            // Server-Side Stock Check
            $stmtStock = $pdo->prepare("SELECT Stock FROM ProductTable WHERE Product_ID = ?");
            $stmtStock->execute([$productId]);
            $product = $stmtStock->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                $response['message'] = "Product not found.";
            } else {
                $availableStock = $product['Stock'] ?? 0;
                if ($quantity > $availableStock) {
                    $response = [
                        "success" => false,
                        "message" => "Update failed: Only {$availableStock} items are available in stock.",
                        "newQuantity" => $availableStock // Suggest max available
                    ];
                } else {
                    // Update CartTable
                    $stmtUpdate = $pdo->prepare("
                        UPDATE CartTable
                        SET Quantity = :quantity, Added_Date = CURRENT_TIMESTAMP
                        WHERE User_ID = :userId AND Product_ID = :productId
                    ");
                    $stmtUpdate->bindParam(':quantity', $quantity, PDO::PARAM_INT);
                    $stmtUpdate->bindParam(':userId', $userId, PDO::PARAM_INT);
                    // Assuming Product_ID in CartTable is VARCHAR like in ProductTable
                    $stmtUpdate->bindParam(':productId', $productId, PDO::PARAM_STR);
                    $stmtUpdate->execute();

                    if ($stmtUpdate->rowCount() > 0) {
                        $response = ["success" => true, "message" => "Cart quantity updated successfully!"];
                    } else {
                        // Check if quantity was already the same
                         $stmtCheck = $pdo->prepare("SELECT Quantity FROM CartTable WHERE User_ID = ? AND Product_ID = ?");
                         $stmtCheck->execute([$userId, $productId]);
                         $currentQty = $stmtCheck->fetchColumn();
                         // Check if fetchColumn returned false (item not found) or if quantity matches
                         if ($currentQty !== false && $currentQty == $quantity) {
                             $response = ["success" => true, "message" => "Quantity is already set to this value."];
                         } else {
                              $response['message'] = "Item not found in cart for update or update failed.";
                              error_log("Update cart rowCount 0, User: $userId, Product: $productId, Qty attempted: $quantity, Qty in DB: " . ($currentQty === false ? 'Not Found' : $currentQty));
                         }
                    }
                }
            }
        }

    } elseif ($action === 'delete_item') {
        // --- DELETE ITEM LOGIC ---
        $productIdToDelete = trim($_POST['delete_id'] ?? ''); // <-- Use 'delete_id' as sent by JS

        if (empty($productIdToDelete)) {
             $response['message'] = "Product ID missing for deletion."; // If somehow delete_id is empty
        } else {
             $stmtDelete = $pdo->prepare("DELETE FROM CartTable WHERE User_ID = :userId AND Product_ID = :productId");
             $stmtDelete->bindParam(':userId', $userId, PDO::PARAM_INT);
             // Assuming Product_ID in CartTable is VARCHAR like in ProductTable
             $stmtDelete->bindParam(':productId', $productIdToDelete, PDO::PARAM_STR);
             $stmtDelete->execute();

             if ($stmtDelete->rowCount() > 0) {
                 $response = ["success" => true, "message" => "Item removed successfully."];
             } else {
                 // Item might have been removed by another action already
                 $response['message'] = "Item not found in cart or already removed.";
                 error_log("Delete cart rowCount 0, User: $userId, Product attempting to delete: $productIdToDelete");
             }
        }
    }
    // No need for 'else' here, $response['message'] defaults to 'Invalid action'

} catch (PDOException $e) {
    error_log("Update/Delete Cart AJAX Error: UserID {$userId}, Action: {$action}, Error: " . $e->getMessage()); // Log error with context
    $response['message'] = "Database error during cart operation."; // More generic DB error for user
} finally {
    $pdo = null; // Close connection
}

// --- Output Response ---
echo json_encode($response);
exit; // Ensure no further output