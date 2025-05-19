<?php
// adminReports.php
// Displays sales and product reports, and allows generation of data lists for administrators.

session_start();

// 1. Check Admin Authentication & Authorization
$isAdmin = false;
$adminTypeId = 1; 
if (isset($_SESSION['user_id']) && isset($_SESSION['user_type_id']) && $_SESSION['user_type_id'] == $adminTypeId) {
    $isAdmin = true;
}

if (!$isAdmin) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(403); header('Content-Type: application/json');
        $message = isset($_SESSION['user_id']) ? 'Access denied. Admin privileges required.' : 'Authentication required.';
        echo json_encode(['success' => false, 'message' => $message]); exit;
    } else {
        if (isset($_SESSION['user_id'])) { 
            die("<!DOCTYPE html><html><head><title>Access Denied</title><link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' rel='stylesheet'></head><body class='p-5'><div class='alert alert-danger'><h2>Access Denied</h2><p>You do not have permission to access this administrative page.</p><a href='page1.php' class='btn btn-primary'>Go to Homepage</a></div></body></html>");
        } else { 
            header("Location: signIn.php"); exit();
        }
    }
}

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; 
$password = "";     
$database = "ABC_DB"; 
$pdo = null;
$dbError = '';
$completedStatus = 'Delivered'; 

// Initialize report data arrays
$dailySales = []; $weeklySales = [];
$monthlySalesLabels = []; $monthlySalesData = [];
$yearlySalesLabels = []; $yearlySalesData = [];
$bestSellingLabels = []; $bestSellingData = [];

// Variables for Data List Generation
$reportData = null;
$reportTableHtml = '';
$selectedReportType = $_POST['report_type'] ?? ''; 
$startDateParam = $_POST['start_date'] ?? '';     
$endDateParam = $_POST['end_date'] ?? '';         
$orderStatusFilterParam = $_POST['order_status_filter'] ?? 'all'; 
$reportError = null;


