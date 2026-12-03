<?php

require "../core/core.php";
require_once "../controllers/ProductController.php";

$id = filter_var($_GET['pro_id'] ?? '', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    redirect('../index.php');
    exit;
}

$controller = new ProductController();
$wishIds = (is_logged_in() && !is_admin()) ? $controller->getWishlistIds((int)$_SESSION['customer_id']) : [];
$product = $controller->getProductById($id);

if (!$product) {
    redirect('../index.php');
    exit;
}

$isCustomer = is_logged_in() && !is_admin();

$viewed = $_SESSION['recently_viewed'] ?? [];
$viewed = array_values(array_diff($viewed, [(int)$product['product_id']]));
array_unshift($viewed, (int)$product['product_id']);
$_SESSION['recently_viewed'] = array_slice($viewed, 0, 8);

if (empty($_SESSION['review_token'])) {
    $_SESSION['review_token'] = bin2hex(random_bytes(16));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sent   = (string)($_POST['token'] ?? '');
    $action = (string)($_POST['review_action'] ?? '');

    if (!hash_equals($_SESSION['review_token'], $sent)) {
        $_SESSION['review_error'] = 'Your session expired. Please try again.';
    } elseif ($action === 'save') {
        if (!is_logged_in()) {
            $_SESSION['error'] = 'Please log in to leave a review.';
            redirect('login.php');
            exit;
        }

        if (is_admin()) {
            $_SESSION['review_error'] = 'Administrators cannot post reviews.';
        } else {
            $result = $controller->submitReview(
                $id,
                (int)$_SESSION['customer_id'],
                $_POST['rating'] ?? '',
                $_POST['review_text'] ?? ''
            );

            if ($result['success']) {
                $_SESSION['review_success'] = 'Thank you, your review has been saved.';
            } else {
                $_SESSION['review_error'] = $result['error'];
            }
        }
    } elseif ($action === 'delete' && is_admin()) {
        $reviewId = filter_var($_POST['review_id'] ?? '', FILTER_VALIDATE_INT);

        if ($reviewId && $reviewId > 0 && $controller->deleteReview($reviewId)) {
            $_SESSION['review_success'] = 'The review has been removed.';
        } else {
            $_SESSION['review_error'] = 'The review could not be removed.';
        }
    }

    redirect('single_product.php?pro_id=' . $id . '#reviews');
    exit;
}

$related = [];

foreach ($controller->getProductsByCategory((int)$product['product_cat']) as $candidate) {
    if ((int)$candidate['product_id'] !== (int)$product['product_id']) {
        $related[] = $candidate;
    }

    if (count($related) === 4) {
        break;
    }
}

$summary  = $controller->getRatingSummary($id);
$reviews  = $controller->getReviewsForProduct($id);
$myReview = $isCustomer ? $controller->getCustomerReview($id, (int)$_SESSION['customer_id']) : false;
$ratings  = $controller->getRatingSummaries(array_column($related, 'product_id'));

$keywords = array_filter(array_map('trim', explode(',', (string)$product['product_keywords'])));

include 'layout/header.php';
?>

