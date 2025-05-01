<?php
session_start();

// --- Configuration ---
$host = "localhost";
$db = "ABC_DB";
$user = "root";
$pass = "";
$error = null; // Initialize error variable
$lockoutDuration = 600; // 10 minutes lockout
$maxLoginAttempts = 10; // Allow 10 attempts

// --- Login Attempt / Lockout Handling ---
$_SESSION['login_attempts'] = $_SESSION['login_attempts'] ?? 0;
$_SESSION['lockout_time'] = $_SESSION['lockout_time'] ?? null;

$isLockedOut = false;
if ($_SESSION['login_attempts'] >= $maxLoginAttempts) {
    if ($_SESSION['lockout_time'] === null) {
        // Start lockout if just reached limit
        $_SESSION['lockout_time'] = time();
    }
    $elapsed = time() - $_SESSION['lockout_time'];
    if ($elapsed < $lockoutDuration) {
        $remaining = $lockoutDuration - $elapsed;
        $error = "Too many failed login attempts. Please try again in " . ceil($remaining / 60) . " minute(s).";
        $isLockedOut = true; // Prevent login attempt below
    } else {
        // Lockout expired, reset
        $_SESSION['login_attempts'] = 0;
        $_SESSION['lockout_time'] = null;
    }
}

// --- Database Connection and Login Logic ---
if (!$isLockedOut) { // Only proceed if not locked out
    try {
        $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        if ($_SERVER["REQUEST_METHOD"] == "POST") {
            $username_input = trim($_POST['username'] ?? '');
            $raw_password = $_POST['password'] ?? ''; // Get raw password

            if (empty($username_input) || empty($raw_password)) {
                 $error = "Username and password are required.";
            } else {
                // Check AdminTable first
                $stmt = $pdo->prepare("SELECT Admin_ID, Admin_username, Admin_password_hash FROM AdminTable WHERE Admin_username = ?");
                $stmt->execute([$username_input]);
                $admin = $stmt->fetch();

                if ($admin) {
                    // Verify HASHED admin password
                    if (password_verify($raw_password, $admin['Admin_password_hash'])) {
                        // Admin Login Successful
                        session_regenerate_id(true); // Prevent session fixation
                        $_SESSION['admin_id'] = $admin['Admin_ID'];
                        $_SESSION['admin_username'] = $admin['Admin_username'];
                        $_SESSION['login_attempts'] = 0; // Reset attempts on success
                        $_SESSION['lockout_time'] = null;
                        header("Location: adminHome.php"); // Redirect to admin dashboard
                        exit();
                    } else {
                        $error = "Incorrect username or password."; // Generic error for admins
                    }
                } else {
                    // Check UserTable if not an admin
                    $stmt = $pdo->prepare("SELECT User_ID, Username, Password AS Password_hash FROM UserTable WHERE Username = ?"); // Assuming 'Password' column stores the hash
                    $stmt->execute([$username_input]);
                    $user = $stmt->fetch();

                    if ($user) {
                        // Verify HASHED user password
                        if (password_verify($raw_password, $user['Password_hash'])) {
                             // User Login Successful
                             session_regenerate_id(true);
                            $_SESSION['user_id'] = $user['User_ID'];
                            $_SESSION['username'] = $user['Username'];
                            $_SESSION['login_attempts'] = 0; // Reset attempts on success
                            $_SESSION['lockout_time'] = null;
                            header("Location: page1.php"); // Redirect to user page (e.g., page1)
                            exit();
                        } else {
                            $error = "Incorrect username or password."; // Generic error
                        }
                    } else {
                        $error = "Incorrect username or password."; // Generic error
                    }
                }

                // If login failed (either type)
                if (isset($error)) {
                     $_SESSION['login_attempts']++;
                     // Start lockout immediately if max attempts reached
                    if ($_SESSION['login_attempts'] >= $maxLoginAttempts) {
                         $_SESSION['lockout_time'] = time();
                         $remaining = $lockoutDuration;
                         $error = "Too many failed login attempts. Please try again in " . ceil($remaining / 60) . " minute(s).";
                     }
                }
            }
        }
    } catch (PDOException $e) {
        error_log("Sign In DB Error: " . $e->getMessage()); // Log actual error
        $error = "An error occurred. Please try again later."; // User-friendly error
    }
} // End if !$isLockedOut

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
        /* Ensure html/body have height */
        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
        }
        /* Minimal custom styles */
        body {
            background-color: #f0f2f5; /* Lighter background */
        }
        .login-card {
            max-width: 450px; /* Max width for the card */
            /* REMOVED margin-top: 5vh; */
             box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            border-radius: 0.5rem;
            margin: 0 auto; /* Center horizontally */
        }
         .card-header {
             background-color: #2e2e2e;
             color: white;
             text-align: center;
             padding-top: 1.2rem;
             padding-bottom: 1.2rem;
             border-bottom: 0;
         }
         .card-title i {
             font-size: 1.8rem;
             vertical-align: middle;
             margin-right: 10px;
         }
          .btn-primary {
            background-color: #343a40; /* Dark button */
            border-color: #343a40;
          }
          .btn-primary:hover {
            background-color: #23272b;
             border-color: #1d2124;
          }
    </style>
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
                                <?= htmlspecialchars($error) ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="signIn.php" novalidate>
                            <div class="form-floating mb-3">
                                <input type="text" class="form-control" id="username" name="username" placeholder="Username" required value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                                <label for="username">Username</label>
                            </div>

                            <div class="form-floating mb-3">
                                <input type="password" class="form-control" id="password" name="password" placeholder="Password" required>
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
                 <p class="mt-4 mb-3 text-body-secondary text-center">&copy; <?php echo date("Y"); ?> ABC|DB</p>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>