<?php
session_start(); // Start session at the very top

// --- Page Specific Configuration ---
$category_id = 5; // Specific to this page (Action Cameras)
$category_name = "Studio and Broadcast Cameras"; // Specific name for this page
$pageTitle = "ABC|DB - " . $category_name; // Dynamic title for <title> tag

// --- Configuration & DB Connection (Common) ---
$host = "localhost"; $username = "root"; $password = ""; $database = "ABC_DB";
$pdo = null; $dbError = ''; $products = []; $userFirstName = 'Guest'; $userId = $_SESSION['user_id'] ?? null; // Define userId early

// --- Sidenav Data (Define BEFORE including nav) ---
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']); // Define for nav active state

// --- Establish DB Connection and Fetch Nav/Page Data ---
try {
    // Establish PDO connection
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false ];
    $pdo = new PDO($dsn, $username, $password, $options);

    // --- Fetch User's First Name if Logged In (Needed for Nav) ---
    if ($userId) { // Check if userId is set
        try {
            $stmtName = $pdo->prepare("SELECT First_name FROM Users WHERE UserID = :userId LIMIT 1");
            $stmtName->bindParam(':userId', $userId, PDO::PARAM_INT); // Use $userId defined earlier
            $stmtName->execute();
            $fetchedName = $stmtName->fetchColumn();
            // Use fetched name, fallback to session username or 'User'
            $userFirstName = $fetchedName ? htmlspecialchars($fetchedName, ENT_QUOTES, 'UTF-8') : htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
        } catch (PDOException $nameError) {
            error_log("Error fetching user first name (UserID: {$userId}): " . $nameError->getMessage());
            $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'Guest', ENT_QUOTES, 'UTF-8'); // Fallback
        }
    } else {
         $userFirstName = 'Guest'; // Ensure Guest if not logged in
    }

    // --- Fetch Products Logic (For this specific page) ---
    // Determine if it's an AJAX fetch request for search results
    $isFetchRequest = isset($_GET['fetch']) && $_GET['fetch'] === 'true';

    // Base SQL (adjust table/column names if different)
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

    // Add search term if provided via AJAX request
    if ($isFetchRequest && isset($_GET['q']) && $_GET['q'] !== '') {
        $searchTerm = "%" . $_GET['q'] . "%";
        $sql = $sqlBase . " AND p.Product_name LIKE :searchTerm " . $sqlEnd;
        $params[':searchTerm'] = $searchTerm;
    } else {
        $sql = $sqlBase . $sqlEnd;
    }

    // Prepare and execute the product query
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll();

    // Handle AJAX fetch request specifically
    if ($isFetchRequest) {
        header('Content-Type: application/json');
        // Prepare image data for JSON response
        foreach ($products as &$p) {
             $p['PrimaryImageURL'] = $p['PrimaryImageURL'] ?? 'placeholder.png';
             $allImageUrls = $p['AllImageURLs'] ?? '';
             // Ensure it's an array, filter empty values
             $p['ImageArray'] = array_values(array_filter(array_map('trim', explode(',', $allImageUrls))));
        }
        unset($p); // Unset reference
        echo json_encode($products);
        exit; // Stop execution for AJAX requests
    }

} catch (PDOException $e) {
    $dbError = "Database Connection or Query Failed: " . $e->getMessage();
    error_log("Product Page DB Error (Cat ID: $category_id): [" . $e->getCode() . "] " . $e->getMessage());
    // Add specific checks for common errors if helpful
    if (preg_match('/Unknown column|table.*?doesn\'t exist/i', $e->getMessage())) {
        $dbError .= "<br><b>Note:</b> Schema mismatch? Verify table/column names.";
    }
    // Handle AJAX error response
     if (isset($isFetchRequest) && $isFetchRequest) { // Check if defined
          http_response_code(500); echo json_encode(["error" => "Could not retrieve product data."]); exit;
     }
     $products = []; // Ensure products is empty on error for page load
}

