<?php

require_once __DIR__ . '/../core/db_class.php';

class ProductClass extends Database {

    public $lastError = '';

    private function runWrite($sql, $types, ...$params) {
        try {
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
            $success = $stmt->execute();
            $stmt->close();

            return $success;
        } catch (mysqli_sql_exception $e) {
            $this->lastError = $e->getMessage();
            error_log($e->getMessage());

            return false;
        }
    }

    public function addBrand($name) {
        return $this->runWrite(
            'INSERT INTO brands (brand_name) VALUES (?)',
            's',
            $name
        );
    }

    public function getAllBrands() {
        $result = $this->conn->query(
            'SELECT * FROM brands ORDER BY brand_name ASC'
        );

        return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    }

    public function getBrandById($id) {
        $stmt = $this->conn->prepare(
            'SELECT * FROM brands WHERE brand_id = ?'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $brand = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $brand ? $brand : false;
    }

    public function updateBrand($id, $name) {
        return $this->runWrite(
            'UPDATE brands SET brand_name = ? WHERE brand_id = ?',
            'si',
            $name,
            $id
        );
    }

    public function addCategory($name) {
        return $this->runWrite(
            'INSERT INTO categories (cat_name) VALUES (?)',
            's',
            $name
        );
    }

    public function getAllCategories() {
        $result = $this->conn->query(
            'SELECT * FROM categories ORDER BY cat_name ASC'
        );

        return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    }

    public function getCategoryById($id) {
        $stmt = $this->conn->prepare(
            'SELECT * FROM categories WHERE cat_id = ?'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ? $row : false;
    }

    public function updateCategory($id, $name) {
        return $this->runWrite(
            'UPDATE categories SET cat_name = ? WHERE cat_id = ?',
            'si',
            $name,
            $id
        );
    }

    public function addProduct($cat, $brand, $title, $price, $desc, $image, $keywords) {
        return $this->runWrite(
            'INSERT INTO products (product_cat, product_brand, product_title, product_price, product_desc, product_image, product_keywords)
            VALUES (?, ?, ?, ?, ?, ?, ?)',
            'iisdsss',
            $cat, $brand, $title, $price, $desc, $image, $keywords
        );
    }

    public function updateProduct($id, $cat, $brand, $title, $price, $desc, $image, $keywords) {
        return $this->runWrite(
            'UPDATE products SET product_cat = ?, product_brand = ?, product_title = ?, product_price = ?,
            product_desc = ?, product_image = ?, product_keywords = ? WHERE product_id = ?',
            'iisdsssi',
            $cat, $brand, $title, $price, $desc, $image, $keywords, $id
        );
    }

    public function getProductById($id) {
        $stmt = $this->conn->prepare(
            'SELECT p.*, c.cat_name, b.brand_name
            FROM products p
            JOIN categories c ON p.product_cat = c.cat_id
            JOIN brands b ON p.product_brand = b.brand_id
            WHERE p.product_id = ?'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ? $row : false;
    }

    public function getAllProducts() {
        $result = $this->conn->query(
            'SELECT p.product_id, p.product_title, p.product_price, p.product_image, c.cat_name, b.brand_name
            FROM products p
            JOIN categories c ON p.product_cat = c.cat_id
            JOIN brands b ON p.product_brand = b.brand_id
            ORDER BY p.product_id DESC'
        );

        return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    }

    public function getFeaturedProducts($limit = 6) {
        $stmt = $this->conn->prepare('SELECT * FROM products ORDER BY RAND() LIMIT ?');
        $stmt->bind_param('i', $limit);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    public function getProductsByCategory($cat_id) {
        $stmt = $this->conn->prepare('SELECT * FROM products WHERE product_cat = ?');
        $stmt->bind_param('i', $cat_id);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    public function getProductsByBrand($brand_id) {
        $stmt = $this->conn->prepare('SELECT * FROM products WHERE product_brand = ?');
        $stmt->bind_param('i', $brand_id);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    public function searchProducts($query) {
        $like = '%' . $query . '%';
        $stmt = $this->conn->prepare('SELECT * FROM products WHERE product_title LIKE ? OR product_keywords LIKE ?');
        $stmt->bind_param('ss', $like, $like);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    private function readRows($sql, $types = '', $params = []) {
        try {
            $stmt = $this->conn->prepare($sql);

            if ($types !== '') {
                $stmt->bind_param($types, ...$params);
            }

            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            return $rows;
        } catch (Throwable $e) {
            $this->lastError = $e->getMessage();
            error_log($e->getMessage());

            return null;
        }
    }

    public function getReviewsForProduct($product_id, $limit = 50) {
        $rows = $this->readRows(
            'SELECT r.review_id, r.customer_id, r.rating, r.review_text, r.created_at, r.updated_at,
                COALESCE(c.customer_name, \'Former customer\') AS customer_name,
                c.customer_image,
                EXISTS (
                    SELECT 1 FROM orders o
                    JOIN orderdetails od ON od.order_id = o.order_id
                    WHERE o.customer_id = r.customer_id AND od.product_id = r.product_id
                ) AS verified
            FROM reviews r
            LEFT JOIN customer c ON r.customer_id = c.customer_id
            WHERE r.product_id = ?
            ORDER BY r.review_id DESC
            LIMIT ?',
            'ii',
            [$product_id, $limit]
        );

        if ($rows !== null) {
            return $rows;
        }

        $rows = $this->readRows(
            'SELECT r.review_id, r.customer_id, r.rating, r.review_text, r.created_at, r.updated_at,
                COALESCE(c.customer_name, \'Former customer\') AS customer_name,
                c.customer_image,
                0 AS verified
            FROM reviews r
            LEFT JOIN customer c ON r.customer_id = c.customer_id
            WHERE r.product_id = ?
            ORDER BY r.review_id DESC
            LIMIT ?',
            'ii',
            [$product_id, $limit]
        );

        return $rows ?? [];
    }

    public function getRatingSummary($product_id) {
        $summary = [
            'avg'       => 0.0,
            'count'     => 0,
            'breakdown' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]
        ];

        $rows = $this->readRows(
            'SELECT rating, COUNT(*) AS total FROM reviews WHERE product_id = ? GROUP BY rating',
            'i',
            [$product_id]
        );

        if (empty($rows)) {
            return $summary;
        }

        $sum = 0;

        foreach ($rows as $row) {
            $star = (int)$row['rating'];
            $n    = (int)$row['total'];

            if ($star >= 1 && $star <= 5) {
                $summary['breakdown'][$star] = $n;
                $summary['count'] += $n;
                $sum += $star * $n;
            }
        }

        if ($summary['count'] > 0) {
            $summary['avg'] = $sum / $summary['count'];
        }

        return $summary;
    }

    public function getRatingSummaries($product_ids) {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)$product_ids))));

        if (empty($ids)) {
            return [];
        }

        $marks = implode(',', array_fill(0, count($ids), '?'));
        $rows  = $this->readRows(
            'SELECT product_id, AVG(rating) AS avg_rating, COUNT(*) AS total
            FROM reviews
            WHERE product_id IN (' . $marks . ')
            GROUP BY product_id',
            str_repeat('i', count($ids)),
            $ids
        );

        $map = [];

        foreach ($rows ?? [] as $row) {
            $map[(int)$row['product_id']] = [
                'avg'   => (float)$row['avg_rating'],
                'count' => (int)$row['total']
            ];
        }

        return $map;
    }

    public function getCustomerReview($product_id, $customer_id) {
        $rows = $this->readRows(
            'SELECT review_id, rating, review_text FROM reviews WHERE product_id = ? AND customer_id = ?',
            'ii',
            [$product_id, $customer_id]
        );

        return !empty($rows) ? $rows[0] : false;
    }

    public function saveReview($product_id, $customer_id, $rating, $text) {
        $text     = ($text === '') ? null : $text;
        $existing = $this->getCustomerReview($product_id, $customer_id);

        if ($existing) {
            return $this->runWrite(
                'UPDATE reviews SET rating = ?, review_text = ?, updated_at = NOW() WHERE review_id = ?',
                'isi',
                $rating,
                $text,
                (int)$existing['review_id']
            );
        }

        return $this->runWrite(
            'INSERT INTO reviews (product_id, customer_id, rating, review_text) VALUES (?, ?, ?, ?)',
            'iiis',
            $product_id,
            $customer_id,
            $rating,
            $text
        );
    }

    public function deleteReview($review_id) {
        return $this->runWrite(
            'DELETE FROM reviews WHERE review_id = ?',
            'i',
            $review_id
        );
    }

    public function getWishlistIds($customer_id) {
        $rows = $this->readRows(
            'SELECT product_id FROM wishlist WHERE customer_id = ?',
            'i',
            [$customer_id]
        );

        if (!$rows) {
            return [];
        }

        return array_map('intval', array_column($rows, 'product_id'));
    }

    public function getWishlistProducts($customer_id) {
        $rows = $this->readRows(
            'SELECT p.product_id, p.product_title, p.product_price, p.product_image, c.cat_name, b.brand_name, w.created_at
            FROM wishlist w
            JOIN products p ON w.product_id = p.product_id
            JOIN categories c ON p.product_cat = c.cat_id
            JOIN brands b ON p.product_brand = b.brand_id
            WHERE w.customer_id = ?
            ORDER BY w.created_at DESC, p.product_id DESC',
            'i',
            [$customer_id]
        );

        return $rows ?? [];
    }

    public function addToWishlist($customer_id, $product_id) {
        return $this->runWrite(
            'INSERT IGNORE INTO wishlist (customer_id, product_id) VALUES (?, ?)',
            'ii',
            $customer_id,
            $product_id
        );
    }

    public function removeFromWishlist($customer_id, $product_id) {
        return $this->runWrite(
            'DELETE FROM wishlist WHERE customer_id = ? AND product_id = ?',
            'ii',
            $customer_id,
            $product_id
        );
    }

    public function clearWishlist($customer_id) {
        return $this->runWrite(
            'DELETE FROM wishlist WHERE customer_id = ?',
            'i',
            $customer_id
        );
    }
}

?>