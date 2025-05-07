<?php
// adminSuppliers.php - Manage Suppliers

// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();

// 1. Check Admin Authentication & Authorization
// =============================================
$isAdmin = false;
$adminTypeId = 1; // Define the Admin UserTypeID

if (isset($_SESSION['user_id']) && isset($_SESSION['user_type_id'])) {
    if ((int)$_SESSION['user_type_id'] === $adminTypeId) { // Strict integer comparison
        $isAdmin = true;
    }
}

if (!$isAdmin) {
    // For AJAX requests
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(403); // Forbidden
        header('Content-Type: application/json');
        $ajaxMessage = isset($_SESSION['user_id']) ? 'Access denied. Admin privileges required.' : 'Authentication required.';
        echo json_encode(['success' => false, 'message' => $ajaxMessage]);
        exit;
    } else {
        // Standard browser request - set flash message and redirect
        if (isset($_SESSION['user_id'])) { // User is logged in but not an admin
            $_SESSION['redirect_message'] = "Access denied. You do not have permission to access this administrative page.";
            $_SESSION['redirect_message_type'] = 'danger';
        } else { // User is not logged in at all
            $_SESSION['redirect_message'] = "Please log in as an administrator to access this page.";
            $_SESSION['redirect_message_type'] = 'warning';
        }
        header("Location: signIn.php"); // Redirect to sign-in page
        exit();
    }
}
// --- If execution continues, the user IS an authenticated Admin ---
// =============================================

// --- Configuration & DB Connection ---
$host = "localhost";
$db_username = "root"; // Renamed. Use a dedicated user in production
$db_password = "";     // Renamed. Use a strong password in production
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);
$formError = '';

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $db_username, $db_password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Admin Suppliers Page DB Connection Error: " . $e->getMessage());
    $pdo = null;
}

// Initialize variables
$editing = false;
$editSupplier = [
    'SupplierID' => null, 'SupplierName' => '', 'ContactPerson' => '',
    'Email' => '', 'Phone' => '', 'Address' => '',
    'IsActive' => 1 // Default to active when adding new
];
$suppliers = [];

