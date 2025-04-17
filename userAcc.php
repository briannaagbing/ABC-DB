<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: signIn.php");
    exit();
}

$host = "localhost";
$user = "root";
$password = "";
$database = "ABC_DB";

$conn = new mysqli($host, $user, $password, $database);
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

$user_id = $_SESSION['user_id'];
$pass_msg = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Retrieve form input
    $first = $_POST['first_name'];
    $last = $_POST['last_name'];
    $email = $_POST['email'];
    $username = $_POST['username'];
    $contact = $_POST['contact_number'];
    $dob = $_POST['dob'];
    $street = $_POST['street'];
    $barangay = $_POST['barangay'];
    $city = $_POST['city'];
    $province = $_POST['province'];
    $zipcode = $_POST['zipcode'];

    // Upload profile picture
    $profile_path = null;
    if (!empty($_FILES['profile_pic']['name'])) {
        $target_dir = "uploads/";
        if (!is_dir($target_dir)) mkdir($target_dir);
        $file_ext = pathinfo($_FILES["profile_pic"]["name"], PATHINFO_EXTENSION);
        $new_filename = uniqid("IMG_", true) . '.' . $file_ext;
        $profile_path = $target_dir . $new_filename;
        move_uploaded_file($_FILES["profile_pic"]["tmp_name"], $profile_path);
    }

    // Update UserTable
    $update_user = "UPDATE UserTable SET First_name=?, Last_name=?, Email=?, Username=?, Contact_number=?, Date_of_birth=?";
    $params = [$first, $last, $email, $username, $contact, $dob];
    $types = "ssssss";

    if ($profile_path) {
        $update_user .= ", Profile_Picture=?";
        $params[] = $profile_path;
        $types .= "s";
    }

    $update_user .= " WHERE User_ID=?";
    $params[] = $user_id;
    $types .= "i";

    $stmt = $conn->prepare($update_user);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $stmt->close();
    }

    // Update AddressTable
    $update_address = "UPDATE AddressTable SET Street_Address=?, Barangay=?, City=?, Province=?, Zip_code=? WHERE User_ID=?";
    $stmt2 = $conn->prepare($update_address);
    if ($stmt2) {
        $stmt2->bind_param("sssssi", $street, $barangay, $city, $province, $zipcode, $user_id);
        $stmt2->execute();
        $stmt2->close();
    }

    // Password Change
    if (!empty($_POST['current_password']) && !empty($_POST['new_password']) && !empty($_POST['confirm_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];

        $stmt = $conn->prepare("SELECT Password FROM UserTable WHERE User_ID=?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $hashed_password = $row['Password'] ?? '';
        $stmt->close();

        if (password_verify($current_password, $hashed_password)) {
            if ($new_password === $confirm_password) {
                $new_hashed = password_hash($new_password, PASSWORD_DEFAULT);
                $update_pass = $conn->prepare("UPDATE UserTable SET Password=? WHERE User_ID=?");
                $update_pass->bind_param("si", $new_hashed, $user_id);
                $update_pass->execute();
                $update_pass->close();
                $pass_msg = "<p style='color:green;'>Password successfully changed.</p>";
            } else {
                $pass_msg = "<p style='color:red;'>New passwords do not match.</p>";
            }
        } else {
            $pass_msg = "<p style='color:red;'>Current password is incorrect.</p>";
        }
    }
}

// Fetch updated info
$user_stmt = $conn->prepare("SELECT * FROM UserTable WHERE User_ID=?");
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user_result = $user_stmt->get_result()->fetch_assoc();
$user_stmt->close();

$addr_stmt = $conn->prepare("SELECT * FROM AddressTable WHERE User_ID=?");
$addr_stmt->bind_param("i", $user_id);
$addr_stmt->execute();
$addr_result = $addr_stmt->get_result()->fetch_assoc();
$addr_stmt->close();
?>


<!DOCTYPE html>
<html>
<head>
    <title>My Account</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;    
            background-color: #5f6c5a;
            padding: 40px;
            font-size: 18px;
        }
        .container {
            background: white;
            padding: 30px;
            max-width: 600px;
            margin: auto;
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
        }
        h2, h3 { text-align: center; }
        label { display: block; margin: 10px 0 5px; }
        input[type="text"], input[type="email"], input[type="date"], input[type="file"], input[type="password"] {
            width: 96%; 
            padding: 8px; 
            border-radius: 8px; 
            border: 1px solid #ccc;
            font-size: 18px;
        }
        input[type="submit"] {
            background-color: #5f6c5a; 
            color: white; 
            padding: 10px;
            border: none; 
            border-radius: 12px; 
            cursor: pointer; 
            font-size: 18px;
            width: 100%; 
            margin-top: 20px;
        }

        .accButton {
            display: inline-block;
            padding: 0px 10px;
            color: white;
            text-decoration: none;
            font-weight: bold;
            transition: background-color 0.3s ease;
            gap: 20px; 
        }
    
        .cartButton {
            display: inline-block;
            padding: 0px 10px;
            color: white;
            text-decoration: none;
            font-weight: bold;
            transition: background-color 0.3s ease;
            gap: 20px;
        }

        .top-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding: 0 20px;
        }

        .right {
            display: flex;
            gap: 15px;
        }

        .icon-button {
            display: flex;
            align-items: center;
            gap: 5px;
            color: white;
            font-weight: bold;
            text-decoration: none;
            font-size: 16px;
            padding: 8px 12px;
            border-radius: 10px;
            transition: background-color 0.2s ease;
        }
        .icon-button:hover {
            background-color: #ffffff22;
        }

        .bi {
            font-size: 18px;
        }

        .profile-pic {
            width: 120px; height: 120px; object-fit: cover;
            border-radius: 50%; display: block; margin: auto;
        }
        .logout-wrapper {
            text-align: center;
            margin-top: 25px;
        }

        .logout {
            text-decoration: none;
            color: #c00;
            font-size: 18px;
            font-weight: bold;
            transition: color 0.2s;
        }

        .logout:hover {
            color: #900;
        }

        .toggle-password {
            background: none;
            border: none;
            color: #007bff;
            text-align: center;
            margin: 10px auto;
            display: block;
            font-size: 16px;
            cursor: pointer;
        }
        #password-section {
            display: none;
            margin-top: 20px;
        }

        .back-button {
        margin-left: 20px;
        margin-top: 10px;
        padding: 8px 16px;
        font-size: 16px;
        background-color: white;
        color: #5f6c5a;
        border: 2px solid #5f6c5a;
        border-radius: 10px;
        cursor: pointer;
        font-weight: bold;
        transition: background-color 0.2s, color 0.2s;
    }
    .back-button:hover {
        background-color: #5f6c5a;
        color: white;
    }
    </style>
