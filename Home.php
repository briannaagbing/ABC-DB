<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ABC |DB - Home</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
    body {
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: center;
        height: 100vh;
        margin: 0;
        font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
    }

    header {
        width: 100%;
        padding: 30px 0;
        background-color: #2e2e2e;
        color: white;
        text-align: center;
    }

    nav a {
        margin: 0 15px;
        color: white;
        text-decoration: none;
    }

    main {
        flex: 1;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
    }

    .image-container {
        position: relative;
        display: inline-block;
        transition: transform 0.3s ease, box-shadow 0.3s ease;
    }

    .img:hover {
        transform: translateY(-10px);
        box-shadow: 0 5px 10px rgba(0, 0, 0, 0.2);
        cursor: pointer;
    }

    img {
        max-width: 50%;
        height: auto;
        border-radius: 8px;
        display: block;
        margin: 0 auto;
    }

    .button {
        margin-top: 20px;
        padding: 10px 20px;
        font-size: 20px;
        color: #fff;
        background-color: #2e2e2e;
        border: none;
        border-radius: 50px;
        cursor: pointer;
        text-decoration: none;
        display: inline-block;
        font-weight: normal;
        font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
    }

    .button:hover {
        background-color: #2e2e2e;
    }

    footer {
        width: 100%;
        padding: 3px 0;
        background-color: #2e2e2e;
        color: white;
        text-align: center;
        font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;

    }
</style>
</head>
<body>
    <header>
    </header>

    <main>
        <a href="Home2.php" class="image-container">
            <img src="pics/homepic.png" alt="Placeholder Image">
        </a>
        <a href="Home2.php" class="button">Shop Now →</a>
    </main>

    <footer>
        <p>&copy; 2023 ABC|DB. All rights reserved.</p>
    </footer>
</body>

</html>