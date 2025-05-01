<?php
session_start();

// 1. Check Admin Authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: signIn.php");
    exit();
}

// --- Helper Function for JSON responses ---
function send_json_response($success, $message, $httpCode = 200, $data = []) {
    http_response_code($httpCode);
    if (!headers_sent()) {
         header('Content-Type: application/json');
    }
    $response = ['success' => (bool)$success, 'message' => $message];
    if (!empty($data)) {
        $response = array_merge($response, $data);
    }
    echo json_encode($response);
    exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root";
$password = "";
$database = "ABC_DB";
$pdo = null;
$dbError = '';

// --- Define statuses ---
$currentStatuses = ['Pending', 'Processing'];
$deliveredStatus = 'Delivered'; // Status for the second table
$orderStatuses = ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled']; // All statuses for dropdowns

// Initialize data arrays
$groupedOrders = []; // For Pending/Processing grouped by user
$deliveredOrders = []; // For the Delivered table

// --- Connect to Database ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
}

// ==============================================
// --- PROCESS AJAX **USER** STATUS UPDATE ---
// ==============================================
if ($pdo && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_user_orders_status') {
    // --- AJAX Status Update Logic (Targets Pending/Processing for bulk update) ---
    if (!isset($_SESSION['admin_id'])) { send_json_response(false, 'Authentication required.', 401); }
    $userId = filter_input(INPUT_POST, 'User_ID', FILTER_VALIDATE_INT);
    $newStatus = $_POST['new_status'] ?? null;
    if (!$userId) { send_json_response(false, 'Invalid User ID.', 400); }
    if (empty($newStatus) || !in_array($newStatus, $orderStatuses)) { send_json_response(false, 'Invalid Order Status selected.', 400); }
    try {
        $inPlaceholders = implode(',', array_fill(0, count($currentStatuses), '?'));
        $params = array_merge([$newStatus, $userId], $currentStatuses);
        $sql = "UPDATE OrderTable SET order_status = ? WHERE User_ID = ? AND order_status IN ($inPlaceholders)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $updatedCount = $stmt->rowCount();
        if ($updatedCount > 0) { send_json_response(true, "$updatedCount order(s) for User #$userId updated to '$newStatus'. Page will reload.", 200, ['updated_count' => $updatedCount]); }
        else { send_json_response(false, "No 'Pending' or 'Processing' orders found to update for User #$userId.", 404); }
    } catch (PDOException $e) {
        error_log("AJAX Bulk Status Update Error (User ID $userId): " . $e->getMessage());
        send_json_response(false, 'Database error updating statuses.', 500);
    }
}

// ==============================================
// --- REGULAR PAGE LOAD LOGIC ---
// ==============================================