// ==============================================
// --- PROCESS ACTIONS (Add, Update, Edit Prep) ---
// ==============================================
if ($pdo && empty($dbError)) {

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        $action = $_POST['action'];
        $supplierId = filter_input(INPUT_POST, 'supplier_id', FILTER_VALIDATE_INT);
        $supplierName = trim(filter_input(INPUT_POST, 'supplier_name', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $contactPerson = trim(filter_input(INPUT_POST, 'contact_person', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $email = trim(filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL));
        $phone = preg_replace('/[^0-9+\-\s()ext.]/i', '', $_POST['phone'] ?? ''); // Allow more phone chars
        $address = trim(filter_input(INPUT_POST, 'address', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if (empty($supplierName)) { $formError = 'Supplier Name is required.'; }
        elseif (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $formError = 'Invalid Email format provided.'; }
        elseif (strlen($supplierName) > 100) { $formError = 'Supplier Name must be 100 characters or less.';}


        if (empty($formError)) {
            try {
                $pdo->beginTransaction();
                $logDesc = '';
                $logRecordId = $supplierId; // For update, will be set for add later
                $logAction = '';

                if ($action === 'add_supplier') {
                    $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM Suppliers WHERE SupplierName = ?");
                    $checkStmt->execute([$supplierName]);
                    if ($checkStmt->fetchColumn() > 0) {
                        throw new Exception("A supplier with this name already exists. Please use a unique name.");
                    }
                    // Email uniqueness check (optional, if your DB enforces it)
                    if(!empty($email)){
                        $checkEmailStmt = $pdo->prepare("SELECT COUNT(*) FROM Suppliers WHERE Email = ?");
                        $checkEmailStmt->execute([$email]);
                        if ($checkEmailStmt->fetchColumn() > 0) {
                            throw new Exception("A supplier with this email address already exists.");
                        }
                    }


                    $sql = "INSERT INTO Suppliers (SupplierName, ContactPerson, Email, Phone, Address, IsActive)
                            VALUES (:name, :contact, :email, :phone, :address, :is_active)";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':name' => $supplierName,
                        ':contact' => $contactPerson ?: null, ':email' => $email ?: null,
                        ':phone' => $phone ?: null, ':address' => $address ?: null,
                        ':is_active' => $isActive
                    ]);
                    $newSupplierId = $pdo->lastInsertId();
                    $logRecordId = $newSupplierId;
                    $logDesc = "Admin (ID: {$_SESSION['user_id']}) added supplier '" . htmlspecialchars($supplierName) . "' (ID: $newSupplierId)";
                    $logAction = 'Supplier Added';
                    $_SESSION['flash_message'] = "Supplier '" . htmlspecialchars($supplierName) . "' added successfully.";

                } elseif ($action === 'update_supplier' && $supplierId) {
                     $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM Suppliers WHERE SupplierName = ? AND SupplierID != ?");
                     $checkStmt->execute([$supplierName, $supplierId]);
                     if ($checkStmt->fetchColumn() > 0) {
                         throw new Exception("Another supplier with this name already exists.");
                     }
                     // Email uniqueness check (optional)
                     if(!empty($email)){
                        $checkEmailStmt = $pdo->prepare("SELECT COUNT(*) FROM Suppliers WHERE Email = ? AND SupplierID != ?");
                        $checkEmailStmt->execute([$email, $supplierId]);
                        if ($checkEmailStmt->fetchColumn() > 0) {
                            throw new Exception("Another supplier with this email address already exists.");
                        }
                    }

                    $sql = "UPDATE Suppliers SET
                                SupplierName = :name, ContactPerson = :contact, Email = :email,
                                Phone = :phone, Address = :address, IsActive = :is_active
                            WHERE SupplierID = :id";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':name' => $supplierName, ':contact' => $contactPerson ?: null,
                        ':email' => $email ?: null, ':phone' => $phone ?: null,
                        ':address' => $address ?: null, ':is_active' => $isActive,
                        ':id' => $supplierId
                    ]);
                    $logDesc = "Admin (ID: {$_SESSION['user_id']}) updated supplier '" . htmlspecialchars($supplierName) . "' (ID: $supplierId)";
                    $logAction = 'Supplier Updated';
                    $_SESSION['flash_message'] = "Supplier '" . htmlspecialchars($supplierName) . "' (ID: $supplierId) updated successfully.";
                } else {
                    throw new Exception("Invalid action or missing Supplier ID for update.");
                }

                 if ($logAction && $logRecordId) {
                     $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, ?, ?, ?, ?)");
                     $logStmt->execute([$_SESSION['user_id'], $logAction, $logRecordId, 'Supplier', $logDesc]);
                 }
                $pdo->commit();
                header("Location: adminSuppliers.php");
                exit();

            } catch (Exception $e) {
                 if ($pdo->inTransaction()) { $pdo->rollBack(); }
                 error_log("Add/Update Supplier Error: " . $e->getMessage());
                 $formError = "An error occurred: " . $e->getMessage();
                 // If it was a PDOException with code 23000 (Integrity constraint violation)
                 if ($e instanceof PDOException && $e->getCode() == '23000') {
                     $formError = "Database error: This supplier name or email might already exist. Please check and try again.";
                 }
                 $editSupplier = $_POST; // Repopulate form fields from POST data
                 $editSupplier['SupplierID'] = $supplierId; // Ensure ID is preserved if it was an update attempt
                 $editSupplier['IsActive'] = $isActive; // Preserve checkbox state
                 $editing = !empty($supplierId); // Maintain editing state if ID was present
            }
        } else { // Form validation failed (empty($formError) was false)
            $editSupplier = $_POST;
            $editSupplier['SupplierID'] = $supplierId;
            $editSupplier['IsActive'] = $isActive; // Preserve IsActive from POST
            $editing = !empty($supplierId);
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (isset($_GET['edit_id'])) {
            $editId = filter_input(INPUT_GET, 'edit_id', FILTER_VALIDATE_INT);
            if ($editId) {
                try {
                    $stmt = $pdo->prepare("SELECT * FROM Suppliers WHERE SupplierID = ?");
                    $stmt->execute([$editId]);
                    $fetchedSupplier = $stmt->fetch();
                    if ($fetchedSupplier) {
                        $editing = true;
                        $editSupplier = $fetchedSupplier;
                    } else {
                        $_SESSION['flash_error'] = "Supplier with ID $editId not found.";
                        header('Location: adminSuppliers.php'); exit;
                    }
                } catch (PDOException $e) {
                    $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching supplier for edit: " . $e->getMessage();
                    error_log("Fetch Supplier Edit Error (ID: $editId): " . $e->getMessage());
                }
            } else {
                 $_SESSION['flash_error'] = "Invalid Supplier ID for editing.";
                 header('Location: adminSuppliers.php'); exit;
            }
        }
        // Delete functionality is not present in this version, but could be added here with similar GET handling
    }

    try {
        $suppliers = $pdo->query("SELECT * FROM Suppliers ORDER BY SupplierName ASC")->fetchAll();
    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching suppliers list: " . $e->getMessage();
        error_log("Fetch Suppliers List Error: " . $e->getMessage());
        $suppliers = [];
    }

} else if (!$pdo && empty($dbError)) {
    $dbError = "Database connection is not available. Cannot load supplier data.";
    $suppliers = [];
}