<main>
    <nav class="breadcrumb" aria-label="Breadcrumb">
        <a href="<?= $base ?>/index.php">Home</a>
        <span>/</span>
        <a href="<?= $base ?>/index.php?cat=<?= (int)$product['product_cat'] ?>"><?= htmlspecialchars($product['cat_name']) ?></a>
        <span>/</span>
        <strong><?= htmlspecialchars($product['product_title']) ?></strong>
    </nav>

    <section class="pd">
        <div class="pd-media">
            <?php if (!empty($product['product_image'])): ?>
                <img src="<?= $base ?>/images/products/<?= htmlspecialchars($product['product_image']) ?>"
                     alt="<?= htmlspecialchars($product['product_title']) ?>"
                     onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                <div class="no-image" style="display:none;">Image unavailable</div>
            <?php else: ?>
                <div class="no-image">No image</div>
            <?php endif; ?>
        </div>

        <div class="pd-info">
            <a class="pd-tag" href="<?= $base ?>/index.php?cat=<?= (int)$product['product_cat'] ?>"><?= htmlspecialchars($product['cat_name']) ?></a>
            <h1 class="pd-title"><?= htmlspecialchars($product['product_title']) ?></h1>
            <a class="pd-rating" href="#reviews">
                <?php if ($summary['count'] > 0): ?>
                    <span class="stars" style="--rating:<?= number_format($summary['avg'], 1, '.', '') ?>" role="img" aria-label="<?= number_format($summary['avg'], 1) ?> out of 5 stars"></span>
                    <span><?= number_format($summary['avg'], 1) ?> (<?= (int)$summary['count'] ?> review<?= $summary['count'] === 1 ? '' : 's' ?>)</span>
                <?php else: ?>
                    <span>No reviews yet</span>
                <?php endif; ?>
            </a>
            <p class="pd-brand">Brand: <a href="<?= $base ?>/index.php?brand=<?= (int)$product['product_brand'] ?>"><?= htmlspecialchars($product['brand_name']) ?></a></p>
            <p class="pd-price">GH₵<?= number_format($product['product_price'], 2) ?></p>

            <?php if (!empty($product['product_desc'])): ?>
                <p class="pd-desc"><?= nl2br(htmlspecialchars($product['product_desc'])) ?></p>
            <?php endif; ?>

            <?php if (!empty($keywords)): ?>
                <div class="pd-tags">
                    <?php foreach ($keywords as $word): ?>
                        <span><?= htmlspecialchars($word) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="pd-actions">
                <?php if (is_admin()): ?>
                    <a class="btn-add" href="<?= $base ?>/views/admin/product.php?edit_id=<?= (int)$product['product_id'] ?>">Edit Product</a>
                <?php else: ?>
                    <a class="btn-add" href="<?= $base ?>/actions/add_to_cart_action.php?add_cart=<?= (int)$product['product_id'] ?>">Add to Cart</a>
                <?php endif; ?>
                <?php if (!is_admin()): ?>
                    <?php $savedMain = in_array((int)$product['product_id'], $wishIds, true); ?>
                    <form class="wish-form" method="POST" action="<?= $base ?>/views/account/my_account.php">
                        <input type="hidden" name="wish_action" value="toggle">
                        <input type="hidden" name="product_id" value="<?= (int)$product['product_id'] ?>">
                        <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['wish_token']) ?>">
                        <input type="hidden" name="back" value="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>">
                        <button type="submit" class="wish-text-btn<?= $savedMain ? ' active' : '' ?>">
                            <?= $savedMain ? 'Saved to wishlist' : 'Save to wishlist' ?>
                        </button>
                    </form>
                <?php endif; ?>
                <a class="btn-outline" href="<?= $base ?>/index.php">Back to shop</a>
            </div>
        </div>
    </section>

    <section class="reviews" id="reviews">
        <div class="page-title-row">
            <h3>Customer reviews</h3>
            <?php if ($summary['count'] > 0): ?>
                <span class="count-pill"><?= (int)$summary['count'] ?> review<?= $summary['count'] === 1 ? '' : 's' ?></span>
            <?php endif; ?>
        </div>

        <?php if (!empty($_SESSION['review_success'])): ?>
            <p style="color:green;"><?= htmlspecialchars($_SESSION['review_success']) ?></p>
            <?php unset($_SESSION['review_success']); ?>
        <?php endif; ?>

        <?php if (!empty($_SESSION['review_error'])): ?>
            <p style="color:red;"><?= htmlspecialchars($_SESSION['review_error']) ?></p>
            <?php unset($_SESSION['review_error']); ?>
        <?php endif; ?>

        <div class="reviews-grid">
            <aside class="review-summary">
                <?php if ($summary['count'] > 0): ?>
                    <div class="review-avg"><?= number_format($summary['avg'], 1) ?></div>
                    <span class="stars" style="--rating:<?= number_format($summary['avg'], 1, '.', '') ?>" role="img" aria-label="<?= number_format($summary['avg'], 1) ?> out of 5 stars"></span>
                    <p class="muted"><?= (int)$summary['count'] ?> rating<?= $summary['count'] === 1 ? '' : 's' ?></p>

                    <?php foreach ([5, 4, 3, 2, 1] as $star): ?>
                        <?php $pct = (int)round($summary['breakdown'][$star] / $summary['count'] * 100); ?>
                        <div class="bar-row">
                            <span><?= $star ?> star</span>
                            <div class="bar"><span style="width:<?= $pct ?>%"></span></div>
                            <span><?= (int)$summary['breakdown'][$star] ?></span>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="review-avg">-</div>
                    <p class="muted">No ratings yet. Be the first to share what you think.</p>
                <?php endif; ?>
            </aside>

            <div class="review-main">
                <?php if ($isCustomer): ?>
                    <form class="review-form" id="review-form" method="POST" action="single_product.php?pro_id=<?= (int)$id ?>#reviews">
                        <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['review_token']) ?>">
                        <input type="hidden" name="review_action" value="save">

                        <h4><?= $myReview ? 'Update your review' : 'Write a review' ?></h4>

                        <div class="star-input" role="radiogroup" aria-label="Your rating">
                            <?php for ($s = 5; $s >= 1; $s--): ?>
                                <input type="radio" id="star<?= $s ?>" name="rating" value="<?= $s ?>" <?= ($myReview && (int)$myReview['rating'] === $s) ? 'checked' : '' ?>>
                                <label for="star<?= $s ?>" title="<?= $s ?> star<?= $s > 1 ? 's' : '' ?>">&#9733;</label>
                            <?php endfor; ?>
                        </div>

                        <label for="review_text">Your review (optional)</label>
                        <textarea name="review_text" id="review_text" rows="4" maxlength="1000" placeholder="What did you like or dislike?"><?= $myReview ? htmlspecialchars((string)$myReview['review_text']) : '' ?></textarea>

                        <p class="error-text" id="review-error"></p>

                        <button type="submit"><?= $myReview ? 'Update Review' : 'Submit Review' ?></button>
                    </form>
                <?php elseif (is_admin()): ?>
                    <p class="muted review-note">Administrators cannot post reviews, but you can remove inappropriate ones below.</p>
                <?php else: ?>
                    <p class="review-note"><a href="login.php">Log in</a> to rate and review this product.</p>
                <?php endif; ?>

                <?php if (empty($reviews)): ?>
                    <p class="muted">There are no reviews for this product yet.</p>
                <?php else: ?>
                    <?php foreach ($reviews as $r): ?>
                        <article class="review-item">
                            <?php if (!empty($r['customer_image'])): ?>
                                <img class="avatar-sm" src="<?= $base ?>/images/customers/<?= htmlspecialchars($r['customer_image']) ?>" alt="">
                            <?php else: ?>
                                <div class="avatar-sm"><?= htmlspecialchars(strtoupper(substr($r['customer_name'], 0, 1))) ?></div>
                            <?php endif; ?>

                            <div class="review-body">
                                <div class="review-head">
                                    <strong><?= htmlspecialchars($r['customer_name']) ?></strong>
                                    <?php if (!empty($r['verified'])): ?>
                                        <span class="badge badge-paid">Verified purchase</span>
                                    <?php endif; ?>
                                </div>
                                <div class="review-meta">
                                    <span class="stars" style="--rating:<?= (int)$r['rating'] ?>" role="img" aria-label="<?= (int)$r['rating'] ?> out of 5 stars"></span>
                                    <small>
                                        <?= htmlspecialchars(date('j M Y', strtotime($r['created_at']))) ?>
                                        <?= !empty($r['updated_at']) ? '(edited)' : '' ?>
                                    </small>
                                </div>
                                <?php if (!empty($r['review_text'])): ?>
                                    <p><?= nl2br(htmlspecialchars($r['review_text'])) ?></p>
                                <?php endif; ?>
                            </div>

                            <?php if (is_admin()): ?>
                                <form class="inline-form" method="POST" action="single_product.php?pro_id=<?= (int)$id ?>#reviews" onsubmit="return confirm('Remove this review?');">
                                    <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['review_token']) ?>">
                                    <input type="hidden" name="review_action" value="delete">
                                    <input type="hidden" name="review_id" value="<?= (int)$r['review_id'] ?>">
                                    <button type="submit" class="btn-small btn-danger-outline">Remove</button>
                                </form>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <?php if (!empty($related)): ?>
        <h3>You may also like</h3>
        <div class="product-grid">
            <?php foreach ($related as $p): ?>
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
                        <p class="price">GH₵<?= number_format($p['product_price'], 2) ?></p>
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

<script>
    var reviewForm = document.getElementById('review-form');

    if (reviewForm) {
        reviewForm.addEventListener('submit', function (e) {
            var chosen = reviewForm.querySelector('input[name="rating"]:checked');
            var error = '';

            if (!chosen) {
                error = 'Please choose a star rating.';
            } else if (document.getElementById('review_text').value.length > 1000) {
                error = 'Your review must be 1000 characters or fewer.';
            }

            document.getElementById('review-error').textContent = error;

            if (error) {
                e.preventDefault();
            }
        });
    }
</script>

<?php include 'layout/footer.php'; ?>