// --- Include Navigation ---
// All necessary variables ($pdo, $userId, $pageTitle, $currentPage, $categories, etc.)
// should be defined at this point.
require 'userNav.php'; // <-- USER NAV (uses $pdo, $userId etc.)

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

    <div class="container product-grid"> <?php if (empty($products) && empty($dbError)): ?>
            <p class="text-center text-muted w-100" style="text-align: center; width: 100%; margin-top: 20px;">No products found in this category.</p>
        <?php elseif (!empty($products)): ?>
            <?php foreach ($products as $p): ?>
                <?php // Product card generation (ensure paths/variables are correct)
                    $primaryImage = htmlspecialchars($p['PrimaryImageURL'] ?? 'placeholder.png', ENT_QUOTES, 'UTF-8');
                    $allImageUrls = $p['AllImageURLs'] ?? '';
                    $imageArrayForJson = array_values(array_filter(array_map('trim', explode(',', $allImageUrls))));
                    $jsonImages = htmlspecialchars(json_encode($imageArrayForJson), ENT_QUOTES, 'UTF-8');
                    $productName = htmlspecialchars($p['Product_name'] ?? 'Unnamed Product', ENT_QUOTES, 'UTF-8');
                    $price = number_format((float)($p['Price'] ?? 0), 2);
                    $dimension = htmlspecialchars($p['Dimension'] ?? '', ENT_QUOTES, 'UTF-8');
                    $features = htmlspecialchars($p['Features'] ?? '', ENT_QUOTES, 'UTF-8');
                    $productId = htmlspecialchars($p['Product_ID'] ?? '');
                    $stock = $p['StockQuantity'] ?? 0;
                    $isOutOfStock = $stock <= 0;
                ?>
                <div class="card" data-images='<?= $jsonImages; ?>' data-price="<?= htmlspecialchars($p['Price'] ?? 0) ?>" data-dimension="<?= $dimension ?>" data-features="<?= $features ?>" data-product-id="<?= $productId ?>" data-stock="<?= htmlspecialchars($stock) ?>" aria-labelledby="product-title-<?= $productId ?>" tabindex="0">
                    <img src="pics/<?= $primaryImage; ?>" alt="<?= $productName; ?>" loading="lazy"> <h3 id="product-title-<?= $productId ?>"><?= $productName; ?></h3>
                    <p class='price'>₱<?= $price; ?></p>
                    <div class="stock-info">
                        <?php if ($isOutOfStock): ?> <span class="text-danger fw-bold" style="color: #dc3545; font-weight: bold;">Out of Stock</span> <?php else: ?> <span class="text-success" style="color: #198754;">In Stock: <?= htmlspecialchars($stock) ?></span> <?php endif; ?>
                    </div>
                    <button class="add-to-cart <?= $isOutOfStock ? 'btn-secondary disabled' : 'btn-primary' /* Use BS button classes */ ?>" data-product-id="<?= $productId ?>" aria-label="Add <?= $productName; ?> to Cart" <?= $isOutOfStock ? 'disabled' : '' ?> > Add to Cart </button>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div> </div> <div id="modal" class="product-modal" role="dialog" aria-modal="true" aria-labelledby="modalProductName" style="display: none;">
    <div id="modal-content">
        <button id="closeModal" class="close-modal-btn" aria-label="Close modal">&times;</button>
        <img id="carouselImage" src="" alt="Product Image" style="max-width: 100%; height: auto; max-height: 40vh; object-fit: contain; margin-bottom: 1rem;">
        <div id="carousel-controls" style="text-align: center; margin-bottom: 1rem; display: none;"> <button id="prevBtn" class="btn btn-sm btn-outline-secondary me-2" onclick="prevImage()" aria-label="Previous Image"><i class="bi bi-arrow-left-circle"></i> Prev</button>
            <button id="nextBtn" class="btn btn-sm btn-outline-secondary" onclick="nextImage()" aria-label="Next Image">Next <i class="bi bi-arrow-right-circle"></i></button>
        </div>
        <div id="modal-details">
             <h4 id="modalProductName" class="mb-3">Product Name</h4>
             <p><strong>Price:</strong> <span id="modalPrice"></span></p>
             <p><strong>Dimension:</strong> <span id="modalDimension"></span></p>
             <p><strong>Features:</strong> <span id="modalFeatures" style="white-space: pre-wrap;"></span></p> <p><strong>Stock:</strong> <span id="modalStock"></span></p>
             <button id="modalAddToCart" class="btn btn-success w-100 mt-3" aria-label="Add selected item to cart">Add to Cart</button>
        </div>
    </div>