</head>
<body>

    <header class="top-header">
        <button onclick="history.back()" class="back-button">← Back</button>
        <i class="bi bi-cart"></i>
        <a href="index.php" class="cartButton">Cart</a>
        <i class="bi bi-person-fill"></i>
        <a href="userAcc.php" class="accButton">Account</a>
    </header>

<div class="container">
    <h2>Welcome, <?= htmlspecialchars($user_result['First_name']) ?>!</h2>

    <?php if (!empty($user_result['Profile_Picture'])): ?>
        <img src="<?= $user_result['Profile_Picture'] ?>" class="profile-pic" alt="Profile Picture">
    <?php endif; ?>

    <?= $pass_msg ?>

    <form method="POST" enctype="multipart/form-data">
        <label>First Name: <input type="text" name="first_name" value="<?= htmlspecialchars($user_result['First_name']) ?>" required></label>
        <label>Last Name: <input type="text" name="last_name" value="<?= htmlspecialchars($user_result['Last_name']) ?>" required></label>
        <label>Email: <input type="email" name="email" value="<?= htmlspecialchars($user_result['Email']) ?>" required></label>
        <label>Username: <input type="text" name="username" value="<?= htmlspecialchars($user_result['Username']) ?>" required></label>
        <label>Contact Number: <input type="text" name="contact_number" value="<?= htmlspecialchars($user_result['Contact_number']) ?>" required></label>
        <label>Date of Birth: <input type="date" name="dob" value="<?= $user_result['Date_of_birth'] ?>" required></label>
        <label>Profile Picture: <input type="file" name="profile_pic"></label>

        <hr>

        <label>Street Address: <input type="text" name="street" value="<?= htmlspecialchars($addr_result['Street_Address']) ?>" required></label>
        <label>Barangay: <input type="text" name="barangay" value="<?= htmlspecialchars($addr_result['Barangay']) ?>" required></label>
        <label>City: <input type="text" name="city" value="<?= htmlspecialchars($addr_result['City']) ?>" required></label>
        <label>Province: <input type="text" name="province" value="<?= htmlspecialchars($addr_result['Province']) ?>" required></label>
        <label>Zip Code: <input type="text" name="zipcode" value="<?= htmlspecialchars($addr_result['Zip_code']) ?>" required></label>

        <button type="button" class="toggle-password" onclick="togglePasswordForm()">Change Password</button>

        <div id="password-section">
            <h3>Change Password</h3>
            <label>Current Password: <input type="password" name="current_password"></label>
            <label>New Password: <input type="password" name="new_password"></label>
            <label>Confirm New Password: <input type="password" name="confirm_password"></label>
        </div>

        <input type="submit" value="Update Info & Save Changes">
    </form>

    <div class="logout-wrapper">
        <a href="logout.php" class="logout">Logout</a>
    </div>
</div>

<script>
function togglePasswordForm() {
    const section = document.getElementById('password-section');
    section.style.display = section.style.display === 'none' ? 'block' : 'none';
}
</script>
</body>
</html>
