-- Primavera Gallery API schema (MariaDB / InnoDB)

CREATE TABLE IF NOT EXISTS categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    wp_id BIGINT NULL,
    parent_id BIGINT UNSIGNED NULL,
    name VARCHAR(191) NOT NULL,
    slug VARCHAR(191) NOT NULL,
    description TEXT NULL,
    image TEXT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    seo_title VARCHAR(191) NULL,
    seo_description TEXT NULL,
    created_at VARCHAR(64) NULL DEFAULT NULL,
    updated_at VARCHAR(64) NULL DEFAULT NULL,
    UNIQUE KEY categories_slug_unique (slug),
    KEY categories_parent_id_index (parent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS artists (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    wp_id BIGINT NULL,
    name VARCHAR(191) NOT NULL,
    slug VARCHAR(191) NOT NULL,
    description TEXT NULL,
    attribute_url VARCHAR(191) NULL,
    seo_title VARCHAR(191) NULL,
    seo_description TEXT NULL,
    created_at VARCHAR(64) NULL DEFAULT NULL,
    updated_at VARCHAR(64) NULL DEFAULT NULL,
    UNIQUE KEY artists_slug_unique (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    wp_id BIGINT NULL,
    title VARCHAR(191) NOT NULL,
    slug VARCHAR(191) NOT NULL,
    description TEXT NULL,
    excerpt TEXT NULL,
    price_range VARCHAR(191) NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'available',
    featured_image TEXT NULL,
    menu_order INT NOT NULL DEFAULT 0,
    seo_title VARCHAR(191) NULL,
    seo_description TEXT NULL,
    published_at VARCHAR(64) NULL,
    created_at VARCHAR(64) NULL DEFAULT NULL,
    updated_at VARCHAR(64) NULL DEFAULT NULL,
    UNIQUE KEY products_slug_unique (slug),
    KEY products_status_index (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_images (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id BIGINT UNSIGNED NOT NULL,
    path TEXT NOT NULL,
    alt VARCHAR(191) NULL,
    sort_order INT NOT NULL DEFAULT 0,
    CONSTRAINT product_images_product_id_foreign FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_category (
    product_id BIGINT UNSIGNED NOT NULL,
    category_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (product_id, category_id),
    CONSTRAINT product_category_product_id_foreign FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
    CONSTRAINT product_category_category_id_foreign FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_artist (
    product_id BIGINT UNSIGNED NOT NULL,
    artist_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (product_id, artist_id),
    CONSTRAINT product_artist_product_id_foreign FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
    CONSTRAINT product_artist_artist_id_foreign FOREIGN KEY (artist_id) REFERENCES artists (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_attributes (
    product_id BIGINT UNSIGNED NOT NULL,
    taxonomy VARCHAR(191) NOT NULL,
    term_slug VARCHAR(191) NOT NULL,
    term_name VARCHAR(191) NOT NULL,
    PRIMARY KEY (product_id, taxonomy, term_slug),
    CONSTRAINT product_attributes_product_id_foreign FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS posts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    wp_id BIGINT NULL,
    title VARCHAR(191) NOT NULL,
    slug VARCHAR(191) NOT NULL,
    content TEXT NULL,
    excerpt TEXT NULL,
    featured_image TEXT NULL,
    categories TEXT NULL,
    tags TEXT NULL,
    seo_title VARCHAR(191) NULL,
    seo_description TEXT NULL,
    published_at VARCHAR(64) NULL,
    created_at VARCHAR(64) NULL DEFAULT NULL,
    updated_at VARCHAR(64) NULL DEFAULT NULL,
    UNIQUE KEY posts_slug_unique (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    wp_id BIGINT NULL,
    title VARCHAR(191) NOT NULL,
    slug VARCHAR(191) NOT NULL,
    content TEXT NULL,
    template VARCHAR(64) NOT NULL DEFAULT 'default',
    blocks LONGTEXT NULL,
    seo_title VARCHAR(191) NULL,
    seo_description TEXT NULL,
    created_at VARCHAR(64) NULL DEFAULT NULL,
    updated_at VARCHAR(64) NULL DEFAULT NULL,
    UNIQUE KEY pages_slug_unique (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS menus (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    location VARCHAR(191) NOT NULL,
    items LONGTEXT NOT NULL,
    UNIQUE KEY menus_location_unique (location)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS form_submissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type VARCHAR(64) NOT NULL,
    product_id BIGINT UNSIGNED NULL,
    payload LONGTEXT NOT NULL,
    created_at VARCHAR(64) NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type VARCHAR(64) NOT NULL,
    title VARCHAR(191) NOT NULL,
    body TEXT NULL,
    link VARCHAR(500) NULL,
    related_type VARCHAR(64) NULL,
    related_id BIGINT UNSIGNED NULL,
    read_at VARCHAR(64) NULL DEFAULT NULL,
    created_at VARCHAR(64) NULL DEFAULT NULL,
    KEY notifications_read_at_index (read_at),
    KEY notifications_created_at_index (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS redirects (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_path VARCHAR(191) NOT NULL,
    target_path VARCHAR(191) NOT NULL,
    status_code INT NOT NULL DEFAULT 301,
    UNIQUE KEY redirects_source_path_unique (source_path)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS media (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    path VARCHAR(500) NOT NULL,
    original_name VARCHAR(191) NULL,
    mime VARCHAR(191) NULL,
    size INT NOT NULL DEFAULT 0,
    created_at VARCHAR(64) NULL DEFAULT NULL,
    UNIQUE KEY media_path_unique (path)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(191) NOT NULL,
    email VARCHAR(191) NOT NULL,
    password VARCHAR(191) NOT NULL,
    role VARCHAR(32) NOT NULL DEFAULT 'admin',
    created_at VARCHAR(64) NULL DEFAULT NULL,
    updated_at VARCHAR(64) NULL DEFAULT NULL,
    UNIQUE KEY users_email_unique (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