</div>

<?php
// Footer should be included AFTER the main content and BEFORE the final JS includes
// If userNav.php includes the footer, this isn't needed. If not, add it here.
// require 'footer.php'; // Example
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>

<script>
    // --- Keep ALL Page-Specific JavaScript Here ---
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
    const searchInput = document.getElementById("searchInput"); // Assumes ID from userNav.php
    const productContainer = document.querySelector(".main .container.product-grid"); // Target product grid

    let currentImages = [];
    let currentIndex = 0;
    let currentProductId = null;
    let currentProductName = '';

    // --- Modal Functions ---
    function openModal(imagesJsonString, price, dimension, features, productId, productName, stock) {
        try {
            let imageRelativeUrls = [];
            // Safely parse JSON
            if (typeof imagesJsonString === 'string' && imagesJsonString.trim().length > 2) { // Check if likely JSON array/object string
                try { imageRelativeUrls = JSON.parse(imagesJsonString); } catch (e) { console.error("Failed to parse images JSON:", imagesJsonString, e); }
            }
            if (!Array.isArray(imageRelativeUrls)) imageRelativeUrls = []; // Ensure it's an array
            imageRelativeUrls = imageRelativeUrls.filter(img => img && typeof img === 'string' && img.trim() !== ''); // Filter empty/invalid entries

            currentImages = imageRelativeUrls.map(img => `pics/${img.trim()}`); // Add path prefix
            currentIndex = 0;
            currentProductId = productId;
            currentProductName = productName || 'Product';

            // Populate modal text content safely
            modalProductName.textContent = currentProductName;
            modalPrice.textContent = `₱${parseFloat(price || 0).toFixed(2)}`;
            modalDimension.textContent = dimension || 'N/A';
            modalFeatures.textContent = features || 'N/A'; // Features might contain line breaks, textContent is fine

            const stockNum = parseInt(stock || '0');
            modalStockDisplay.textContent = (stockNum > 0) ? `${stockNum} available` : 'Out of Stock';
            modalStockDisplay.style.color = (stockNum > 0) ? '#198754' : '#dc3545';
            modalAddToCart.setAttribute('aria-label', `Add ${currentProductName} to cart`);

            const isOutOfStock = stockNum <= 0;
            modalAddToCart.disabled = isOutOfStock;
            modalAddToCart.textContent = isOutOfStock ? 'Out of Stock' : 'Add to Cart';
            modalAddToCart.classList.toggle('btn-secondary', isOutOfStock); // Use BS utility if applicable
            modalAddToCart.classList.toggle('btn-success', !isOutOfStock); // Use BS utility

            // Handle images and carousel controls
            if (currentImages.length > 0) {
                modalImage.src = currentImages[currentIndex];
                modalImage.alt = `${currentProductName} - Image ${currentIndex + 1} of ${currentImages.length}`;
                modalImage.style.display = 'block';
                carouselControls.style.display = currentImages.length > 1 ? 'flex' : 'none'; // Use flex for controls alignment
            } else {
                modalImage.src = 'pics/placeholder.png'; // Fallback image
                modalImage.alt = 'No image available';
                modalImage.style.display = 'block';
                carouselControls.style.display = 'none';
            }

            modal.style.display = 'flex'; // Show modal
            modalContent.scrollTop = 0; // Scroll to top
            setTimeout(() => { if(closeModalBtn) closeModalBtn.focus(); }, 50); // Focus management

        } catch (error) {
            console.error("[ERROR] Error inside openModal:", error);
            alert("An error occurred opening product details.");
            if(modal) modal.style.display = 'none'; // Hide modal on error
        }
    }
    function closeTheModal() { if(modal) modal.style.display = 'none'; currentImages = []; currentIndex = 0; currentProductId = null; }
    function nextImage() { if (currentImages.length <= 1) return; currentIndex = (currentIndex + 1) % currentImages.length; modalImage.src = currentImages[currentIndex]; modalImage.alt = `${currentProductName} - Image ${currentIndex + 1} of ${currentImages.length}`; }
    function prevImage() { if (currentImages.length <= 1) return; currentIndex = (currentIndex - 1 + currentImages.length) % currentImages.length; modalImage.src = currentImages[currentIndex]; modalImage.alt = `${currentProductName} - Image ${currentIndex + 1} of ${currentImages.length}`; }

    // --- Add to Cart Functions ---
    function handleModalAddToCart() { if (!currentProductId || modalAddToCart.disabled) return; addToCartRequest(currentProductId); }
    function handleCardAddToCartClick(event) { event.stopPropagation(); const button = event.currentTarget; if (button.disabled) return; const productId = button.dataset.productId; addToCartRequest(productId); }
    function addToCartRequest(productId) {
        if (!productId) { console.error("addToCartRequest Error: No productId provided."); alert('Could not add item. Product ID missing.'); return; }
        console.log(`Adding to cart: ${productId}`);
        // Use Fetch API for Add to Cart AJAX
        fetch('addToCart.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: `product_id=${encodeURIComponent(productId)}&quantity=1` // Send quantity=1 by default
        })
        .then(res => { if (!res.ok) { return res.json().then(err => { throw new Error(err.error || `HTTP error! Status: ${res.status}`); }); } return res.json(); })
        .then(data => { if (data.error) { throw new Error(data.error); } alert(data.message || 'Item added to cart!'); console.log('Add to cart success:', data); })
        .catch(err => { alert(`Error adding item: ${err.message}`); console.error('Add to cart fetch error:', err); });
    }

    // --- Card Interaction ---
    function handleCardClick(event) {
        const card = event.currentTarget;
        if (event.target.closest('.add-to-cart')) return; // Ignore clicks on add-to-cart button itself
        try {
            const imagesJson = card.dataset.images || '[]';
            const price = card.dataset.price;
            const dimension = card.dataset.dimension;
            const features = card.dataset.features;
            const productId = card.dataset.productId;
            const stock = parseInt(card.dataset.stock || '0');
            const productName = card.querySelector('h3')?.textContent || 'Product';
            openModal(imagesJson, price, dimension, features, productId, productName, stock);
        } catch(error) { console.error("[ERROR] Error in handleCardClick:", error); alert("Could not open product details."); }
    }
    function handleCardKeydown(event) { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); handleCardClick(event); } }

    // --- Event Binding ---
    function bindCardEvents() {
        document.querySelectorAll('.card').forEach(card => {
            // Remove existing listeners before adding new ones to prevent duplicates if called multiple times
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
        // console.log('Card events (re)bound.');
    }

    // --- Search Functionality ---
    let searchTimeout;
    function handleSearchInput() { clearTimeout(searchTimeout); searchTimeout = setTimeout(() => { updateProductList(searchInput.value); }, 300); } // Debounce search input
    function updateProductList(query) {
        if (!productContainer) { console.error("Product container not found for search update."); return; } // Ensure container exists
        const categoryId = searchInput ? searchInput.dataset.categoryId || '' : ''; // Get category from input data attribute
        const fetchUrl = `${window.location.pathname}?fetch=true&q=${encodeURIComponent(query)}&cat=${encodeURIComponent(categoryId)}`; // Use current page for fetch
        // console.log(`Workspaceing products with query: "${query}" for category: ${categoryId}`);
        productContainer.innerHTML = `<div class="w-100 text-center p-5"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></div>`; // Loading indicator

        fetch(fetchUrl)
            .then(response => { if (!response.ok) { throw new Error(`HTTP error! status: ${response.status}`); } return response.json(); })
            .then(data => {
                productContainer.innerHTML = ""; // Clear loading/previous results
                if (data.error) { throw new Error(data.error); }
                if (!Array.isArray(data)) { throw new Error("Invalid data format received."); }
                if (data.length === 0) { productContainer.innerHTML = `<p class='text-muted w-100 text-center p-4'>No products matching "${htmlspecialchars(query)}" found.</p>`; return; }

                // Generate product cards from fetched data
                data.forEach(p => {
                    const primaryImage = p.PrimaryImageURL || 'placeholder.png';
                    const imageArray = p.ImageArray || []; const jsonImages = JSON.stringify(imageArray);
                    const productName = p.Product_name || 'Unnamed Product'; const price = parseFloat(p.Price || 0).toFixed(2);
                    const dimension = p.Dimension || ""; const features = p.Features || ""; const productId = p.Product_ID;
                    const stock = parseInt(p.StockQuantity || '0'); const isOutOfStock = stock <= 0;
                    const card = document.createElement("div"); card.className = "card";
                    card.dataset.images = jsonImages; card.dataset.price = p.Price || '0'; card.dataset.dimension = dimension; card.dataset.features = features; card.dataset.productId = productId; card.dataset.stock = stock; card.setAttribute('aria-labelledby', `product-title-${productId}`); card.setAttribute('tabindex', '0');
                    let stockHTML = `<div class="stock-info">${isOutOfStock ? '<span class="text-danger fw-bold">Out of Stock</span>' : `<span class="text-success">In Stock: ${stock}</span>`}</div>`;
                    let buttonHTML = `<button class="add-to-cart ${isOutOfStock ? 'btn-secondary disabled' : 'btn-primary'}" data-product-id="${productId}" aria-label="Add ${htmlspecialchars(productName)} to Cart" ${isOutOfStock ? 'disabled' : ''}>Add to Cart</button>`;
                    card.innerHTML = ` <img src="pics/${primaryImage}" alt="${htmlspecialchars(productName)}" loading="lazy"> <h3 id="product-title-${productId}">${htmlspecialchars(productName)}</h3> <p class='price'>₱${price}</p> ${stockHTML} ${buttonHTML} `;
                    productContainer.appendChild(card);
                });
                bindCardEvents(); // Re-bind events to newly added cards
            })
            .catch(error => {
                console.error("Search Fetch error:", error);
                productContainer.innerHTML = `<p class='text-danger w-100 text-center p-4'>Error loading search results: ${error.message}. Please try again.</p>`;
            });
    }
    // Helper function (ensure it's defined if used elsewhere too)
    function htmlspecialchars(str, quoteStyle = 3) { if (typeof str !== 'string') return str; let map = { '&': '&amp;', '<': '&lt;', '>': '&gt;' }; if (quoteStyle & 2 || quoteStyle & 3) map['"'] = '&quot;'; if (quoteStyle & 3) map["'"] = '&#039;'; return str.replace(/[&<>"']/g, m => map[m]); }

    // --- Initial Event Listeners ---
    document.addEventListener('DOMContentLoaded', () => {
        if (closeModalBtn) closeModalBtn.addEventListener('click', closeTheModal);
        if (modalAddToCart) modalAddToCart.addEventListener('click', handleModalAddToCart);
        if (modal) window.addEventListener('click', (event) => { if (event.target === modal) closeTheModal(); }); // Click outside modal
        window.addEventListener('keydown', (event) => { if (event.key === 'Escape' && modal && modal.style.display === 'flex') closeTheModal(); }); // ESC key
        if (searchInput) searchInput.addEventListener("input", handleSearchInput); // Search listener
        bindCardEvents(); // Bind events to initially loaded cards
        console.log('Page loaded, initial listeners bound.');
    });

</script>

</body>
</html>