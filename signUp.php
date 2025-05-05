<?php
session_start(); // Start session for potential future use (e.g., flash messages on redirect)

// --- Configuration & DB Connection ---
$host = "localhost";
$db_user = "root"; // Database username
$db_pass = "";     // Database password
$database = "ABC_DB"; // Your database name
$pdo = null;
$dbError = '';
$formError = ''; // For displaying form validation/duplicate errors
$formValues = []; // To re-populate form on error

// ** Define the UserTypeID for new customer signups **
// IMPORTANT: Verify this ID matches the 'Customer' role in your UserTypes table
$customerUserTypeId = 2;

try {
    // Establish PDO Connection
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $db_user, $db_pass, $options);

    // --- Process POST Request ---
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        // Store submitted values to re-populate form if needed
        $formValues = $_POST;

        // Get and sanitize inputs
        $first = trim($_POST['first_name'] ?? '');
        $last = trim($_POST['last_name'] ?? '');
        $email = trim(filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL));
        $username = trim($_POST['username'] ?? '');
        $raw_password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? ''; // Get confirm password
        $contact = preg_replace('/[^0-9+\-\s()]/', '', $_POST['contact_number'] ?? ''); // Basic sanitize
        $dob = trim($_POST['dob'] ?? ''); // Date validation below

        // Address fields
        $street = trim($_POST['street'] ?? '');
        $barangay = trim($_POST['barangay'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $province = trim($_POST['province'] ?? '');
        $zipcode = trim(filter_input(INPUT_POST, 'zipcode', FILTER_SANITIZE_STRING)); // Keep as string

        // --- Server-side Validation ---
        if (empty($first)) $formError = 'First Name is required.';
        elseif (empty($last)) $formError = 'Last Name is required.';
        elseif (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $formError = 'Valid Email is required.';
        elseif (empty($username)) $formError = 'Username is required.';
        elseif (empty($raw_password)) $formError = 'Password is required.';
        elseif (strlen($raw_password) < 6) $formError = 'Password must be at least 6 characters.';
        elseif ($raw_password !== $confirm_password) $formError = 'Passwords do not match.'; // Check password confirmation
        elseif (empty($contact)) $formError = 'Contact number is required.';
        elseif (!empty($dob)) { // Validate date format only if provided
            $d = DateTime::createFromFormat('Y-m-d', $dob);
            if (!$d || $d->format('Y-m-d') !== $dob) {
                 $formError = 'Invalid Date of Birth format (use YYYY-MM-DD).';
            }
        } // Note: Removed 'required' check for DOB based on schema allowing NULL
        elseif (empty($street)) $formError = 'Street Address is required.';
        elseif (empty($barangay)) $formError = 'Barangay is required.';
        elseif (empty($city)) $formError = 'City is required.';
        elseif (empty($province)) $formError = 'Province is required.';
        elseif (empty($zipcode) || !preg_match('/^\d{4,10}$/', $zipcode)) $formError = 'Valid Zip Code (4-10 digits) is required.';
        // Add more specific validation (e.g., username format) if needed

        // --- Check for Duplicates (Only if basic validation passed) ---
        if (empty($formError)) {
            try {
                // Check against the Users table
                $check_sql = "SELECT Email, Username, Contact_number FROM Users WHERE Email = :email OR Username = :username OR Contact_number = :contact LIMIT 1"; // FIXED: Users table
                $stmt_check = $pdo->prepare($check_sql);
                // Use different value for contact check if empty to avoid matching NULLs accidentally
                $contactCheckValue = !empty($contact) ? $contact : uniqid('__no_match__', true);
                $stmt_check->execute([
                    ':email' => $email,
                    ':username' => $username,
                    ':contact' => $contactCheckValue
                ]);
                $duplicate = $stmt_check->fetch();

                if ($duplicate) {
                    $duplicate_fields = [];
                    if ($duplicate['Email'] === $email) $duplicate_fields[] = "Email";
                    if ($duplicate['Username'] === $username) $duplicate_fields[] = "Username";
                    // Only report contact duplicate if a non-empty contact was submitted and matched
                    if (!empty($contact) && isset($duplicate['Contact_number']) && $duplicate['Contact_number'] === $contact) {
                         $duplicate_fields[] = "Contact Number";
                    }
                    if (!empty($duplicate_fields)) { // Check if any field actually matched
                        $field_list = implode(" / ", $duplicate_fields);
                        $formError = "$field_list already exists. Please use different information or sign in.";
                    }
                }
            } catch (PDOException $e) {
                error_log("Sign Up Duplicate Check Error: " . $e->getMessage());
                $formError = "An error occurred checking existing details. Please try again.";
            }
        }

        // --- Process Insertion (Only if validation passed and no duplicates) ---
        if (empty($formError)) {
            try {
                $pdo->beginTransaction(); // Start transaction

                // Hash the password securely
                $hashed_password = password_hash($raw_password, PASSWORD_DEFAULT);
                if ($hashed_password === false) {
                    // This should rarely fail if PHP hashing setup is correct
                    throw new Exception("Password hashing failed internally.");
                }

                // Insert into Users table (using correct columns)
                $insert_user = "INSERT INTO Users (UserTypeID, First_name, Last_name, Email, Password_hash, Username, Contact_number, Date_of_birth, IsActive)
                                VALUES (:user_type_id, :first, :last, :email, :password_hash, :username, :contact, :dob, TRUE)"; // FIXED: Users, Password_hash, added UserTypeID, IsActive=TRUE
                $user_stmt = $pdo->prepare($insert_user);
                $user_inserted = $user_stmt->execute([
                    ':user_type_id' => $customerUserTypeId, // Set the user type
                    ':first' => $first,
                    ':last' => $last,
                    ':email' => $email,
                    ':password_hash' => $hashed_password, // Use the correct parameter name
                    ':username' => $username,
                    ':contact' => $contact ?: null, // Store NULL if empty
                    ':dob' => $dob ?: null // Store NULL if empty
                ]);

                if ($user_inserted) {
                    $user_id = $pdo->lastInsertId(); // Get the new UserID

                    // Insert into AddressTable (using correct UserID column)
                    $insert_address = "INSERT INTO AddressTable (UserID, Street_Address, Barangay, City, Province, Zip_code)
                                       VALUES (:user_id, :street, :barangay, :city, :province, :zipcode)"; // FIXED: UserID
                    $addr_stmt = $pdo->prepare($insert_address);
                    $address_inserted = $addr_stmt->execute([
                        ':user_id' => $user_id, // Use the newly inserted UserID
                        ':street' => $street,
                        ':barangay' => $barangay,
                        ':city' => $city,
                        ':province' => $province,
                        ':zipcode' => $zipcode
                    ]);

                    if ($address_inserted) {
                        $pdo->commit(); // Commit transaction only if BOTH inserts succeed

                        // Automatically log the user in after successful signup
                        session_regenerate_id(true); // Enhance security
                        $_SESSION['user_id'] = $user_id; // Use the correct key UserID
                        $_SESSION['username'] = $username;
                        $_SESSION['user_type_id'] = $customerUserTypeId; // Store user type

                        // Optional: Set a success flash message for the next page
                        $_SESSION['signup_success'] = "Account created successfully! Welcome, " . htmlspecialchars($first) . "!";

                        header("Location: page1.php"); // Redirect to user dashboard/home
                        exit();
                    } else {
                        // If address insert fails (less likely with correct schema)
                        throw new Exception("User account created, but failed to save address information.");
                    }
                } else {
                    throw new Exception("Failed to create user account.");
                }

            } catch (Exception $e) {
                 if ($pdo->inTransaction()) {
                     $pdo->rollBack(); // Rollback on any error during transaction
                 }
                 error_log("Sign Up Insertion/Transaction Error: " . $e->getMessage());
                 // Improve user message slightly
                 if (stripos($e->getMessage(), 'duplicate entry') !== false) {
                     $formError = "An account with that email, username, or contact number might already exist.";
                 } else {
                     $formError = "Registration failed due to a server error. Please try again later.";
                     // $formError = "Registration failed: " . $e->getMessage(); // Option: show specific error (less user-friendly)
                 }
                 // Keep $formValues populated to redisplay form with user's input
            }
        } // End if empty($formError) for insertion block
    } // End if POST

} catch (PDOException $e) {
    $dbError = "Database Connection failed. Please check configuration or contact support.";
    error_log("Sign Up DB Connection Error: " . $e->getMessage());
    // Prevent form submission if DB connection fails outright
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Sign Up - ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"> <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"> <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="css/signUp.css"> </head>
<body class="bg-body-tertiary">

    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-10 col-lg-9 col-xl-8">

                 <div class="text-center mb-4">
                    <a href="Home2.php"> <img src="pics/darkgraylogo.png" alt="ABC|DB Logo" width="72">
                    </a>
                 </div>

                <div class="card signup-card">
                    <div class="card-header">
                        <h2 class="card-title mb-0"><i class="bi bi-person-plus-fill"></i> Create Your Account</h2>
                    </div>
                    <div class="card-body p-4 p-md-5">

                        <?php if (!empty($formError)): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($formError, ENT_QUOTES, 'UTF-8') ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>
                         <?php if (!empty($dbError)): ?>
                            <div class="alert alert-danger" role="alert">
                                <i class="bi bi-exclamation-octagon-fill me-2"></i><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        <?php endif; ?>

                        <form action="signUp.php" method="POST" class="needs-validation" novalidate>
                             <div class="row g-3">

                                <h5 class="form-section-title col-12">User Information</h5>

                                <div class="col-md-6">
                                    <label for="first_name" class="form-label">First Name</label>
                                    <input type="text" id="first_name" name="first_name" class="form-control" required maxlength="50" value="<?= htmlspecialchars($formValues['first_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                    <div class="invalid-feedback">Please enter your first name.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="last_name" class="form-label">Last Name</label>
                                    <input type="text" id="last_name" name="last_name" class="form-control" required maxlength="50" value="<?= htmlspecialchars($formValues['last_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                     <div class="invalid-feedback">Please enter your last name.</div>
                                </div>
                                <div class="col-md-6">
                                     <label for="dob" class="form-label">Date of Birth</label>
                                     <input type="date" id="dob" name="dob" class="form-control" value="<?= htmlspecialchars($formValues['dob'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                     <div class="invalid-feedback">Please enter a valid date of birth.</div>
                                </div>
                                <div class="col-md-6">
                                     <label for="contact_number" class="form-label">Contact Number (e.g., 09xxxxxxxxx)</label>
                                     <input type="tel" id="contact_number" name="contact_number" class="form-control" required pattern="^(09|\+639)\d{9}$" title="Philippine Mobile Number (e.g., 09171234567 or +639171234567)" value="<?= htmlspecialchars($formValues['contact_number'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                     <div class="invalid-feedback">Please enter a valid PH mobile number (e.g., 09171234567).</div>
                                </div>


                                <h5 class="form-section-title col-12 mt-4">Account Details</h5>

                                <div class="col-md-6">
                                    <label for="email" class="form-label">Email Address</label>
                                    <input type="email" id="email" name="email" class="form-control" required maxlength="100" value="<?= htmlspecialchars($formValues['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                     <div class="invalid-feedback">Please enter a valid email address.</div>
                                </div>
                                 <div class="col-md-6">
                                    <label for="username" class="form-label">Username</label>
                                    <input type="text" id="username" name="username" class="form-control" required maxlength="50" pattern="^[a-zA-Z0-9_]+$" title="Username can only contain letters, numbers, and underscores." value="<?= htmlspecialchars($formValues['username'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                    <div class="invalid-feedback">Please choose a valid username (letters, numbers, underscore only).</div>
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
                                     <input type="text" id="street" name="street" class="form-control" required maxlength="150" value="<?= htmlspecialchars($formValues['street'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                      <div class="invalid-feedback">Please enter your street address.</div>
                                </div>
                                <div class="col-md-6">
                                     <label for="barangay" class="form-label">Barangay</label>
                                     <input type="text" id="barangay" name="barangay" class="form-control" required maxlength="50" value="<?= htmlspecialchars($formValues['barangay'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                      <div class="invalid-feedback">Please enter your barangay.</div>
                                </div>
                                <div class="col-md-6">
                                     <label for="city" class="form-label">City / Municipality</label>
                                     <input type="text" id="city" name="city" class="form-control" required maxlength="50" value="<?= htmlspecialchars($formValues['city'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                      <div class="invalid-feedback">Please enter your city/municipality.</div>
                                </div>
                                <div class="col-md-6">
                                     <label for="province" class="form-label">Province</label>
                                     <input type="text" id="province" name="province" class="form-control" required maxlength="50" value="<?= htmlspecialchars($formValues['province'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                     <div class="invalid-feedback">Please enter your province.</div>
                                </div>
                                <div class="col-md-6">
                                     <label for="zipcode" class="form-label">Zip Code</label>
                                     <input type="text" id="zipcode" name="zipcode" class="form-control" required pattern="\d{4,10}" title="Zip code should be 4 to 10 digits." maxlength="10" value="<?= htmlspecialchars($formValues['zipcode'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                      <div class="invalid-feedback">Please enter a valid zip code (4-10 digits).</div>
                                </div>

                                <div class="col-12 mt-4">
                                    <button type="submit" class="btn btn-success w-100 btn-lg" <?= !$pdo ? 'disabled' : '' ?>>
                                        Create Account
                                    </button>
                                </div>
                             </div> </form>

                        <hr class="my-4">

                        <div class="text-center">
                            <p class="mb-1">Already have an account?</p>
                            <a href="signIn.php" class="btn btn-outline-secondary btn-sm">Sign In Instead</a>
                             | <a href="Home2.php" class="btn btn-link btn-sm">Back to Home</a>
                        </div>

                    </div> </div> <p class="mt-4 mb-3 text-body-secondary text-center">&copy; <?= date("Y"); ?> ABC|DB</p>
            </div> </div> </div> <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <script>
      // Standard Bootstrap validation script (IIFE)
      (() => {
        'use strict'
        const forms = document.querySelectorAll('.needs-validation')
        Array.from(forms).forEach(form => {
          form.addEventListener('submit', event => {
            // Add custom password match validation
            const password = form.querySelector('#password');
            const confirmPassword = form.querySelector('#confirm_password');
            if (password && confirmPassword && password.value !== confirmPassword.value) {
                 confirmPassword.setCustomValidity('Passwords do not match.'); // Set error
            } else if (confirmPassword) {
                 confirmPassword.setCustomValidity(''); // Clear error if they match
            }

            // Proceed with standard Bootstrap validation
            if (!form.checkValidity()) {
              event.preventDefault()
              event.stopPropagation()
            }
            form.classList.add('was-validated')
          }, false)
        })

         // Clear password match validity on input change for confirm password
        const confirmPasswordInput = document.getElementById('confirm_password');
        if(confirmPasswordInput) {
            confirmPasswordInput.addEventListener('input', () => {
                confirmPasswordInput.setCustomValidity(''); // Clear custom error on input
            });
        }
        const passwordInput = document.getElementById('password');
         if(passwordInput && confirmPasswordInput) {
             passwordInput.addEventListener('input', () => {
                 // If confirm password already has a value, trigger its validation check again
                 if (confirmPasswordInput.value !== '') {
                     if (passwordInput.value !== confirmPasswordInput.value) {
                         confirmPasswordInput.setCustomValidity('Passwords do not match.');
                     } else {
                         confirmPasswordInput.setCustomValidity('');
                     }
                 }
             });
         }

      })()
    </script>
</body>
</html>
<?php
// Close connection at the very end
if ($pdo) { $pdo = null; }
?>