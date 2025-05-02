<?php
session_start(); // Keep session start if needed for login checks

// Define links for image buttons (checks if user is logged in)
// Use a more structured way to define sections
$homeSections = [
    ['img' => 'pics/actionHome.png', 'alt' => 'Action Camera', 'text' => 'Shop Action Camera', 'link' => (isset($_SESSION['user_id']) ? 'page1.php' : 'signIn.php')],
    ['img' => 'pics/digitalHome.png', 'alt' => 'Digital Camera', 'text' => 'Shop Digital Camera', 'link' => (isset($_SESSION['user_id']) ? 'page2.php' : 'signIn.php')],
    ['img' => 'pics/filmHome.png', 'alt' => 'Film Camera', 'text' => 'Shop Film Camera', 'link' => (isset($_SESSION['user_id']) ? 'page3.php' : 'signIn.php')],
    ['img' => 'pics/proHome.png', 'alt' => 'Professional Camera', 'text' => 'Shop Professional Camera', 'link' => (isset($_SESSION['user_id']) ? 'page4.php' : 'signIn.php')],
    ['img' => 'pics/sbHome.png', 'alt' => 'Studio and Broadcast', 'text' => 'Shop Studio and Broadcast', 'link' => (isset($_SESSION['user_id']) ? 'page5.php' : 'signIn.php')],
    ['img' => 'pics/accHome.png', 'alt' => 'Accessories', 'text' => 'Shop Accessories', 'link' => (isset($_SESSION['user_id']) ? 'page6.php' : 'signIn.php')],
];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ABC|DB - Home</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
        /* --- Base Styles --- */
        html {
            box-sizing: border-box;
        }
        *, *:before, *:after {
            box-sizing: inherit;
        }
        body {
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            /* Using a common system font stack */
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif, "Apple Color Emoji", "Segoe UI Emoji", "Segoe UI Symbol";
            background-color: #f0f2f5; /* Slightly lighter background */
            color: #1c1e21; /* Darker text */
            line-height: 1.5;
        }

        /* --- Main Content Wrapper --- */
        .main-content {
            flex-grow: 1; /* Allows footer to stick to bottom */
            width: 100%;
        }

        /* --- Image Section Styles --- */
        .image-section {
            position: relative; /* For positioning the overlay/button */
            display: block; /* Each section takes full width */
            width: 100%;
            overflow: hidden; /* Important for zoom effect */
            background-color: #000; /* Background while image loads or if transparent */
        }

        .image-section img {
            width: 100%;
            height: auto; /* Maintain aspect ratio */
            display: block; /* Remove extra space below image */
            transition: transform 0.6s cubic-bezier(0.25, 0.46, 0.45, 0.94), /* Smoother, slightly longer zoom */
                        filter 0.5s ease-out; /* Smoother filter transition */
            backface-visibility: hidden; /* Improve rendering during transform */
        }

        .image-section .content-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(rgba(0,0,0,0.1), rgba(0,0,0,0.5)); /* Subtle gradient overlay */
            display: flex;
            justify-content: center;
            align-items: center;
            opacity: 0; /* Hidden initially */
            transition: opacity 0.5s ease-out; /* Smooth fade-in for overlay */
            pointer-events: none; /* Allow clicks to pass through to link */
        }

        .image-section .overlay-button {
            padding: 14px 38px; /* Adjusted padding */
            font-size: 22px; /* Adjusted size */
            font-weight: 600; /* Adjusted weight */
            background-color: rgba(46, 46, 46, 0.85); /* Darker semi-transparent */
            color: white;
            border: 1px solid rgba(255, 255, 255, 0.6); /* Slightly more visible border */
            border-radius: 50px; /* Fully rounded */
            cursor: pointer; /* Hand cursor on button */
            font-family: inherit; /* Use body font */
            text-align: center;
            white-space: nowrap;
            transform: translateY(20px); /* Start slightly lower */
            transition: transform 0.4s ease-out, /* Button slide-up */
                        background-color 0.3s ease,
                        border-color 0.3s ease,
                        box-shadow 0.3s ease;
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
            pointer-events: auto; /* Button itself IS clickable now */
        }

        /* Hover effects triggered by hovering the container */
        .image-section:hover img {
            transform: scale(1.03); /* Slightly less zoom */
            filter: brightness(0.6); /* Darken more on hover */
        }
        .image-section:hover .content-overlay {
            opacity: 1; /* Fade in overlay */
        }
        .image-section:hover .overlay-button {
            transform: translateY(0); /* Slide button up */
        }

        .image-section .overlay-button:hover { /* Button specific hover */
             background-color: rgba(60, 60, 60, 0.95);
             border-color: rgba(255, 255, 255, 0.8);
             box-shadow: 0 4px 10px rgba(0,0,0,0.3);
        }

        /* Link style - remove default */
        a.image-link {
            text-decoration: none;
            color: inherit; /* Inherit color */
            display: block; /* Ensure link covers area if needed, though button is main target now */
        }


        /* --- Footer Styles --- */
        footer {
            background-color: #2e2e2e;
            color: #ccc; /* Lighter footer text */
            text-align: center;
            padding: 15px 10px; /* Adjusted padding */
            width: 100%;
            font-size: 14px;
            margin-top: auto; /* Pushes footer down */
            flex-shrink: 0; /* Prevent footer from shrinking */
        }
         footer p {
             margin: 0;
         }

        /* --- Responsive Adjustments --- */
         @media (max-width: 768px) {
             .image-section .overlay-button { font-size: 18px; padding: 10px 30px; }
         }
         @media (max-width: 480px) {
             .image-section .overlay-button { font-size: 16px; padding: 8px 25px; }
         }

    </style>
</head>
<body>

    <div class="main-content">
        <?php foreach ($homeSections as $section): ?>
            <section class="image-section">
                <a href="<?= $section['link'] ?>" class="image-link" aria-label="<?= htmlspecialchars($section['text']) ?>">
                    <img src="<?= htmlspecialchars($section['img']) ?>" alt="<?= htmlspecialchars($section['alt']) ?>">
                    <div class="content-overlay">
                         <button class="overlay-button" type="button"><?= htmlspecialchars($section['text']) ?></button>
                    </div>
                </a>
            </section>
        <?php endforeach; ?>
    </div> <footer>
        <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved.</p>
    </footer>

</body>
</html>