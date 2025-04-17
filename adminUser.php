<?php
// Establish the connection using PDO
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "ABC_DB";

try {
    $conn = new PDO("mysql:host=$servername;dbname=$dbname", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Prepare and execute the SQL query
    $stmt = $conn->prepare("
        SELECT 
            UserTable.User_ID, 
            First_name, 
            Last_name, 
            Email, 
            Username, 
            Contact_number, 
            Date_of_birth, 
            Street_Address, 
            Barangay, 
            City, 
            Province, 
            Zip_code 
        FROM UserTable
        LEFT JOIN AddressTable ON UserTable.User_ID = AddressTable.User_ID
    ");
    $stmt->execute();
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("<div class='alert alert-danger' role='alert'>Connection failed: " . $e->getMessage() . "</div>");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User List</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
</head>
<body>
    <div class="container mt-5">
        <h2 class="text-center mb-4">User List</h2>
        <a href="adminHome.php" class="btn btn-secondary mb-3">Back to Dashboard</a> 
        <div class="table-responsive">
            <table id="userTable" class="table table-striped table-bordered">
                <thead class="table-dark">
                    <tr>
                        <th>User ID</th>
                        <th>Full Name</th>
                        <th>Email</th>
                        <th>Username</th>
                        <th>Contact</th>
                        <th>Date of Birth</th>
                        <th>Address</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td><?= htmlspecialchars($user['User_ID']) ?></td>
                            <td><?= htmlspecialchars($user['First_name'] . " " . $user['Last_name']) ?></td>
                            <td><?= htmlspecialchars($user['Email']) ?></td>
                            <td><?= htmlspecialchars($user['Username']) ?></td>
                            <td><?= htmlspecialchars($user['Contact_number']) ?></td>
                            <td><?= htmlspecialchars($user['Date_of_birth']) ?></td>
                            <td>
                                <?php
                                // Display full address if available, or "No Address" if missing
                                if (!empty($user['Street_Address']) && !empty($user['Barangay']) && !empty($user['City'])) {
                                    echo htmlspecialchars($user['Street_Address']) . ", " . htmlspecialchars($user['Barangay']) . ", " . htmlspecialchars($user['City']) . ", " . htmlspecialchars($user['Province']) . ", " . htmlspecialchars($user['Zip_code']);
                                } else {
                                    echo "<span class='text-muted'>No Address</span>";
                                }
                                ?>
                            </td>
                            <td>
                                <a href="userEdit.php?User_ID=<?= $user['User_ID'] ?>" class="btn btn-warning btn-sm">Edit</a>
                                <a href="?delete_id=<?= $user['User_ID'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to delete this user?')">Delete</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Include jQuery, Bootstrap, and DataTables JS -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

    <!-- DataTable Initialization Script -->
    <script>
        $(document).ready(function() {
            $('#userTable').DataTable();
        });
    </script>
</body>
</html>

<?php
// Handle delete action
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];

    try {
        // Delete user from AddressTable first
        $stmt_address = $conn->prepare("DELETE FROM AddressTable WHERE User_ID = ?");
        $stmt_address->execute([$delete_id]);

        // Delete user from UserTable
        $stmt_user = $conn->prepare("DELETE FROM UserTable WHERE User_ID = ?");
        $stmt_user->execute([$delete_id]);

        // Redirect back to the list page after deletion
        header("Location: adminUser.php");
        exit();
    } catch (PDOException $e) {
        die("<div class='alert alert-danger' role='alert'>Error deleting user: " . $e->getMessage() . "</div>");
    }
}

// Close the PDO connection
$conn = null;
?>
