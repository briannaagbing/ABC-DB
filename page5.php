<?php
session_start(); // Start session at the very top

// --- BEGIN ACCESS CONTROL ---
$requiredUserTypeId = 2; // UserTypeID allowed to view this page
$adminUserTypeId = 1;    // UserTypeID for admins (for specific redirection)

// Check 1: Is the user logged in at all? (user_id and user_type_id should be set)
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type_id'])) {
    if (isset($_GET['fetch']) && $_GET['fetch'] === 'true') {
        http_response_code(401);
        echo json_encode(['error' => 'Authentication required. Please log in to access this content.']);
        exit;
    }
    $_SESSION['redirect_message'] = "Please log in to view this page.";
    $_SESSION['redirect_message_type'] = 'warning';
    header("Location: signIn.php?error=LoginRequiredForPage1");
    exit();
}

// Check 2: Is the logged-in user of the correct type?
if ((int)$_SESSION['user_type_id'] !== $requiredUserTypeId) {
    if (isset($_GET['fetch']) && $_GET['fetch'] === 'true') {
        http_response_code(403);
        echo json_encode(['error' => 'Access Denied. You do not have the necessary permissions to view this content.']);
        exit;
    }
    if ((int)$_SESSION['user_type_id'] === $adminUserTypeId) {
        header("Location: adminHome.php?error=AccessDeniedToUserProductPage");
        exit();
    } else {
        $_SESSION['redirect_message'] = "You are not authorized to view this page.";
        $_SESSION['redirect_message_type'] = 'danger';
        header("Location: signIn.php?error=AccessDeniedRoleProductPage");
        exit();
    }
}
// --- END ACCESS CONTROL ---

$category_id = 5;
$category_name = "Studio and Broadcast Cameras";
$pageTitle = "ABC|DB - " . htmlspecialchars($category_name);

$host = "localhost";
$db_username = "root"; // Use your actual DB username
$db_password = "";     // Use your actual DB password
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$products = [];
$userFirstName = 'User';
$userId = $_SESSION['user_id'];

$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']);

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false ];
    $pdo = new PDO($dsn, $db_username, $db_password, $options);

    try {
        $stmtName = $pdo->prepare("SELECT First_name FROM Users WHERE UserID = :userId LIMIT 1");
        $stmtName->bindParam(':userId', $userId, PDO::PARAM_INT);
        $stmtName->execute();
        $fetchedName = $stmtName->fetchColumn();
        $userFirstName = $fetchedName ? htmlspecialchars($fetchedName, ENT_QUOTES, 'UTF-8') : htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
    } catch (PDOException $nameError) {
        error_log("Error fetching user first name (UserID: {$userId}, Page: {$currentPage}): " . $nameError->getMessage());
        $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
    }

    $isFetchRequest = isset($_GET['fetch']) && $_GET['fetch'] === 'true';
    $sqlBase = "
        SELECT
            p.Product_ID, p.Product_name, p.Price, p.StockQuantity,
            d.Dimension, d.Features,
            pi_primary.Image_URL AS PrimaryImageURL,
            GROUP_CONCAT(DISTINCT pi_all.Image_URL ORDER BY pi_all.Display_Order SEPARATOR ',') AS AllImageURLs
        FROM ProductTable p
        LEFT JOIN ProductDescriptions d ON p.Product_ID = d.Product_ID
        LEFT JOIN ProductImages pi_primary ON p.Product_ID = pi_primary.Product_ID AND pi_primary.Is_Primary = TRUE
        LEFT JOIN ProductImages pi_all ON p.Product_ID = pi_all.Product_ID
        WHERE p.Category_ID = :category_id AND p.IsActive = TRUE
    ";
    $sqlEnd = " GROUP BY p.Product_ID ORDER BY p.Product_name ASC";
    $params = [':category_id' => $category_id];

    if ($isFetchRequest && isset($_GET['q']) && trim($_GET['q']) !== '') { // Ensure q is not just spaces
        $searchTerm = "%" . trim($_GET['q']) . "%";
        $sql = $sqlBase . " AND p.Product_name LIKE :searchTerm " . $sqlEnd;
        $params[':searchTerm'] = $searchTerm;
    } else {
        $sql = $sqlBase . $sqlEnd;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll();

    // Prepare ImageArray for both AJAX and direct page load scenarios
    foreach ($products as &$p) { // Use reference to modify $products array
        $p['PrimaryImageURL'] = $p['PrimaryImageURL'] ?? 'placeholder.png';
        $allImageUrlsString = $p['AllImageURLs'] ?? '';
        $p['ImageArray'] = empty($allImageUrlsString) ? [] : array_values(array_filter(array_map('trim', explode(',', $allImageUrlsString))));
    }
    unset($p); // Unset reference

    if ($isFetchRequest) {
        header('Content-Type: application/json');
        echo json_encode($products); // $products now includes ImageArray
        exit;
    }

} catch (PDOException $e) {
    $dbError = "Database Connection or Query Failed: " . $e->getMessage();
    error_log("Product Page DB Error (Cat ID: $category_id, UserID: {$userId}): [" . $e->getCode() . "] " . $e->getMessage());
    if (preg_match('/Unknown column|table.*?doesn\'t exist/i', $e->getMessage())) {
        $dbError .= "<br><b>Note:</b> Schema mismatch? Verify table/column names.";
    }
    if (isset($isFetchRequest) && $isFetchRequest) {
          http_response_code(500);
          echo json_encode(["error" => "Could not retrieve product data due to a server issue."]);
          exit;
    }
    $products = [];
    $pdo = null;
}

