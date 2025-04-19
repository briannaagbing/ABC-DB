<?php
session_start();

// Database credentials
$host = "localhost";
$username = "root";
$password = "";
$database = "ABC_DB";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$database;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $category_id = 5;

    // Base query
    $sql = "SELECT p.Product_ID, p.Product_name, p.Price, i.Img_1, i.Img_2, i.Img_3, i.Img_4
            FROM ProductTable p
            LEFT JOIN ImageTable i ON p.Product_ID = i.Product_ID
            WHERE p.Category_ID = :category_id";

    // AJAX Search
    if (isset($_GET['fetch']) && $_GET['fetch'] === 'true') {
        $searchTerm = $_GET['q'] ?? '';
        $searchTerm = "%" . $searchTerm . "%";

        $sql .= " AND p.Product_name LIKE :searchTerm";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':category_id', $category_id, PDO::PARAM_INT);
        $stmt->bindParam(':searchTerm', $searchTerm, PDO::PARAM_STR);
    } else {
        // Standard product list
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':category_id', $category_id, PDO::PARAM_INT);
    }

    $stmt->execute();
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (isset($_GET['fetch']) && $_GET['fetch'] === 'true') {
        header('Content-Type: application/json');
        echo json_encode($products);
        exit;
    }

    } catch (PDOException $e) {
        if (isset($_GET['fetch']) && $_GET['fetch'] === 'true') {
            echo json_encode(["error" => "Connection failed"]);
            exit;
        } else {
            die("Connection failed: " . $e->getMessage());
        }
    }
?>



<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>ABC|DB - Studio and Broadcast </title>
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
        <a href="userCart.php" class="cartButton"> Cart</a>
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
        <h1>Studio and Broadcast</h1>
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
                <div class="card" data-images='<?php echo json_encode($images); ?>'>
                    <img src="pics/<?php echo $p['Img_1']; ?>" alt="<?php echo htmlspecialchars($p['Product_name']); ?>">
                    <h3><?php echo htmlspecialchars($p['Product_name']); ?></h3>
                    <p class='price'>Price: ₱<?php echo number_format($p['Price'], 2); ?></p>
                    <button class="add-to-cart" data-product-id="<?php echo $p['Product_ID']; ?>">Add to Cart</button>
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
    <script>
        document.querySelectorAll('.add-to-cart').forEach(button => {
            button.addEventListener('click', function () {
                const productId = this.dataset.productId;

                fetch('addToCart.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `product_id=${productId}&quantity=1`
                })
                .then(res => res.json())
                .then(data => {
                    alert(data.message);
                })
                .catch(err => {
                    alert('Error adding to cart.');
                    console.error(err);
                });
            });
        });
    </script>
    <script>
    document.querySelectorAll('.card').forEach(card => {
        card.addEventListener('click', function (event) {
            // Prevent click if Add to Cart button was clicked
            if (event.target.classList.contains('add-to-cart')) return;

            const images = JSON.parse(this.dataset.images || '[]');
            if (images.length > 0) {
                openModal(images);
            }
        });
    });
</script>



</body>
</html>
