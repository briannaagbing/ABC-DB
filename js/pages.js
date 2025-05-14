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
            // MODIFIED: Changed toLocaleString options to remove cents
            modalPrice.textContent = `₱${parseFloat(price || 0).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })}`;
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
                    // MODIFIED: Changed toFixed to 0 to remove cents
                    const priceCard = parseFloat(p.Price || 0).toFixed(0);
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
                    cardDiv.dataset.price = p.Price || '0'; // Keep original price with decimals in data-price for modal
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
