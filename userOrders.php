<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();

// 1. Check User Authentication
if (!isset($_SESSION['user_id'])) {
    header("Location: signIn.php"); // Redirect if not logged in
    exit();
}

// --- Page Specific Configuration ---
$pageTitle = "My Orders - ABC|DB"; // Title for this page

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; // Your DB username
$password = "";     // Your DB password
$database = "ABC_DB"; // Your DB name
$pdo = null;
$dbError = '';
$userFirstName = 'Guest'; // Default greeting

// --- Define statuses ---
$currentStatuses = ['Pending', 'Processing', 'Shipped'];
$historyStatuses = ['Delivered', 'Cancelled'];

// Initialize data arrays
$currentOrders = [];
$historyOrders = [];

$user_id = $_SESSION['user_id']; // Get logged-in user ID

// --- Define Page Categories and Icons for Sidenav (Needed before including nav) ---
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']); // userOrders.php

// --- Connect to Database & Fetch Orders ---
try {
    // Establish PDO Connection
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $username, $password, $options);

    // --- Fetch User's First Name for Greeting (Needed for Nav) ---
    $userIdForGreeting = $_SESSION['user_id'];
    try {
        $stmtName = $pdo->prepare("SELECT First_name FROM Users WHERE UserID = :userId LIMIT 1");
        $stmtName->bindParam(':userId', $userIdForGreeting, PDO::PARAM_INT);
        $stmtName->execute();
        $fetchedName = $stmtName->fetchColumn();
        $userFirstName = $fetchedName ? htmlspecialchars($fetchedName, ENT_QUOTES, 'UTF-8') : htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
    } catch (PDOException $nameError) {
        error_log("Error fetching user first name (Orders Page - UserID: {$userIdForGreeting}): " . $nameError->getMessage());
        $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'Guest', ENT_QUOTES, 'UTF-8'); // Fallback
    }

    // --- Fetch Current Orders ---
    $inPlaceholdersCurrent = implode(',', array_fill(0, count($currentStatuses), '?'));
    $sqlCurrent = "
        SELECT OrderID, OrderDate, TotalAmount, OrderStatus, PaymentMethod
        FROM Orders
        WHERE UserID = ? AND OrderStatus IN ($inPlaceholdersCurrent)
        ORDER BY OrderDate DESC";
    $stmtCurrent = $pdo->prepare($sqlCurrent);
    $paramsCurrent = array_merge([$user_id], $currentStatuses);
    $stmtCurrent->execute($paramsCurrent);
    $currentOrders = $stmtCurrent->fetchAll();

    // --- Fetch Order History ---
    $inPlaceholdersHistory = implode(',', array_fill(0, count($historyStatuses), '?'));
    $sqlHistory = "
        SELECT OrderID, OrderDate, TotalAmount, OrderStatus, PaymentMethod
        FROM Orders
        WHERE UserID = ? AND OrderStatus IN ($inPlaceholdersHistory)
        ORDER BY OrderDate DESC";
    $stmtHistory = $pdo->prepare($sqlHistory);
    $paramsHistory = array_merge([$user_id], $historyStatuses);
    $stmtHistory->execute($paramsHistory);
    $historyOrders = $stmtHistory->fetchAll();

} catch (PDOException $e) {
    $dbError = "Database Connection or Query Failed: " . $e->getMessage();
    error_log("User Orders Page DB Error (User ID: $user_id): " . $e->getMessage());
    if (preg_match('/Unknown column.*?UserID/i', $e->getMessage())) {
         $dbError .= "<br><b>Note:</b> Possible schema mismatch. Ensure the 'Orders' table uses 'UserID'.";
    }
    $currentOrders = [];
    $historyOrders = [];
    $pdo = null;
}

