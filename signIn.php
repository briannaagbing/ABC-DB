<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL); // Keep uncommented during debugging
// ini_set('display_errors', 1); // Keep uncommented during debugging
// ***************************************************************

// Make sure session is started BEFORE any output
if (session_status() == PHP_SESSION_NONE) { // Ensure session_start() is called only once
    session_start();
}

// --- Configuration ---
$host = "localhost";
$db = "ABC_DB"; // Your database name
$user = "root"; // Your database username
$pass = "";     // Your database password
$error = null; // Initialize error variable
$lockoutDuration = 600; // 10 minutes lockout (600 seconds)
$maxLoginAttempts = 10; // Allow 10 attempts before lockout

// Define UserTypeIDs (good practice to define them, makes code clearer)
$adminUserTypeId = 1;
$page1UserTypeId = 2; // This is the UserTypeID that should access page1.php (presumably your customer type for checkout)

// --- Login Attempt / Lockout Handling ---
// Initialize session variables if they don't exist
$_SESSION['login_attempts'] = $_SESSION['login_attempts'] ?? 0;
$_SESSION['lockout_time'] = $_SESSION['lockout_time'] ?? null;

$isLockedOut = false;
// Check if currently locked out
if ($_SESSION['lockout_time'] !== null) {
    $elapsed = time() - $_SESSION['lockout_time'];
    if ($elapsed < $lockoutDuration) {
        $remaining = $lockoutDuration - $elapsed;
        $error = "Too many failed login attempts. Please try again in " . ceil($remaining / 60) . " minute(s).";
        $isLockedOut = true; // Prevent login attempt below
    } else {
        // Lockout expired, reset counters
        $_SESSION['login_attempts'] = 0;
        $_SESSION['lockout_time'] = null;
    }
}
// Also check if attempts limit was just reached (edge case for immediate lockout message)
elseif ($_SESSION['login_attempts'] >= $maxLoginAttempts && !isset($_SESSION['lockout_time'])) { // Ensure lockout_time isn't already set
     $_SESSION['lockout_time'] = time(); // Start lockout now
     $error = "Too many failed login attempts. Please try again in " . ceil($lockoutDuration / 60) . " minute(s).";
     $isLockedOut = true;
}