// --- Page Setup for Navigation ---
$pageTitle = "Manage Suppliers";
$currentPage = basename($_SERVER['PHP_SELF']); // adminSuppliers.php
// $admin_username for nav is usually set from $_SESSION['username'] within adminNav.php

require 'adminNav.php'; // Assumes adminNav.php exists and starts HTML structure
?>
    <style>
        /* Base Admin Layout Styles should be in a shared CSS file */
        body { padding-top: 60px; background-color: #f8f9fa; }
        .main { margin-left: 190px; padding: 20px 30px; width: calc(100% - 190px); flex-grow: 1; transition: margin-left 0.3s ease, width 0.3s ease; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .card-header { font-weight: bold; }
        .table-container { margin-top: 1.5rem; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); overflow-x: auto; }
        .table thead th { background-color: #343a40; color: #fff; white-space: nowrap; }
        .table th, .table td { vertical-align: middle; font-size: 0.9em; }
        .table .address-col { max-width: 200px; min-width: 150px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; }
        .alert { margin-bottom: 20px; }
        textarea.form-control { min-height: 80px; }
        .badge.bg-success, .badge.bg-secondary { color: white !important; }
        @media (max-width: 992px) { .main { margin-left: 60px; width: calc(100% - 60px); } }
        @media (max-width: 768px) { .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; } .table th, .table td { white-space: normal; } .address-col { white-space: normal; max-width: none;} }
    </style>
</head> <body> <div class="main">
    <div style="text-align: center;"><h2><i class="bi bi-truck"></i> Manage Suppliers</h2></div>

    <div id="messageArea" class="container-fluid" style="max-width: 1140px; margin: 0 auto 20px auto;">
        <?php if (!empty($dbError) && !$pdo): ?>
            <div class='alert alert-danger fw-bold' role='alert'><i class="bi bi-exclamation-octagon-fill"></i> Database Connection Error: <?= nl2br(htmlspecialchars($dbError)) ?><br>Supplier management is currently unavailable.</div>
        <?php elseif (!empty($dbError)): ?>
            <div class='alert alert-warning' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div>
        <?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php
          // Logic to determine if form should be shown (if editing or if add form had an error)
          $formCollapseClass = ($editing || (!empty($formError) && isset($_POST['action']))) ? 'show' : '';
          if (!empty($formError) && !$editing && $formCollapseClass === 'show'): // Show general form error when adding
        ?>
            <div class='alert alert-warning alert-dismissible fade show' role='alert'><?= htmlspecialchars($formError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>
        <?php endif; ?>
    </div>

    <?php
        $showAddButton = !$editing; // Show "Add New Supplier" button if not currently editing
        if ($editing || !empty($formError)) { // If editing, or if an error occurred (implying form was submitted and should stay open)
            $showAddButton = false;
        }
    ?>

    <?php if ($showAddButton && $pdo && empty($dbError)): ?>
        <div class="mb-3 text-start" style="max-width: 1140px; margin: 0 auto 20px auto;">
            <button class="btn btn-success" type="button" data-bs-toggle="collapse" data-bs-target="#addEditSupplierForm" aria-expanded="false" aria-controls="addEditSupplierForm">
                <i class="bi bi-plus-circle-fill"></i> Add New Supplier
            </button>
        </div>
    <?php endif; ?>

    <div class="collapse <?= $formCollapseClass ?> mb-4" id="addEditSupplierForm" style="max-width: 1140px; margin: 0 auto;">
        <div class="card border-secondary">
            <div class="card-header <?= $editing ? 'bg-warning text-dark' : 'bg-success text-white' ?>">
                <i class="bi <?= $editing ? 'bi-pencil-square' : 'bi-truck' ?>"></i>
                <?= $editing ? 'Edit Supplier (ID: ' . htmlspecialchars($editSupplier['SupplierID'] ?? '') . ')' : 'Add New Supplier' ?>
            </div>
            <div class="card-body p-4">
                <?php if (!empty($formError) && $editing && $formCollapseClass === 'show'): // Show specific form error when editing and form is open ?>
                    <div class='alert alert-warning' role='alert'><?= htmlspecialchars($formError) ?></div>
                <?php endif; ?>

                <?php if ($pdo && empty($dbError)): ?>
                <form method="post" action="adminSuppliers.php<?= $editing ? '#addEditSupplierForm' : '' ?>" class="row g-3 needs-validation" novalidate>
                    <input type="hidden" name="action" value="<?= $editing ? 'update_supplier' : 'add_supplier' ?>">
                    <?php if ($editing): ?>
                        <input type="hidden" name="supplier_id" value="<?= htmlspecialchars($editSupplier['SupplierID'] ?? '') ?>">
                    <?php endif; ?>

                    <div class="col-md-6">
                        <label for="supplier_name" class="form-label">Supplier Name</label>
                        <input type="text" id="supplier_name" name="supplier_name" class="form-control" required maxlength="100" value="<?= htmlspecialchars($editSupplier['SupplierName'] ?? '') ?>">
                        <div class="invalid-feedback">Supplier Name is required (max 100 chars).</div>
                    </div>
                    <div class="col-md-6">
                        <label for="contact_person" class="form-label">Contact Person <small class="text-muted">(Optional)</small></label>
                        <input type="text" id="contact_person" name="contact_person" class="form-control" maxlength="100" value="<?= htmlspecialchars($editSupplier['ContactPerson'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label for="email" class="form-label">Email <small class="text-muted">(Optional, must be unique if provided)</small></label>
                        <input type="email" id="email" name="email" class="form-control" maxlength="100" value="<?= htmlspecialchars($editSupplier['Email'] ?? '') ?>">
                         <div class="invalid-feedback">Please provide a valid email address.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="phone" class="form-label">Phone <small class="text-muted">(Optional)</small></label>
                        <input type="tel" id="phone" name="phone" class="form-control" maxlength="50" value="<?= htmlspecialchars($editSupplier['Phone'] ?? '') ?>">
                    </div>
                    <div class="col-12">
                        <label for="address" class="form-label">Address <small class="text-muted">(Optional)</small></label>
                        <textarea id="address" name="address" class="form-control" rows="3"><?= htmlspecialchars($editSupplier['Address'] ?? '') ?></textarea>
                    </div>
                    <div class="col-12">
                         <div class="form-check form-switch">
                             <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= (isset($editSupplier['IsActive']) && $editSupplier['IsActive'] == 1) ? 'checked' : '' ?>>
                             <label class="form-check-label" for="is_active">Is Active</label>
                         </div>
                         <div class="form-text">Inactive suppliers cannot be selected when creating new Purchase Orders.</div>
                    </div>

                    <div class="col-12 text-end mt-3">
                        <?php if ($editing): ?>
                            <a href="adminSuppliers.php" class="btn btn-outline-secondary me-2"><i class="bi bi-x-lg"></i> Cancel Edit</a>
                        <?php else: ?>
                            <button type="button" class="btn btn-outline-secondary me-2" data-bs-toggle="collapse" data-bs-target="#addEditSupplierForm">
                                <i class="bi bi-x-lg"></i> Close Form
                            </button>
                        <?php endif; ?>
                        <button type="submit" class="btn <?= $editing ? 'btn-primary' : 'btn-success' ?>">
                            <i class="bi <?= $editing ? 'bi-check-lg' : 'bi-plus-lg' ?>"></i> <?= $editing ? 'Update Supplier' : 'Add Supplier' ?>
                        </button>
                    </div>
                </form>
                <?php else: ?>
                    <p class="text-danger">Cannot display supplier form due to a database issue.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card table-container mt-4">
         <div class="card-header bg-light"><i class="bi bi-list-ul"></i> Existing Suppliers List</div>
         <div class="card-body">
            <?php if ($pdo && empty($dbError)): ?>
                <div class="table-responsive">
                    <table id="suppliersTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Contact Person</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th class="address-col">Address</th>
                                <th class="text-center">Status</th>
                                <th class="text-center no-sort">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($suppliers)): ?>
                                <?php foreach ($suppliers as $supplier): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($supplier['SupplierID']) ?></td>
                                        <td><?= htmlspecialchars($supplier['SupplierName']) ?></td>
                                        <td><?= htmlspecialchars($supplier['ContactPerson'] ?? 'N/A') ?></td>
                                        <td><?= htmlspecialchars($supplier['Email'] ?? 'N/A') ?></td>
                                        <td><?= htmlspecialchars($supplier['Phone'] ?? 'N/A') ?></td>
                                        <td class="address-col" title="<?= htmlspecialchars($supplier['Address'] ?? '') ?>">
                                            <?= htmlspecialchars($supplier['Address'] ?? 'N/A') ?>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge <?= $supplier['IsActive'] ? 'bg-success' : 'bg-secondary' ?>">
                                                <?= $supplier['IsActive'] ? 'Active' : 'Inactive' ?>
                                            </span>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <a href="adminSuppliers.php?edit_id=<?= htmlspecialchars($supplier['SupplierID']) ?>#addEditSupplierForm" class="btn btn-warning btn-sm" title="Edit Supplier">
                                                <i class="bi bi-pencil-fill"></i>
                                            </a>
                                            <?php /* Delete button commented out for safety. Add CSRF token if re-enabling.
                                            <a href="adminSuppliers.php?delete_id=<?= htmlspecialchars($supplier['SupplierID']) ?>" class="btn btn-danger btn-sm" onclick="return confirm('DELETE supplier \'<?= htmlspecialchars(addslashes($supplier['SupplierName']), ENT_QUOTES) ?>\' (ID: <?= $supplier['SupplierID'] ?>)? This might fail if linked to POs.')" title="Delete Supplier (Use with caution)">
                                                <i class="bi bi-trash-fill"></i>
                                            </a>
                                            */ ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                             <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php elseif (!$pdo && !empty($dbError)): ?>
                <?php endif; ?>
        </div>
    </div>
</div>

<?php require 'adminFooter.php'; // Assumes this includes closing </body> and </html> ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>

<script>
    (function () {
        'use strict';

        $(document).ready(function() {
            try {
                if ($.fn.dataTable && document.getElementById('suppliersTable')) {
                    new DataTable('#suppliersTable', {
                        pageLength: 10,
                        order: [[1, 'asc']], // Sort by Supplier Name initially
                        columnDefs: [
                            { orderable: false, targets: 'no-sort' }, // Use class for actions column
                            { orderable: false, targets: [2, 3, 4, 5, 6] } // Contact, Email, Phone, Address, Status
                        ],
                        language: {
                            search: "_INPUT_",
                            searchPlaceholder: "Filter suppliers...",
                            emptyTable: "No suppliers found. Use the 'Add New Supplier' button to add one.",
                            lengthMenu: "Show _MENU_ suppliers",
                            info: "Showing _START_ to _END_ of _TOTAL_ suppliers",
                            infoEmpty: "Showing 0 suppliers",
                            infoFiltered: "(filtered from _MAX_ total suppliers)",
                            paginate: { "first": "&laquo;", "last": "&raquo;", "next": "&rsaquo;", "previous": "&lsaquo;" }
                        }
                    });
                }
            } catch (e) {
                console.error("Error initializing DataTable:", e);
                $('#messageArea').prepend("<div class='alert alert-warning alert-dismissible fade show' role='alert'>Could not initialize table sorting/filtering features.<button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>");
            }

            const alertList = document.querySelectorAll('#messageArea .alert-dismissible');
            alertList.forEach(function (alert) {
                setTimeout(() => {
                    if (document.body.contains(alert)) {
                        bootstrap.Alert.getOrCreateInstance(alert).close();
                    }
                }, 7000); // Auto-hide after 7 seconds
            });

            const forms = document.querySelectorAll('.needs-validation');
            Array.from(forms).forEach(form => {
                form.addEventListener('submit', event => {
                    if (!form.checkValidity()) {
                        event.preventDefault();
                        event.stopPropagation();
                    }
                    form.classList.add('was-validated');
                }, false);
            });

            if (window.location.hash === '#addEditSupplierForm' || document.querySelector('#addEditSupplierForm.show')) {
                const formElement = document.getElementById('addEditSupplierForm');
                if (formElement) {
                   setTimeout(() => { formElement.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 150);
                }
            }

            const addEditFormElement = document.getElementById('addEditSupplierForm');
            const mainAddButtonContainer = document.querySelector('div.mb-3.text-start');

            if (addEditFormElement && mainAddButtonContainer) {
                addEditFormElement.addEventListener('shown.bs.collapse', function () {
                    mainAddButtonContainer.style.display = 'none';
                    const isEditingPHPJS = <?= json_encode($editing) ?>;
                    const currentSupplierIdValueJS = addEditFormElement.querySelector('input[name="supplier_id"]')?.value;
                    if (!isEditingPHPJS && (currentSupplierIdValueJS === '' || currentSupplierIdValueJS === null || typeof currentSupplierIdValueJS === 'undefined')) {
                        addEditFormElement.querySelector('form')?.classList.remove('was-validated');
                        // addEditFormElement.querySelector('form')?.reset(); // Optionally reset form fields
                    }
                });
                addEditFormElement.addEventListener('hidden.bs.collapse', function () {
                    const urlParams = new URLSearchParams(window.location.search);
                    if (!urlParams.has('edit_id')) { // Only show main Add button if not in edit mode (i.e., edit_id not in URL)
                         mainAddButtonContainer.style.display = 'block';
                    }
                });
            }
        });
    })();
</script>

</body> </html> <?php
if ($pdo) { $pdo = null; }
?>