require 'userNav.php';
?>

<div class="main">
    <div style="text-align: center; padding-top: 10px;">
      <h1><?= htmlspecialchars($category_name) ?></h1>
    </div>

     <?php if (!empty($dbError)): ?>
        <div class="alert alert-danger mx-3" role="alert">
            <strong>Error:</strong><br><?= nl2br(htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8')) ?>
        </div>
     <?php endif; ?>

    <div class="container product-grid">
        <?php if (empty($products) && empty($dbError)): ?>
            <p class="text-center text-muted w-100" style="margin-top: 20px;">No products found in this category at the moment.</p>
        <?php elseif (!empty($products)): ?>
            <?php foreach ($products as $p): ?>
                <?php
                    $primaryImage = htmlspecialchars($p['PrimaryImageURL'], ENT_QUOTES, 'UTF-8'); // Already has fallback from PHP
                    // $p['ImageArray'] is now available from the earlier PHP processing loop
                    $jsonImages = htmlspecialchars(json_encode($p['ImageArray']), ENT_QUOTES, 'UTF-8');

                    $productName = htmlspecialchars($p['Product_name'] ?? 'Unnamed Product', ENT_QUOTES, 'UTF-8');
                    $price = number_format((float)($p['Price'] ?? 0), 2);
                    $dimension = htmlspecialchars($p['Dimension'] ?? '', ENT_QUOTES, 'UTF-8');
                    $features = htmlspecialchars($p['Features'] ?? '', ENT_QUOTES, 'UTF-8');
                    $productIdDb = htmlspecialchars($p['Product_ID'] ?? '');
                    $stock = $p['StockQuantity'] ?? 0;
                    $isOutOfStock = $stock <= 0;
                ?>
                <div class="card"
                     data-images='<?= $jsonImages; ?>'
                     data-price="<?= htmlspecialchars($p['Price'] ?? 0, ENT_QUOTES, 'UTF-8') ?>"
                     data-dimension="<?= $dimension ?>"
                     data-features="<?= $features ?>"
                     data-product-id="<?= $productIdDb ?>"
                     data-stock="<?= htmlspecialchars($stock, ENT_QUOTES, 'UTF-8') ?>"
                     aria-labelledby="product-title-<?= $productIdDb ?>" tabindex="0">

                    <img src="pics/<?= $primaryImage; ?>" alt="<?= $productName; ?>" loading="lazy">
                    <h3 id="product-title-<?= $productIdDb ?>"><?= $productName; ?></h3>
                    <p class='price'>₱<?= $price; ?></p>
                    <div class="stock-info">
                        <?php if ($isOutOfStock): ?>
                            <span class="text-danger fw-bold">Out of Stock</span>
                        <?php else: ?>
                            <span class="text-success">In Stock: <?= htmlspecialchars($stock) ?></span>
                        <?php endif; ?>
                    </div>
                    <button class="add-to-cart <?= $isOutOfStock ? 'btn-secondary disabled' : 'btn-primary' ?>"
                            data-product-id="<?= $productIdDb ?>"
                            aria-label="Add <?= $productName; ?> to Cart"
                            <?= $isOutOfStock ? 'disabled' : '' ?> >
                        Add to Cart
                    </button>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div id="modal" class="product-modal" role="dialog" aria-modal="true" aria-labelledby="modalProductName" style="display: none;">
    <div id="modal-content">
        <button id="closeModal" class="close-modal-btn" aria-label="Close modal">&times;</button>
        <img id="carouselImage" src="" alt="Product Image" style="max-width: 100%; height: auto; max-height: 40vh; object-fit: contain; margin-bottom: 1rem;">
        <div id="carousel-controls" style="text-align: center; margin-bottom: 1rem; display: none;">
            <button id="prevBtn" class="btn btn-sm btn-outline-secondary me-2" onclick="prevImage()" aria-label="Previous Image"><i class="bi bi-arrow-left-circle"></i> Prev</button>
            <button id="nextBtn" class="btn btn-sm btn-outline-secondary" onclick="nextImage()" aria-label="Next Image">Next <i class="bi bi-arrow-right-circle"></i></button>
        </div>
        <div id="modal-details">
             <h4 id="modalProductName" class="mb-3">Product Name</h4>
             <p><strong>Price:</strong> <span id="modalPrice"></span></p>
             <p><strong>Dimension:</strong> <span id="modalDimension"></span></p>
             <p><strong>Features:</strong> <span id="modalFeatures" style="white-space: pre-wrap;"></span></p>
             <p><strong>Stock:</strong> <span id="modalStock"></span></p>
             <button id="modalAddToCart" class="btn btn-success w-100 mt-3" aria-label="Add selected item to cart">Add to Cart</button>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>

<script>
    const modal = document.getElementById('modal');
    const modalContent = document.getElementById('modal-content');
    const modalImage = document.getElementById('carouselImage');
    const closeModalBtn = document.getElementById('closeModal');
    const modalPrice = document.getElementById('modalPrice');
    const modalProductName = document.getElementById('modalProductName');
    const modalDimension = document.getElementById('modalDimension');
    const modalFeatures = document.getElementById('modalFeatures');
    const modalStockDisplay = document.getElementById('modalStock');
    const modalAddToCart = document.getElementById('modalAddToCart');
    const carouselControls = document.getElementById('carousel-controls');
    const prevBtn = document.getElementById('prevBtn');
    const nextBtn = document.getElementById('nextBtn');
    const searchInput = document.getElementById("searchInput");
    const productContainer = document.querySelector(".main .container.product-grid");

    let currentImages = [];
    let currentIndex = 0;
    let currentProductIdModal = null;
    let currentModalProdName = '';

    function openModal(imagesJsonString, price, dimension, features, productIdFromCard, productNameFromCard, stock) {
        console.log("openModal called. Raw imagesJsonString from data attribute:", imagesJsonString); // DEBUG
        try {
            let imageRelativeUrls = [];
            if (typeof imagesJsonString === 'string' && imagesJsonString.trim() !== '') {
                try {
                    imageRelativeUrls = JSON.parse(imagesJsonString);
                    console.log("Parsed imageRelativeUrls:", imageRelativeUrls); // DEBUG
                } catch (e) {
                    console.error("Failed to parse images JSON string:", imagesJsonString, e);
                    imageRelativeUrls = []; // Ensure it's an array even on parse error
                }
            } else if (Array.isArray(imagesJsonString)) { // Should not happen if data-attribute is always string
                imageRelativeUrls = imagesJsonString;
                console.log("Received imageRelativeUrls as array (unexpected for data-attribute):", imageRelativeUrls); // DEBUG
            }

            if (!Array.isArray(imageRelativeUrls)) { // Double check it's an array
                 console.warn("imageRelativeUrls is not an array after parsing attempt. Value:", imageRelativeUrls); // DEBUG
                 imageRelativeUrls = [];
            }

            imageRelativeUrls = imageRelativeUrls.filter(img => img && typeof img === 'string' && img.trim() !== '');
            console.log("Filtered imageRelativeUrls:", imageRelativeUrls); // DEBUG

            currentImages = imageRelativeUrls.map(img => `pics/${img.trim()}`); // Assuming images are in 'pics/' directory
            console.log("Mapped currentImages (with pics/ prefix):", currentImages); // DEBUG

            currentIndex = 0;
            currentProductIdModal = productIdFromCard;
            currentModalProdName = productNameFromCard || 'Product';

            modalProductName.textContent = currentModalProdName;
            modalPrice.textContent = `₱${parseFloat(price || 0).toFixed(2)}`;
            modalDimension.textContent = dimension || 'N/A';
            modalFeatures.textContent = features || 'N/A';

            const stockNum = parseInt(stock || '0');
            modalStockDisplay.textContent = (stockNum > 0) ? `${stockNum} available` : 'Out of Stock';
            modalStockDisplay.style.color = (stockNum > 0) ? '#198754' : '#dc3545';
            modalAddToCart.setAttribute('aria-label', `Add ${currentModalProdName} to cart`);

            const isModalOutOfStock = stockNum <= 0;
            modalAddToCart.disabled = isModalOutOfStock;
            modalAddToCart.textContent = isModalOutOfStock ? 'Out of Stock' : 'Add to Cart';
            modalAddToCart.classList.toggle('btn-secondary', isModalOutOfStock);
            modalAddToCart.classList.toggle('btn-success', !isModalOutOfStock);

            if (currentImages.length > 0) {
                modalImage.src = currentImages[currentIndex];
                modalImage.alt = `${currentModalProdName} - Image ${currentIndex + 1} of ${currentImages.length}`;
                console.log("Setting modalImage.src to:", modalImage.src); // DEBUG
                modalImage.style.display = 'block';
                carouselControls.style.display = currentImages.length > 1 ? 'flex' : 'none';
            } else {
                modalImage.src = 'pics/placeholder.png'; // Fallback image
                modalImage.alt = 'No image available';
                console.log("No images, setting to placeholder:", modalImage.src); // DEBUG
                modalImage.style.display = 'block';
                carouselControls.style.display = 'none';
            }
            modal.style.display = 'flex';
            modalContent.scrollTop = 0;
            if(closeModalBtn) setTimeout(() => { closeModalBtn.focus(); }, 50);
        } catch (error) {
            console.error("[ERROR] Error inside openModal:", error);
            alert("An error occurred opening product details.");
            if(modal) modal.style.display = 'none';
        }
    }

    function closeTheModal() { if(modal) modal.style.display = 'none'; currentImages = []; currentIndex = 0; currentProductIdModal = null; }
    function nextImage() { if (currentImages.length <= 1) return; currentIndex = (currentIndex + 1) % currentImages.length; modalImage.src = currentImages[currentIndex]; modalImage.alt = `${currentModalProdName} - Image ${currentIndex + 1} of ${currentImages.length}`; }
    function prevImage() { if (currentImages.length <= 1) return; currentIndex = (currentIndex - 1 + currentImages.length) % currentImages.length; modalImage.src = currentImages[currentIndex]; modalImage.alt = `${currentModalProdName} - Image ${currentIndex + 1} of ${currentImages.length}`; }

    function handleModalAddToCart() { if (!currentProductIdModal || modalAddToCart.disabled) return; addToCartRequest(currentProductIdModal); }
    function handleCardAddToCartClick(event) { event.stopPropagation(); const button = event.currentTarget; if (button.disabled) return; const productIdFromButton = button.dataset.productId; addToCartRequest(productIdFromButton); }
    function addToCartRequest(productIdForCart) {
        if (!productIdForCart) { console.error("addToCartRequest Error: No productId provided."); alert('Could not add item. Product ID missing.'); return; }
        fetch('addToCart.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: `product_id=${encodeURIComponent(productIdForCart)}&quantity=1`
        })
        .then(res => { if (!res.ok) { return res.json().then(err => { throw new Error(err.error || `HTTP error! Status: ${res.status}`); }); } return res.json(); })
        .then(data => { if (data.error) { throw new Error(data.error); } alert(data.message || 'Item added to cart!'); console.log('Add to cart success:', data); })
        .catch(err => { alert(`Error adding item: ${err.message}`); console.error('Add to cart fetch error:', err); });
    }

    function handleCardClick(event) {
        const card = event.currentTarget;
        if (event.target.closest('.add-to-cart')) return;
        try {
            // IMPORTANT: Browsers automatically decode HTML entities from data-* attributes when accessed via `dataset`
            const imagesJsonString = card.dataset.images || '[]';
            console.log("handleCardClick - card.dataset.images:", imagesJsonString); // DEBUG
            // For comparison, log the raw attribute which might still have &quot; etc.
            // console.log("handleCardClick - raw data-images attribute:", card.getAttribute('data-images'));

            const price = card.dataset.price;
            const dimension = card.dataset.dimension;
            const features = card.dataset.features;
            const productIdFromCard = card.dataset.productId;
            const stock = parseInt(card.dataset.stock || '0');
            const productNameFromCard = card.querySelector('h3')?.textContent || 'Product';
            openModal(imagesJsonString, price, dimension, features, productIdFromCard, productNameFromCard, stock);
        } catch(error) { console.error("[ERROR] Error in handleCardClick:", error); alert("Could not open product details."); }
    }
    function handleCardKeydown(event) { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); handleCardClick(event); } }

    function bindCardEvents(container = document) {
        container.querySelectorAll('.card').forEach(card => {
            card.removeEventListener('click', handleCardClick);
            card.removeEventListener('keydown', handleCardKeydown);
            card.addEventListener('click', handleCardClick);
            card.addEventListener('keydown', handleCardKeydown);
            const addToCartBtn = card.querySelector('.add-to-cart');
            if (addToCartBtn) {
                addToCartBtn.removeEventListener('click', handleCardAddToCartClick);
                addToCartBtn.addEventListener('click', handleCardAddToCartClick);
            }
        });
    }

    let searchDebounceTimeout;
    function handleSearchInput() { clearTimeout(searchDebounceTimeout); searchDebounceTimeout = setTimeout(() => { updateProductList(searchInput.value); }, 300); }
    function updateProductList(query) {
        if (!productContainer) { console.error("Product container not found for search update."); return; }
        const categoryId = searchInput ? searchInput.dataset.categoryId || '<?= $category_id ?>' : '<?= $category_id ?>';
        const fetchUrl = `${window.location.pathname}?fetch=true&q=${encodeURIComponent(query)}&cat=${encodeURIComponent(categoryId)}`;
        productContainer.innerHTML = `<div class="w-100 text-center p-5"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></div>`;

        fetch(fetchUrl)
            .then(response => { if (!response.ok) { throw new Error(`HTTP error! status: ${response.status}`); } return response.json(); })
            .then(data => {
                productContainer.innerHTML = "";
                if (data.error) { throw new Error(data.error); }
                if (!Array.isArray(data)) { throw new Error("Invalid data format received from server."); }
                if (data.length === 0) { productContainer.innerHTML = `<p class='text-muted w-100 text-center p-4'>No products matching "${escapeHTML(query)}" found in this category.</p>`; return; }

                data.forEach(p => {
                    const primaryImage = p.PrimaryImageURL || 'placeholder.png';
                    // p.ImageArray is directly from the JSON response, which PHP has already prepared
                    const jsonImagesData = JSON.stringify(p.ImageArray || []); // This is what goes into data-images

                    const productNameCard = p.Product_name || 'Unnamed Product';
                    const priceCard = parseFloat(p.Price || 0).toFixed(2);
                    const dimensionCard = p.Dimension || "";
                    const featuresCard = p.Features || "";
                    const productIdCard = p.Product_ID;
                    const stockCard = parseInt(p.StockQuantity || '0');
                    const isOutOfStockCard = stockCard <= 0;

                    const cardHTML = `
                        <img src="pics/${escapeHTML(primaryImage)}" alt="${escapeHTML(productNameCard)}" loading="lazy">
                        <h3 id="product-title-${escapeHTML(productIdCard)}">${escapeHTML(productNameCard)}</h3>
                        <p class='price'>₱${priceCard}</p>
                        <div class="stock-info">${isOutOfStockCard ? '<span class="text-danger fw-bold">Out of Stock</span>' : `<span class="text-success">In Stock: ${stockCard}</span>`}</div>
                        <button class="add-to-cart ${isOutOfStockCard ? 'btn-secondary disabled' : 'btn-primary'}" data-product-id="${escapeHTML(productIdCard)}" aria-label="Add ${escapeHTML(productNameCard)} to Cart" ${isOutOfStockCard ? 'disabled' : ''}>Add to Cart</button>
                    `;
                    const cardDiv = document.createElement("div");
                    cardDiv.className = "card";
                    cardDiv.dataset.images = jsonImagesData; // Use the JSON string representation of ImageArray
                    cardDiv.dataset.price = p.Price || '0';
                    cardDiv.dataset.dimension = dimensionCard;
                    cardDiv.dataset.features = featuresCard;
                    cardDiv.dataset.productId = productIdCard;
                    cardDiv.dataset.stock = stockCard;
                    cardDiv.setAttribute('aria-labelledby', `product-title-${escapeHTML(productIdCard)}`);
                    cardDiv.tabIndex = 0;
                    cardDiv.innerHTML = cardHTML;
                    productContainer.appendChild(cardDiv);
                });
                bindCardEvents(productContainer);
            })
            .catch(error => {
                console.error("Search Fetch error:", error);
                productContainer.innerHTML = `<p class='text-danger w-100 text-center p-4'>Error loading search results: ${escapeHTML(error.message)}. Please try again.</p>`;
            });
    }
    function escapeHTML(str) {
        if (typeof str !== 'string') return '';
        return str.replace(/[&<>"']/g, function (match) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[match];
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        if (closeModalBtn) closeModalBtn.addEventListener('click', closeTheModal);
        if (modalAddToCart) modalAddToCart.addEventListener('click', handleModalAddToCart);
        if (modal) window.addEventListener('click', (event) => { if (event.target === modal) closeTheModal(); });
        window.addEventListener('keydown', (event) => { if (event.key === 'Escape' && modal && modal.style.display === 'flex') closeTheModal(); });
        if (searchInput) searchInput.addEventListener("input", handleSearchInput);
        bindCardEvents(document);
    });
</script>

</body>
</html>