try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    // --- PROCESS DATA LIST GENERATION REQUEST ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'generate_data_list') {
        if (empty($selectedReportType) || empty($startDateParam) || empty($endDateParam)) {
            $reportError = "Please select a report type and provide both start and end dates.";
        } else {
            $startDateObj = DateTime::createFromFormat('Y-m-d', $startDateParam);
            $endDateObj = DateTime::createFromFormat('Y-m-d', $endDateParam);

            if (!$startDateObj || $startDateObj->format('Y-m-d') !== $startDateParam) {
                $reportError = "Invalid start date format. Please use YYYY-MM-DD.";
            } elseif (!$endDateObj || $endDateObj->format('Y-m-d') !== $endDateParam) {
                $reportError = "Invalid end date format. Please use YYYY-MM-DD.";
            } elseif ($startDateObj > $endDateObj) {
                $reportError = "Start date cannot be after end date.";
            } else {
                $startDateQueryParam = $startDateObj->format('Y-m-d 00:00:00');
                $endDateQueryParam = $endDateObj->format('Y-m-d 23:59:59');

                try {
                    $sql = "";
                    $queryParams = [':start_date' => $startDateQueryParam, ':end_date' => $endDateQueryParam];

                    switch ($selectedReportType) {
                        case 'users':
                            $sql = "SELECT u.UserID, ut.TypeName, u.Username, u.Email, u.First_name, u.Last_name, u.Contact_number, u.Date_of_birth, u.IsActive, u.created_at, u.updated_at FROM Users u JOIN UserTypes ut ON u.UserTypeID = ut.UserTypeID WHERE u.created_at BETWEEN :start_date AND :end_date ORDER BY u.UserID ASC";
                            $stmt = $pdo->prepare($sql);
                            $stmt->execute($queryParams);
                            $reportData = $stmt->fetchAll(PDO::FETCH_ASSOC);
                            if ($reportData) {
                                $reportTableHtml = '<table class="table table-bordered table-striped table-sm"><thead><tr>';
                                $headers = ['User ID', 'Type', 'Username', 'Email', 'First Name', 'Last Name', 'Contact', 'DOB', 'Active', 'Created At', 'Updated At'];
                                foreach ($headers as $header) { $reportTableHtml .= '<th>' . htmlspecialchars($header) . '</th>'; }
                                $reportTableHtml .= '</tr></thead><tbody>';
                                foreach ($reportData as $row) {
                                    $reportTableHtml .= '<tr>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['UserID']) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['TypeName']) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['Username']) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['Email']) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['First_name'] ?? 'N/A') . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['Last_name'] ?? 'N/A') . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['Contact_number'] ?? 'N/A') . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['Date_of_birth'] ?? 'N/A') . '</td>';
                                    $reportTableHtml .= '<td>' . ($row['IsActive'] ? 'Yes' : 'No') . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars(date("Y-m-d H:i", strtotime($row['created_at']))) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars(date("Y-m-d H:i", strtotime($row['updated_at']))) . '</td>';
                                    $reportTableHtml .= '</tr>';
                                }
                                $reportTableHtml .= '</tbody></table>';
                            }
                            break;

                        case 'products':
                            $sql = "SELECT pt.Product_ID, pt.Product_name, pt.StockQuantity, ct.Category_name, pt.IsActive, pd.Dimension, pt.created_at
                                    FROM ProductTable pt
                                    JOIN CategoryTable ct ON pt.Category_ID = ct.Category_ID
                                    LEFT JOIN ProductDescriptions pd ON pt.Product_ID = pd.Product_ID
                                    WHERE pt.created_at BETWEEN :start_date AND :end_date
                                    ORDER BY pt.Product_ID ASC";
                            $stmt = $pdo->prepare($sql);
                            $stmt->execute($queryParams);
                            $reportData = $stmt->fetchAll(PDO::FETCH_ASSOC);
                            if ($reportData) {
                                $reportTableHtml = '<table class="table table-bordered table-striped table-sm"><thead><tr>';
                                $headers = ['Product ID', 'Name', 'Stock', 'Category', 'Active', 'Dimension', 'Created At'];
                                foreach ($headers as $header) { $reportTableHtml .= '<th>' . htmlspecialchars($header) . '</th>'; }
                                $reportTableHtml .= '</tr></thead><tbody>';
                                foreach ($reportData as $row) {
                                    $reportTableHtml .= '<tr>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['Product_ID']) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['Product_name']) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['StockQuantity']) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['Category_name']) . '</td>';
                                    $reportTableHtml .= '<td>' . ($row['IsActive'] ? 'Yes' : 'No') . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['Dimension'] ?? 'N/A') . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars(date("Y-m-d H:i", strtotime($row['created_at']))) . '</td>';
                                    $reportTableHtml .= '</tr>';
                                }
                                $reportTableHtml .= '</tbody></table>';
                            }
                            break;

                        case 'orders':
                            $sql = "SELECT o.OrderID, o.OrderDate, o.UserID, u.Username, u.First_name, u.Last_name,
                                           o.ShipName, o.ShipStreetAddress, o.ShipBarangay, o.ShipCity, o.ShipProvince, o.ShipZipCode,
                                           o.TotalAmount, o.OrderStatus,
                                           admin_user.Username AS StatusChangedByAdmin
                                    FROM Orders o
                                    JOIN Users u ON o.UserID = u.UserID
                                    LEFT JOIN (
                                        SELECT aal_sub.RelatedRecordID, aal_sub.UserID AS AdminChangerID
                                        FROM AdminActivityLog aal_sub
                                        INNER JOIN (
                                            SELECT RelatedRecordID, MAX(Timestamp) AS MaxTimestamp
                                            FROM AdminActivityLog
                                            WHERE RecordType = 'Order' AND ActionType = 'Order Status Update'
                                            GROUP BY RelatedRecordID
                                        ) latest_aal_time ON aal_sub.RelatedRecordID = latest_aal_time.RelatedRecordID 
                                                         AND aal_sub.Timestamp = latest_aal_time.MaxTimestamp
                                        WHERE aal_sub.RecordType = 'Order' AND aal_sub.ActionType = 'Order Status Update'
                                    ) last_status_log ON CAST(o.OrderID AS CHAR) = last_status_log.RelatedRecordID
                                    LEFT JOIN Users admin_user ON last_status_log.AdminChangerID = admin_user.UserID
                                    WHERE o.OrderDate BETWEEN :start_date AND :end_date";
                            
                            if ($orderStatusFilterParam === 'Delivered' || $orderStatusFilterParam === 'Cancelled') {
                                $sql .= " AND o.OrderStatus = :status_filter";
                                $queryParams[':status_filter'] = $orderStatusFilterParam;
                            }
                            
                            $sql .= " ORDER BY o.OrderDate DESC";
                            $stmt = $pdo->prepare($sql);
                            $stmt->execute($queryParams);
                            $ordersData = $stmt->fetchAll(PDO::FETCH_ASSOC);
                            $reportData = $ordersData; 

                            if ($ordersData) {
                                $grandTotalOrders = 0;
                                $displayGrandTotal = false;
                                $totalLabel = "Grand Total";

                                if ($orderStatusFilterParam === 'Delivered') {
                                    foreach ($ordersData as $order) {
                                        $grandTotalOrders += (float)$order['TotalAmount'];
                                    }
                                    $displayGrandTotal = true;
                                    $totalLabel = "Grand Total (Delivered Orders)";
                                } elseif ($orderStatusFilterParam === 'all') {
                                    foreach ($ordersData as $order) {
                                        if ($order['OrderStatus'] === 'Delivered') {
                                            $grandTotalOrders += (float)$order['TotalAmount'];
                                        }
                                    }
                                    $displayGrandTotal = true; // Show total even if it's zero, but label it
                                    $totalLabel = "Grand Total (Delivered Orders Only)";
                                }
                                // For 'Cancelled', $displayGrandTotal remains false, so no total row

                                $reportTableHtml = '<table class="table table-bordered table-striped table-sm"><thead><tr>';
                                $headers = ['Order ID', 'Date', 'Customer', 'Shipping To', 'Products (Qty @ Price)', 'Total', 'Status', 'Status Changed By'];
                                foreach ($headers as $header) { $reportTableHtml .= '<th>' . htmlspecialchars($header) . '</th>'; }
                                $reportTableHtml .= '</tr></thead><tbody>';
                                $orderItemsStmt = $pdo->prepare("SELECT oi.Quantity, oi.PricePerItem, pt.Product_name FROM OrderItems oi JOIN ProductTable pt ON oi.ProductID = pt.Product_ID WHERE oi.OrderID = :order_id");
                                foreach ($ordersData as $order) {
                                    $reportTableHtml .= '<tr>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($order['OrderID']) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars(date("Y-m-d H:i", strtotime($order['OrderDate']))) . '</td>';
                                    $reportTableHtml .= '<td>ID: ' . htmlspecialchars($order['UserID']) . '<br>' . htmlspecialchars($order['Username']) . '<br>' . htmlspecialchars(trim($order['First_name'] . ' ' . $order['Last_name'])) . '</td>';
                                    $shippingAddress = htmlspecialchars($order['ShipName']) . "<br>" . htmlspecialchars($order['ShipStreetAddress']) . "<br>" . htmlspecialchars($order['ShipBarangay']) . ", " . htmlspecialchars($order['ShipCity']) . ", " . htmlspecialchars($order['ShipProvince']) . " " . htmlspecialchars($order['ShipZipCode']);
                                    $reportTableHtml .= '<td>' . $shippingAddress . '</td>';
                                    $orderItemsStmt->execute([':order_id' => $order['OrderID']]);
                                    $items = $orderItemsStmt->fetchAll(PDO::FETCH_ASSOC);
                                    $itemsHtml = '<ul style="margin:0; padding-left: 1.2em;">';
                                    if ($items) { foreach ($items as $item) { $itemsHtml .= '<li>' . htmlspecialchars($item['Product_name']) . ' (' . htmlspecialchars($item['Quantity']) . ' @ ₱' . htmlspecialchars(number_format($item['PricePerItem'], 2)) . ')</li>'; } } else { $itemsHtml .= '<li>No items.</li>'; }
                                    $itemsHtml .= '</ul>';
                                    $reportTableHtml .= '<td>' . $itemsHtml . '</td>';
                                    $reportTableHtml .= '<td class="text-end">₱' . htmlspecialchars(number_format($order['TotalAmount'], 2)) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($order['OrderStatus']) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($order['StatusChangedByAdmin'] ?? 'N/A') . '</td>';
                                    $reportTableHtml .= '</tr>';
                                }
                                $reportTableHtml .= '</tbody>';
                                if ($displayGrandTotal) {
                                    $reportTableHtml .= '<tfoot><tr>';
                                    $reportTableHtml .= '<td colspan="5" class="text-end fw-bold">' . htmlspecialchars($totalLabel) . ':</td>';
                                    $reportTableHtml .= '<td class="text-end fw-bold">₱' . htmlspecialchars(number_format($grandTotalOrders, 2)) . '</td>';
                                    $reportTableHtml .= '<td colspan="2"></td>'; 
                                    $reportTableHtml .= '</tr></tfoot>';
                                }
                                $reportTableHtml .= '</table>';
                            }
                            break;
                        
                        case 'purchase_orders':
                            $sql = "SELECT po.*, s.SupplierName, creator_user.Username as PerformedByUsername,
                                           admin_user.Username AS POStatusChangedByAdmin
                                    FROM PurchaseOrders po
                                    JOIN Suppliers s ON po.SupplierID = s.SupplierID
                                    LEFT JOIN Users creator_user ON po.PerformedByUserID = creator_user.UserID
                                    LEFT JOIN (
                                        SELECT aal_sub.RelatedRecordID, aal_sub.UserID AS AdminChangerID
                                        FROM AdminActivityLog aal_sub
                                        INNER JOIN (
                                            SELECT RelatedRecordID, MAX(Timestamp) AS MaxTimestamp
                                            FROM AdminActivityLog
                                            WHERE RecordType = 'PurchaseOrder' AND ActionType = 'PO Status Update'
                                            GROUP BY RelatedRecordID
                                        ) latest_aal_time ON aal_sub.RelatedRecordID = latest_aal_time.RelatedRecordID 
                                                         AND aal_sub.Timestamp = latest_aal_time.MaxTimestamp
                                        WHERE aal_sub.RecordType = 'PurchaseOrder' AND aal_sub.ActionType = 'PO Status Update'
                                    ) last_po_status_log ON CAST(po.PurchaseOrderID AS CHAR) = last_po_status_log.RelatedRecordID
                                    LEFT JOIN Users admin_user ON last_po_status_log.AdminChangerID = admin_user.UserID
                                    WHERE po.OrderDate BETWEEN :start_date AND :end_date";

                            if ($orderStatusFilterParam === 'Received' || $orderStatusFilterParam === 'Cancelled') {
                                $sql .= " AND po.Status = :status_filter";
                                $queryParams[':status_filter'] = $orderStatusFilterParam;
                            }

                            $sql .= " ORDER BY po.OrderDate DESC";
                            $stmt = $pdo->prepare($sql);
                            $stmt->execute($queryParams);
                            $poData = $stmt->fetchAll(PDO::FETCH_ASSOC);
                            $reportData = $poData;
                            if ($poData) {
                                $grandTotalPOs = 0;
                                $displayGrandTotalPO = false;
                                $totalPOLabel = "Grand Total Cost";

                                if ($orderStatusFilterParam === 'Received') {
                                    foreach ($poData as $po) {
                                        $grandTotalPOs += (float)$po['TotalCost'];
                                    }
                                    $displayGrandTotalPO = true;
                                    $totalPOLabel = "Grand Total Cost (Received POs)";
                                } elseif ($orderStatusFilterParam === 'all') {
                                     foreach ($poData as $po) {
                                        if ($po['Status'] === 'Received') {
                                            $grandTotalPOs += (float)$po['TotalCost'];
                                        }
                                    }
                                    $displayGrandTotalPO = true; 
                                    $totalPOLabel = "Grand Total Cost (Received POs Only)";
                                }
                                if ($orderStatusFilterParam === 'Cancelled') $displayGrandTotalPO = false;


                                $reportTableHtml = '<table class="table table-bordered table-striped table-sm"><thead><tr>';
                                $headers = ['PO ID', 'Supplier', 'Order Date', 'Expected Delivery', 'Status', 'Total Cost', 'Placed By', 'Notes', 'Items', 'Status Changed By'];
                                foreach ($headers as $header) { $reportTableHtml .= '<th>' . htmlspecialchars($header) . '</th>'; }
                                $reportTableHtml .= '</tr></thead><tbody>';
                                $poItemsStmt = $pdo->prepare("SELECT poi.QuantityOrdered, poi.CostPerItem, poi.QuantityReceived, pt.Product_name FROM PurchaseOrderItems poi JOIN ProductTable pt ON poi.ProductID = pt.Product_ID WHERE poi.PurchaseOrderID = :po_id");
                                foreach ($poData as $po) {
                                    // Removed total calculation from here, it's done above
                                    $reportTableHtml .= '<tr>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($po['PurchaseOrderID']) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($po['SupplierName']) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars(date("Y-m-d H:i", strtotime($po['OrderDate']))) . '</td>';
                                    $reportTableHtml .= '<td>' . (!empty($po['ExpectedDeliveryDate']) ? htmlspecialchars(date("Y-m-d", strtotime($po['ExpectedDeliveryDate']))) : 'N/A') . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($po['Status']) . '</td>';
                                    $reportTableHtml .= '<td class="text-end">₱' . htmlspecialchars(number_format($po['TotalCost'],2)) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($po['PerformedByUsername'] ?? 'N/A') . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($po['Notes'] ?? '') . '</td>';
                                    $poItemsStmt->execute([':po_id' => $po['PurchaseOrderID']]);
                                    $items = $poItemsStmt->fetchAll(PDO::FETCH_ASSOC);
                                    $itemsHtml = '<ul style="margin:0; padding-left: 1.2em;">';
                                    if ($items) { foreach ($items as $item) { $itemsHtml .= '<li>' . htmlspecialchars($item['Product_name']) . ' (Ordered: ' . htmlspecialchars($item['QuantityOrdered']) . ', Cost: ₱' . htmlspecialchars(number_format($item['CostPerItem'],2)) . ', Received: ' . htmlspecialchars($item['QuantityReceived'] ?? 0) . ')</li>'; } } else { $itemsHtml .= '<li>No items.</li>'; }
                                    $itemsHtml .= '</ul>';
                                    $reportTableHtml .= '<td>' . $itemsHtml . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($po['POStatusChangedByAdmin'] ?? 'N/A') . '</td>';
                                    $reportTableHtml .= '</tr>';
                                }
                                $reportTableHtml .= '</tbody>';
                                if($displayGrandTotalPO){
                                    $reportTableHtml .= '<tfoot><tr>';
                                    $reportTableHtml .= '<td colspan="5" class="text-end fw-bold">' . htmlspecialchars($totalPOLabel) . ':</td>';
                                    $reportTableHtml .= '<td class="text-end fw-bold">₱' . htmlspecialchars(number_format($grandTotalPOs, 2)) . '</td>';
                                    $reportTableHtml .= '<td colspan="4"></td>'; 
                                    $reportTableHtml .= '</tr></tfoot>';
                                }
                                $reportTableHtml .= '</table>';
                            }
                            break;

                        case 'suppliers':
                            $sql = "SELECT * FROM Suppliers WHERE created_at BETWEEN :start_date AND :end_date ORDER BY SupplierID ASC";
                            $stmt = $pdo->prepare($sql);
                            $stmt->execute($queryParams);
                            $reportData = $stmt->fetchAll(PDO::FETCH_ASSOC);
                             if ($reportData) {
                                $reportTableHtml = '<table class="table table-bordered table-striped table-sm"><thead><tr>';
                                $headers = array_keys($reportData[0]);
                                foreach ($headers as $header) { $reportTableHtml .= '<th>' . htmlspecialchars(ucwords(str_replace('_', ' ', $header))) . '</th>'; }
                                $reportTableHtml .= '</tr></thead><tbody>';
                                foreach ($reportData as $row) {
                                    $reportTableHtml .= '<tr>';
                                    foreach ($row as $key => $value) {
                                         if ($key === 'IsActive') $value = $value ? 'Yes' : 'No';
                                        $reportTableHtml .= '<td>' . htmlspecialchars($value ?? 'N/A') . '</td>';
                                    }
                                    $reportTableHtml .= '</tr>';
                                }
                                $reportTableHtml .= '</tbody></table>';
                            }
                            break;

                        case 'messages':
                            $sql = "SELECT cm.MessageID, cm.SubmittedAt, cm.SenderName, cm.SenderEmail, cm.Subject, cm.Status, u.Username AS LoggedInUsername
                                    FROM ContactMessages cm
                                    LEFT JOIN Users u ON cm.UserID = u.UserID
                                    WHERE cm.SubmittedAt BETWEEN :start_date AND :end_date
                                    ORDER BY cm.SubmittedAt DESC";
                            $stmt = $pdo->prepare($sql);
                            $stmt->execute($queryParams);
                            $reportData = $stmt->fetchAll(PDO::FETCH_ASSOC);
                            if ($reportData) {
                                $reportTableHtml = '<table class="table table-bordered table-striped table-sm"><thead><tr>';
                                $headers = ['Msg ID', 'Submitted', 'Sender Name', 'Sender Email', 'Subject', 'Status', 'Logged-in User'];
                                foreach ($headers as $header) { $reportTableHtml .= '<th>' . htmlspecialchars($header) . '</th>'; }
                                $reportTableHtml .= '</tr></thead><tbody>';
                                foreach ($reportData as $row) {
                                    $reportTableHtml .= '<tr>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['MessageID']) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars(date("Y-m-d H:i", strtotime($row['SubmittedAt']))) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['SenderName']) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['SenderEmail']) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['Subject']) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['Status']) . '</td>';
                                    $reportTableHtml .= '<td>' . htmlspecialchars($row['LoggedInUsername'] ?? 'Guest') . '</td>';
                                    $reportTableHtml .= '</tr>';
                                }
                                $reportTableHtml .= '</tbody></table>';
                            }
                            break;
                        default:
                            $reportError = "Invalid report type selected.";
                            break;
                    }
                } catch (PDOException $e) {
                    error_log("Report Generation Query Error ({$selectedReportType}): " . $e->getMessage());
                    $reportError = "Error generating report data: " . $e->getMessage();
                    $reportData = null; 
                }
            }
        }
    }

    if ($pdo) { 
        $monthlySalesQuery = "SELECT DATE_FORMAT(o.OrderDate, '%Y-%m') AS period, SUM(o.TotalAmount) AS total_sales FROM Orders o WHERE o.OrderStatus = :status AND o.OrderDate >= DATE_SUB(CURDATE(), INTERVAL 24 MONTH) GROUP BY period ORDER BY period ASC";
        $monthlySalesStmt = $pdo->prepare($monthlySalesQuery);
        $monthlySalesStmt->execute([':status' => $completedStatus]);
        $monthlySalesRaw = $monthlySalesStmt->fetchAll();
        foreach ($monthlySalesRaw as $sale) { $monthlySalesLabels[] = $sale['period']; $monthlySalesData[] = $sale['total_sales']; }

        $yearlySalesQuery = "SELECT YEAR(o.OrderDate) AS period, SUM(o.TotalAmount) AS total_sales FROM Orders o WHERE o.OrderStatus = :status GROUP BY period ORDER BY period ASC";
        $yearlySalesStmt = $pdo->prepare($yearlySalesQuery);
        $yearlySalesStmt->execute([':status' => $completedStatus]);
        $yearlySalesRaw = $yearlySalesStmt->fetchAll();
        foreach ($yearlySalesRaw as $sale) { $yearlySalesLabels[] = $sale['period']; $yearlySalesData[] = $sale['total_sales']; }

        $bestSellingItemsQuery = "SELECT pt.Product_name, SUM(oi.Quantity) AS total_sold FROM OrderItems oi JOIN Orders o ON oi.OrderID = o.OrderID JOIN ProductTable pt ON oi.ProductID = pt.Product_ID WHERE o.OrderStatus = :status GROUP BY pt.Product_ID, pt.Product_name ORDER BY total_sold DESC LIMIT 10";
        $bestSellingItemsStmt = $pdo->prepare($bestSellingItemsQuery);
        $bestSellingItemsStmt->execute([':status' => $completedStatus]);
        $bestSellingItemsRaw = $bestSellingItemsStmt->fetchAll();
        foreach ($bestSellingItemsRaw as $item) { $bestSellingLabels[] = $item['Product_name']; $bestSellingData[] = $item['total_sold']; }

        $dailySalesQuery = "SELECT DATE(o.OrderDate) AS period, SUM(o.TotalAmount) AS total_sales FROM Orders o WHERE o.OrderStatus = :status AND o.OrderDate >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) GROUP BY DATE(o.OrderDate) ORDER BY DATE(o.OrderDate) DESC";
        $dailySalesStmt = $pdo->prepare($dailySalesQuery);
        $dailySalesStmt->execute([':status' => $completedStatus]);
        $dailySales = $dailySalesStmt->fetchAll();

        $weeklySalesQuery = "SELECT YEARWEEK(o.OrderDate, 1) AS period, SUM(o.TotalAmount) AS total_sales FROM Orders o WHERE o.OrderStatus = :status AND o.OrderDate >= DATE_SUB(CURDATE(), INTERVAL 26 WEEK) GROUP BY YEARWEEK(o.OrderDate, 1) ORDER BY YEARWEEK(o.OrderDate, 1) DESC";
        $weeklySalesStmt = $pdo->prepare($weeklySalesQuery);
        $weeklySalesStmt->execute([':status' => $completedStatus]);
        $weeklySales = $weeklySalesStmt->fetchAll();
    }

} catch (PDOException $e) {
    $dbError = "Database Connection or Main Query failed: " . $e->getMessage(); 
    error_log("Admin Reports DB Error (Main Load or Initial Connection): " . $e->getMessage());
    $dailySales = []; $weeklySales = []; $monthlySalesLabels = []; $monthlySalesData = []; $yearlySalesLabels = []; $yearlySalesData = []; $bestSellingLabels = []; $bestSellingData = [];
    if ($pdo && $pdo->inTransaction()) { $pdo->rollBack(); } 
    if ($pdo) $pdo = null;
}