if ($pdo) { // Proceed only if DB connected
    try {
        // --- Fetch and Group Current/Pending Orders by User ---
        $inPlaceholdersCurrent = implode(',', array_fill(0, count($currentStatuses), '?'));
        $paramsCurrent = $currentStatuses;
        $sqlCurrent = "
            SELECT o.Order_ID, o.Quantity, o.Date AS order_date, o.order_status, o.User_ID,
                   u.Username, u.First_name, u.Last_name, p.Product_name,
                   a.Street_Address, a.Barangay, a.City, a.Province, a.Zip_code,
                   pay.Payment_Method
            FROM OrderTable o
            JOIN UserTable u ON o.User_ID = u.User_ID
            JOIN ProductTable p ON o.Product_ID = p.Product_ID
            LEFT JOIN AddressTable a ON u.User_ID = a.User_ID
            LEFT JOIN PaymentTable pay ON o.Order_ID = pay.Order_ID
            WHERE o.order_status IN ($inPlaceholdersCurrent)
            ORDER BY u.Last_name, u.First_name, o.User_ID, o.Date DESC
        ";
        $stmtCurrent = $pdo->prepare($sqlCurrent);
        $stmtCurrent->execute($paramsCurrent);
        $allFilteredOrders = $stmtCurrent->fetchAll();

        // Group current/pending orders
        foreach ($allFilteredOrders as $order) {
            $userId = $order['User_ID'];
            if (!isset($groupedOrders[$userId])) {
                $addressParts = array_filter([$order['Street_Address'], $order['Barangay'], $order['City'], $order['Province'], $order['Zip_code']]);
                $groupedOrders[$userId] = [
                    'UserInfo' => [ 'UserID' => $userId, 'Username' => $order['Username'], 'FullName' => $order['First_name'] . ' ' . $order['Last_name'],
                                    'FullAddress' => !empty($addressParts) ? implode(", ", $addressParts) : 'N/A',
                                    'PaymentMethod' => $order['Payment_Method'] ?? 'N/A' ],
                    'Orders' => []
                ];
            }
            $groupedOrders[$userId]['Orders'][] = [
                'OrderID' => $order['Order_ID'], 'ProductName' => $order['Product_name'], 'Quantity' => $order['Quantity'],
                'OrderDate' => $order['order_date'], 'Status' => $order['order_status']
            ];
        }

        // --- Fetch Delivered Orders (for separate table) ---
        $sqlDelivered = "
            SELECT o.Order_ID, o.Quantity, o.Date AS order_date, o.order_status, o.User_ID,
                   CONCAT(u.First_name, ' ', u.Last_name) AS Customer_Name, p.Product_name
            FROM OrderTable o
            JOIN UserTable u ON o.User_ID = u.User_ID
            JOIN ProductTable p ON o.Product_ID = p.Product_ID
            WHERE o.order_status = :status -- Filter for Delivered
            ORDER BY o.Date DESC
        ";
        $stmtDelivered = $pdo->prepare($sqlDelivered);
        $stmtDelivered->execute([':status' => $deliveredStatus]);
        $deliveredOrders = $stmtDelivered->fetchAll();


    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching order data: " . $e->getMessage();
        error_log("Admin Orders DB Error: " . $e->getMessage());
        $groupedOrders = [];
        $deliveredOrders = [];
    }
}

