<?php

require "../core/core.php";
require_once "../controllers/ProductController.php";

$query = trim(strip_tags($_GET['user_query'] ?? ''));

$controller = new ProductController();
$wishIds = (is_logged_in() && !is_admin()) ? $controller->getWishlistIds((int)$_SESSION['customer_id']) : [];
$products = ($query !== '') ? $controller->searchProducts($query) : [];
$ratings = $controller->getRatingSummaries(array_column($products, 'product_id'));

include 'layout/header.php';
?>

<main>
    <div class="page-title-row">
        <h2>Search Results</h2>
        <?php if ($query !== '' && !empty($products)): ?>
            <span class="count-pill"><?= count($products) ?> result(s)</span>
        <?php endif; ?>
    </div>

    <?php if ($query === ''): ?>
        <p>Type something in the search box to find products.</p>
    <?php elseif (empty($products)): ?>
        <div class="empty-state">
            <h3>No products found</h3>
            <p>Nothing matched "<?= htmlspecialchars($query) ?>". Try a different word, or browse everything we have.</p>
            <a class="btn-link" href="all_products.php">Browse all products</a>
        </div>
    <?php else: ?>
        <p class="muted">Showing results for "<?= htmlspecialchars($query) ?>"</p>
        <div class="product-grid">
            <?php foreach ($products as $p): ?>
                <article class="product-card">
                    <?php if (!is_admin()): ?>
                        <?php $wished = in_array((int)$p['product_id'], $wishIds, true); ?>
                        <form class="wish-form wish-float" method="POST" action="<?= $base ?>/views/account/my_account.php">
                            <input type="hidden" name="wish_action" value="toggle">
                            <input type="hidden" name="product_id" value="<?= (int)$p['product_id'] ?>">
                            <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['wish_token']) ?>">
                            <input type="hidden" name="back" value="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>">
                            <button type="submit" class="wish-btn<?= $wished ? ' active' : '' ?>" aria-pressed="<?= $wished ? 'true' : 'false' ?>" aria-label="<?= $wished ? 'Remove from wishlist' : 'Save to wishlist' ?>">
                                <svg viewBox="0 0 24 24" fill="<?= $wished ? 'currentColor' : 'none' ?>" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21.2l7.8-7.7 1-1.1a5.5 5.5 0 0 0 0-7.8z"></path>
                                </svg>
                            </button>
                        </form>
                    <?php endif; ?>
                    <a class="card-media" href="<?= $base ?>/views/single_product.php?pro_id=<?= (int)$p['product_id'] ?>">
                        <?php if (!empty($p['product_image'])): ?>
                            <img src="<?= $base ?>/images/products/<?= htmlspecialchars($p['product_image']) ?>" alt="<?= htmlspecialchars($p['product_title']) ?>" loading="lazy">
                        <?php else: ?>
                            <div class="no-image">No image</div>
                        <?php endif; ?>
                    </a>

                    <div class="card-body">
                        <?php if (!empty($p['cat_name'])): ?>
                            <span class="card-tag"><?= htmlspecialchars($p['cat_name']) ?></span>
                        <?php endif; ?>
                        <h4><a class="card-title" href="<?= $base ?>/views/single_product.php?pro_id=<?= (int)$p['product_id'] ?>"><?= htmlspecialchars($p['product_title']) ?></a></h4>
                        <?php $rs = $ratings[(int)$p['product_id']] ?? null; ?>
                        <?php if ($rs): ?>
                            <div class="rating-line">
                                <span class="stars" style="--rating:<?= number_format($rs['avg'], 1, '.', '') ?>" role="img" aria-label="<?= number_format($rs['avg'], 1) ?> out of 5 stars"></span>
                                <span class="rating-count">(<?= (int)$rs['count'] ?>)</span>
                            </div>
                        <?php endif; ?>
                        <p class="price">$<?= number_format($p['product_price'], 2) ?></p>
                    </div>

                    <div class="card-actions">
                        <?php if (is_admin()): ?>
                            <a class="btn-add" href="<?= $base ?>/views/admin/product.php?edit_id=<?= (int)$p['product_id'] ?>">Edit</a>
                        <?php else: ?>
                            <a class="btn-add" href="<?= $base ?>/actions/add_to_cart_action.php?add_cart=<?= (int)$p['product_id'] ?>">Add to Cart</a>
                        <?php endif; ?>
                        <a class="btn-outline" href="<?= $base ?>/views/single_product.php?pro_id=<?= (int)$p['product_id'] ?>">Details</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<?php include 'layout/footer.php'; ?>