<?php
$host = "localhost";
$user = "root";
$password = "";
$database = "ABC_DB";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$database", $user, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        // Get and sanitize inputs
        $first = $_POST['first_name'];
        $last = $_POST['last_name'];
        $email = $_POST['email'];
        $username = $_POST['username'];
        $raw_password = $_POST['password'];
        $contact = $_POST['contact_number'];
        $dob = $_POST['dob'];

        $street = $_POST['street'];
        $barangay = $_POST['barangay'];
        $city = $_POST['city'];
        $province = $_POST['province'];
        $zipcode = $_POST['zipcode'];

        // Check for duplicates
        $check_sql = "SELECT * FROM UserTable WHERE Email = :email OR Username = :username OR Contact_number = :contact";
        $stmt = $pdo->prepare($check_sql);
        $stmt->execute([
            ':email' => $email,
            ':username' => $username,
            ':contact' => $contact
        ]);
        $duplicates = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($duplicates) {
            $duplicate_fields = [];
            foreach ($duplicates as $row) {
                if ($row['Email'] === $email) $duplicate_fields[] = "Email";
                if ($row['Username'] === $username) $duplicate_fields[] = "Username";
                if ($row['Contact_number'] === $contact) $duplicate_fields[] = "Contact Number";
            }

            $field_list = implode(", ", $duplicate_fields);
            echo "<script>alert('$field_list already exists. Please use different information.'); window.history.back();</script>";
            exit();
        }

        // Generate random IDs
        $user_id = rand(10000, 99999);
        $address_id = rand(10000, 99999);

        // Hash the password
        $hashed_password = password_hash($raw_password, PASSWORD_DEFAULT);

        // Insert into UserTable
        $insert_user = "INSERT INTO UserTable (User_ID, First_name, Last_name, Email, Password, Username, Contact_number, Date_of_birth)
                        VALUES (:user_id, :first, :last, :email, :password, :username, :contact, :dob)";
        $user_stmt = $pdo->prepare($insert_user);
        $user_inserted = $user_stmt->execute([
            ':user_id' => $user_id,
            ':first' => $first,
            ':last' => $last,
            ':email' => $email,
            ':password' => $hashed_password,
            ':username' => $username,
            ':contact' => $contact,
            ':dob' => $dob
        ]);

        if ($user_inserted) {
            // Insert into AddressTable
            $insert_address = "INSERT INTO AddressTable (Address_ID, User_ID, Street_Address, Barangay, City, Province, Zip_code)
                               VALUES (:address_id, :user_id, :street, :barangay, :city, :province, :zipcode)";
            $addr_stmt = $pdo->prepare($insert_address);
            $address_inserted = $addr_stmt->execute([
                ':address_id' => $address_id,
                ':user_id' => $user_id,
                ':street' => $street,
                ':barangay' => $barangay,
                ':city' => $city,
                ':province' => $province,
                ':zipcode' => $zipcode
            ]);

            if ($address_inserted) {
                session_start();
                $_SESSION['user_id'] = $user_id;
                $_SESSION['username'] = $username;
                header("Location: page1.php");
                exit();
            } else {
                echo "User saved but failed to insert address.";
            }
        } else {
            echo "Failed to insert user.";
        }
    }

} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}
?>



<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>ABC|DB - Sign Up</title>
  <link rel="icon" type="image/png" href="pics/whitelogo.png">
  <style>
    body {
      font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
      height: 100vh;
      margin: 0;
      background-color: #2e2e2e;
      font-size: 16px;
      padding-bottom: 50px;
    }
    footer {
      bottom: 0;
      padding: 3px 0;
      background-color: #5f6c5a;
      color: white;
      text-align: center;
      position: fixed;
      left: 0;
      width: 100%;
      z-index: 1000;
    }
    h2 {
      text-align: center;
      color: white;
      
    }

    .signin {
      transition: transform 0.3s ease, font-size 0.3s ease;
      display: inline-block; /* needed for transform to apply correctly */
      font-size: 18px;
      padding: 3px 10px;
      font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
      font-weight: bold;
      background-color: #2e2e2e;
      border: solid 2px rgb(255, 255, 255);
      border-radius: 25px;
      color: white;
    }

    .signin:hover {
      background-color: rgba(130, 130, 130, 0.69);
      cursor: pointer;

    }

    form {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      background-color: #fff;
      padding: 20px;
      border-radius: 24px;
      width: 40%;
      margin: 0 auto;
    }
    fieldset {
      border: 2px solid #2e2e2e;
      border-radius: 14px;
      padding: 15px;
      width: 80%;
      max-width: 600px;
    }
    label {
      display: block;
      margin: 10px 0;
    }
    input[type="text"], input[type="email"], input[type="password"], input[type="date"], input[type="submit"] {
      width: 96%;
      padding: 10px;
      margin: 5px 0 15px 0;
      border-radius: 10px;
      font-size: 18px;
      border: 1px solid #ccc;
    }
    input[type="submit"]:hover {
      background-color: rgba(130, 130, 130, 0.69);
    }
    input[type="submit"] {
      background-color: #2e2e2e;
      color: white;
      border: none;
      cursor: pointer;
      font-size: 18px;
      padding: 10px 20px;
      border-radius: 12px;
    }

    .top-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding: 0 20px;
        }
        .back-button {
        margin-left: 20px;
        margin-top: 10px;
        padding: 8px 16px;
        font-size: 16px;
        background-color: white;
        color: #2e2e2e;
        border: 2px solid #2e2e2e;
        border-radius: 10px;
        cursor: pointer;
        font-weight: bold;
        transition: background-color 0.2s, color 0.2s;
    }
    .back-button:hover {
        background-color: rgba(130, 130, 130, 0.69);
        color: white;
    }
  </style>
</head>
<body>
    <header class="top-header">
        <a href="Home2.php"><button class="back-button">Home</button></a> 
    </header>

  <div class="container">
    <h2>Wanna Shop? Sign Up!</h2>
    <h2>Have an account already?
      <a href="signIn.php" >
        <button class="signin">Sign In!</button>
      </a>
    </h2>

      <form action="signup.php" method="POST" onsubmit="return validateForm()">
        <fieldset>
          <legend><strong>User Information</strong></legend>
          <label>First Name: <input type="text" name="first_name" required></label>
          <label>Last Name: <input type="text" name="last_name" required></label>
          <label>Email: <input type="email" name="email" id="email" required></label>
          <label>Username: <input type="text" name="username" required></label>
          <label>Password: <input type="password" name="password" required></label>
          <label>Contact Number: <input type="text" name="contact_number" pattern="\d{11}" required></label>
          <label>Date of Birth: <input type="date" name="dob" required></label>
        </fieldset>

        <br />

        <fieldset>
          <legend><strong>Address Information</strong></legend>
          <label>Street Address: <input type="text" name="street" required></label>
          <label>Barangay: <input type="text" name="barangay" required></label>
          <label>City: <input type="text" name="city" required></label>
          <label>Province: <input type="text" name="province" required></label>
          <label>Zip Code: <input type="text" name="zipcode" pattern="\d{4,5}" required></label>
        </fieldset>

        <br />
        <input type="submit" value="Sign Up" />
      </form>
  </div>
  <script>
    function validateForm() {
      const email = document.getElementById("email").value;
      const regex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
      if (!regex.test(email)) {
        alert("Please enter a valid email address.");
        return false;
      }
      return true;
    }
  </script>
</body>
</html>
