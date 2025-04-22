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

    $sql = "SELECT p.Product_ID, p.Product_name, p.Price, i.Img_1, i.Img_2, i.Img_3, i.Img_4,
                   d.Dimension, d.Features, d.Special_Features
            FROM ProductTable p
            LEFT JOIN ImageTable i ON p.Product_ID = i.Product_ID
            LEFT JOIN DescriptionTable d ON p.Product_ID = d.Product_ID
            WHERE p.Category_ID = :category_id";

    if (isset($_GET['fetch']) && $_GET['fetch'] === 'true') {
        $searchTerm = "%" . ($_GET['q'] ?? '') . "%";
        $sql .= " AND p.Product_name LIKE :searchTerm";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':category_id', $category_id, PDO::PARAM_INT);
        $stmt->bindParam(':searchTerm', $searchTerm, PDO::PARAM_STR);
    } else {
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
    <title>ABC|DB - Studio and Broadcast</title>
    <link rel="stylesheet" href="css/pages.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
</head>
<body>

<header>
    <form id="searchForm" style="float: right; margin-right: 20px;">
        <input type="text" id="searchInput" placeholder="Search products..." />
    </form>
    <i class="bi bi-cart"></i>
    <a href="userCart.php" class="cartButton"> Cart</a>
    <i class="bi bi-person-fill"></i>
    <a href="userAcc.php" class="accButton"> Account</a>
</header>

<div class="sidenav">
    <a href="Home2.php"><img src="pics/whitelogo.png" alt="Logo" class="logo"><br></a>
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
            $images = array_filter([$p['Img_1'], $p['Img_2'], $p['Img_3'], $p['Img_4']]);
            $jsonImages = htmlspecialchars(json_encode($images), ENT_QUOTES, 'UTF-8');
        ?>
        <div class="card" 
            data-images='<?php echo $jsonImages; ?>'
            data-price="<?php echo $p['Price']; ?>"
            data-dimension="<?php echo htmlspecialchars($p['Dimension'] ?? ''); ?>"
            data-features="<?php echo htmlspecialchars($p['Features'] ?? ''); ?>"
            data-special="<?php echo htmlspecialchars($p['Special_Features'] ?? ''); ?>"
            data-product-id="<?php echo $p['Product_ID']; ?>"
        >
            <img src="pics/<?php echo $p['Img_1']; ?>" alt="<?php echo htmlspecialchars($p['Product_name']); ?>">
            <h3><?php echo htmlspecialchars($p['Product_name']); ?></h3>
            <p class='price'>₱<?php echo number_format($p['Price'], 2); ?></p>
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
    <div id="modal-details">
        <p><strong>Price:</strong> <span id="modalPrice"></span></p>
        <p><strong>Dimension:</strong> <span id="modalDimension"></span></p>
        <p><strong>Features:</strong> <span id="modalFeatures"></span></p>
        <p><strong>Special Features:</strong> <span id="modalSpecialFeatures"></span></p>
        <button id="modalAddToCart">Add to Cart</button>
    </div>
</div>

<footer>
    <p>&copy; 2025 ABC|DB. All rights reserved.</p>
</footer>

<script>
    const modal = document.getElementById('modal');
    const modalImage = document.getElementById('carouselImage');
    const closeModalBtn = document.getElementById('closeModal');
    const modalPrice = document.getElementById('modalPrice');
    const modalDimension = document.getElementById('modalDimension');
    const modalFeatures = document.getElementById('modalFeatures');
    const modalSpecial = document.getElementById('modalSpecialFeatures');
    const modalAddToCart = document.getElementById('modalAddToCart');

    let currentImages = [];
    let currentIndex = 0;
    let currentProductId = null;

    function openModal(images, price, dimension, features, special, productId) {
        currentImages = images.map(img => 'pics/' + img);
        currentIndex = 0;
        modalImage.src = currentImages[currentIndex];
        modalPrice.textContent = `₱${parseFloat(price).toFixed(2)}`;
        modalDimension.textContent = dimension || 'N/A';
        modalFeatures.textContent = features || 'N/A';
        modalSpecial.textContent = special || 'N/A';
        currentProductId = productId;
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
        if (event.target === modal) closeTheModal();
    });

    modalAddToCart.addEventListener('click', function () {
        if (!currentProductId) return;

        fetch('addToCart.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `product_id=${currentProductId}&quantity=1`
        })
        .then(res => res.json())
        .then(data => alert(data.message))
        .catch(err => {
            alert('Error adding to cart.');
            console.error(err);
        });
    });

    function bindCardClicks() {
        document.querySelectorAll('.card').forEach(card => {
            card.addEventListener('click', function (event) {
                if (event.target.classList.contains('add-to-cart')) return;
                const images = JSON.parse(this.dataset.images || '[]');
                const price = this.dataset.price;
                const dimension = this.dataset.dimension;
                const features = this.dataset.features;
                const special = this.dataset.special;
                const productId = this.dataset.productId;

                if (images.length > 0) openModal(images, price, dimension, features, special, productId);
            });
        });
    }

    function bindAddToCartButtons() {
        document.querySelectorAll('.add-to-cart').forEach(button => {
            button.addEventListener('click', function (e) {
                e.stopPropagation();
                const productId = this.dataset.productId;

                fetch('addToCart.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `product_id=${productId}&quantity=1`
                })
                .then(res => res.json())
                .then(data => alert(data.message))
                .catch(err => {
                    alert('Error adding to cart.');
                    console.error(err);
                });
            });
        });
    }

    // Initial bindings
    bindCardClicks();
    bindAddToCartButtons();
</script>
<script>
document.getElementById("searchInput").addEventListener("input", function () {
    const query = this.value;
    fetch(`page5.php?fetch=true&q=${encodeURIComponent(query)}`)
        .then((response) => response.json())
        .then((data) => {
            const container = document.querySelector(".container");
            container.innerHTML = "";

            data.forEach((p) => {
                const images = [p.Img_1, p.Img_2, p.Img_3, p.Img_4].filter(Boolean);
                const card = document.createElement("div");
                card.className = "card";
                card.dataset.images = JSON.stringify(images);
                card.dataset.price = p.Price;
                card.dataset.dimension = p.Dimension || "";
                card.dataset.features = p.Features || "";
                card.dataset.special = p.Special_Features || "";
                card.dataset.productId = p.Product_ID;

                card.innerHTML = `
                    <img src="pics/${p.Img_1}" alt="${p.Product_name}">
                    <h3>${p.Product_name}</h3>
                    <p class='price'>₱${parseFloat(p.Price).toFixed(2)}</p>
                    <button class="add-to-cart" data-product-id="${p.Product_ID}">Add to Cart</button>
                `;

                container.appendChild(card);
            });

            bindCardClicks();
            bindAddToCartButtons();
        })
        .catch((error) => console.error("Fetch error:", error));
});
</script>   
</body>
</html>
