<?php
session_start();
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

    if (isset($_GET['fetch']) && $_GET['fetch'] === 'true') {
    $conn = new mysqli($host, $username, $password, $database);
    if ($conn->connect_error) {
        die(json_encode(["error" => "Connection failed"]));
    }

    $category_id = 1;
    $searchTerm = $_GET['q'] ?? '';
    $searchTerm = "%" . $conn->real_escape_string($searchTerm) . "%";

    $sql = "SELECT p.Product_ID, p.Product_name, p.Price, i.Img_1, i.Img_2, i.Img_3, i.Img_4
            FROM ProductTable p
            LEFT JOIN ImageTable i ON p.Product_ID = i.Product_ID
            WHERE p.Category_ID = ? AND p.Product_name LIKE ?";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("is", $category_id, $searchTerm);
    $stmt->execute();
    $result = $stmt->get_result();

    $products = [];
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }

    $stmt->close();
    $conn->close();

    header('Content-Type: application/json');
    echo json_encode($products);
    exit;
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>ABC|DB - Action Camera </title>
    <link rel="stylesheet" href="css/pages.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
</head>


<body>
    <header>
        <form id="searchForm" style="float: right; margin-right: 20px;">
                <input type="text" id="searchInput" placeholder="Search products..." />
                <button type="submit"><i class="bi bi-search"></i></button>
            </form><i class="bi bi-cart"></i>
        <a href="index.php" class="cartButton"> Cart</a>
        <i class="bi bi-person-fill"></i>
        <a href="userAcc.php" class="accButton"> Account</a>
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
    <script>
        document.getElementById("searchForm").addEventListener("submit", function (e) {
            e.preventDefault();
            const query = document.getElementById("searchInput").value;

            fetch(`<?php echo $_SERVER['PHP_SELF']; ?>?fetch=true&q=${encodeURIComponent(query)}`)
                .then(response => response.json())
                .then(data => {
                    const container = document.querySelector(".container");
                    container.innerHTML = ""; // Clear old results

                    data.forEach(product => {
                        const images = [product.Img_1, product.Img_2, product.Img_3, product.Img_4].filter(Boolean);
                        const imgJSON = JSON.stringify(images).replace(/"/g, '&quot;');

                        const card = document.createElement("div");
                        card.className = "card";
                        card.setAttribute("onclick", `openModal(${imgJSON})`);
                        card.innerHTML = `
                            <img src="pics/${product.Img_1}" alt="${product.Product_name}">
                            <h3>${product.Product_name}</h3>
                            <p class='price'>Price: ₱${parseFloat(product.Price).toFixed(2)}</p>
                        `;
                        container.appendChild(card);
                    });
                })
                .catch(error => {
                    console.error("Error:", error);
                });
        });
    </script>

</body>
</html>
