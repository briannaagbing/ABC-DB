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

// --- BEGIN USER TYPE ACCESS CONTROL ---
$requiredUserTypeId = 2; // Only UserTypeID 2 can access this "My Orders" page
$adminUserTypeId = 1;    // Assuming admin UserTypeID is 1

// 2. Check if user_type_id is set in session (it should be if logged in correctly)
if (!isset($_SESSION['user_type_id'])) {
    error_log("CRITICAL: UserTypeID not set in session for UserID: " . $_SESSION['user_id'] . " on userOrders.php. Forcing logout.");
    session_unset(); // Clear all session variables
    session_destroy(); // Destroy the session
    header("Location: signIn.php?error=SessionInvalidMyOrders");
    exit();
}

// 3. Check if the logged-in user has the correct UserTypeID
if ((int)$_SESSION['user_type_id'] !== $requiredUserTypeId) {
    // User is logged in, but does not have the required UserTypeID for this page.
    if ((int)$_SESSION['user_type_id'] === $adminUserTypeId) {
        header("Location: adminHome.php?error=AccessDeniedToUserOrdersPage");
        exit();
    } else {
        error_log("Unauthorized access attempt to userOrders.php by UserID: " . $_SESSION['user_id'] . " with UserTypeID: " . $_SESSION['user_type_id']);
        header("Location: signIn.php?error=AccessDeniedRoleMyOrders");
        exit();
    }
}
// --- END USER TYPE ACCESS CONTROL ---

// --- Page Specific Configuration ---
$pageTitle = "My Orders - ABC|DB";

// --- Configuration & DB Connection ---
$host = "localhost";
$db_username = "root";
$db_password = "";
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$userFirstName = 'User';

// --- Define statuses ---
$currentStatuses = ['Pending', 'Processing', 'Shipped'];
$historyStatuses = ['Delivered', 'Cancelled']; // 'Cancelled' is already here

// Initialize data arrays
$currentOrders = [];
$historyOrders = [];
$cancelMessage = ''; // For cancellation feedback
$cancelMessageType = ''; // For cancellation feedback type

$user_id = (int)$_SESSION['user_id'];

// --- Define Page Categories and Icons for Sidenav ---
$categories = [
    "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php",
    "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php"
];
$category_icons = [
    "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film",
    "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill",
    "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill"
];
$currentPage = basename($_SERVER['PHP_SELF']);

// --- Connect to Database & Process Actions & Fetch Orders ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $db_username, $db_password, $options);

    // --- BEGIN ORDER CANCELLATION LOGIC ---
    if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == 'cancel_order') {
        if (isset($_POST['order_id_to_cancel']) && !empty($_POST['order_id_to_cancel'])) {
            $orderIdToCancel = (int)$_POST['order_id_to_cancel'];

            $stmtCheck = $pdo->prepare("SELECT OrderStatus FROM Orders WHERE OrderID = :orderId AND UserID = :userId");
            $stmtCheck->bindParam(':orderId', $orderIdToCancel, PDO::PARAM_INT);
            $stmtCheck->bindParam(':userId', $user_id, PDO::PARAM_INT);
            $stmtCheck->execute();
            $orderToCancel = $stmtCheck->fetch();

            if ($orderToCancel) {
                if (strtolower($orderToCancel['OrderStatus']) === 'pending') {
                    $stmtUpdate = $pdo->prepare("UPDATE Orders SET OrderStatus = 'Cancelled' WHERE OrderID = :orderId AND UserID = :userId AND OrderStatus = 'Pending'");
                    $stmtUpdate->bindParam(':orderId', $orderIdToCancel, PDO::PARAM_INT);
                    $stmtUpdate->bindParam(':userId', $user_id, PDO::PARAM_INT);
                    
                    if ($stmtUpdate->execute()) {
                        if ($stmtUpdate->rowCount() > 0) {
                            $cancelMessage = "Order #{$orderIdToCancel} has been successfully cancelled.";
                            $cancelMessageType = 'success';
                        } else {
                            $cancelMessage = "Could not cancel Order #{$orderIdToCancel}. The order might have already been processed or cancelled, or an issue occurred. Please refresh the page.";
                            $cancelMessageType = 'warning';
                        }
                    } else {
                        $cancelMessage = "Failed to update Order #{$orderIdToCancel}. Please try again.";
                        $cancelMessageType = 'danger';
                        error_log("Order Cancellation Update Failed (User ID: $user_id, Order ID: $orderIdToCancel): Statement execution failed.");
                    }
                } else {
                    $cancelMessage = "Order #{$orderIdToCancel} cannot be cancelled as it is no longer in 'Pending' status. Current status: " . htmlspecialchars($orderToCancel['OrderStatus']) . ".";
                    $cancelMessageType = 'warning';
                }
            } else {
                $cancelMessage = "Order #{$orderIdToCancel} not found or you do not have permission to modify it.";
                $cancelMessageType = 'danger';
            }
        } else {
            $cancelMessage = "Invalid Order ID provided for cancellation.";
            $cancelMessageType = 'danger';
        }
    }
    // --- END ORDER CANCELLATION LOGIC ---

    try {
        $stmtName = $pdo->prepare("SELECT First_name FROM Users WHERE UserID = :userId LIMIT 1");
        $stmtName->bindParam(':userId', $user_id, PDO::PARAM_INT);
        $stmtName->execute();
        $fetchedName = $stmtName->fetchColumn();
        $userFirstName = $fetchedName ? htmlspecialchars($fetchedName, ENT_QUOTES, 'UTF-8') : htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
    } catch (PDOException $nameError) {
        error_log("Error fetching user first name (Orders Page - UserID: {$user_id}): " . $nameError->getMessage());
        $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
    }

    if (!empty($currentStatuses)) {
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
    }

    if (!empty($historyStatuses)) {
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
    }

} catch (PDOException $e) {
    if (empty($cancelMessage)) { 
        $dbError = "Database Operation Failed: " . $e->getMessage();
    }
    error_log("User Orders Page DB Error (User ID: $user_id): " . $e->getMessage());
    $currentOrders = [];
    $historyOrders = [];
    if ($pdo) $pdo = null; 
}

