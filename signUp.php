<?php
session_start(); // Start session for potential future use (e.g., flash messages on redirect)

// --- Configuration & DB Connection ---
$host = "localhost";
$db_user = "root"; // Renamed to avoid conflict with form user variable
$db_pass = "";
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$formError = ''; // For displaying form validation/duplicate errors
$formValues = []; // To re-populate form on error

try {
    $pdo = new PDO("mysql:host=$host;dbname=$database;charset=utf8mb4", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        // Store submitted values to re-populate form if needed
        $formValues = $_POST;

        // Get and sanitize inputs
        $first = trim($_POST['first_name'] ?? '');
        $last = trim($_POST['last_name'] ?? '');
        $email = trim(filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL));
        $username = trim($_POST['username'] ?? '');
        $raw_password = $_POST['password'] ?? '';
        $contact = preg_replace('/[^0-9+\-\s()]/', '', $_POST['contact_number'] ?? '');
        $dob = trim($_POST['dob'] ?? '');

        $street = trim($_POST['street'] ?? '');
        $barangay = trim($_POST['barangay'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $province = trim($_POST['province'] ?? '');
        $zipcode = trim(filter_input(INPUT_POST, 'zipcode', FILTER_SANITIZE_STRING));

        // --- Server-side Validation ---
        if (empty($first)) $formError = 'First Name is required.';
        elseif (empty($last)) $formError = 'Last Name is required.';
        elseif (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $formError = 'Valid Email is required.';
        elseif (empty($username)) $formError = 'Username is required.';
        elseif (empty($raw_password)) $formError = 'Password is required.';
        elseif (strlen($raw_password) < 6) $formError = 'Password must be at least 6 characters.';
        elseif (empty($contact)) $formError = 'Contact number is required.'; // Basic check
        elseif (empty($dob)) $formError = 'Date of Birth is required.';
        elseif (empty($street)) $formError = 'Street Address is required.';
        elseif (empty($barangay)) $formError = 'Barangay is required.';
        elseif (empty($city)) $formError = 'City is required.';
        elseif (empty($province)) $formError = 'Province is required.';
        elseif (empty($zipcode)) $formError = 'Zip Code is required.';
        // Add more specific validation (lengths, patterns) as needed

        // --- Check for Duplicates (Only if basic validation passed) ---
        if (empty($formError)) {
            $check_sql = "SELECT Email, Username, Contact_number FROM UserTable WHERE Email = :email OR Username = :username OR Contact_number = :contact LIMIT 1";
            $stmt_check = $pdo->prepare($check_sql);
            $stmt_check->execute([
                ':email' => $email,
                ':username' => $username,
                // Compare only if contact is not empty, handle potential empty string submission
                ':contact' => !empty($contact) ? $contact : '---impossible_value---'
            ]);
            $duplicate = $stmt_check->fetch();

            if ($duplicate) {
                $duplicate_fields = [];
                if ($duplicate['Email'] === $email) $duplicate_fields[] = "Email";
                if ($duplicate['Username'] === $username) $duplicate_fields[] = "Username";
                if (!empty($contact) && $duplicate['Contact_number'] === $contact) $duplicate_fields[] = "Contact Number";
                $field_list = implode(" / ", $duplicate_fields);
                $formError = "$field_list already exists. Please use different information.";
            }
        }

        // --- Process Insertion (Only if validation passed and no duplicates) ---
        if (empty($formError)) {
            try {
                $pdo->beginTransaction();

                // Hash the password
                $hashed_password = password_hash($raw_password, PASSWORD_DEFAULT);
                if ($hashed_password === false) {
                    throw new Exception("Password hashing failed.");
                }

                // Insert into UserTable (AUTO_INCREMENT handles User_ID)
                $insert_user = "INSERT INTO UserTable (First_name, Last_name, Email, Password, Username, Contact_number, Date_of_birth)
                                VALUES (:first, :last, :email, :password, :username, :contact, :dob)";
                $user_stmt = $pdo->prepare($insert_user);
                $user_inserted = $user_stmt->execute([
                    ':first' => $first, ':last' => $last, ':email' => $email,
                    ':password' => $hashed_password, ':username' => $username,
                    ':contact' => $contact ?: null, ':dob' => $dob ?: null
                ]);

                if ($user_inserted) {
                    $user_id = $pdo->lastInsertId(); // Get the new User_ID

                    // Insert into AddressTable (AUTO_INCREMENT handles Address_ID)
                    $insert_address = "INSERT INTO AddressTable (User_ID, Street_Address, Barangay, City, Province, Zip_code)
                                       VALUES (:user_id, :street, :barangay, :city, :province, :zipcode)";
                    $addr_stmt = $pdo->prepare($insert_address);
                    $address_inserted = $addr_stmt->execute([
                        ':user_id' => $user_id, ':street' => $street, ':barangay' => $barangay,
                        ':city' => $city, ':province' => $province, ':zipcode' => $zipcode
                    ]);

                    if ($address_inserted) {
                        $pdo->commit(); // Commit transaction only if both inserts succeed

                        // Log the user in automatically after successful signup
                        session_regenerate_id(true);
                        $_SESSION['user_id'] = $user_id;
                        $_SESSION['username'] = $username;
                        // Optional: Set a success flash message for the next page
                        // $_SESSION['flash_message'] = "Account created successfully! Welcome, " . htmlspecialchars($first) . "!";
                        header("Location: page1.php"); // Redirect to user dashboard/home
                        exit();
                    } else {
                        // This case should ideally not happen if DB schema is correct, but handle it
                        throw new Exception("User saved but failed to insert address.");
                    }
                } else {
                    throw new Exception("Failed to insert user.");
                }

            } catch (Exception $e) {
                 if ($pdo->inTransaction()) { $pdo->rollBack(); } // Rollback on error
                 error_log("Sign Up Error: " . $e->getMessage());
                 $formError = "Registration failed: " . $e->getMessage();
                 // Keep $formValues populated to redisplay form
            }
        } // End if empty($formError)
    } // End if POST

} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Sign Up DB Connection Error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Sign Up - ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
        html, body {
            height: 100%; /* Needed for potential vertical centering if content is short */
        }
        body {
            background-color: #f0f2f5;
            padding-top: 2rem; /* Add some padding at the top */
            padding-bottom: 4rem; /* Add padding at the bottom */
        }
        .signup-card {
            max-width: 720px; /* Wider card for more fields */
            margin-top: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            border: none;
            border-radius: 0.5rem;
            margin-left: auto;
            margin-right: auto;
        }
        .card-header {
             background-color: #2e2e2e; /* Bootstrap success green */
             color: white;
             text-align: center;
             padding-top: 1.3rem;
             padding-bottom: 1.3rem;
             border-bottom: 0;
             border-top-left-radius: 0.5rem;
             border-top-right-radius: 0.5rem;
        }
        .card-title i {
             font-size: 1.8rem;
             vertical-align: -0.2em;
             margin-right: 10px;
         }
        .form-section-title {
             margin-top: 1.5rem;
             margin-bottom: 1rem;
             font-weight: bold;
             color: #444;
             border-bottom: 1px solid #eee;
             padding-bottom: 0.5rem;
        }
        .btn-success { /* Match header */
             background-color: #343a40;
             border-color: #343a40;
             padding-top: 0.75rem;
             padding-bottom: 0.75rem;
        }
        .btn-success:hover {
            background-color: #23272b;
             border-color: #1d2124;
        }
    </style>
</head>
<body class="bg-body-tertiary">

    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-10 col-lg-9 col-xl-8"> 

                 <div class="text-center mb-4">
                    <a href="Home2.php">
                        <img src="pics/darkgraylogo.png" alt="ABC|DB Logo" width="72">
                    </a>
                 </div>

                <div class="card signup-card">
                    <div class="card-header">
                        <h2 class="card-title mb-0"><i class="bi bi-person-plus-fill"></i> Create Your Account</h2>
                    </div>
                    <div class="card-body p-4 p-md-5">

                        <?php if (!empty($formError)): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($formError) ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>
                         <?php if (!empty($dbError)): /* Display persistent DB errors */ ?>
                            <div class="alert alert-danger" role="alert">
                                <i class="bi bi-exclamation-octagon-fill me-2"></i><?= htmlspecialchars($dbError) ?> Please try again later.
                            </div>
                        <?php endif; ?>


                        <form action="signUp.php" method="POST" class="needs-validation" novalidate>
                             <div class="row g-3">

                                <h5 class="form-section-title col-12">User Information</h5>

                                <div class="col-md-6">
                                    <label for="first_name" class="form-label">First Name</label>
                                    <input type="text" id="first_name" name="first_name" class="form-control" required maxlength="50" value="<?= htmlspecialchars($formValues['first_name'] ?? '') ?>">
                                    <div class="invalid-feedback">Please enter your first name.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="last_name" class="form-label">Last Name</label>
                                    <input type="text" id="last_name" name="last_name" class="form-control" required maxlength="50" value="<?= htmlspecialchars($formValues['last_name'] ?? '') ?>">
                                     <div class="invalid-feedback">Please enter your last name.</div>
                                </div>
                                <div class="col-md-6">
                                     <label for="dob" class="form-label">Date of Birth</label>
                                     <input type="date" id="dob" name="dob" class="form-control" required value="<?= htmlspecialchars($formValues['dob'] ?? '') ?>">
                                     <div class="invalid-feedback">Please enter your date of birth.</div>
                                </div>
                                <div class="col-md-6">
                                     <label for="contact_number" class="form-label">Contact Number (e.g., 09xxxxxxxxx)</label>
                                     <input type="tel" id="contact_number" name="contact_number" class="form-control" required pattern="[0-9\s+-()]*" maxlength="15" value="<?= htmlspecialchars($formValues['contact_number'] ?? '') ?>">
                                     <div class="invalid-feedback">Please enter a valid contact number.</div>
                                </div>


                                <h5 class="form-section-title col-12 mt-4">Account Details</h5>

                                <div class="col-md-6">
                                    <label for="email" class="form-label">Email Address</label>
                                    <input type="email" id="email" name="email" class="form-control" required maxlength="100" value="<?= htmlspecialchars($formValues['email'] ?? '') ?>">
                                     <div class="invalid-feedback">Please enter a valid email address.</div>
                                </div>
                                 <div class="col-md-6">
                                    <label for="username" class="form-label">Username</label>
                                    <input type="text" id="username" name="username" class="form-control" required maxlength="50" value="<?= htmlspecialchars($formValues['username'] ?? '') ?>">
                                     <div class="invalid-feedback">Please choose a username.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="password" class="form-label">Password</label>
                                    <input type="password" id="password" name="password" class="form-control" required minlength="6">
                                    <div class="form-text">Minimum 6 characters.</div>
                                    <div class="invalid-feedback">Password must be at least 6 characters.</div>
                                </div>
                                <div class="col-md-6">
                                     <label for="confirm_password" class="form-label">Confirm Password</label>
                                     <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="6">
                                      <div class="invalid-feedback">Please confirm your password.</div> 
                                </div>

                                <h5 class="form-section-title col-12 mt-4">Address</h5>

                                <div class="col-12">
                                     <label for="street" class="form-label">Street Address</label>
                                     <input type="text" id="street" name="street" class="form-control" required maxlength="100" value="<?= htmlspecialchars($formValues['street'] ?? '') ?>">
                                      <div class="invalid-feedback">Please enter your street address.</div>
                                </div>
                                <div class="col-md-6">
                                     <label for="barangay" class="form-label">Barangay</label>
                                     <input type="text" id="barangay" name="barangay" class="form-control" required maxlength="50" value="<?= htmlspecialchars($formValues['barangay'] ?? '') ?>">
                                      <div class="invalid-feedback">Please enter your barangay.</div>
                                </div>
                                <div class="col-md-6">
                                     <label for="city" class="form-label">City / Municipality</label>
                                     <input type="text" id="city" name="city" class="form-control" required maxlength="50" value="<?= htmlspecialchars($formValues['city'] ?? '') ?>">
                                      <div class="invalid-feedback">Please enter your city/municipality.</div>
                                </div>
                                <div class="col-md-6">
                                     <label for="province" class="form-label">Province</label>
                                     <input type="text" id="province" name="province" class="form-control" required maxlength="50" value="<?= htmlspecialchars($formValues['province'] ?? '') ?>">
                                     <div class="invalid-feedback">Please enter your province.</div>
                                </div>
                                <div class="col-md-6">
                                     <label for="zipcode" class="form-label">Zip Code</label>
                                     <input type="text" id="zipcode" name="zipcode" class="form-control" required pattern="\d{4,10}" maxlength="10" value="<?= htmlspecialchars($formValues['zipcode'] ?? '') ?>">
                                      <div class="invalid-feedback">Please enter a valid zip code.</div>
                                </div>

                                <div class="col-12 mt-4">
                                    <button type="submit" class="btn btn-success w-100 btn-lg">Create Account</button>
                                </div>
                             </div>
                        </form>

                        <hr class="my-4">

                        <div class="text-center">
                            <p class="mb-1">Already have an account?</p>
                            <a href="signIn.php" class="btn btn-outline-secondary btn-sm">Sign In Instead</a>
                             | <a href="Home2.php" class="btn btn-link btn-sm">Back to Home</a>
                        </div>

                    </div>
                </div>
                 <p class="mt-4 mb-3 text-body-secondary text-center">&copy; <?php echo date("Y"); ?> ABC|DB</p>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    {* Add Bootstrap validation script *}
    <script>
      // Example starter JavaScript for disabling form submissions if there are invalid fields
      (() => {
        'use strict'

        // Fetch all the forms we want to apply custom Bootstrap validation styles to
        const forms = document.querySelectorAll('.needs-validation')

        // Loop over them and prevent submission
        Array.from(forms).forEach(form => {
          form.addEventListener('submit', event => {
            if (!form.checkValidity()) {
              event.preventDefault()
              event.stopPropagation()
            }

            form.classList.add('was-validated')
          }, false)
        })
      })()
    </script>
</body>
</html>