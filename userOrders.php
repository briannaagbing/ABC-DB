<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL); // Keep commented out for production
// ini_set('display_errors', 1); // Keep commented out for production
// ***************************************************************

session_start();

// 1. Check User Authentication
if (!isset($_SESSION['user_id'])) {
    header("Location: signIn.php"); // Redirect if not logged in
    exit();
}

// --- Page Specific Configuration ---
$pageTitle = "My Orders - ABC|DB"; // Title for this page (Used by userNav.php)

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; // Your DB username
$password = "";     // Your DB password
$database = "ABC_DB"; // Your DB name
$pdo = null;
$dbError = '';
$userFirstName = 'Guest'; // Default greeting (Will be updated if DB fetch succeeds)

// --- Define statuses ---
$currentStatuses = ['Pending', 'Processing', 'Shipped'];
$historyStatuses = ['Delivered', 'Cancelled'];

// Initialize data arrays
$currentOrders = [];
$historyOrders = [];

$user_id = $_SESSION['user_id']; // Get logged-in user ID

// --- Define Page Categories and Icons for Sidenav (Needed before including nav) ---
// Ensure these are defined correctly for userNav.php
$categories = [
    "Action Camera" => "page1.php",
    "Digital Camera" => "page2.php",
    "Film Camera" => "page3.php",
    "Professional Camera" => "page4.php",
    "Studio and Broadcast" => "page5.php",
    "Accessories" => "page6.php"
];
$category_icons = [
    "Action Camera" => "bi bi-camera-video",
    "Digital Camera" => "bi bi-camera",
    "Film Camera" => "bi bi-film",
    "Professional Camera" => "bi bi-camera-reels",
    "Studio and Broadcast" => "bi bi-camera-video-fill",
    "Accessories" => "bi bi-box",
    "Default" => "bi bi-tag-fill"
];
$currentPage = basename($_SERVER['PHP_SELF']); // Should be userOrders.php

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
    // This assumes userNav.php uses $userFirstName
    try {
        $stmtName = $pdo->prepare("SELECT First_name FROM Users WHERE UserID = :userId LIMIT 1");
        $stmtName->bindParam(':userId', $user_id, PDO::PARAM_INT);
        $stmtName->execute();
        $fetchedName = $stmtName->fetchColumn();
        // Use fetched name, fallback to username, fallback to 'User'
        $userFirstName = $fetchedName ? htmlspecialchars($fetchedName, ENT_QUOTES, 'UTF-8') : htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
    } catch (PDOException $nameError) {
        error_log("Error fetching user first name (Orders Page - UserID: {$user_id}): " . $nameError->getMessage());
        $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8'); // Fallback gracefully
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
    // Clear arrays on error
    $currentOrders = [];
    $historyOrders = [];
    $pdo = null; // Ensure PDO object is null on error
}

// --- Include Navigation ---
// *** CRITICAL: This file should output the start of the HTML, including <head> and opening <body> tag ***
// *** Verify the filename: userNav.php or customerNav.php? ***
require 'userNav.php';
// ****************************************************************************************************

// --- Main Page Content Starts Here ---
// Note: The <!DOCTYPE>, <html>, <head>, and opening <body> tags that were here previously have been removed
// because they are assumed to be generated by the 'userNav.php' include file.
// Ensure that 'userNav.php' includes necessary CSS/JS links (like Bootstrap, DataTables CSS).
?>