require 'userNav.php';
?>


<div class="main">
    <div style="text-align: center;"><h2>My Orders</h2></div>

    <div class="container-fluid mt-4">
        <div id="messageArea">
            <?php if (!empty($cancelMessage)): ?>
                <div class="alert alert-<?= htmlspecialchars($cancelMessageType, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show" role="alert">
                    <?= nl2br(htmlspecialchars($cancelMessage, ENT_QUOTES, 'UTF-8')) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($dbError) && !$pdo): ?>
                <div class='alert alert-danger fw-bold' role='alert'>
                    <i class="bi bi-exclamation-octagon-fill"></i> Database Connection Error: <?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?><br>
                    Your orders cannot be loaded at this time. Please try again later.
                </div>
            <?php elseif (!empty($dbError) && empty($cancelMessage)): ?>
                 <div class='alert alert-warning' role='alert'><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
        </div>

        <?php if (!$pdo && !empty($dbError) && empty($cancelMessage)): ?>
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
                                <th class="no-sort text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($currentOrders)): ?>
                                <?php foreach ($currentOrders as $order): ?>
                                    <?php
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
                                            <a href="userOrderDetails.php?order_id=<?= htmlspecialchars($order['OrderID']) ?>" class="btn btn-outline-info btn-sm mb-1 mb-md-0" title="View Order Details">
                                                <i class="bi bi-eye-fill"></i> Details
                                            </a>
                                            <?php if (strtolower($order['OrderStatus']) === 'pending'): ?>
                                                <form method="POST" action="<?= htmlspecialchars($_SERVER["PHP_SELF"]); ?>" style="display: inline-block;" onsubmit="return confirm('Are you sure you want to cancel this order (ID: <?= htmlspecialchars($order['OrderID']) ?>)?');"> 
                                                    <input type="hidden" name="action" value="cancel_order">
                                                    <input type="hidden" name="order_id_to_cancel" value="<?= htmlspecialchars($order['OrderID']) ?>">
                                                    <button type="submit" class="btn btn-outline-danger btn-cancel-xs" title="Cancel Order">
                                                        <i class="bi bi-x-circle-fill"></i> Cancel
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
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
                                <th class="no-sort text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($historyOrders)): ?>
                                <?php foreach ($historyOrders as $order): ?>
                                    <?php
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
                                             <a href="userOrderDetails.php?order_id=<?= htmlspecialchars($order['OrderID']) ?>" class="btn btn-outline-info btn-sm" title="View Order Details">
                                               <i class="bi bi-eye-fill"></i> Details
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                             <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

<script>
    $(document).ready(function() {
        setTimeout(function() {
            $('#messageArea .alert').fadeOut('slow', function() { $(this).remove(); });
        }, 5000); 

        const dataTableOptions = {
             "pageLength": 10,
             "order": [[ 1, 'desc' ]], 
             "columnDefs": [
                 { "orderable": false, "targets": 5 } 
              ],
             "language": {
                "search": "Filter:",
                "lengthMenu": "Show _MENU_ entries",
                "info": "Showing _START_ to _END_ of _TOTAL_ orders",
                "infoEmpty": "Showing 0 orders",
                "infoFiltered": "(filtered from _MAX_ total orders)",
                "paginate": { "first": "First", "last": "Last", "next": "Next", "previous": "Previous" },
                "zeroRecords": "No matching orders found",
                "emptyTable": "No orders available in this section." 
            }
        };

        try {
             if ($.fn.dataTable && document.getElementById('currentOrdersTable')) {
                 $('#currentOrdersTable').DataTable({
                     ...dataTableOptions,
                     language: { 
                        ...dataTableOptions.language,
                        emptyTable: "You have no current orders (Pending, Processing, or Shipped)."
                     }
                 });
             }

             if ($.fn.dataTable && document.getElementById('historyOrdersTable')) {
                  $('#historyOrdersTable').DataTable({
                      ...dataTableOptions,
                      language: { 
                         ...dataTableOptions.language,
                         emptyTable: "You have no past orders (Delivered or Cancelled)."
                      }
                  });
              }
        } catch(e) {
            console.error("Error initializing DataTables:", e);
            if ($('#messageArea').length) { 
                 $('#messageArea').prepend("<div class='alert alert-warning alert-dismissible fade show' role='alert'>Could not initialize advanced table features (sorting/filtering). Basic table view is available.<button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>");
            }
        }
    });
</script>

</body>
</html>
<?php
if ($pdo) {
    $pdo = null;
}
?>