// --- Include Navigation ---
// This now outputs: <!DOCTYPE>, <head>, <body>, <header>, <sidenav>
require 'userNav.php';
// NOTE: userNav.php was specified in the previous prompt, assuming it's actually customerNav.php

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Orders - ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet"> <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="css/userOrders.css">
</head>
<body>
<div class="main">
    <div style="text-align: center;"><h2>My Orders</h2></div>

    <div class="container-fluid mt-4">
        <div id="messageArea">
            <?php if (!empty($dbError)): ?>
                <div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php // Add flash message display if needed ?>
        </div>

        <?php if (!$pdo && empty($dbError)): ?>
            <div class='alert alert-warning text-center' role='alert'>Cannot load order history due to a database connection issue.</div>
        <?php else: ?>

            <h3 class="table-section-header"><i class="bi bi-truck"></i> Current Orders</h3>
            <div class="table-container mb-5 shadow-sm bg-white rounded p-3">
                <div class="table-responsive">
                    <table id="currentOrdersTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                        <thead class="table-dark">
                            <tr>
                                <th>Order ID</th>
                                <th>Date Placed</th>
                                <th class="text-end">Total Amount</th>
                                <th>Payment Method</th>
                                <th>Status</th>
                                <th class="no-sort text-center">Action</th> </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($currentOrders)): ?>
                                <?php foreach ($currentOrders as $order): ?>
                                    <?php /* Status Class Logic */ $statusClass = 'status-unknown'; $statusText = strtolower($order['OrderStatus'] ?? 'unknown'); if ($statusText === 'pending') $statusClass = 'status-pending'; elseif ($statusText === 'processing') $statusClass = 'status-processing'; elseif ($statusText === 'shipped') $statusClass = 'status-shipped'; ?>
                                    <tr>
                                        <td><?= htmlspecialchars($order['OrderID']) ?></td>
                                        <td><?= htmlspecialchars(date("M d, Y H:i", strtotime($order['OrderDate']))) ?></td>
                                        <td class="text-end">₱<?= number_format($order['TotalAmount'], 2) ?></td>
                                        <td><?= htmlspecialchars($order['PaymentMethod'] ?? 'N/A') ?></td>
                                        <td><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($order['OrderStatus']) ?></span></td>
                                        <td class="text-center"> <a href="userOrderDetails.php?order_id=<?= $order['OrderID'] ?>" class="btn btn-outline-info btn-sm" title="View Order Details">
                                                <i class="bi bi-eye-fill"></i> Details
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php elseif (empty($dbError)): ?>
                                 <tr>
                                     <td colspan="6" class="text-center text-muted p-3" style="font-style: italic;">You have no current orders (Pending, Processing, or Shipped).</td>
                                 </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <h3 class="table-section-header"><i class="bi bi-check-circle-fill"></i> Order History</h3>
             <div class="table-container shadow-sm bg-white rounded p-3">
                <div class="table-responsive">
                     <table id="historyOrdersTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                        <thead class="table-dark">
                            <tr>
                                <th>Order ID</th>
                                <th>Date Placed</th>
                                <th class="text-end">Total Amount</th>
                                <th>Payment Method</th>
                                <th>Final Status</th>
                                <th class="no-sort text-center">Action</th> </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($historyOrders)): ?>
                                <?php foreach ($historyOrders as $order): ?>
                                    <?php /* Status Class Logic */ $statusClass = 'status-unknown'; $statusText = strtolower($order['OrderStatus'] ?? 'unknown'); if ($statusText === 'delivered') $statusClass = 'status-delivered'; elseif ($statusText === 'cancelled') $statusClass = 'status-cancelled'; ?>
                                    <tr>
                                        <td><?= htmlspecialchars($order['OrderID']) ?></td>
                                        <td><?= htmlspecialchars(date("M d, Y H:i", strtotime($order['OrderDate']))) ?></td>
                                        <td class="text-end">₱<?= number_format($order['TotalAmount'], 2) ?></td>
                                        <td><?= htmlspecialchars($order['PaymentMethod'] ?? 'N/A') ?></td>
                                        <td><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($order['OrderStatus']) ?></span></td>
                                        <td class="text-center"> <a href="userOrderDetails.php?order_id=<?= $order['OrderID'] ?>" class="btn btn-outline-info btn-sm" title="View Order Details">
                                               <i class="bi bi-eye-fill"></i> Details
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                 <tr>
                                      <td colspan="6" class="text-center text-muted p-3" style="font-style: italic;">You have no past orders (Delivered or Cancelled).</td>
                                 </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php endif; // End outer if($pdo) check ?>

    </div> </div> <?php
// Footer is now included via customerNav.php, no need for <footer> here
?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

<script>
    $(document).ready(function() {
        // Auto-hide flash messages if implemented via session
        setTimeout(function() {
            $('#messageArea .alert').fadeOut('slow');
        }, 4000);

        // Common DataTable options - check target index for 'no-sort'
        const dataTableOptions = {
             "pageLength": 10,
             "order": [[ 1, 'desc' ]], // Default sort by Date Placed (index 1) descending
             "columnDefs": [
                 // Target the last column (index 5, since it's 0-based)
                 { "orderable": false, "targets": 5 }
              ],
             "language": { /* ... language options ... */
                "search": "Filter:", "lengthMenu": "Show _MENU_ entries", "info": "Showing _START_ to _END_ of _TOTAL_ entries", "infoEmpty": "Showing 0 to 0 of 0 entries", "infoFiltered": "(filtered from _MAX_ total entries)", "paginate": { "first": "First", "last": "Last", "next": "Next", "previous": "Previous" }, "zeroRecords": "No matching records found", "emptyTable": "No data available in table"
            }
        };

        // Initialize Current Orders Table
        try {
            $('#currentOrdersTable').DataTable(dataTableOptions);
        } catch(e) { console.error("Error initializing DataTable for currentOrdersTable:", e); }

        // Initialize History Orders Table
        try {
            $('#historyOrdersTable').DataTable(dataTableOptions);
        } catch(e) { console.error("Error initializing DataTable for historyOrdersTable:", e); }

    });
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }
?>