// Prepare admin username for header
$admin_username = htmlspecialchars($_SESSION['admin_username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');
// Fetch flash messages
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Orders - Admin ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet"> <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
        /* --- Base Admin Layout Styles --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        body { display: flex; flex-direction: column; min-height: 100vh; }
        header { background-color: #2e2e2e; color: white; padding: 15px 20px; position: sticky; top: 0; width: 100%; z-index: 1000; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; }
        .header-left { font-weight: bold; font-size: 1.2em; }
        .header-right { display: flex; align-items: center; gap: 15px; }
        .sidenav { position: fixed; top: 0; left: 0; height: 100%; width: 180px; background-color: #2e2e2e; padding-top: 20px; overflow-y: auto; overflow-x: hidden; z-index: 1999; border-right: 1px solid #444; }
        .sidenav .logo-container { padding: 10px 15px 20px 15px; text-align: center; }
        .sidenav .logo { max-width: 80%; height: auto; }
        .sidenav a { padding: 12px 15px; text-decoration: none; font-size: 16px; color: white; display: block; transition: background-color 0.2s ease, transform 0.2s ease; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sidenav a i { margin-right: 8px; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.14); transform: translateX(5px); }
        .sidenav a.active { background-color: rgba(255, 255, 255, 0.2); font-weight: bold; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; width: 100%; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; }
        .main { margin-left: 180px; padding: 30px 20px 60px 20px; box-sizing: border-box; flex: 1; margin-top: 60px; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; }
        .main h3 { margin-top: 2rem; margin-bottom: 1rem; text-align: center; color: #444; }
        /* --- Specific Styles --- */
        .user-order-card .card-header { background-color: #e9ecef; font-size: 1.1em; font-weight: bold; }
        .user-details dt { font-weight: bold; color: #555; width: 130px; float: left; clear: left; padding-right: 10px; }
        .user-details dd { margin-left: 140px; display: block; margin-bottom: 0.5rem; }
        .nested-orders-table th, .nested-orders-table td { vertical-align: middle; font-size: 0.9em; }
        .nested-orders-table thead th { background-color: #adb5bd; color: #fff; font-size: 0.9em; }
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; }
        .alert { margin-bottom: 20px; }
        .user-status-update-control { display: flex; align-items: center; gap: 10px; margin-top: 1rem; margin-bottom: 0.5rem; flex-wrap: wrap;}
        .user-status-update-control label { font-weight: bold; margin-bottom: 0; }
        .user-status-update-control .form-select-sm { min-width: 150px; max-width: 200px; }
        .status-spinner { vertical-align: middle; }
        /* Status text styling */
        .status-pending { color: #ffc107; font-weight: bold; }
        .status-processing { color: #0dcaf0; font-weight: bold; }
        .status-shipped { color: #0d6efd; font-weight: bold; }
        .status-delivered { color: #198754; font-weight: bold; }
        .status-cancelled { color: #dc3545; font-weight: bold; }
        .status-unknown { color: #6c757d; font-style: italic; }
        /* DataTables styling adjustment */
        .dataTables_wrapper .dataTables_filter input { margin-left: 0.5em; border-radius: 4px; padding: 0.3rem 0.5rem; border: 1px solid #ccc; }
        .table-container { background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-top: 2rem; }
        .table thead th { background-color: #343a40; color: #fff; } /* Standard dark header for main tables */

        /* --- Responsive Styles --- */
         @media (max-width: 768px) { /* Styles from previous version */ }
         @media (max-width: 480px) { /* Styles from previous version */ }
    </style>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin</div>
    <div class="header-right"><span>Logged in as: <?php echo $admin_username; ?></span></div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <?php
    $admin_links = [
        "Dashboard" => "adminHome.php", "Users" => "adminUser.php", "Products" => "adminProduct.php",
        "Orders" => "adminOrders.php", "Reports" => "adminReports.php", "Logout" => "adminLogout.php"
    ];
    $currentPage = basename($_SERVER['PHP_SELF']);
    foreach ($admin_links as $name => $link) {
        $isActive = ($link === $currentPage) ? 'active' : ''; $icon = '';
        if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
        if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> ';
        if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
        if ($name === 'Orders') $icon = '<i class="bi bi-clipboard-check-fill"></i> ';
        if ($name === 'Reports') $icon = '<i class="bi bi-file-earmark-bar-graph-fill"></i> ';
        if ($name === 'Logout') $icon = '<i class="bi bi-box-arrow-right"></i> ';
        echo "<a href='$link' class='$isActive' title='$name'>$icon$name</a>";
    }
    ?>
</div>

<div class="main">
    <div style="text-align: center;"><h2>Manage Orders</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <?php if (!$pdo && empty($dbError)): ?>
        <div class='alert alert-danger' role='alert'>Database connection could not be established. Cannot load orders.</div>
    <?php else: ?>

        <h3><i class="bi bi-clock-history"></i> Current / Pending Orders</h3>
        <?php if (empty($groupedOrders) && empty($dbError)): ?>
            <div class="alert alert-info text-center">No current pending or processing orders found.</div>
        <?php elseif (!empty($groupedOrders)): ?>
            <?php foreach ($groupedOrders as $userId => $userData): ?>
                <div class="card mb-4 user-order-card" id="user-card-<?= $userId ?>">
                    <div class="card-header">
                         <i class="bi bi-person-circle"></i> <strong class="me-3"><?= htmlspecialchars($userData['UserInfo']['FullName']) ?></strong> (@<?= htmlspecialchars($userData['UserInfo']['Username']) ?> - ID: <?= htmlspecialchars($userId) ?>)
                    </div>
                    <div class="card-body">
                         <dl class="row user-details mb-2">
                            <dt class="col-sm-3 col-lg-2"><i class="bi bi-geo-alt-fill"></i> Address:</dt>
                            <dd class="col-sm-9 col-lg-10"><?= nl2br(htmlspecialchars($userData['UserInfo']['FullAddress'])) ?: '<span class="text-muted">Not Available</span>' ?></dd>
                            <dt class="col-sm-3 col-lg-2"><i class="bi bi-credit-card-fill"></i> Payment:</dt>
                            <dd class="col-sm-9 col-lg-10"><?= htmlspecialchars($userData['UserInfo']['PaymentMethod']) ?: '<span class="text-muted">Not Available</span>' ?></dd>
                         </dl>
                         <div class="user-status-update-control border-top pt-3">
                             <label for="user_status_<?= $userId ?>" class="form-label">Update status for all listed orders:</label>
                             <select class="form-select form-select-sm user-status-select" id="user_status_<?= $userId ?>" data-user-id="<?= htmlspecialchars($userId) ?>" data-order-count="<?= count($userData['Orders']) ?>" onchange="updateUserOrdersStatus(this)">
                                 <option selected disabled value="">-- Change All To --</option>
                                 <?php foreach ($orderStatuses as $status): ?>
                                     <option value="<?= htmlspecialchars($status) ?>"><?= htmlspecialchars($status) ?></option>
                                 <?php endforeach; ?>
                             </select>
                              <span class="spinner-border spinner-border-sm ms-2 status-spinner" role="status" aria-hidden="true" style="display: none;"></span>
                        </div>
                        <h6 class="mt-3"><i class="bi bi-list-check"></i> Orders (<?= count($userData['Orders']) ?>)</h6>
                        <div class="table-responsive">
                            <table class="table table-sm table-striped table-bordered nested-orders-table" style="width:100%;">
                                <thead class="table-secondary">
                                    <tr><th>Order #</th><th>Product</th><th>Qty</th><th>Date</th><th>Status</th><th>Actions</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($userData['Orders'] as $order):
                                        $statusClass = 'status-unknown'; $statusText = strtolower($order['Status'] ?? 'unknown');
                                        if ($statusText === 'pending') $statusClass = 'status-pending'; elseif ($statusText === 'processing') $statusClass = 'status-processing';
                                    ?>
                                    <tr id="order-row-<?= $order['OrderID'] ?>">
                                        <td><?= htmlspecialchars($order['OrderID']) ?></td>
                                        <td><?= htmlspecialchars($order['ProductName']) ?></td>
                                        <td class="text-center"><?= htmlspecialchars($order['Quantity']) ?></td>
                                        <td><?= htmlspecialchars(date("Y-m-d H:i", strtotime($order['OrderDate']))) ?></td>
                                        <td><span class="<?= $statusClass ?>"><?= htmlspecialchars($order['Status']) ?></span></td>
                                        <td>
                                             <a href="orderDetails.php?order_id=<?= $order['OrderID'] ?>" class="btn btn-outline-info btn-sm" title="View Details"><i class="bi bi-eye-fill"></i></a>
                                             <a href="?delete_id=<?= $order['OrderID'] ?>" class="btn btn-outline-danger btn-sm" onclick="return confirm('Delete Order #<?= $order['OrderID'] ?>?')" title="Delete"><i class="bi bi-trash-fill"></i></a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div> <?php endforeach; ?>
        <?php endif; ?>


        <hr class="my-5"> 


         <h3><i class="bi bi-check-circle-fill"></i> Completed / Delivered Orders</h3>
         <div class="table-container">
            <div class="table-responsive">
                <table id="deliveredOrdersTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                    <thead class="table-dark">
                        <tr>
                            <th>Order ID</th>
                            <th>Customer Name</th>
                            <th>Product Name</th>
                            <th>Quantity</th>
                            <th>Order Date</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($deliveredOrders)): ?>
                            <?php foreach ($deliveredOrders as $order): ?>
                                <tr>
                                    <td><?= htmlspecialchars($order['Order_ID']) ?></td>
                                    <td><?= htmlspecialchars($order['Customer_Name']) ?> (ID: <?= htmlspecialchars($order['User_ID']) ?>)</td>
                                    <td><?= htmlspecialchars($order['Product_name']) ?></td>
                                    <td class="text-center"><?= htmlspecialchars($order['Quantity']) ?></td>
                                    <td><?= htmlspecialchars(date("Y-m-d H:i", strtotime($order['order_date']))) ?></td>
                                    <td><span class="status-delivered"><?= htmlspecialchars($order['order_status']) ?></span></td>
                                    <td>
                                        <a href="orderDetails.php?order_id=<?= htmlspecialchars($order['Order_ID']) ?>" class="btn btn-outline-info btn-sm" title="View Order Details">
                                           <i class="bi bi-eye-fill"></i> View
                                        </a>
                                         <a href="?delete_id=<?= htmlspecialchars($order['Order_ID']) ?>"
                                            class="btn btn-outline-danger btn-sm"
                                            onclick="return confirm('Delete Delivered Order #<?= htmlspecialchars($order['Order_ID']) ?>? This cannot be undone.')"
                                            title="Delete Order">
                                            <i class="bi bi-trash-fill"></i> Delete
                                         </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php elseif (empty($dbError)): ?>
                            <tr><td colspan="7" class="text-center text-muted">No delivered orders found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; // End outer if($pdo) check ?>

</div> <footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

<script>
    function updateUserOrdersStatus(selectElement) {
        // --- Bulk User Status Update JS (Same as previous version) ---
        const select = $(selectElement);
        const userId = select.data('user-id');
        const orderCount = select.data('order-count');
        const newStatus = select.val();
        const spinner = select.siblings('.status-spinner');
        if (!newStatus) return;
        const confirmation = confirm(`Are you sure you want to update all ${orderCount} listed order(s) for User ID ${userId} to status "${newStatus}"?`);
        if (!confirmation) { select.val(""); return; }
        select.prop('disabled', true); spinner.show();
        $('#messageArea .status-update-alert').remove();
        const formData = new FormData();
        formData.append('action', 'update_user_orders_status');
        formData.append('User_ID', userId);
        formData.append('new_status', newStatus);
        fetch('adminOrders.php', { method: 'POST', body: formData })
        .then(response => response.json().then(data => ({ ok: response.ok, status: response.status, data })))
        .then(({ ok, status, data }) => {
             let alertClass = ok && data.success ? 'alert-success' : 'alert-danger';
             let message = data.message || (ok && data.success ? 'Statuses updated.' : 'An unknown error occurred.');
             $('#messageArea').prepend(`<div class='alert ${alertClass} alert-dismissible fade show status-update-alert'>${message}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            if (ok && data.success) {
                $('#messageArea .status-update-alert').append(' Reloading page...');
                 setTimeout(() => { window.location.reload(); }, 1500);
            } else { select.val(""); throw new Error(message); }
        })
        .catch(error => {
            console.error('Bulk Status Update Error:', error);
            select.val("");
            $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show status-update-alert'>Update failed: ${error.message}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
        })
        .finally(() => {
            if (!$('#messageArea .alert-success').length) { select.prop('disabled', false); spinner.hide(); }
            setTimeout(() => { $('#messageArea .status-update-alert').fadeOut('slow', function(){ $(this).remove(); }); }, 6000);
        });
    }

    // Auto-hide initial flash messages & Initialize DataTable for Delivered Orders
    $(document).ready(function() {
        setTimeout(function() {
            $('#messageArea .alert').not('.status-update-alert').fadeOut('slow');
        }, 4000);

        // Initialize DataTable *only* for the delivered orders table
        $('#deliveredOrdersTable').DataTable({
             "pageLength": 10,
             "order": [[ 4, 'desc' ]], // Default sort by Order Date descending (index 4)
             "columnDefs": [
                  { "orderable": false, "targets": 6 } // Actions column (index 6)
             ],
              "language": { "search": "Filter delivered orders:" }
        });
    });
</script>

</body>
</html>
<?php
// Close connection
if ($pdo) { $pdo = null; }
?>