// --- Database Connection and Login Logic ---
// Only proceed if not locked out
if (!$isLockedOut) {
    $pdo = null; // Initialize PDO variable outside try block
    try {
        // Establish PDO connection
        $dsn = "mysql:host=$host;dbname=$db;charset=utf8mb4";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        $pdo = new PDO($dsn, $user, $pass, $options);

        // Process form submission
        if ($_SERVER["REQUEST_METHOD"] == "POST") {
            $username_input = trim($_POST['username'] ?? '');
            $raw_password = $_POST['password'] ?? ''; // Get raw password from form

            if (empty($username_input) || empty($raw_password)) {
                 $error = "Username and password are required.";
            } else {
                // --- SINGLE QUERY to Users table ---
                // MODIFIED: Added First_name and Last_name to the SELECT statement
                $stmt = $pdo->prepare("SELECT UserID, Username, Password_hash, UserTypeID, First_name, Last_name
                                       FROM Users
                                       WHERE Username = :username AND IsActive = TRUE");
                $stmt->bindParam(':username', $username_input, PDO::PARAM_STR);
                $stmt->execute();
                $user = $stmt->fetch();

                $loginSuccess = false; // Flag to track successful login

                if ($user) {
                    // --- User found and is active, verify password ---
                    if (password_verify($raw_password, $user['Password_hash'])) {
                        // --- Password Matches! ---
                        $loginSuccess = true; // Mark login as successful (password-wise)

                        // Reset lockout attempts on successful login
                        $_SESSION['login_attempts'] = 0;
                        $_SESSION['lockout_time'] = null;

                        // Regenerate session ID for security (prevents session fixation)
                        session_regenerate_id(true);

                        // Store user info in session
                        $_SESSION['user_id'] = $user['UserID'];
                        $_SESSION['username'] = $user['Username'];
                        $_SESSION['user_type_id'] = $user['UserTypeID'];
                        // MODIFIED: Store First_name and Last_name in session
                        $_SESSION['user_firstname'] = $user['First_name'];
                        $_SESSION['user_lastname'] = $user['Last_name'];


                        // --- Redirect based on UserTypeID ---
                        if ($user['UserTypeID'] == $adminUserTypeId) {
                            // Redirect Admins to their dashboard
                            header("Location: adminHome.php");
                            exit();
                        } elseif ($user['UserTypeID'] == $page1UserTypeId) {
                            // Redirect UserType 2 (Customers) to page1.php (or a customer dashboard/home)
                            header("Location: page1.php"); // Assuming page1.php is the customer landing page
                            exit();
                        } else {
                            // Authenticated, but not an admin and not type 2.
                            // What to do? You could redirect to a generic "my account" page,
                            // or display an error on the login page.
                            // For this example, let's show an error on the login page.
                            // The session is set, so they are "logged in" but have no specific landing page from here.
                            $error = "Login successful, but your account type does not have a designated page. Please contact support.";
                            // No exit() here, so the login page will re-render with this error.
                            // $loginSuccess remains true, so it won't trigger "incorrect password" logic.
                        }
                    }
                }

                // --- Login Failed (or password correct but no redirect occurred for other user types) ---
                if (!$loginSuccess) { // This will trigger if $user is false OR password_verify is false
                    $error = $error ?: "Incorrect username or password."; // Use existing error if set (e.g., by non-redirected user type), otherwise generic
                    $_SESSION['login_attempts']++;

                    if ($_SESSION['login_attempts'] >= $maxLoginAttempts && !isset($_SESSION['lockout_time'])) {
                         $_SESSION['lockout_time'] = time();
                         $remaining = $lockoutDuration;
                         $error = "Too many failed login attempts. Please try again in " . ceil($remaining / 60) . " minute(s).";
                         $isLockedOut = true;
                     }
                }
            }
        }

    } catch (PDOException $e) {
        error_log("Sign In DB Error: " . $e->getMessage());
        $error = "An error occurred connecting to the database. Please try again later.";
    } finally {
        if ($pdo) {
             $pdo = null;
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="css/signIn.css">
</head>
<body class="d-flex align-items-center min-vh-100 py-4 bg-body-tertiary">

    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-7 col-lg-6 col-xl-5">

                 <div class="text-center mb-4">
                    <a href="Home2.php">
                        <img src="pics/darkgraylogo.png" alt="ABC|DB Logo" width="72">
                    </a>
                 </div>

                <div class="card login-card">
                    <div class="card-header">
                         <h3 class="card-title mb-0"><i class="bi bi-box-arrow-in-right"></i> Sign In</h3>
                    </div>
                    <div class="card-body p-4">

                        <?php if (!empty($error)): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="<?= htmlspecialchars($_SERVER["PHP_SELF"]); ?>" novalidate>
                            <div class="form-floating mb-3">
                                <input type="text" class="form-control <?= (!empty($error) && strpos($error, 'Username') !== false && isset($_POST['username'])) ? 'is-invalid' : '' ?>" id="username" name="username" placeholder="Username" required value="<?= htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <label for="username">Username</label>
                            </div>

                            <div class="form-floating mb-3">
                                <input type="password" class="form-control <?= (!empty($error) && (strpos($error, 'password') !== false || strpos($error, 'Password') !== false) ) ? 'is-invalid' : '' ?>" id="password" name="password" placeholder="Password" required>
                                <label for="password">Password</label>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 btn-lg" <?= $isLockedOut ? 'disabled' : '' ?>>
                               Sign In
                            </button>
                        </form>

                        <hr class="my-4">

                        <div class="text-center">
                            <p class="mb-1">Don't have an account yet?</p>
                            <a href="signUp.php" class="btn btn-outline-secondary btn-sm">Sign Up Now</a>
                             | <a href="Home2.php" class="btn btn-link btn-sm">Back to Home</a>
                        </div>

                    </div>
                </div>
                <p class="mt-4 mb-3 text-body-secondary text-center">&copy; <?= date("Y"); ?> ABC|DB</p>

            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>