$currentPage = basename($_SERVER['PHP_SELF']);
$admin_username = htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);
$pageTitle = "Admin Reports - ABC|DB"; 
require 'adminNav.php';
?>
    <style>
        body { background-color: #f8f9fa; color: #333; }
        .main { padding: 20px 30px; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        .card { border: 1px solid #dee2e6; box-shadow: 0 1px 3px rgba(0,0,0,0.04); margin-bottom: 1.5rem; }
        .card-header { font-weight: bold; background-color: #e9ecef; border-bottom: 1px solid #dee2e6;}
        .card-header i { margin-right: 8px; }
        .chart-container { position: relative; height: 280px; width: 100%; margin-bottom: 1rem; }
        .table th, .table td { vertical-align: middle; font-size: 0.9em; }
        .table thead th { background-color: #343a40; color: #fff; white-space: nowrap;}
        .table-sm th, .table-sm td { padding: 0.4rem; }
        .table-hover tbody tr:hover { background-color: #f1f1f1; }
        .alert { margin-bottom: 20px; }
        .sticky-top { top: 60px; }
        #printableDataListArea { max-height: none; overflow-y: visible; } 
        .table-responsive-smallsales { max-height: 250px; overflow-y: auto;}
        .fst-italic { font-style: italic !important; }
        @media (max-width: 992px) { .main { padding: 20px; } .chart-container { height: 300px; } }
        @media (max-width: 768px) { .main h2 { font-size: 1.6em; } .row > * { margin-bottom: 1.5rem; } .chart-container { height: 280px; } .table th, .table td { white-space: normal; } }
        @media (max-width: 480px) { .main h2 { font-size: 1.4em; } .table th, .table td { font-size: 0.85em; } .chart-container { height: 250px; } }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>

<div class="main">
    <div style="text-align: center;"><h2>Sales & Product Reports</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError) && !$pdo): ?>
            <div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?>. Charts and data lists may not load.</div>
        <?php elseif (!empty($dbError)): ?>
             <div class='alert alert-warning' role='alert'><?= htmlspecialchars($dbError) ?></div>
        <?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <?php if ($pdo !== null): ?>
        <div class="row">
            <div class="col-lg-6 mb-4"> <div class="card h-100"> <div class="card-header"><i class="bi bi-calendar-month"></i> Monthly Sales Trend</div> <div class="card-body d-flex justify-content-center align-items-center"> <div class="chart-container"> <canvas id="monthlySalesChart"></canvas> </div> </div> </div> </div>
            <div class="col-lg-6 mb-4"> <div class="card h-100"> <div class="card-header"><i class="bi bi-calendar-event"></i> Yearly Sales Comparison</div> <div class="card-body d-flex justify-content-center align-items-center"> <div class="chart-container"> <canvas id="yearlySalesChart"></canvas> </div> </div> </div> </div>
            <div class="col-lg-6 mb-4"> <div class="card h-100"> <div class="card-header"><i class="bi bi-trophy-fill"></i> Top 10 Best Selling Items</div> <div class="card-body d-flex justify-content-center align-items-center"> <div class="chart-container" style="height: 320px;"> <canvas id="bestSellingChart"></canvas> </div> </div> </div> </div>
            <div class="col-lg-6 mb-4">
                <div class="card h-100">
                    <div class="card-header"><i class="bi bi-table"></i> Recent Sales Data (Status: <?= htmlspecialchars($completedStatus) ?>)</div> <div class="card-body">
                        <h6 class="text-muted">Daily Sales (Last 30 Days)</h6>
                        <div class="table-responsive table-responsive-smallsales mb-3">
                            <table class="table table-striped table-bordered table-hover table-sm">
                                <thead class="table-dark"> <tr><th>Date</th><th class="text-end">Total Sales</th></tr> </thead>
                                <tbody>
                                    <?php if (!empty($dailySales)): foreach ($dailySales as $sale): ?>
                                        <tr><td><?= htmlspecialchars($sale['period']); ?></td><td class="text-end">₱<?= htmlspecialchars(number_format((float)($sale['total_sales'] ?? 0), 2)); ?></td></tr>
                                    <?php endforeach; else: ?>
                                        <tr><td colspan="2" class="text-center text-muted fst-italic">No '<?= htmlspecialchars($completedStatus) ?>' sales for last 30 days.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <h6 class="text-muted mt-3">Weekly Sales (Last 26 Weeks)</h6>
                        <div class="table-responsive table-responsive-smallsales"> 
                            <table class="table table-striped table-bordered table-hover table-sm">
                                <thead class="table-dark"> <tr><th>Week (Year-Week#)</th><th class="text-end">Total Sales</th></tr> </thead>
                                <tbody>
                                    <?php if (!empty($weeklySales)): foreach ($weeklySales as $sale): ?>
                                        <tr><td><?= htmlspecialchars($sale['period']); ?></td><td class="text-end">₱<?= htmlspecialchars(number_format((float)($sale['total_sales'] ?? 0), 2)); ?></td></tr>
                                    <?php endforeach; else: ?>
                                        <tr><td colspan="2" class="text-center text-muted fst-italic">No '<?= htmlspecialchars($completedStatus) ?>' sales for last 26 weeks.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                </div></div>
            </div>
        </div> 

        <hr class="my-5">

        <div class="card">
            <div class="card-header">
                <i class="bi bi-printer-fill"></i> Generate Printable Data Lists
            </div>
            <div class="card-body">
                <form method="POST" action="adminReports.php#dataListsReportOutput" class="mb-4">
                    <input type="hidden" name="action" value="generate_data_list">
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label for="report_type_select" class="form-label fw-bold">Select Data Type:</label>
                            <select name="report_type" id="report_type_select" class="form-select form-select-sm" required>
                                <option value="" <?= ($selectedReportType == '') ? 'selected' : '' ?>>-- Select Report --</option>
                                <option value="users" <?= ($selectedReportType == 'users') ? 'selected' : '' ?>>Users</option>
                                <option value="products" <?= ($selectedReportType == 'products') ? 'selected' : '' ?>>Products</option>
                                <option value="orders" <?= ($selectedReportType == 'orders') ? 'selected' : '' ?>>Customer Orders</option>
                                <option value="purchase_orders" <?= ($selectedReportType == 'purchase_orders') ? 'selected' : '' ?>>Purchase Orders</option>
                                <option value="suppliers" <?= ($selectedReportType == 'suppliers') ? 'selected' : '' ?>>Suppliers</option>
                                <option value="messages" <?= ($selectedReportType == 'messages') ? 'selected' : '' ?>>Contact Messages</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="start_date_filter" class="form-label fw-bold">Start Date:</label>
                            <input type="date" name="start_date" id="start_date_filter" class="form-control form-control-sm" value="<?= htmlspecialchars($startDateParam) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label for="end_date_filter" class="form-label fw-bold">End Date:</label>
                            <input type="date" name="end_date" id="end_date_filter" class="form-control form-control-sm" value="<?= htmlspecialchars($endDateParam) ?>" required>
                        </div>
                    </div>
                    <div class="row g-3 align-items-end">
                        <div class="col-md-4" id="orderStatusFilterContainer" style="display: none;"> 
                            <label for="order_status_filter_select" id="order_status_filter_label" class="form-label fw-bold">Specific Status Filter:</label>
                            <select name="order_status_filter" id="order_status_filter_select" class="form-select form-select-sm">
                                {/* Options populated by JS */}
                            </select>
                        </div>
                        <div class="col-md-4 <?= ($selectedReportType !== 'orders' && $selectedReportType !== 'purchase_orders') ? 'offset-md-4' : '' ?>" id="generateButtonContainer"> 
                             <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-funnel-fill"></i> Generate List</button>
                        </div>
                    </div>
                </form>

                <div id="dataListsReportOutput">
                    <?php if (isset($_POST['action']) && $_POST['action'] === 'generate_data_list' && $reportData !== null && !empty($reportTableHtml) && empty($reportError)): ?>
                        <div class="mt-4">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h4>Report: <span class="text-primary"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $selectedReportType))) ?></span> 
                                    <small class="text-muted fs-6">
                                        (<?= htmlspecialchars($startDateParam) ?> to <?= htmlspecialchars($endDateParam) ?>
                                        <?php 
                                        if (($selectedReportType === 'orders' || $selectedReportType === 'purchase_orders') && $orderStatusFilterParam !== 'all') {
                                            echo ", Status: " . htmlspecialchars(ucfirst($orderStatusFilterParam));
                                        }
                                        ?>)
                                    </small>
                                </h4>
                                <button id="printReportButton" class="btn btn-secondary btn-sm no-print"><i class="bi bi-printer"></i> Print This List</button>
                            </div>
                            <div id="printableDataListArea"> 
                                <?= $reportTableHtml ?>
                            </div>
                        </div>
                    <?php elseif (isset($_POST['action']) && $_POST['action'] === 'generate_data_list' && empty($reportData) && empty($reportError)): ?>
                        <div class="mt-4 alert alert-info">
                            No data found for "<?= htmlspecialchars(ucwords(str_replace('_', ' ', $selectedReportType))) ?>" 
                            <?php 
                            if (($selectedReportType === 'orders' || $selectedReportType === 'purchase_orders') && $orderStatusFilterParam !== 'all') {
                                echo "with status '" . htmlspecialchars(ucfirst($orderStatusFilterParam)) . "'";
                            }
                            ?>
                            in the selected date range (<?= htmlspecialchars($startDateParam) ?> to <?= htmlspecialchars($endDateParam) ?>).
                        </div>
                    <?php elseif (!empty($reportError)): ?>
                         <div class="mt-4 alert alert-danger">
                            Error generating report: <?= htmlspecialchars($reportError) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div> 

<footer> 
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
    const currencyFormatter = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 2, maximumFractionDigits: 2 });
    document.addEventListener('DOMContentLoaded', function() {
        const completedStatusLabel = <?php echo json_encode(htmlspecialchars($completedStatus ?? 'Completed', ENT_QUOTES, 'UTF-8')); ?>; 

        // Charting logic (kept as is)
        const monthlyCtx = document.getElementById('monthlySalesChart');
        if (monthlyCtx) {
            const monthlyLabels = <?php echo json_encode($monthlySalesLabels ?? [], JSON_UNESCAPED_UNICODE | JSON_NUMERIC_CHECK); ?>;
            const monthlyData = <?php echo json_encode($monthlySalesData ?? [], JSON_NUMERIC_CHECK); ?>;
            const monthlyMsgContainer = monthlyCtx.parentElement; 
            if (monthlyLabels.length > 0 && monthlyData.length > 0) {
                try { new Chart(monthlyCtx.getContext('2d'), { type: 'line', data: { labels: monthlyLabels, datasets: [{ label: `Monthly Sales (${completedStatusLabel})`, data: monthlyData, borderColor: 'rgb(75, 192, 192)', backgroundColor: 'rgba(75, 192, 192, 0.2)', fill: true, tension: 0.1 }] }, options: { responsive: true, maintainAspectRatio: false, plugins: { title: { display: false }, tooltip: { callbacks: { label: function(context) { return currencyFormatter.format(context.parsed.y); } } } }, scales: { y: { beginAtZero: true, ticks: { callback: function(value) { return '₱' + (value / 1000).toFixed(0) + 'k'; } } }, x: { title: { display: true, text: 'Month' } } } } }); }
                catch (e) { console.error("Error creating Monthly Sales chart:", e); monthlyMsgContainer.innerHTML = '<p class="text-center text-danger p-3">Error rendering chart.</p>'; }
            } else { monthlyMsgContainer.innerHTML = '<p class="text-center text-muted p-3 fst-italic">No ' + completedStatusLabel + ' sales data for last 24 months.</p>'; }
        }

        const yearlyCtx = document.getElementById('yearlySalesChart');
        if (yearlyCtx) {
            const yearlyLabels = <?php echo json_encode($yearlySalesLabels ?? [], JSON_UNESCAPED_UNICODE | JSON_NUMERIC_CHECK); ?>;
            const yearlyData = <?php echo json_encode($yearlySalesData ?? [], JSON_NUMERIC_CHECK); ?>;
            const yearlyMsgContainer = yearlyCtx.parentElement;
            if (yearlyLabels.length > 0 && yearlyData.length > 0) {
                try { new Chart(yearlyCtx.getContext('2d'), { type: 'bar', data: { labels: yearlyLabels, datasets: [{ label: `Yearly Sales (${completedStatusLabel})`, data: yearlyData, backgroundColor: 'rgba(54, 162, 235, 0.6)', borderColor: 'rgb(54, 162, 235)', borderWidth: 1 }] }, options: { responsive: true, maintainAspectRatio: false, plugins: { title: { display: false }, legend: { display: false }, tooltip: { callbacks: { label: function(context) { return currencyFormatter.format(context.parsed.y); } } } }, scales: { y: { beginAtZero: true, ticks: { callback: function(value) { return '₱' + (value / 1000).toFixed(0) + 'k'; } } }, x: { title: { display: true, text: 'Year' } } } } }); }
                catch (e) { console.error("Error creating Yearly Sales chart:", e); yearlyMsgContainer.innerHTML = '<p class="text-center text-danger p-3">Error rendering chart.</p>'; }
            } else { yearlyMsgContainer.innerHTML = '<p class="text-center text-muted p-3 fst-italic">No yearly ' + completedStatusLabel + ' sales data found.</p>'; }
        }

        const bestSellingCtx = document.getElementById('bestSellingChart');
        if (bestSellingCtx) {
            const bestSellingLabels = <?php echo json_encode($bestSellingLabels ?? [], JSON_UNESCAPED_UNICODE); ?>;
            const bestSellingData = <?php echo json_encode($bestSellingData ?? [], JSON_NUMERIC_CHECK); ?>;
            const bestSellingMsgContainer = bestSellingCtx.parentElement;
            if (bestSellingLabels.length > 0 && bestSellingData.length > 0) {
                try { const maxUnits = Math.max(...bestSellingData); const step = Math.max(1, Math.ceil(maxUnits / 10)); new Chart(bestSellingCtx.getContext('2d'), { type: 'bar', data: { labels: bestSellingLabels, datasets: [{ label: `Quantity Sold (${completedStatusLabel})`, data: bestSellingData, backgroundColor: [ 'rgba(255, 99, 132, 0.6)', 'rgba(54, 162, 235, 0.6)', 'rgba(255, 206, 86, 0.6)', 'rgba(75, 192, 192, 0.6)', 'rgba(153, 102, 255, 0.6)', 'rgba(255, 159, 64, 0.6)', 'rgba(199, 199, 199, 0.6)', 'rgba(83, 102, 255, 0.6)', 'rgba(40, 159, 64, 0.6)', 'rgba(210, 99, 132, 0.6)' ], borderColor: [ 'rgb(255, 99, 132)', 'rgb(54, 162, 235)', 'rgb(255, 206, 86)', 'rgb(75, 192, 192)', 'rgb(153, 102, 255)', 'rgb(255, 159, 64)', 'rgb(199, 199, 199)', 'rgb(83, 102, 255)', 'rgb(40, 159, 64)', 'rgb(210, 99, 132)' ], borderWidth: 1 }] }, options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { title: { display: false }, legend: { display: false }, tooltip: { callbacks: { label: function(context) { return context.parsed.x + ' units'; } } } }, scales: { x: { beginAtZero: true, title: { display: true, text: 'Quantity Sold' }, ticks: { stepSize: step, precision: 0 } }, y: { ticks: { autoSkip: false } } } } }); }
                catch (e) { console.error("Error creating Best Selling chart:", e); bestSellingMsgContainer.innerHTML = '<p class="text-center text-danger p-3">Error rendering chart.</p>'; }
            } else { bestSellingMsgContainer.innerHTML = '<p class="text-center text-muted p-3 fst-italic">No best-selling data based on ' + completedStatusLabel + ' orders.</p>'; }
        }

        const alertList = document.querySelectorAll('#messageArea .alert-dismissible');
        alertList.forEach(function (alert) {
            setTimeout(() => {
                 if (document.body.contains(alert)) { 
                    const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                    if (bsAlert) { bsAlert.close(); }
                 }
            }, 5000); 
        });

        // --- JavaScript for the Printable Data List section ---
        const reportTypeSelectEl = document.getElementById('report_type_select');
        const statusFilterContainerEl = document.getElementById('orderStatusFilterContainer');
        const statusFilterSelectEl = document.getElementById('order_status_filter_select');
        const statusFilterLabelEl = document.getElementById('order_status_filter_label');
        const generateButtonContainerEl = document.getElementById('generateButtonContainer');
        
        const initialOrderStatusFilterJS = <?php echo json_encode($orderStatusFilterParam, JSON_UNESCAPED_UNICODE); ?>;

        function updateOrderStatusFilterVisibility() {
            const selectedType = reportTypeSelectEl.value;
            if (selectedType === 'orders' || selectedType === 'purchase_orders') {
                statusFilterContainerEl.style.display = 'block';
                statusFilterSelectEl.required = true; 
                generateButtonContainerEl.className = 'col-md-4'; 

                statusFilterSelectEl.innerHTML = ''; 
                
                let optionAll = new Option('All Statuses (in date range)', 'all');
                statusFilterSelectEl.add(optionAll);

                if (selectedType === 'orders') {
                    statusFilterLabelEl.textContent = 'Filter Customer Order Status:';
                    statusFilterSelectEl.add(new Option('Only Delivered', 'Delivered'));
                    statusFilterSelectEl.add(new Option('Only Cancelled', 'Cancelled'));
                } else { // purchase_orders
                    statusFilterLabelEl.textContent = 'Filter Purchase Order Status:';
                    statusFilterSelectEl.add(new Option('Only Received', 'Received'));
                    statusFilterSelectEl.add(new Option('Only Cancelled', 'Cancelled'));
                }
                
                let foundMatchingOption = false;
                for(let i=0; i < statusFilterSelectEl.options.length; i++) {
                    if(statusFilterSelectEl.options[i].value === initialOrderStatusFilterJS) {
                        statusFilterSelectEl.value = initialOrderStatusFilterJS;
                        foundMatchingOption = true;
                        break;
                    }
                }
                if (!foundMatchingOption) {
                    statusFilterSelectEl.value = 'all';
                }

            } else {
                statusFilterContainerEl.style.display = 'none';
                statusFilterSelectEl.required = false;
                statusFilterSelectEl.value = 'all'; 
                generateButtonContainerEl.className = 'col-md-4 offset-md-4'; 
            }
        }

        if (reportTypeSelectEl) {
            reportTypeSelectEl.addEventListener('change', updateOrderStatusFilterVisibility);
            updateOrderStatusFilterVisibility(); 
        }
        
        const printButton = document.getElementById('printReportButton');
        if (printButton) {
            printButton.addEventListener('click', printDataList);
        }

        function printDataList() {
            console.log("printDataList function called.");
            const printableArea = document.getElementById('printableDataListArea');
            if (!printableArea) {
                alert("Error: Printable area not found. Cannot print.");
                console.error("Printable area 'printableDataListArea' not found.");
                return;
            }
            const printContents = printableArea.innerHTML;
            console.log("Printable content captured.");

            const reportTitleText = "<?= htmlspecialchars(ucwords(str_replace('_', ' ', $selectedReportType)), ENT_QUOTES, 'UTF-8') ?> Report";
            const dateRangeText = "<?= htmlspecialchars($startDateParam, ENT_QUOTES, 'UTF-8') ?> to <?= htmlspecialchars($endDateParam, ENT_QUOTES, 'UTF-8') ?>";
            const statusFilterText = "<?= (($selectedReportType === 'orders' || $selectedReportType === 'purchase_orders') && $orderStatusFilterParam !== 'all') ? 'Status: ' . htmlspecialchars(ucfirst($orderStatusFilterParam), ENT_QUOTES, 'UTF-8') : '' ?>";
            const generatedOnText = new Date().toLocaleString(); 
            const companyName = "ABC|DB"; 

            console.log("Attempting to open print window...");
            const printWindow = window.open('', '_blank', 'height=800,width=1100,scrollbars=yes,resizable=yes');
            
            if (!printWindow) {
                alert("Pop-up Blocker may be preventing the print window. Please disable it and try again.");
                console.error("Failed to open print window. Possibly blocked by pop-up blocker.");
                return;
            }
            console.log("Print window opened.");

            printWindow.document.write('<html><head><title>' + reportTitleText + ' (' + dateRangeText.replace(/[()]/g, '') + ')</title>'); // Simpler title
            printWindow.document.write('<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" media="print">');
            printWindow.document.write('<style type="text/css" media="print">');
            printWindow.document.write(`
                @page { 
                    size: A4 landscape; 
                    margin: 0.5in; 
                    
                    @top-left {
                        content: "${companyName}";
                        font-size: 10pt;
                        font-style: italic;
                        color: #333;
                        padding: 0.2in; /* Add padding to make it visible from edge */
                    }
                    @top-right {
                        content: "Generated: ${generatedOnText}";
                        font-size: 8pt;
                        font-style: italic;
                        color: #555;
                        padding: 0.2in;
                    }
                    @bottom-center {
                        content: "Page " counter(page) " of " counter(pages);
                        font-size: 8pt;
                        color: #555;
                        padding: 0.2in; /* Add padding to make it visible from edge */
                        /* border-top: 0.5px solid #ccc; */
                    }
                }
                body { 
                    margin: 0; 
                    font-family: Arial, sans-serif; 
                    font-size: 7pt; /* Smaller base font for table content */
                    -webkit-print-color-adjust: exact !important; 
                    print-color-adjust: exact !important;
                    counter-reset: page; 
                }
                .no-print { display: none !important; }

                .print-document-header {
                    text-align: left;
                    margin-bottom: 10px; /* Space below this overall header */
                    padding-bottom: 10px;
                    border-bottom: 1px solid #ccc;
                    font-size: 9pt; /* Font size for this header section */
                }
                .print-document-header .company-name {
                    font-size: 14pt; 
                    font-weight: bold;
                    margin-bottom: 5px;
                }
                .print-document-header .generated-on {
                    font-style: italic;
                    color: #555;
                }

                .print-report-title-section {
                    text-align: center;
                    margin-bottom: 15px; 
                    padding-top: 10px;
                }
                .print-main-header h1 { 
                    font-size: 9pt; /* Larger main report title */
                    font-weight: bold;
                    margin-bottom: 5px;
                    color: #000;
                }
                .print-main-header p {
                    margin: 2px 0;
                    font-size: 8pt; /* Sub-info font size */
                    color: #333;
                }
                table { 
                    width: 100%; 
                    border-collapse: collapse !important; 
                    margin-top: 10px;
                    font-size: inherit; /* Inherit from body (7pt) */
                    page-break-inside: auto !important; 
                }
                thead { 
                    display: table-header-group !important; 
                }
                tfoot { 
                    display: table-footer-group !important; 
                }
                tr { 
                    page-break-inside: avoid !important; 
                }
                th, td { 
                    border: 1px solid #999 !important;  /* Slightly darker border for better visibility */
                    padding: 4px !important; 
                    text-align: left; 
                    word-wrap: break-word; 
                    vertical-align: top;
                    page-break-inside: avoid !important; 
                }
                thead th { 
                    background-color: #e0e0e0 !important; /* Lighter grey for header */
                    font-weight: bold !important;
                    color: #000 !important; 
                    font-size: 8pt; 
                }
                tfoot tr td {
                    font-weight: bold !important;
                    background-color: #f0f0f0 !important;
                }
                ul { margin:0; padding-left: 1.2em; list-style-position: inside; font-size: inherit;} 
                li { margin-bottom: 0.05em; }
            `);
            printWindow.document.write('</style></head><body>');
            
            // Document Header (Company Name, Generated On)
            printWindow.document.write('<div class="print-document-header">');
            printWindow.document.write('<div class="company-name">' + companyName + '</div>');
            printWindow.document.write('<div class="generated-on">Generated: ' + generatedOnText + '</div>');
            printWindow.document.write('</div>');

            // Report Title Section
            printWindow.document.write('<div class="print-report-title-section">');
            printWindow.document.write('<h1>' + reportTitleText + '</h1>');
            printWindow.document.write('<p>Date Range: ' + dateRangeText.replace(/[()]/g, '') + '</p>'); // Remove parentheses for cleaner look
            if (statusFilterText) {
                printWindow.document.write('<p>' + statusFilterText + '</p>');
            }
            printWindow.document.write('</div>');

            printWindow.document.write(printContents); // The table HTML

            // Page Footer (for page numbers)
            printWindow.document.write('<div class="print-page-footer"></div>'); 

            printWindow.document.write('</body></html>');
            
            printWindow.document.close(); 
            console.log("Print window content written and closed.");

            setTimeout(function() {
                try {
                    if (printWindow && !printWindow.closed) {
                        printWindow.focus();
                        console.log("Focus succeeded, attempting print...");
                        printWindow.print();
                        console.log("Print dialog should be initiated.");
                    } else {
                        console.log("Print window was closed before printing could be initiated or was never properly opened.");
                    }
                } catch (e) {
                    console.error("Error during print attempt:", e);
                    alert("Could not initiate print. Please try printing from the browser's menu or check console for errors: " + e.message);
                }
            }, 1200); // Delay to allow rendering
        }
    });
</script>

</body>
</html>
<?php if ($pdo) { $pdo = null; } ?>