<?php
// Establish the connection using PDO
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "ABC_DB";

try {
    $conn = new PDO("mysql:host=$servername;dbname=$dbname", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Get the User_ID from the URL
    if (isset($_GET['User_ID'])) {
        $user_id = $_GET['User_ID'];

        // Prepare and execute the SQL query to fetch the user and address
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
            WHERE UserTable.User_ID = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Handle form submission for updating the user data
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
        $user_id = $_POST['User_ID'];
        $first_name = $_POST['First_name'];
        $last_name = $_POST['Last_name'];
        $email = $_POST['Email'];
        $username = $_POST['Username'];
        $contact_number = $_POST['Contact_number'];
        $dob = $_POST['Date_of_birth'];
        $street_address = $_POST['Street_Address'];
        $barangay = $_POST['Barangay'];
        $city = $_POST['City'];
        $province = $_POST['Province'];
        $zip_code = $_POST['Zip_code'];

        // Update UserTable
        $stmt_user = $conn->prepare("UPDATE UserTable SET First_name = ?, Last_name = ?, Email = ?, Username = ?, Contact_number = ?, Date_of_birth = ? WHERE User_ID = ?");
        $stmt_user->execute([$first_name, $last_name, $email, $username, $contact_number, $dob, $user_id]);

        // Update AddressTable
        $stmt_address = $conn->prepare("UPDATE AddressTable SET Street_Address = ?, Barangay = ?, City = ?, Province = ?, Zip_code = ? WHERE User_ID = ?");
        $stmt_address->execute([$street_address, $barangay, $city, $province, $zip_code, $user_id]);

        // Redirect to the main user list page
        header("Location: adminUser.php");
        exit();
    }
} catch (PDOException $e) {
    die("<div class='alert alert-danger' role='alert'>Connection failed: " . $e->getMessage() . "</div>");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit User</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
</head>
<body>
    <div class="container mt-5">
        <h2>Edit User</h2>
        <form method="POST" action="userEdit.php">
            <input type="hidden" name="User_ID" value="<?= htmlspecialchars($user['User_ID']) ?>">
            <div class="mb-3">
                <label for="First_name" class="form-label">First Name</label>
                <input type="text" name="First_name" id="First_name" class="form-control" value="<?= htmlspecialchars($user['First_name']) ?>" required>
            </div>
            <div class="mb-3">
                <label for="Last_name" class="form-label">Last Name</label>
                <input type="text" name="Last_name" id="Last_name" class="form-control" value="<?= htmlspecialchars($user['Last_name']) ?>" required>
            </div>
            <div class="mb-3">
                <label for="Email" class="form-label">Email</label>
                <input type="email" name="Email" id="Email" class="form-control" value="<?= htmlspecialchars($user['Email']) ?>" required>
            </div>
            <div class="mb-3">
                <label for="Username" class="form-label">Username</label>
                <input type="text" name="Username" id="Username" class="form-control" value="<?= htmlspecialchars($user['Username']) ?>" required>
            </div>
            <div class="mb-3">
                <label for="Contact_number" class="form-label">Contact Number</label>
                <input type="text" name="Contact_number" id="Contact_number" class="form-control" value="<?= htmlspecialchars($user['Contact_number']) ?>" required>
            </div>
            <div class="mb-3">
                <label for="Date_of_birth" class="form-label">Date of Birth</label>
                <input type="date" name="Date_of_birth" id="Date_of_birth" class="form-control" value="<?= htmlspecialchars($user['Date_of_birth']) ?>" required>
            </div>
            <div class="mb-3">
                <label for="Street_Address" class="form-label">Street Address</label>
                <input type="text" name="Street_Address" id="Street_Address" class="form-control" value="<?= htmlspecialchars($user['Street_Address']) ?>" required>
            </div>
            <div class="mb-3">
                <label for="Barangay" class="form-label">Barangay</label>
                <input type="text" name="Barangay" id="Barangay" class="form-control" value="<?= htmlspecialchars($user['Barangay']) ?>" required>
            </div>
            <div class="mb-3">
                <label for="City" class="form-label">City</label>
                <input type="text" name="City" id="City" class="form-control" value="<?= htmlspecialchars($user['City']) ?>" required>
            </div>
            <div class="mb-3">
                <label for="Province" class="form-label">Province</label>
                <input type="text" name="Province" id="Province" class="form-control" value="<?= htmlspecialchars($user['Province']) ?>" required>
            </div>
            <div class="mb-3">
                <label for="Zip_code" class="form-label">Zip Code</label>
                <input type="text" name="Zip_code" id="Zip_code" class="form-control" value="<?= htmlspecialchars($user['Zip_code']) ?>" required>
            </div>
            <button type="submit" name="update" class="btn btn-primary">Update User</button>
            <a href="adminProduct.php" class="btn btn-secondary mt-3">Back to User List</a>
        </form>
    </div>
    <br><br>

    <!-- Include Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