<div class="main"> <?php /* Assuming .main container is started in userNav.php or similar */ ?>
    <div style="text-align: center;"><h2>My Orders</h2></div>

    <div class="container-fluid mt-4"> <?php /* Using container-fluid for potentially wider tables */ ?>
        <div id="messageArea">
            <?php if (!empty($dbError)): ?>
                <div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php // Add flash message display logic here if needed (e.g., for cancellations) ?>
        </div>

        <?php if (!$pdo && !empty($dbError)): // Show DB error if connection failed ?>
            <div class='alert alert-warning text-center' role='alert'>Cannot load order history due to a database connection issue. Please try again later.</div>
        <?php else: // Proceed to show tables (even if empty) if connection was okay ?>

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
                                    <?php
                                        // Status Class Logic
                                        $statusClass = 'status-unknown';
                                        $statusText = strtolower($order['OrderStatus'] ?? 'unknown');
                                        if ($statusText === 'pending') $statusClass = 'status-pending';
                                        elseif ($statusText === 'processing') $statusClass = 'status-processing';
                                        elseif ($statusText === 'shipped') $statusClass = 'status-shipped';
                                    ?>
                                    <tr>
                                        <td><?= htmlspecialchars($order['OrderID']) ?></td>
                                        <td><?= htmlspecialchars(date("M d, Y H:i", strtotime($order['OrderDate']))) ?></td>
                                        <td class="text-end">₱<?= number_format($order['TotalAmount'], 2) ?></td>
                                        <td><?= htmlspecialchars($order['PaymentMethod'] ?? 'N/A') ?></td>
                                        <td><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($order['OrderStatus']) ?></span></td>
                                        <td class="text-center">
                                            <a href="userOrderDetails.php?order_id=<?= $order['OrderID'] ?>" class="btn btn-outline-info btn-sm" title="View Order Details">
                                                <i class="bi bi-eye-fill"></i> Details
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <?php
                                // *** REMOVED the manual "No current orders" row with colspan ***
                                // DataTables will use the 'language.emptyTable' setting if the loop generates no rows.
                            ?>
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
                                    <?php
                                        // Status Class Logic
                                        $statusClass = 'status-unknown';
                                        $statusText = strtolower($order['OrderStatus'] ?? 'unknown');
                                        if ($statusText === 'delivered') $statusClass = 'status-delivered';
                                        elseif ($statusText === 'cancelled') $statusClass = 'status-cancelled';
                                    ?>
                                    <tr>
                                        <td><?= htmlspecialchars($order['OrderID']) ?></td>
                                        <td><?= htmlspecialchars(date("M d, Y H:i", strtotime($order['OrderDate']))) ?></td>
                                        <td class="text-end">₱<?= number_format($order['TotalAmount'], 2) ?></td>
                                        <td><?= htmlspecialchars($order['PaymentMethod'] ?? 'N/A') ?></td>
                                        <td><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($order['OrderStatus']) ?></span></td>
                                        <td class="text-center">
                                             <a href="userOrderDetails.php?order_id=<?= $order['OrderID'] ?>" class="btn btn-outline-info btn-sm" title="View Order Details">
                                               <i class="bi bi-eye-fill"></i> Details
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                             <?php endif; ?>
                             <?php
                                // *** REMOVED the manual "No past orders" row with colspan ***
                                // DataTables will use the 'language.emptyTable' setting if the loop generates no rows.
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php endif; // End outer if/else for DB connection check ?>

    </div> </div> <?php
// Footer should ideally be included within userNav.php or a separate footer include
// If userNav.php doesn't include the closing body/html tags and footer, add them here.
// Example: require 'userFooter.php';
?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script> <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

<script>
    $(document).ready(function() {
        // Auto-hide alerts
        setTimeout(function() {
            $('#messageArea .alert').fadeOut('slow');
        }, 5000); // Increased duration slightly

        // Common DataTable options
        const dataTableOptions = {
             "pageLength": 10,
             "order": [[ 1, 'desc' ]], // Default sort by Date Placed (column index 1) descending
             "columnDefs": [
                 // Target the last column (index 5) using 0-based indexing
                 { "orderable": false, "targets": 5 }
              ],
             "language": { // Example language options
                "search": "Filter:",
                "lengthMenu": "Show _MENU_ entries",
                "info": "Showing _START_ to _END_ of _TOTAL_ orders",
                "infoEmpty": "Showing 0 orders",
                "infoFiltered": "(filtered from _MAX_ total orders)",
                "paginate": { "first": "First", "last": "Last", "next": "Next", "previous": "Previous" },
                "zeroRecords": "No matching orders found",
                // Custom empty messages defined here will be shown automatically
                "emptyTable": "No orders available in this section." // Generic, DataTables will use this if tbody is empty
            }
        };

        try {
             // Initialize Current Orders Table
             if ($.fn.dataTable && document.getElementById('currentOrdersTable')) {
                 $('#currentOrdersTable').DataTable({
                     ...dataTableOptions, // Use common options
                     language: { // Override emptyTable message specifically
                        ...dataTableOptions.language,
                        emptyTable: "You have no current orders (Pending, Processing, or Shipped)."
                     }
                 });
             }

             // Initialize History Orders Table
             if ($.fn.dataTable && document.getElementById('historyOrdersTable')) {
                  $('#historyOrdersTable').DataTable({
                      ...dataTableOptions, // Use common options
                      language: { // Override emptyTable message specifically
                         ...dataTableOptions.language,
                         emptyTable: "You have no past orders (Delivered or Cancelled)."
                      }
                  });
              }
        } catch(e) {
            console.error("Error initializing DataTables:", e);
             $('#messageArea').prepend("<div class='alert alert-warning alert-dismissible fade show' role='alert'>Could not initialize table sorting/filtering features.<button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>");
        }
    });
</script>

<?php
// Include closing body and html tags IF they are not in userNav.php or a footer include
// If userNav.php includes everything up to </footer>, these might be needed:
// echo "</body></html>";
?>

<?php
// Close connection if it was opened
if ($pdo) {
    $pdo = null;
}
?>