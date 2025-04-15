<?php
    // Database credentials
    $host = "localhost";
    $username = "root";
    $password = "";
    $database = "ABC_DB";

    // Create connection
    $conn = new mysqli($host, $username, $password, $database);
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }

    // Query to get products and their images for Category_ID = 1
    $category_id = 1;
    $sql = "SELECT p.Product_ID, p.Product_name, p.Price, i.Img_1, i.Img_2, i.Img_3, i.Img_4
            FROM ProductTable p
            LEFT JOIN ImageTable i ON p.Product_ID = i.Product_ID
            WHERE p.Category_ID = ?
            ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $category_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $products = [];

    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }

    $stmt->close();
    $conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>ABC|DB - Action Camera </title>
    <link rel="stylesheet" href="css/pages.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body { 
            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; 
            margin: 0; 
            padding: 0; 
        }
        header, footer {
            background-color: #5f6c5a;
            color: white;
            text-align: center;
            padding: 30px 0;
            position: fixed;
            left: 0;
            width: 100%;
            z-index: 1000;
        }
        header { top: 0; }
        footer { bottom: 0; padding: 3px 0; }
        .sidenav {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: 180px;
            background-color: #5f6c5a;
            padding-top: 50px;
            overflow-x: hidden;
            z-index: 2000;
        }
        .sidenav a {
            padding: 10px 15px;
            text-decoration: none;
            font-size: 18px;
            color: white;
            display: block;
        }
        .sidenav a:hover { background-color: #575757; }
        .main {
            margin-left: 210px;
            padding: 100px 20px 40px;
            box-sizing: border-box;
        }
        .logo { width: 150px; margin: 0 auto; display: block; padding-bottom: 20px; }
        .container {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
        }
        .card {
            border: 1px solid #ddd;
            padding: 20px;
            border-radius: 10px;
            width: calc(33.33% - 20px);
            box-sizing: border-box;
            cursor: pointer;
            transition: transform 0.2s ease;
        }
        .card:hover { transform: scale(1.03); }
        .card img { width: 100%; height: auto; }
        .price { font-weight: bold; color: #d9534f; }

        #modal {
            display: none;
            position: fixed;
            top: 50%; left: 50%;
            transform: translate(-50%, -50%);
            width: 80%;
            max-width: 900px;
            background: #fff;
            padding: 30px;
            box-shadow: 0 0 15px rgba(0,0,0,0.6);
            border-radius: 12px;
            z-index: 5000;
            text-align: center;
        }
        #modal img {
            width: 100%;
            max-height: 400px;
            object-fit: contain;
            border-radius: 8px;
        }
        #closeModal {
            position: absolute;
            top: 15px;
            right: 20px;
            font-size: 28px;
            cursor: pointer;
            color: #555;
        }
        #carousel-controls button {
            padding: 8px 15px;
            font-size: 16px;
            margin: 0 10px;
            cursor: pointer;
            border: none;
            background-color: #5f6c5a;
            color: white;
            border-radius: 5px;
        }
        #carousel-controls button:hover {
            background-color: #475243;
        }

        @media (max-width: 768px) {
            .main { margin-left: 0; padding: 100px 10px 40px; }
            .card { width: 100%; }
        }
    </style>
</head>

<body>
<header>
    <i class="bi bi-cart"></i>
    <a href="index.php" class="cartButton">Cart</a>
    <i class="bi bi-person-fill"></i>
    <a href="cart.php" class="accButton">Account</a>
</header>

<div class="sidenav">
    <a href="Home2.php">
        <img src="pics/whitelogo.png" alt="Logo" class="logo"><br>
    </a>
    <?php
    $categories = [
        "Action Camera" => "page1.php",
        "Digital Camera" => "page2.php",
        "Film Camera" => "page3.php",
        "Professional Camera" => "page4.php",
        "Studio and Broadcast" => "page5.php",
        "Accessories" => "page6.php"
    ];
    foreach ($categories as $name => $link) {
        echo "<a href='$link'>$name</a>";
    }
    ?>
</div>

<div class="main">
    <h1>Action Camera</h1>
    <div class="container">
        <?php foreach ($products as $p): ?>
            <?php
            $images = array_filter([
                $p['Img_1'],
                $p['Img_2'],
                $p['Img_3'],
                $p['Img_4']
            ]);
            $jsonImages = htmlspecialchars(json_encode($images), ENT_QUOTES, 'UTF-8');
            ?>
            <div class="card" onclick='openModal(<?php echo $jsonImages; ?>)'>
                <img src="pics/<?php echo $p['Img_1']; ?>" alt="<?php echo htmlspecialchars($p['Product_name']); ?>">
                <h3><?php echo htmlspecialchars($p['Product_name']); ?></h3>
                <p class='price'>Price: ₱<?php echo number_format($p['Price'], 2); ?></p>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Modal -->
<div id="modal">
    <span id="closeModal">&times;</span>
    <img id="carouselImage" src="" alt="Carousel Image">
    <div id="carousel-controls">
        <button onclick="prevImage()">Prev</button>
        <button onclick="nextImage()">Next</button>
    </div>
</div>

<footer>
    <p>&copy; 2025 ABC|DB. All rights reserved.</p>
</footer>

<script>
    const modal = document.getElementById('modal');
    const modalImage = document.getElementById('carouselImage');
    const closeModalBtn = document.getElementById('closeModal');

    let currentImages = [];
    let currentIndex = 0;

    function openModal(images) {
        currentImages = images.map(img => 'pics/' + img);
        currentIndex = 0;
        modalImage.src = currentImages[currentIndex];
        modal.style.display = 'block';
    }

    function closeTheModal() {
        modal.style.display = 'none';
    }

    function nextImage() {
        currentIndex = (currentIndex + 1) % currentImages.length;
        modalImage.src = currentImages[currentIndex];
    }

    function prevImage() {
        currentIndex = (currentIndex - 1 + currentImages.length) % currentImages.length;
        modalImage.src = currentImages[currentIndex];
    }

    closeModalBtn.addEventListener('click', closeTheModal);

    window.addEventListener('click', function (event) {
        if (event.target === modal) {
            closeTheModal();
        }
    });
</script>

</body>
</html>
